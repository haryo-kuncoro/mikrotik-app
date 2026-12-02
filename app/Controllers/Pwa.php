<?php

namespace App\Controllers;

use App\Libraries\Settings;
use CodeIgniter\Controller;

/** Web App Manifest dinamis (nama mengikuti pengaturan; semua URL relatif agar jalan di subfolder). */
class Pwa extends Controller
{
    public function manifest()
    {
        $name = Settings::get('app_name', 'MikroTik Monitor') ?: 'MikroTik Monitor';
        $icon = static fn (string $f, string $size, string $purpose = 'any') => ['src' => 'assets/icons/' . $f, 'sizes' => $size, 'type' => 'image/png', 'purpose' => $purpose];

        $m = [
            'id'               => './',
            'name'             => $name,
            'short_name'       => mb_substr($name, 0, 12),
            'description'      => 'Pengelolaan dan monitoring router MikroTik: dashboard, trafik, pengguna aktif, log, dan notifikasi.',
            'lang'             => 'id',
            'dir'              => 'ltr',
            'start_url'        => './?source=pwa',
            'scope'            => './',
            'display'          => 'standalone',
            'display_override' => ['standalone', 'minimal-ui'],
            'orientation'      => 'any',
            'background_color' => '#eef2f9',
            'theme_color'      => '#0f2a5c',
            'categories'       => ['utilities', 'productivity'],
            'icons'            => [
                $icon('icon-192.png', '192x192'),
                $icon('icon-512.png', '512x512'),
                $icon('icon-maskable-192.png', '192x192', 'maskable'),
                $icon('icon-maskable-512.png', '512x512', 'maskable'),
                ['src' => 'assets/icons/logo.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'],
            ],
            'shortcuts' => [
                ['name' => 'Dashboard', 'url' => './dashboard', 'icons' => [$icon('icon-96.png', '96x96')]],
                ['name' => 'Peringatan', 'url' => './peringatan', 'icons' => [$icon('icon-96.png', '96x96')]],
                ['name' => 'Laporan Trafik', 'url' => './laporan', 'icons' => [$icon('icon-96.png', '96x96')]],
            ],
        ];

        return $this->response
            ->setHeader('Content-Type', 'application/manifest+json; charset=utf-8')
            ->setHeader('Cache-Control', 'public, max-age=3600')
            ->setBody(json_encode($m, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
