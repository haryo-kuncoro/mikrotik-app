<?php

namespace App\Filters;

use App\Libraries\Captcha;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class SecurityHeaders implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        \App\Libraries\Csp::reset();

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $turnstile = '';
        try {
            if (is_file(WRITEPATH . 'installed.lock') && Captcha::mode() === 'turnstile') {
                $turnstile = ' https://challenges.cloudflare.com';
            }
        } catch (\Throwable $e) {
        }
        $csp = "default-src 'self'; script-src 'self' 'nonce-" . \App\Libraries\Csp::nonce() . "'{$turnstile}; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; "
            . "connect-src 'self'; frame-src{$turnstile} 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";

        $response->setHeader('Content-Security-Policy', $csp)
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('X-Frame-Options', 'DENY')
            ->setHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->setHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        if ($request->isSecure()) {
            $response->setHeader('Strict-Transport-Security', 'max-age=15552000');
        }
        if (! str_contains((string) $response->getHeaderLine('Cache-Control'), 'max-age')) {
            $response->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate')->setHeader('Pragma', 'no-cache');
        }

        return $response;
    }
}
