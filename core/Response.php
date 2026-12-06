<?php

namespace core;

/**
 * Saída padrão da API.
 *
 * Sucesso: { "success": true,  "data": ..., "message"?: "..." }
 * Erro:    { "success": false, "message": "...", "errors"?: { "campo": "mensagem" } }
 */
class Response
{
    public static function ok(mixed $data = null, ?string $message = null, int $status = 200): never
    {
        $body = ['success' => true, 'data' => $data];
        if ($message !== null) {
            $body['message'] = $message;
        }

        self::json($body, $status);
    }

    public static function error(string $message, int $status = 400, array $errors = []): never
    {
        $body = ['success' => false, 'message' => $message];
        if ($errors) {
            $body['errors'] = $errors;
        }

        self::json($body, $status);
    }

    private static function json(array $body, int $status): never
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
        }

        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
