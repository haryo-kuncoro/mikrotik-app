<?php

namespace App\Libraries;

class Telegram
{
    public static function enabled(): bool
    {
        return Settings::bool('telegram_enabled') && Settings::get('telegram_token') !== '' && Settings::get('telegram_chat_ids') !== '';
    }

    public static function validToken(string $t): bool
    {
        return (bool) preg_match('/^\d{6,12}:[A-Za-z0-9_-]{30,60}$/', $t);
    }

    /** @return list<string> */
    public static function chatIds(): array
    {
        $ids = [];
        foreach (explode(',', Settings::get('telegram_chat_ids')) as $c) {
            $c = trim($c);
            if (preg_match('/^-?\d{4,20}$/', $c) || preg_match('/^@[A-Za-z0-9_]{5,32}$/', $c)) {
                $ids[] = $c;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Kirim pesan (HTML) ke semua chat id. @return array{0:bool,1:string}
     */
    public static function send(string $html, bool $force = false): array
    {
        if (! $force && ! self::enabled()) {
            return [false, 'Notifikasi Telegram belum aktif.'];
        }
        $token = Settings::get('telegram_token');
        if (! self::validToken($token)) {
            return [false, 'Format token bot tidak valid.'];
        }
        $ids = self::chatIds();
        if ($ids === []) {
            return [false, 'Chat ID belum diisi / formatnya salah.'];
        }
        $okAny = false;
        $err   = '';
        try {
            $client = \Config\Services::curlrequest(['timeout' => 8, 'connect_timeout' => 5, 'http_errors' => false]);
            foreach ($ids as $chat) {
                $res  = $client->post('https://api.telegram.org/bot' . $token . '/sendMessage', [
                    'form_params' => [
                        'chat_id'                  => $chat,
                        'text'                     => mb_substr($html, 0, 3900),
                        'parse_mode'               => 'HTML',
                        'disable_web_page_preview' => 'true',
                    ],
                ]);
                $body = json_decode((string) $res->getBody(), true);
                if (($body['ok'] ?? false) === true) {
                    $okAny = true;
                } else {
                    $err = (string) ($body['description'] ?? ('HTTP ' . $res->getStatusCode()));
                }
            }
        } catch (\Throwable $e) {
            $err = $e->getMessage();
            log_message('error', 'Telegram gagal: ' . $err);
        }

        return [$okAny, $okAny ? 'Terkirim' : ($err ?: 'Gagal mengirim')];
    }

    public static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
