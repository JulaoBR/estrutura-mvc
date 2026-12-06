<?php

namespace core;

use config\Config;

class Request
{
    /** Parâmetros da rota, ex.: /api/usuarios/{id} -> $request->params['id'] */
    public array $params = [];

    private ?array $body = null;

    public function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    /** Caminho da requisição sem a subpasta de instalação, ex.: /api/auth/me */
    public function path(): string
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $base = self::basePath();

        if ($base !== '' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }

        return '/' . trim($uri, '/');
    }

    /** Subpasta onde o sistema está publicado ('' na raiz do domínio, '/estrutura-mvc' em subpasta). */
    public static function basePath(): string
    {
        $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));

        return rtrim(preg_replace('#/public$#', '', $dir), '/');
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }

    /** Corpo da requisição (JSON ou formulário). Sem chave, devolve tudo. */
    public function input(?string $key = null, mixed $default = null): mixed
    {
        if ($this->body === null) {
            $isJson = str_contains($this->header('Content-Type') ?? '', 'application/json');
            $this->body = $isJson ? (json_decode(file_get_contents('php://input'), true) ?: []) : $_POST;
        }

        return $key === null ? $this->body : ($this->body[$key] ?? $default);
    }

    public function header(string $name): ?string
    {
        $key = strtoupper(str_replace('-', '_', $name));

        return $_SERVER['HTTP_' . $key] ?? $_SERVER[$key] ?? null;
    }

    /**
     * IP real do cliente. Use sempre este método, nunca $_SERVER['REMOTE_ADDR'] direto.
     *
     * Atrás de proxy (nginx, balanceador, Cloudflare...) o REMOTE_ADDR é o IP do proxy e o do
     * cliente vem no header X-Forwarded-For. Esse header pode ser forjado por qualquer um, então
     * só é lido quando a requisição chega de um proxy listado em TRUSTED_PROXIES no .env.
     */
    public static function ip(): string
    {
        $remote = $_SERVER['REMOTE_ADDR'] ?? '';
        $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
        $trusted = array_filter(array_map('trim', explode(',', (string) Config::get('TRUSTED_PROXIES', ''))));

        if ($forwarded === '' || !in_array($remote, $trusted, true)) {
            return $remote;
        }

        // Formato "cliente, proxy1, proxy2": o IP real é o último que não é um proxy confiável.
        foreach (array_reverse(array_map('trim', explode(',', $forwarded))) as $ip) {
            if (!in_array($ip, $trusted, true) && filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }

        return $remote;
    }
}
