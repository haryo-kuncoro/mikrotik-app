<?php

namespace App\Libraries;

class LogClassifier
{
    /** @return array{0:string,1:int} [severity, is_risky] */
    public static function classify(string $topics, string $message): array
    {
        $t   = ',' . strtolower(str_replace(' ', '', $topics)) . ',';
        $sev = 'info';
        if (str_contains($t, ',critical,')) {
            $sev = 'critical';
        } elseif (str_contains($t, ',error,')) {
            $sev = 'error';
        } elseif (str_contains($t, ',warning,')) {
            $sev = 'warning';
        }

        $risky = in_array($sev, ['critical', 'error'], true);
        if (! $risky) {
            $kw = array_filter(array_map('trim', explode(',', Settings::get('risky_keywords'))));
            foreach ($kw as $k) {
                if ($k !== '' && stripos($message, $k) !== false) {
                    $risky = true;
                    break;
                }
            }
        }

        return [$sev, $risky ? 1 : 0];
    }

    /** Ubah "dec/02/2026 10:15:03" atau "10:15:03" (hari ini) menjadi Y-m-d H:i:s. */
    public static function parseTime(string $t): string
    {
        $t = trim($t);
        if (preg_match('#^([a-z]{3})/(\d{2})/(\d{4}) (\d{2}:\d{2}:\d{2})$#i', $t, $m)) {
            $ts = strtotime("{$m[2]} {$m[1]} {$m[3]} {$m[4]}");
            if ($ts) {
                return date('Y-m-d H:i:s', $ts);
            }
        }
        if (preg_match('/^(\d{2}:\d{2}:\d{2})$/', $t, $m)) {
            $ts = strtotime(date('Y-m-d') . ' ' . $m[1]);
            if ($ts && $ts > time() + 300) {
                $ts -= 86400;
            }

            return date('Y-m-d H:i:s', $ts ?: time());
        }
        if (preg_match('#^(\d{4})-(\d{2})-(\d{2}) (\d{2}:\d{2}:\d{2})$#', $t)) {
            return $t;
        }

        return date('Y-m-d H:i:s');
    }
}
