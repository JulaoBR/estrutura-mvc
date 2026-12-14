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
    private const OPTIONS = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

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

    /** 'sqlite', 'mysql' ou 'pgsql' */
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

        $driver = Config::get('DB_DRIVER', 'sqlite');
        $host = Config::get('DB_HOST', '127.0.0.1');
        $name = Config::get('DB_DATABASE');

        if ($driver === 'sqlite') {
            return self::sqlite($name ?: 'database/sqlite/' . Config::host() . '.sqlite');
        }

        $dsn = match ($driver) {
            'mysql' => "mysql:host=$host;port=" . Config::get('DB_PORT', 3306) . ";dbname=$name;charset=utf8mb4",
            'pgsql' => "pgsql:host=$host;port=" . Config::get('DB_PORT', 5432) . ";dbname=$name;options='--client_encoding=UTF8'",
            default => throw new RuntimeException("DB_DRIVER inválido: $driver (use sqlite, mysql ou pgsql)"),
        };

        return self::$pdo = new PDO($dsn, Config::get('DB_USERNAME'), Config::get('DB_PASSWORD'), self::OPTIONS);
    }

    /**
     * Aplica os scripts de database/<driver>/ que ainda não estão na tabela `migracoes`, em ordem de nome.
     * Cada script aplicado é registrado e nunca roda de novo. Devolve os nomes aplicados agora.
     */
    public static function migrar(): array
    {
        $driver = self::driver();
        $data = $driver === 'pgsql' ? 'TIMESTAMP' : 'DATETIME';
        self::execute("CREATE TABLE IF NOT EXISTS migracoes (
            script      VARCHAR(255) NOT NULL PRIMARY KEY,
            aplicado_em $data        NOT NULL
        )");

        $aplicados = array_column(self::select('SELECT script FROM migracoes'), 'script');
        $novos = [];

        foreach (glob(dirname(__DIR__, 2) . "/database/$driver/*.sql") as $arquivo) {
            $script = basename($arquivo);
            if (in_array($script, $aplicados, true)) {
                continue;
            }

            $aplicar = function () use ($arquivo, $script) {
                self::pdo()->exec(file_get_contents($arquivo));
                // SQL direto: o insert() do QueryBuilder pede RETURNING id no PostgreSQL, e migracoes não tem id.
                self::execute('INSERT INTO migracoes (script, aplicado_em) VALUES (?, ?)', [$script, date('Y-m-d H:i:s')]);
            };

            // No MySQL, CREATE/ALTER fazem commit sozinhos: não há como desfazer um script pela metade.
            $driver === 'mysql' ? $aplicar() : self::transaction($aplicar);
            $novos[] = $script;
        }

        return $novos;
    }

    /**
     * Banco em arquivo, para começar sem servidor de banco.
     * Na primeira conexão o arquivo é criado e todos os scripts de database/sqlite/ são aplicados.
     */
    private static function sqlite(string $file): PDO
    {
        $path = str_starts_with($file, '/') ? $file : dirname(__DIR__, 2) . "/$file";
        $isNew = !is_file($path);

        self::$pdo = new PDO("sqlite:$path", null, null, self::OPTIONS);

        if ($isNew) {
            self::migrar();
        }

        return self::$pdo;
    }
}
