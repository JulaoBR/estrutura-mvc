<?php

namespace core\database;

use config\Config;
use core\Auditoria;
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
 *
 * Outra conexão (hoje só 'auditoria', configurada por AUDITORIA_DB_* no .env):
 *   DB::em('auditoria', fn () => DB::select('SELECT ...'));
 * Tudo dentro do callback (select, table, Listagem, migrar...) usa aquela conexão.
 */
class DB
{
    private const OPTIONS = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    /** Conexões abertas, por nome ('' = principal). */
    private static array $conexoes = [];

    /** Conexão em uso; muda só dentro de DB::em(). */
    private static string $atual = '';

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

    /** Executa tudo ou nada. Exceção dentro do callback desfaz as alterações (e a auditoria delas). */
    public static function transaction(callable $callback): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        $marca = Auditoria::marca();

        try {
            $result = $callback();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            $pdo->rollBack();
            Auditoria::descartar($marca);
            throw $e;
        }
    }

    /** Roda o callback com outra conexão ('auditoria') e volta para a anterior. */
    public static function em(string $conexao, callable $callback): mixed
    {
        $anterior = self::$atual;
        self::$atual = $conexao;

        try {
            return $callback();
        } finally {
            self::$atual = $anterior;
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
        return self::$conexoes[self::$atual] ?? self::conectar(self::$atual);
    }

    /**
     * Abre a conexão pelo .env: DB_* para a principal, <NOME>_DB_* para as outras (AUDITORIA_DB_*).
     * Outra conexão sem <NOME>_DB_DRIVER usa a mesma da principal. Outras conexões esperam no máximo
     * 2 s pelo servidor, para que uma falha nelas não trave o sistema.
     */
    private static function conectar(string $nome): PDO
    {
        $prefixo = $nome === '' ? 'DB_' : strtoupper($nome) . '_DB_';
        $driver = Config::get($prefixo . 'DRIVER');

        if ($nome !== '' && !$driver) {
            return self::$conexoes[$nome] = self::em('', fn () => self::pdo());
        }

        $driver = $driver ?: 'sqlite';
        $host = Config::get($prefixo . 'HOST', '127.0.0.1');
        $banco = Config::get($prefixo . 'DATABASE');
        $opcoes = self::OPTIONS + ($nome === '' ? [] : [PDO::ATTR_TIMEOUT => 2]);

        if ($driver === 'sqlite') {
            return self::sqlite($nome, $banco ?: 'database/sqlite/' . Config::host() . ($nome === '' ? '' : "-$nome") . '.sqlite', $opcoes);
        }

        $dsn = match ($driver) {
            'mysql' => "mysql:host=$host;port=" . Config::get($prefixo . 'PORT', 3306) . ";dbname=$banco;charset=utf8mb4",
            'pgsql' => "pgsql:host=$host;port=" . Config::get($prefixo . 'PORT', 5432) . ";dbname=$banco;options='--client_encoding=UTF8'",
            default => throw new RuntimeException("{$prefixo}DRIVER inválido: $driver (use sqlite, mysql ou pgsql)"),
        };

        return self::$conexoes[$nome] = new PDO($dsn, Config::get($prefixo . 'USERNAME'), Config::get($prefixo . 'PASSWORD'), $opcoes);
    }

    /**
     * Aplica os scripts de database/<driver>/ (ou database/<pasta>/<driver>/, ex.: 'auditoria') que ainda
     * não estão na tabela `migracoes`, em ordem de nome, na conexão em uso. Cada script aplicado é
     * registrado (com a pasta na frente: 'auditoria/001_auditoria.sql') e nunca roda de novo.
     * Devolve os nomes aplicados agora.
     */
    public static function migrar(string $pasta = ''): array
    {
        $driver = self::driver();
        $data = $driver === 'pgsql' ? 'TIMESTAMP' : 'DATETIME';
        self::execute("CREATE TABLE IF NOT EXISTS migracoes (
            script      VARCHAR(255) NOT NULL PRIMARY KEY,
            aplicado_em $data        NOT NULL
        )");

        $aplicados = array_column(self::select('SELECT script FROM migracoes'), 'script');
        $novos = [];

        $dir = dirname(__DIR__, 2) . '/database/' . ($pasta === '' ? '' : "$pasta/") . $driver;
        foreach (glob("$dir/*.sql") as $arquivo) {
            $script = ($pasta === '' ? '' : "$pasta/") . basename($arquivo);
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
     * Na primeira conexão o arquivo é criado e recebe os scripts da sua pasta: a principal, database/sqlite/
     * (e database/auditoria/sqlite/, se a auditoria não tiver banco próprio); a de auditoria, só os dela.
     */
    private static function sqlite(string $nome, string $file, array $opcoes): PDO
    {
        $path = str_starts_with($file, '/') ? $file : dirname(__DIR__, 2) . "/$file";
        $isNew = !is_file($path);

        $pdo = self::$conexoes[$nome] = new PDO("sqlite:$path", null, null, $opcoes);

        if ($isNew) {
            self::em($nome, function () use ($nome) {
                if ($nome === '') {
                    self::migrar();
                }
                if ($nome !== '' || !Config::get('AUDITORIA_DB_DRIVER')) {
                    self::migrar('auditoria');
                }
            });
        }

        return $pdo;
    }
}
