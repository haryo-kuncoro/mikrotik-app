<?php

namespace App\Controllers;

use App\Libraries\Audit;
use App\Libraries\Settings as S;
use App\Libraries\Telegram;

class Settings extends BaseController
{
    public function index()
    {
        $all = S::all();
        $all['telegram_token_set']  = $all['telegram_token'] !== '';
        $all['turnstile_secret_set'] = $all['turnstile_secret'] !== '';
        unset($all['telegram_token'], $all['turnstile_secret']);

        $all['flow_stat'] = json_decode((string) $all['flow_stat'], true) ?: null;
        $routers = db_connect()->table('routers')->select('id,nama')->where('deleted_at', null)->get()->getResultArray();

        return view('system/settings', ['routers' => array_column($routers, 'nama', 'id'), 's' => $all, 'cronToken' => S::cronToken(), 'cronUrl' => base_url('cron/poll') . '?token=' . S::cronToken(), 'cronCmd' => 'php ' . ROOTPATH . 'spark mikrotik:poll --loop 55']);
    }

    public function save()
    {
        $p = $this->request;
        $rules = [
            'app_name'               => 'required|max_length[60]',
            'thr_cpu'                => 'required|is_natural|less_than_equal_to[100]',
            'thr_cpu_samples'        => 'required|is_natural_no_zero|less_than_equal_to[30]',
            'thr_mem'                => 'required|is_natural|less_than_equal_to[100]',
            'thr_traffic_factor'     => 'required|decimal|greater_than_equal_to[0]|less_than_equal_to[100]',
            'thr_traffic_drop_pct'   => 'required|decimal|greater_than_equal_to[0]|less_than[100]',
            'thr_traffic_min_mbps'   => 'required|decimal|greater_than_equal_to[0]',
            'thr_failed_login'       => 'required|is_natural|less_than_equal_to[1000]',
            'thr_device_mbps'        => 'required|decimal|greater_than_equal_to[0]',
            'flow_port'              => 'required|is_natural_no_zero|less_than_equal_to[65535]',
            'alert_cooldown'         => 'required|is_natural_no_zero|less_than_equal_to[1440]',
            'risky_keywords'         => 'permit_empty|max_length[1000]',
            'retention_samples_days' => 'required|is_natural_no_zero|less_than_equal_to[3650]',
            'retention_logs_days'    => 'required|is_natural_no_zero|less_than_equal_to[3650]',
            'retention_alerts_days'  => 'required|is_natural_no_zero|less_than_equal_to[3650]',
            'retention_audit_days'   => 'required|is_natural|less_than_equal_to[3650]',
            'retention_devices_days' => 'required|is_natural_no_zero|less_than_equal_to[3650]',
            'retention_domains_days' => 'required|is_natural_no_zero|less_than_equal_to[3650]',
            'backup_keep'            => 'required|is_natural_no_zero|less_than_equal_to[365]',
            'login_max_attempts'     => 'required|is_natural_no_zero|greater_than_equal_to[3]|less_than_equal_to[50]',
            'login_lock_minutes'     => 'required|is_natural_no_zero|less_than_equal_to[1440]',
            'captcha_mode'           => 'required|in_list[local,turnstile]',
            'telegram_chat_ids'      => 'permit_empty|max_length[500]',
        ];
        // koma desimal (2,5) diterima sebagai titik
        $post = (array) $p->getPost();
        foreach (['thr_traffic_factor', 'thr_traffic_min_mbps', 'thr_traffic_drop_pct', 'thr_device_mbps'] as $k) {
            $post[$k] = str_replace(',', '.', trim((string) ($post[$k] ?? '')));
        }
        if (! $this->validateData($post, $rules)) {
            return $this->fail(implode(' ', $this->validator->getErrors()), 'sistem/pengaturan', true);
        }

        $token = trim((string) $p->getPost('telegram_token'));
        if ($token !== '' && ! Telegram::validToken($token)) {
            return $this->fail('Format token bot Telegram tidak valid (contoh: 123456789:AA...).', 'sistem/pengaturan', true);
        }
        $chat = trim((string) $p->getPost('telegram_chat_ids'));
        if ($chat !== '') {
            foreach (explode(',', $chat) as $c) {
                if (! preg_match('/^\s*(-?\d{4,20}|@[A-Za-z0-9_]{5,32})\s*$/', $c)) {
                    return $this->fail("Chat ID '" . esc($c) . "' tidak valid. Pisahkan banyak ID dengan koma.", 'sistem/pengaturan', true);
                }
            }
        }
        if ($p->getPost('captcha_mode') === 'turnstile' && (trim((string) $p->getPost('turnstile_site')) === '' || (trim((string) $p->getPost('turnstile_secret')) === '' && S::get('turnstile_secret') === ''))) {
            return $this->fail('Mode Turnstile membutuhkan Site key dan Secret key.', 'sistem/pengaturan', true);
        }

        $keys = ['app_name', 'thr_cpu', 'thr_cpu_samples', 'thr_mem', 'thr_traffic_factor', 'thr_traffic_min_mbps', 'thr_traffic_drop_pct', 'thr_failed_login', 'thr_device_mbps', 'flow_port', 'alert_cooldown', 'risky_keywords',
            'retention_samples_days', 'retention_logs_days', 'retention_alerts_days', 'retention_audit_days', 'retention_devices_days', 'retention_domains_days', 'backup_keep', 'login_max_attempts', 'login_lock_minutes',
            'captcha_mode', 'turnstile_site', 'telegram_chat_ids'];
        $old = S::all();
        $new = [];
        foreach ($keys as $k) {
            $v = trim((string) ($post[$k] ?? ''));
            if ($old[$k] !== $v) {
                $new[$k] = $v;
            }
            S::set($k, $v);
        }
        foreach (['telegram_enabled', 'backup_auto', 'track_devices', 'track_domains', 'flow_enabled'] as $k) {
            $v = $p->getPost($k) ? '1' : '0';
            if ($old[$k] !== $v) {
                $new[$k] = $v;
            }
            S::set($k, $v);
        }
        foreach (['telegram_token', 'turnstile_secret'] as $k) {
            $v = trim((string) $p->getPost($k));
            if ($v !== '') {
                S::set($k, $v);
                $new[$k] = '(diperbarui)';
            }
        }
        Audit::log('ubah', 'pengaturan', null, 'Memperbarui pengaturan sistem', array_intersect_key($old, $new), $new);

        return $this->ok('Pengaturan disimpan.', 'sistem/pengaturan');
    }

    public function testTelegram()
    {
        [$ok, $msg] = Telegram::send("✅ <b>Tes notifikasi</b>\nKoneksi Telegram dari " . Telegram::e(S::get('app_name')) . ' berfungsi.' . "\n🕒 " . date('d M Y H:i:s'), true);
        Audit::log($ok ? 'tes_telegram' : 'tes_telegram_gagal', 'pengaturan', null, $ok ? 'Tes Telegram berhasil' : 'Tes Telegram gagal: ' . $msg);

        return $this->json(['ok' => $ok, 'message' => $ok ? 'Pesan tes terkirim. Periksa Telegram Anda.' : $msg]);
    }

    public function regenCronToken()
    {
        S::set('cron_token', bin2hex(random_bytes(20)));
        Audit::log('ubah', 'pengaturan', null, 'Membuat ulang token cron');

        return $this->ok('Token cron dibuat ulang. Perbarui URL cron Anda.', 'sistem/pengaturan');
    }
}
