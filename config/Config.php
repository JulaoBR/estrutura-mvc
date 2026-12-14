<?php

namespace config;

use RuntimeException;

/**
 * Configuração por domínio: o mesmo código atende vários clientes.
 * Cada domínio tem o seu arquivo em config/clients/<dominio>/.env
 * (ex.: config/clients/sistema.cliente.com.br/.env).
 *
 * Na web o domínio vem do Host da requisição; no terminal, de APP_HOST:
 *   APP_HOST=sistema.cliente.com.br php scripts/criar-usuario.php ...
 *
 * Uso: Config::get('DB_HOST', '127.0.0.1')
 */
class Config
{
    private static ?array $env = null;

    public static function get(string $key, mixed $default = null): mixed
    {
        if (self::$env === null) {
            self::$env = [];
            self::$env = self::load(self::host());
        }

        return self::$env[$key] ?? $default;
    }

    /** Domínio do cliente atual, sem porta e em minúsculas. */
    public static function host(): string
    {
        $host = $_SERVER['HTTP_HOST'] ?? (getenv('APP_HOST') ?: '');
        $host = strtolower(preg_replace('/:\d+$/', '', $host));

        if ($host === '') {
            throw new RuntimeException('Domínio não informado. No terminal, use APP_HOST=dominio.');
        }

        // O Host vem do cliente: só letras, números, ponto e hífen (bloqueia ../ e afins).
        if (!preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/', $host)) {
            throw new RuntimeException("Domínio inválido: $host");
        }

        return $host;
    }

    /**
     * Caminho de um arquivo de configuração, com substituição por cliente:
     * config/clients/<dominio>/<relativo> se existir; senão, config/<relativo>.
     * Ex.: Config::arquivo('menu.php'), Config::arquivo('grades/usuarios.php').
     */
    public static function arquivo(string $relativo): string
    {
        $doCliente = __DIR__ . '/clients/' . self::host() . "/$relativo";

        return is_file($doCliente) ? $doCliente : __DIR__ . "/$relativo";
    }

    private static function load(string $host): array
    {
        $file = __DIR__ . "/clients/$host/.env";

        if (!is_file($file)) {
            throw new RuntimeException("Sem configuração para o domínio '$host'. Crie config/clients/$host/.env a partir de config/.env.example");
        }

        $vars = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = array_map('trim', explode('=', $line, 2));
            $vars[$key] = match (strtolower($value)) {
                'true' => true,
                'false' => false,
                default => trim($value, "\"'"),
            };
        }

        return $vars;
    }
}
