<?php

namespace core;

use config\Config;

/**
 * Sessão PHP com cookie seguro + token CSRF (double submit).
 * O token fica na sessão e no cookie XSRF-TOKEN (legível pelo JS);
 * o frontend devolve no header X-XSRF-TOKEN e o CsrfMiddleware compara.
 */
class Session
{
    public static function start(): void
    {
        ini_set('session.use_strict_mode', '1');
        session_name(Config::get('SESSION_NAME', 'app_session'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => self::cookiePath(),
            'secure' => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        if (empty($_SESSION['csrf_token'])) {
            self::newCsrfToken();
        } elseif (($_COOKIE['XSRF-TOKEN'] ?? '') !== $_SESSION['csrf_token']) {
            self::sendCsrfCookie();
        }
    }

    /** Chamar no login: troca o id da sessão (evita fixação de sessão) e o token CSRF. */
    public static function regenerate(): void
    {
        session_regenerate_id(true);
        self::newCsrfToken();
    }

    /** Encerra a sessão atual e já deixa uma nova, vazia, com token CSRF novo. */
    public static function destroy(): void
    {
        $_SESSION = [];
        self::regenerate();
    }

    public static function csrfToken(): string
    {
        return $_SESSION['csrf_token'] ?? '';
    }

    private static function newCsrfToken(): void
    {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        self::sendCsrfCookie();
    }

    private static function sendCsrfCookie(): void
    {
        setcookie('XSRF-TOKEN', $_SESSION['csrf_token'], [
            'path' => self::cookiePath(),
            'secure' => self::isHttps(),
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
    }

    private static function cookiePath(): string
    {
        return Request::basePath() . '/';
    }

    private static function isHttps(): bool
    {
        return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    }
}
