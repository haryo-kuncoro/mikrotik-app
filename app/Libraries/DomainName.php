<?php

namespace App\Libraries;

/** Mengurangi nama host menjadi domain terdaftar (eTLD+1) dengan daftar sufiks 2-tingkat sederhana. */
class DomainName
{
    private const SLD = [
        'co.id', 'ac.id', 'go.id', 'or.id', 'sch.id', 'web.id', 'my.id', 'mil.id', 'net.id', 'biz.id', 'desa.id',
        'com.au', 'co.uk', 'org.uk', 'ac.uk', 'com.sg', 'com.my', 'co.jp', 'co.in', 'co.nz', 'com.br', 'com.cn', 'com.hk', 'com.tw',
    ];

    public static function clean(string $name): string
    {
        $n = strtolower(trim($name, " \t\n\r\0\x0B."));
        return preg_match('/^[a-z0-9_\-\.\*]+$/', $n) ? ltrim($n, '*.') : '';
    }

    public static function registrable(string $name): string
    {
        $n = self::clean($name);
        if ($n === '' || filter_var($n, FILTER_VALIDATE_IP)) {
            return '';
        }
        $p = explode('.', $n);
        if (count($p) <= 2) {
            return $n;
        }
        $last2 = implode('.', array_slice($p, -2));
        return implode('.', array_slice($p, in_array($last2, self::SLD, true) ? -3 : -2));
    }
}
