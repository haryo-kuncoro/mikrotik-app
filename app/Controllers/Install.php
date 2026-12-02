<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Libraries\MigrationService;
use App\Libraries\Settings;
use CodeIgniter\Controller;
use Config\Database;

/** Wizard instalasi (otomatis terkunci setelah selesai). */
class Install extends Controller
{
    protected $helpers = ['form', 'url', 'app'];

    private function tokenFile(): string
    {
        return WRITEPATH . 'install.token';
    }

    private function token(): string
    {
        $f = $this->tokenFile();
        if (! is_file($f)) {
            file_put_contents($f, bin2hex(random_bytes(6)), LOCK_EX);
            @chmod($f, 0600);
        }

        return trim((string) file_get_contents($f));
    }

    private function requirements(): array
    {
        $writable = static fn (string $p) => is_dir($p) && is_writable($p);

        return [
            'PHP >= 8.2'                      => PHP_VERSION_ID >= 80200,
            'Ekstensi mysqli'                 => extension_loaded('mysqli'),
            'Ekstensi intl'                   => extension_loaded('intl'),
            'Ekstensi mbstring'               => extension_loaded('mbstring'),
            'Ekstensi curl (Telegram)'        => extension_loaded('curl'),
            'Ekstensi openssl (enkripsi)'     => extension_loaded('openssl'),
            'Ekstensi zlib (backup .gz)'      => extension_loaded('zlib'),
            'Ekstensi sockets/stream (API)'   => function_exists('stream_socket_client'),
            'Folder writable/ dapat ditulis'  => $writable(WRITEPATH),
            'File .env dapat dibuat/ditulis'  => is_file(ROOTPATH . '.env') ? is_writable(ROOTPATH . '.env') : is_writable(ROOTPATH),
        ];
    }

    public function index()
    {
        $this->token();
        $reqs = $this->requirements();

        return view('install/index', [
            'reqs'    => $reqs,
            'allOk'   => ! in_array(false, $reqs, true),
            'dbReady' => session()->get('install_db_ok') === true,
            'baseURL' => base_url(),
            'tokenFile' => 'writable/install.token',
        ]);
    }

    private function checkToken(): bool
    {
        return hash_equals($this->token(), trim((string) $this->request->getPost('install_token')));
    }

    public function saveDb()
    {
        if (! $this->checkToken()) {
            return redirect()->to(base_url('install'))->with('error', 'Kode instalasi salah.');
        }
        $host = trim((string) $this->request->getPost('db_host')) ?: 'localhost';
        $port = (int) ($this->request->getPost('db_port') ?: 3306);
        $name = trim((string) $this->request->getPost('db_name'));
        $user = (string) $this->request->getPost('db_user');
        $pass = (string) $this->request->getPost('db_pass');

        if (! preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
            return redirect()->to(base_url('install'))->with('error', 'Nama database hanya boleh huruf, angka, dan underscore.')->withInput();
        }
        if (! preg_match('/^[A-Za-z0-9\.\-_]{1,200}$/', $host)) {
            return redirect()->to(base_url('install'))->with('error', 'Host database tidak valid.')->withInput();
        }
        if (preg_match('/["\\\\\r\n]|\$\{/', $pass . $user)) {
            return redirect()->to(base_url('install'))->with('error', 'Username/password database tidak boleh mengandung tanda kutip ganda ("), backslash, baris baru, atau ${.')->withInput();
        }

        $cfg = ['DSN' => '', 'hostname' => $host, 'username' => $user, 'password' => $pass, 'database' => '', 'DBDriver' => 'MySQLi', 'port' => $port,
            'DBPrefix' => '', 'pConnect' => false, 'DBDebug' => true, 'charset' => 'utf8mb4', 'DBCollat' => 'utf8mb4_unicode_ci', 'swapPre' => '', 'encrypt' => false, 'compress' => false, 'strictOn' => false, 'failover' => []];
        try {
            $conn = Database::connect($cfg, false);
            $conn->initialize();
            $conn->query('CREATE DATABASE IF NOT EXISTS `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $cfg['database'] = $name;
            $conn2 = Database::connect($cfg, false);
            $conn2->initialize();
        } catch (\Throwable $e) {
            return redirect()->to(base_url('install'))->with('error', 'Koneksi database gagal: ' . $e->getMessage())->withInput();
        }

        $this->writeEnv([
            'CI_ENVIRONMENT'            => 'production',
            'app.baseURL'               => rtrim(base_url(), '/') . '/',
            'database.default.hostname' => $host,
            'database.default.database' => $name,
            'database.default.username' => $user,
            'database.default.password' => $pass,
            'database.default.DBDriver' => 'MySQLi',
            'database.default.port'     => (string) $port,
            'database.default.charset'  => 'utf8mb4',
            'database.default.DBCollat' => 'utf8mb4_unicode_ci',
        ]);
        session()->set('install_db_ok', true);

        return redirect()->to(base_url('install'))->with('success', 'Koneksi database berhasil & konfigurasi tersimpan di .env.');
    }

    public function finish()
    {
        if (! $this->checkToken() || session()->get('install_db_ok') !== true) {
            return redirect()->to(base_url('install'))->with('error', 'Kode instalasi salah atau langkah database belum selesai.');
        }
        $rules = [
            'nama'     => 'required|min_length[3]|max_length[100]',
            'username' => 'required|alpha_dash|min_length[4]|max_length[50]',
            'email'    => 'permit_empty|valid_email',
            'password' => 'required|min_length[8]|max_length[72]',
        ];
        $v = service('validation');
        if (! $v->setRules($rules)->run($this->request->getPost())) {
            return redirect()->to(base_url('install'))->with('error', implode(' ', $v->getErrors()))->withInput();
        }
        $pw = (string) $this->request->getPost('password');
        if (! preg_match('/[A-Za-z]/', $pw) || ! preg_match('/\d/', $pw)) {
            return redirect()->to(base_url('install'))->with('error', 'Password harus mengandung huruf dan angka.')->withInput();
        }

        [$ok, $msg] = MigrationService::run();
        if (! $ok) {
            return redirect()->to(base_url('install'))->with('error', $msg);
        }
        $db = db_connect();
        if ($db->table('users')->countAllResults() === 0) {
            $db->table('users')->insert([
                'nama' => trim((string) $this->request->getPost('nama')), 'username' => trim((string) $this->request->getPost('username')),
                'email' => trim((string) $this->request->getPost('email')) ?: null, 'password' => password_hash($pw, PASSWORD_DEFAULT),
                'role' => 'superadmin', 'is_active' => 1, 'must_change_password' => 0, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
        Settings::flush();
        Settings::cronToken();
        Audit::system('instalasi', 'sistem', null, 'Aplikasi selesai diinstal');

        file_put_contents(WRITEPATH . 'installed.lock', date('c'));
        @unlink($this->tokenFile());
        session()->remove('install_db_ok');

        return redirect()->to(base_url('login'))->with('success', 'Instalasi selesai. Silakan login dengan akun superadmin Anda.');
    }

    /** @param array<string,string> $kv */
    private function writeEnv(array $kv): void
    {
        $file = ROOTPATH . '.env';
        $base = is_file($file) ? file_get_contents($file) : (is_file(ROOTPATH . 'env') ? file_get_contents(ROOTPATH . 'env') : '');
        $lines = preg_split('/\R/', (string) $base);
        $done  = [];
        foreach ($lines as $i => $line) {
            foreach ($kv as $k => $v) {
                if (preg_match('/^\s*#?\s*' . preg_quote($k, '/') . '\s*=/', $line)) {
                    $lines[$i] = $k . ' = "' . $v . '"';
                    $done[$k]  = true;
                    break;
                }
            }
        }
        foreach ($kv as $k => $v) {
            if (empty($done[$k])) {
                $lines[] = $k . ' = "' . $v . '"';
            }
        }
        file_put_contents($file, implode("\n", $lines) . "\n", LOCK_EX);
        @chmod($file, 0640);
    }
}
