<?php

namespace App\Libraries;

/**
 * Klien RouterOS API (protokol API klasik, port 8728 / 8729 SSL).
 * Implementasi murni PHP (tanpa dependensi), aman terhadap injeksi karena setiap
 * nilai dikirim sebagai "word" terpisah berprefiks panjang, bukan string perintah.
 */
class RouterOSClient
{
    /** @var resource|null */
    private $sock = null;

    /** @var array<string,string> atribut dari "!done" terakhir (mis. ret untuk count-only) */
    public array $lastDone = [];

    private const MAX_WORD = 8388608;      // 8 MB per word
    private const MAX_REPLY_ROWS = 20000;  // batas baris per balasan

    public function __construct(
        private string $host,
        private int $port = 8728,
        private bool $ssl = false,
        private bool $verifyCert = false,
        private int $timeout = 5
    ) {
    }

    public function connect(string $username, string $password): void
    {
        $this->close();
        $errno = 0;
        $err   = '';
        if ($this->ssl) {
            $ctx = stream_context_create(['ssl' => [
                'verify_peer'       => $this->verifyCert,
                'verify_peer_name'  => $this->verifyCert,
                'allow_self_signed' => ! $this->verifyCert,
                // RouterOS tanpa sertifikat memakai ADH (anonymous DH); OpenSSL 3 menolaknya kecuali SECLEVEL=0
                'ciphers'           => $this->verifyCert ? 'DEFAULT' : 'ALL:aNULL:@SECLEVEL=0',
            ]]);
            $target = 'ssl://' . $this->host . ':' . $this->port;
        } else {
            $ctx    = stream_context_create();
            $target = 'tcp://' . $this->host . ':' . $this->port;
        }
        $sock = @stream_socket_client($target, $errno, $err, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (! $sock) {
            throw new RouterOSException('Tidak bisa terhubung ke ' . $this->host . ':' . $this->port . ' (' . ($err ?: 'error ' . $errno) . ')');
        }
        stream_set_timeout($sock, $this->timeout);
        $this->sock = $sock;

        $this->login($username, $password);
    }

    private function login(string $user, string $pass): void
    {
        $this->sendSentence(['/login', '=name=' . $user, '=password=' . $pass]);
        $reply = $this->readReply(false);

        // RouterOS < 6.43 mengirim tantangan MD5 pada "ret"
        if (isset($reply['done']['ret'])) {
            $challenge = hex2bin($reply['done']['ret']);
            $response  = '00' . md5(chr(0) . $pass . $challenge);
            $this->sendSentence(['/login', '=name=' . $user, '=response=' . $response]);
            $reply = $this->readReply(false);
        }
        if (! empty($reply['trap'])) {
            $msg = $reply['trap'][0]['message'] ?? 'login gagal';
            $this->close();
            throw new RouterOSException('Login API ditolak: ' . $msg);
        }
    }

    /**
     * Jalankan perintah API.
     *
     * @param array<string,string|int|bool> $params  atribut "=key=value"
     * @param list<string>                  $queries kata query, mis. "?type=ether", "?disabled=false"
     *
     * @return list<array<string,string>>
     */
    public function comm(string $command, array $params = [], array $queries = []): array
    {
        if (! $this->sock) {
            throw new RouterOSException('Belum terhubung ke router.');
        }
        if (! preg_match('#^/[A-Za-z0-9/\-]+$#', $command)) {
            throw new RouterOSException('Perintah API tidak valid.');
        }
        $words = [$command];
        foreach ($params as $k => $v) {
            if (! preg_match('/^[A-Za-z0-9\.\-_]+$/', (string) $k)) {
                throw new RouterOSException('Nama atribut tidak valid.');
            }
            if (is_bool($v)) {
                $v = $v ? 'true' : 'false';
            }
            $words[] = '=' . $k . '=' . $v;
        }
        foreach ($queries as $q) {
            $words[] = (string) $q;
        }
        $this->sendSentence($words);
        $reply = $this->readReply(true);
        $this->lastDone = $reply['done'];
        if (! empty($reply['trap'])) {
            throw new RouterOSException($reply['trap'][0]['message'] ?? 'Perintah ditolak router.');
        }

        return $reply['rows'];
    }

    /** Hitung item tanpa mengambil semua baris (count-only). */
    public function count(string $path, array $queries = []): int
    {
        $this->comm(rtrim($path, '/') . '/print', ['count-only' => ''], $queries);

        return (int) ($this->lastDone['ret'] ?? 0);
    }

    /** Daftar item (/path/print) dengan proplist opsional. */
    public function print(string $path, array $props = [], array $queries = []): array
    {
        $params = $props ? ['.proplist' => implode(',', $props)] : [];

        return $this->comm(rtrim($path, '/') . '/print', $params, $queries);
    }

    public function close(): void
    {
        if ($this->sock) {
            @fclose($this->sock);
        }
        $this->sock = null;
    }

    public function __destruct()
    {
        $this->close();
    }

    // ------------------------------------------------------------------
    // Level protokol
    // ------------------------------------------------------------------

    /** @param list<string> $words */
    private function sendSentence(array $words): void
    {
        $buf = '';
        foreach ($words as $w) {
            $buf .= $this->encodeLength(strlen($w)) . $w;
        }
        $buf .= "\0";
        $this->writeAll($buf);
    }

    private function encodeLength(int $len): string
    {
        if ($len < 0x80) {
            return chr($len);
        }
        if ($len < 0x4000) {
            return chr(($len >> 8) | 0x80) . chr($len & 0xFF);
        }
        if ($len < 0x200000) {
            return chr(($len >> 16) | 0xC0) . chr(($len >> 8) & 0xFF) . chr($len & 0xFF);
        }
        if ($len < 0x10000000) {
            return chr(($len >> 24) | 0xE0) . chr(($len >> 16) & 0xFF) . chr(($len >> 8) & 0xFF) . chr($len & 0xFF);
        }

        return chr(0xF0) . chr(($len >> 24) & 0xFF) . chr(($len >> 16) & 0xFF) . chr(($len >> 8) & 0xFF) . chr($len & 0xFF);
    }

    private function readLength(): int
    {
        $c = ord($this->readBytes(1));
        if (($c & 0x80) === 0) {
            return $c;
        }
        if (($c & 0xC0) === 0x80) {
            return (($c & 0x3F) << 8) + ord($this->readBytes(1));
        }
        if (($c & 0xE0) === 0xC0) {
            $b = $this->readBytes(2);

            return (($c & 0x1F) << 16) + (ord($b[0]) << 8) + ord($b[1]);
        }
        if (($c & 0xF0) === 0xE0) {
            $b = $this->readBytes(3);

            return (($c & 0x0F) << 24) + (ord($b[0]) << 16) + (ord($b[1]) << 8) + ord($b[2]);
        }
        if ($c === 0xF0) {
            $b = $this->readBytes(4);

            return (ord($b[0]) << 24) + (ord($b[1]) << 16) + (ord($b[2]) << 8) + ord($b[3]);
        }
        throw new RouterOSException('Respons API tidak valid.');
    }

    private function writeAll(string $data): void
    {
        $len = strlen($data);
        $off = 0;
        while ($off < $len) {
            $n = @fwrite($this->sock, substr($data, $off));
            if ($n === false || $n === 0) {
                throw new RouterOSException('Gagal mengirim data ke router (koneksi terputus).');
            }
            $off += $n;
        }
    }

    private function readBytes(int $n): string
    {
        $buf = '';
        while (strlen($buf) < $n) {
            $chunk = @fread($this->sock, $n - strlen($buf));
            if ($chunk === false || $chunk === '') {
                $meta = $this->sock ? stream_get_meta_data($this->sock) : [];
                if (! empty($meta['timed_out'])) {
                    throw new RouterOSException('Router tidak merespons (timeout).');
                }
                if ($this->sock && feof($this->sock)) {
                    throw new RouterOSException('Koneksi ditutup oleh router.');
                }
                throw new RouterOSException('Gagal membaca respons router.');
            }
            $buf .= $chunk;
        }

        return $buf;
    }

    /**
     * Baca sampai "!done". Mengembalikan ['rows'=>[], 'trap'=>[], 'done'=>[]].
     */
    private function readReply(bool $collectRows): array
    {
        $out = ['rows' => [], 'trap' => [], 'done' => []];
        while (true) {
            $type  = null;
            $attrs = [];
            while (true) {
                $len = $this->readLength();
                if ($len === 0) {
                    break;
                }
                if ($len > self::MAX_WORD) {
                    throw new RouterOSException('Respons router terlalu besar.');
                }
                $word = $this->readBytes($len);
                if ($type === null) {
                    $type = $word;
                    continue;
                }
                if ($word !== '' && $word[0] === '=') {
                    $pos = strpos($word, '=', 1);
                    if ($pos === false) {
                        $attrs[substr($word, 1)] = '';
                    } else {
                        $attrs[substr($word, 1, $pos - 1)] = substr($word, $pos + 1);
                    }
                }
            }
            switch ($type) {
                case '!re':
                    if ($collectRows && count($out['rows']) < self::MAX_REPLY_ROWS) {
                        $out['rows'][] = $attrs;
                    }
                    break;
                case '!trap':
                    $out['trap'][] = $attrs;
                    break;
                case '!fatal':
                    $this->close();
                    throw new RouterOSException('Router menutup koneksi: ' . ($attrs['message'] ?? 'fatal'));
                case '!done':
                    $out['done'] = $attrs;

                    return $out;
                default:
                    // sentence kosong / tidak dikenal diabaikan
                    break;
            }
        }
    }
}
