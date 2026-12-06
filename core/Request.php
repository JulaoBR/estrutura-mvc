<?php

namespace core;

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

    public function ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '';
    }
}
