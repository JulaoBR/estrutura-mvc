<?php

namespace config;

use RuntimeException;

/**
 * Lê as variáveis do arquivo .env da raiz do projeto.
 * Uso: Config::get('DB_HOST', '127.0.0.1')
 */
class Config
{
    private static ?array $env = null;

    public static function get(string $key, mixed $default = null): mixed
    {
        if (self::$env === null) {
            self::$env = [];
            self::$env = self::load(dirname(__DIR__) . '/.env');
        }

        return self::$env[$key] ?? $default;
    }

    private static function load(string $file): array
    {
        if (!is_file($file)) {
            throw new RuntimeException('Arquivo .env não encontrado. Copie .env.example para .env');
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
