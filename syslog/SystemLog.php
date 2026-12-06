<?php

use core\Request;

// Níveis de log
define('L_ERROR', 'ERROR');
define('L_WARN', 'WARN');
define('L_NOTICE', 'NOTICE');
define('L_DEPRECATED', 'DEPRECATED');
define('L_INFO', 'INFO');
define('L_SECURITY', 'SECURITY');
define('L_UNKNOWN', 'UNKNOWN');

/**
 * Grava em logs/AAAA-MM-DD.log, um arquivo por dia.
 * Formato: data [request-id] [NIVEL] [dominio] [METODO /rota] [ip] arquivo:linha mensagem
 */
class SystemLog
{
    private const SENSITIVE_KEYS = '/senha|password|token|secret/i';

    private static ?string $requestId = null;

    public static function write(string $level, mixed $message, ?array $caller = null, ?string $trace = null): void
    {
        $dir = dirname(__DIR__) . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $line = date('Y-m-d H:i:s') . ' [' . self::requestId() . "] [$level]";

        if (PHP_SAPI === 'cli') {
            $line .= ' [CLI ' . (getenv('APP_HOST') ?: '-') . ']';
        } else {
            $route = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
            $line .= sprintf(
                ' [%s] [%s %s] [%s]',
                $_SERVER['HTTP_HOST'] ?? '-',
                $_SERVER['REQUEST_METHOD'] ?? '-',
                $route,
                Request::ip() ?: '-'
            );
        }

        if ($caller) {
            $line .= " {$caller['file']}:{$caller['line']}";
        }

        $line .= ' ' . (is_string($message) ? $message : print_r(self::mask($message), true));

        if ($trace) {
            $line .= "\n" . $trace;
        }

        @error_log($line . "\n", 3, $dir . '/' . date('Y-m-d') . '.log');
    }

    /** Id curto da requisição para agrupar as linhas de um mesmo acesso. */
    private static function requestId(): string
    {
        return self::$requestId ??= bin2hex(random_bytes(4));
    }

    /** Troca valores de chaves sensíveis (senha, token...) por *** antes de gravar. */
    private static function mask(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $data;
        }

        foreach ($data as $key => $value) {
            $data[$key] = preg_match(self::SENSITIVE_KEYS, (string) $key) ? '***' : self::mask($value);
        }

        return $data;
    }
}

function sys_log(string $level, mixed $message, bool $backtrace = false): void
{
    $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
    $trace = $backtrace ? (new Exception())->getTraceAsString() : null;

    SystemLog::write($level, $message, $caller, $trace);
}

function sys_info(mixed $message): void
{
    SystemLog::write(L_INFO, $message, debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]);
}

/** Eventos de segurança: falha de login, CSRF inválido, acesso negado. */
function sys_security(string $message): void
{
    SystemLog::write(L_SECURITY, $message, debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]);
}

function log_exception(Throwable $e): void
{
    $message = get_class($e) . ': ' . $e->getMessage();
    SystemLog::write(L_ERROR, $message, ['file' => $e->getFile(), 'line' => $e->getLine()], $e->getTraceAsString());
}
