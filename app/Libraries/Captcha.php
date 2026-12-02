<?php

namespace App\Libraries;

/**
 * Verifikasi "Saya bukan robot" untuk halaman login.
 *  - mode "local"     : kotak centang + pengecekan waktu + honeypot + bukti sekali pakai di sesi.
 *  - mode "turnstile" : Cloudflare Turnstile (butuh site key & secret key, gratis).
 */
class Captcha
{
    public const MIN_SECONDS = 2;
    public const PROOF_TTL   = 180;

    public static function mode(): string
    {
        return (Settings::get('captcha_mode') === 'turnstile' && Settings::get('turnstile_site') !== '' && Settings::get('turnstile_secret') !== '') ? 'turnstile' : 'local';
    }

    /** Dipanggil saat halaman login ditampilkan. */
    public static function begin(): void
    {
        session()->set(['captcha_t0' => time(), 'captcha_proof' => null, 'captcha_exp' => 0]);
    }

    /** @return array{ok:bool,proof?:string,error?:string} */
    public static function issueProof(int $interactions): array
    {
        $s  = session();
        $t0 = (int) $s->get('captcha_t0');
        if ($t0 === 0 || (time() - $t0) < self::MIN_SECONDS) {
            return ['ok' => false, 'error' => 'Terlalu cepat. Coba lagi sebentar.'];
        }
        if ($interactions < 1) {
            return ['ok' => false, 'error' => 'Verifikasi gagal.'];
        }
        $proof = bin2hex(random_bytes(16));
        $s->set(['captcha_proof' => $proof, 'captcha_exp' => time() + self::PROOF_TTL]);

        return ['ok' => true, 'proof' => $proof];
    }

    /** Validasi saat form login dikirim. Bukti selalu dibuang (sekali pakai). @return array{0:bool,1:string} */
    public static function validate(\CodeIgniter\HTTP\IncomingRequest $req): array
    {
        if ((string) $req->getPost('website') !== '') {
            return [false, 'Verifikasi gagal.']; // honeypot terisi
        }

        if (self::mode() === 'turnstile') {
            $resp = (string) $req->getPost('cf-turnstile-response');
            if ($resp === '') {
                return [false, 'Selesaikan verifikasi "Saya bukan robot".'];
            }
            try {
                $client = \Config\Services::curlrequest(['timeout' => 8, 'http_errors' => false]);
                $r = $client->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', ['form_params' => [
                    'secret' => Settings::get('turnstile_secret'), 'response' => $resp, 'remoteip' => $req->getIPAddress(),
                ]]);
                $j = json_decode((string) $r->getBody(), true);

                return ($j['success'] ?? false) === true ? [true, ''] : [false, 'Verifikasi "Saya bukan robot" gagal.'];
            } catch (\Throwable $e) {
                log_message('error', 'Turnstile: ' . $e->getMessage());

                return [false, 'Layanan verifikasi tidak dapat dihubungi.'];
            }
        }

        $s     = session();
        $proof = (string) $s->get('captcha_proof');
        $exp   = (int) $s->get('captcha_exp');
        $s->set(['captcha_proof' => null, 'captcha_exp' => 0]);
        $given = (string) $req->getPost('captcha_proof');
        if ($proof === '' || $given === '' || ! hash_equals($proof, $given) || time() > $exp) {
            return [false, 'Centang "Saya bukan robot" terlebih dahulu.'];
        }

        return [true, ''];
    }
}
