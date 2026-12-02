<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Libraries\Captcha;
use App\Libraries\Settings;
use App\Models\UserModel;

class Auth extends BaseController
{
    public function root()
    {
        return redirect()->to(base_url(session()->get('user_id') ? 'dashboard' : 'login'));
    }

    public function login()
    {
        if (session()->get('user_id')) {
            return redirect()->to(base_url('dashboard'));
        }
        Captcha::begin();

        return view('auth/login', [
            'captchaMode' => Captcha::mode(),
            'siteKey'     => Settings::get('turnstile_site'),
            'appName'     => Settings::get('app_name'),
        ]);
    }

    public function captchaVerify()
    {
        $n = (int) $this->request->getPost('interactions');
        $r = Captcha::issueProof($n);

        return $this->json($r, $r['ok'] ? 200 : 422);
    }

    public function attempt()
    {
        $db       = db_connect();
        $ip       = $this->request->getIPAddress();
        $username = mb_substr(trim((string) $this->request->getPost('username')), 0, 50);
        $password = (string) $this->request->getPost('password');

        $max  = max(3, Settings::int('login_max_attempts', 5));
        $lock = max(1, Settings::int('login_lock_minutes', 15));
        $since = date('Y-m-d H:i:s', time() - $lock * 60);

        // Throttle per IP dan per username
        $byIp   = $db->table('login_attempts')->where('ip', $ip)->where('success', 0)->where('created_at >=', $since)->countAllResults();
        $byUser = $username === '' ? 0 : $db->table('login_attempts')->where('username', $username)->where('success', 0)->where('created_at >=', $since)->countAllResults();
        if ($byIp >= $max * 2 || $byUser >= $max) {
            Audit::log('login_diblokir', 'auth', $username, "Login diblokir sementara (terlalu banyak percobaan) dari {$ip}", null, null, ['id' => null, 'username' => $username ?: 'anonim', 'role' => null]);

            return $this->fail("Terlalu banyak percobaan gagal. Coba lagi dalam {$lock} menit.", 'login');
        }

        [$capOk, $capMsg] = Captcha::validate($this->request);
        if (! $capOk) {
            $db->table('login_attempts')->insert(['ip' => $ip, 'username' => $username ?: null, 'success' => 0, 'created_at' => date('Y-m-d H:i:s')]);

            return $this->fail($capMsg, 'login');
        }

        $user = $username !== '' ? (new UserModel())->where('username', $username)->first() : null;
        // Samakan waktu respons walau user tidak ada
        $hash  = $user['password'] ?? '$2y$10$usesomesillystringforsaltuyVn1uKq0o4EoXJ1XeNnSxX0HuLZ.';
        $valid = password_verify($password, $hash) && $user !== null;

        if (! $valid || (int) $user['is_active'] !== 1) {
            $db->table('login_attempts')->insert(['ip' => $ip, 'username' => $username ?: null, 'success' => 0, 'created_at' => date('Y-m-d H:i:s')]);
            Audit::log('login_gagal', 'auth', $username, "Login gagal untuk '{$username}' dari {$ip}" . ($user && (int) $user['is_active'] !== 1 ? ' (akun nonaktif)' : ''), null, null, ['id' => $user['id'] ?? null, 'username' => $username ?: 'anonim', 'role' => $user['role'] ?? null]);

            return $this->fail('Username atau password salah.', 'login');
        }

        if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
            (new UserModel())->update($user['id'], ['password' => password_hash($password, PASSWORD_DEFAULT)]);
        }

        $session = session();
        $session->regenerate(true);
        $session->set([
            'user_id'  => (int) $user['id'],
            'username' => $user['username'],
            'nama'     => $user['nama'],
            'role'     => $user['role'],
            'login_at' => time(),
        ]);
        (new UserModel())->update($user['id'], ['last_login' => date('Y-m-d H:i:s'), 'last_ip' => $ip]);
        $db->table('login_attempts')->insert(['ip' => $ip, 'username' => $username, 'success' => 1, 'created_at' => date('Y-m-d H:i:s')]);
        Audit::log('login', 'auth', $user['username'], 'Login berhasil dari ' . $ip);

        $to = (string) $session->get('intended');
        $session->remove('intended');
        if ($to === '' || ! preg_match('#^[a-z0-9\-/]+$#i', $to) || $to === 'login') {
            $to = 'dashboard';
        }

        return redirect()->to(base_url($to));
    }

    public function logout()
    {
        Audit::log('logout', 'auth', (string) session()->get('username'), 'Logout');
        session()->destroy();

        return redirect()->to(base_url('login'))->with('success', 'Anda telah keluar.');
    }
}
