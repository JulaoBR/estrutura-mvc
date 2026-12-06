<?php

use config\Config;
use core\HttpException;
use core\Response;

/**
 * Captura erros e exceções de todo o sistema:
 * - avisos/notices: grava no log e segue a execução;
 * - HttpException: responde com o status e a mensagem dela;
 * - qualquer outra exceção ou erro fatal: grava no log e responde 500 genérico.
 */
class ErrorHandling
{
    private const FATAL = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR;

    public static function register(): void
    {
        // Stack traces sem os argumentos das funções: evita gravar senhas e dados no log.
        ini_set('zend.exception_ignore_args', '1');

        set_error_handler([self::class, 'error']);
        set_exception_handler([self::class, 'exception']);
        register_shutdown_function([self::class, 'shutdown']);
    }

    public static function error(int $errno, string $errstr, string $errfile, int $errline): bool
    {
        // Erro suprimido com @
        if (!(error_reporting() & $errno)) {
            return true;
        }

        if ($errno & (E_USER_ERROR | E_RECOVERABLE_ERROR)) {
            throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
        }

        $level = match (true) {
            (bool) ($errno & (E_WARNING | E_USER_WARNING)) => L_WARN,
            (bool) ($errno & (E_NOTICE | E_USER_NOTICE)) => L_NOTICE,
            (bool) ($errno & (E_DEPRECATED | E_USER_DEPRECATED)) => L_DEPRECATED,
            default => L_UNKNOWN,
        };

        SystemLog::write($level, $errstr, ['file' => $errfile, 'line' => $errline]);

        return true;
    }

    public static function exception(Throwable $e): void
    {
        if ($e instanceof HttpException) {
            if ($e->getCode() >= 500) {
                log_exception($e);
            }
            self::respond($e->getMessage(), $e->getCode(), $e->errors);
        }

        log_exception($e);

        $debug = PHP_SAPI === 'cli' || Config::get('APP_DEBUG') === true;
        self::respond($debug ? $e->getMessage() : 'Erro interno no servidor.', 500);
    }

    /** Erros fatais (E_ERROR, E_PARSE...) não passam pelo set_error_handler: só aqui. */
    public static function shutdown(): void
    {
        $error = error_get_last();
        if ($error === null || !($error['type'] & self::FATAL)) {
            return;
        }

        SystemLog::write(L_ERROR, $error['message'], ['file' => $error['file'], 'line' => $error['line']]);
        self::respond('Erro interno no servidor.', 500);
    }

    private static function respond(string $message, int $status, array $errors = []): never
    {
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $message . PHP_EOL);
            exit(1);
        }

        Response::error($message, $status, $errors);
    }
}
