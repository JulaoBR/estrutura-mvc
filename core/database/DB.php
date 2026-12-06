<?php

namespace core\database;

use config\Config;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Único ponto de acesso ao banco. Conexão aberta só no primeiro uso.
 *
 * SQL cru (sempre com parâmetros, nunca concatenar valores):
 *   DB::select('SELECT * FROM usuarios WHERE ativo = :ativo', ['ativo' => 1]);
 *   DB::first('SELECT * FROM usuarios WHERE id = ?', [$id]);
 *   DB::execute('UPDATE usuarios SET ativo = 0 WHERE id = ?', [$id]);
 *
 * Query builder:
 *   DB::table('usuarios')->where('ativo', 1)->orderBy('nome')->get();
 */
class DB
{
    private static ?PDO $pdo = null;

    public static function table(string $table): QueryBuilder
    {
        return new QueryBuilder($table);
    }

    public static function select(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function first(string $sql, array $params = []): ?array
    {
        return self::run($sql, $params)->fetch() ?: null;
    }

    /** INSERT/UPDATE/DELETE em SQL cru. Devolve a quantidade de linhas afetadas. */
    public static function execute(string $sql, array $params = []): int
    {
        return self::run($sql, $params)->rowCount();
    }

    /** Executa tudo ou nada. Exceção dentro do callback desfaz as alterações. */
    public static function transaction(callable $callback): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();

        try {
            $result = $callback();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** 'mysql' ou 'pgsql' */
    public static function driver(): string
    {
        return self::pdo()->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    public static function lastInsertId(): string
    {
        return self::pdo()->lastInsertId();
    }

    private static function run(string $sql, array $params): PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);

        return $stmt;
    }

    private static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $driver = Config::get('DB_DRIVER', 'mysql');
        $host = Config::get('DB_HOST', '127.0.0.1');
        $name = Config::get('DB_DATABASE');

        $dsn = match ($driver) {
            'mysql' => "mysql:host=$host;port=" . Config::get('DB_PORT', 3306) . ";dbname=$name;charset=utf8mb4",
            'pgsql' => "pgsql:host=$host;port=" . Config::get('DB_PORT', 5432) . ";dbname=$name;options='--client_encoding=UTF8'",
            default => throw new RuntimeException("DB_DRIVER inválido: $driver (use mysql ou pgsql)"),
        };

        return self::$pdo = new PDO($dsn, Config::get('DB_USERNAME'), Config::get('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}
