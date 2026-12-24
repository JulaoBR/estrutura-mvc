<?php

namespace core\database;

use core\Auditoria;
use InvalidArgumentException;
use LogicException;

/**
 * Monta consultas simples com parâmetros (bind) em todos os valores.
 * Nomes de tabela/coluna são validados; para joins, agregações ou SQL
 * específico do banco, use SQL cru com DB::select().
 *
 * DB::table('usuarios')->select('id', 'nome')->where('ativo', 1)->orderBy('nome')->get();
 * DB::table('usuarios')->where('id', '>', 10)->paginate($page, 20);
 * DB::table('usuarios')->whereAny(['nome', 'email'], 'LIKE', '%' . QueryBuilder::escaparLike($texto) . '%');
 *
 * LIKE / NOT LIKE ignoram maiúsculas nos três bancos (ILIKE no PostgreSQL) e usam '!' como escape:
 * texto digitado pelo usuário passa por escaparLike() para que % e _ não virem curinga.
 * DB::table('usuarios')->insert(['nome' => 'Ana']);         // devolve o id
 * DB::table('usuarios')->where('id', 5)->update(['nome' => 'Ana Maria']);
 *
 * insert/update/delete nas tabelas de config/auditoria.php geram a auditoria (core/Auditoria.php).
 */
class QueryBuilder
{
    public const MAX_POR_PAGINA = 2000;

    private const OPERATORS = ['=', '!=', '<>', '<', '>', '<=', '>=', 'LIKE', 'NOT LIKE'];

    private array $columns = ['*'];
    private array $wheres = [];
    private array $bindings = [];
    private array $orders = [];
    private ?int $limit = null;
    private ?int $offset = null;

    public function __construct(private string $table)
    {
        self::assertIdentifier($table);
    }

    public function select(string ...$columns): self
    {
        array_map([self::class, 'assertIdentifier'], $columns);
        $this->columns = $columns ?: ['*'];

        return $this;
    }

    /** where('ativo', 1) ou where('idade', '>=', 18) */
    public function where(string $column, mixed $operator, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            [$operator, $value] = ['=', $operator];
        }

        $this->wheres[] = $this->condition($column, $operator);
        $this->bindings[] = $value;

        return $this;
    }

    /** Qualquer uma das colunas: whereAny(['nome', 'email'], 'LIKE', '%ana%') → (nome LIKE ? OR email LIKE ?) */
    public function whereAny(array $columns, string $operator, mixed $value): self
    {
        $conditions = array_map(fn ($column) => $this->condition($column, $operator), $columns);
        $this->wheres[] = '(' . implode(' OR ', $conditions) . ')';
        array_push($this->bindings, ...array_fill(0, count($columns), $value));

        return $this;
    }

    /**
     * A coluna é NULL ou atende à condição: whereNullOr('email', 'NOT LIKE', '%x%').
     * Para "diferente"/"não contém" não esconderem as linhas em que a coluna está vazia.
     */
    public function whereNullOr(string $column, string $operator, mixed $value): self
    {
        $this->wheres[] = '(' . $this->quote($column) . ' IS NULL OR ' . $this->condition($column, $operator) . ')';
        $this->bindings[] = $value;

        return $this;
    }

    public function whereIn(string $column, array $values): self
    {
        if (!$values) {
            $this->wheres[] = '1 = 0';
            return $this;
        }

        $this->wheres[] = $this->quote($column) . ' IN (' . implode(', ', array_fill(0, count($values), '?')) . ')';
        array_push($this->bindings, ...array_values($values));

        return $this;
    }

    public function whereNull(string $column): self
    {
        $this->wheres[] = $this->quote($column) . ' IS NULL';

        return $this;
    }

    /** $nullsLast: vazios sempre no fim, nos três bancos (cada um tem a sua regra para NULL). */
    public function orderBy(string $column, string $direction = 'ASC', bool $nullsLast = false): self
    {
        $direction = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';
        if ($nullsLast) {
            $this->orders[] = '(' . $this->quote($column) . ' IS NULL)';
        }
        $this->orders[] = $this->quote($column) . " $direction";

        return $this;
    }

    public function limit(int $limit): self
    {
        $this->limit = max(0, $limit);

        return $this;
    }

    public function offset(int $offset): self
    {
        $this->offset = max(0, $offset);

        return $this;
    }

    public function get(): array
    {
        return DB::select($this->toSelectSql(), $this->bindings);
    }

    public function first(): ?array
    {
        $this->limit = 1;

        return DB::first($this->toSelectSql(), $this->bindings);
    }

    public function count(): int
    {
        $sql = 'SELECT COUNT(*) AS total FROM ' . $this->quote($this->table) . $this->whereSql();

        return (int) DB::first($sql, $this->bindings)['total'];
    }

    /** Devolve { items, total, page, perPage }. perPage limitado a MAX_POR_PAGINA. */
    public function paginate(int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = min(self::MAX_POR_PAGINA, max(1, $perPage));
        $total = $this->count();

        $items = $this->limit($perPage)->offset(($page - 1) * $perPage)->get();

        return ['items' => $items, 'total' => $total, 'page' => $page, 'perPage' => $perPage];
    }

    /** Insere uma linha e devolve o id gerado. */
    public function insert(array $data, string $primaryKey = 'id'): int|string
    {
        $columns = implode(', ', array_map([$this, 'quote'], array_keys($data)));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));
        $sql = 'INSERT INTO ' . $this->quote($this->table) . " ($columns) VALUES ($placeholders)";

        if (DB::driver() === 'pgsql') {
            $id = DB::first($sql . ' RETURNING ' . $this->quote($primaryKey), array_values($data))[$primaryKey];
        } else {
            DB::execute($sql, array_values($data));
            $id = DB::lastInsertId();
        }

        if (Auditoria::tabela($this->table)) {
            Auditoria::inclusao($this->table, $id, $data);
        }

        return $id;
    }

    /** Atualiza as linhas filtradas pelo where. Exige where. */
    public function update(array $data): int
    {
        $this->assertHasWhere('update');
        if (!$data) {
            return 0;
        }

        // Auditoria: lê as linhas como estavam para comparar campo a campo depois.
        $antes = Auditoria::auditaColunas($this->table, array_keys($data)) ? $this->linhasAtuais() : [];

        $set = implode(', ', array_map(fn ($column) => $this->quote($column) . ' = ?', array_keys($data)));
        $sql = 'UPDATE ' . $this->quote($this->table) . " SET $set" . $this->whereSql();
        $afetadas = DB::execute($sql, [...array_values($data), ...$this->bindings]);

        foreach ($antes as $linha) {
            Auditoria::alteracao($this->table, $linha, array_merge($linha, $data));
        }

        return $afetadas;
    }

    /** Remove as linhas filtradas pelo where. Exige where. */
    public function delete(): int
    {
        $this->assertHasWhere('delete');
        $antes = Auditoria::tabela($this->table) ? $this->linhasAtuais() : [];

        $afetadas = DB::execute('DELETE FROM ' . $this->quote($this->table) . $this->whereSql(), $this->bindings);

        foreach ($antes as $linha) {
            Auditoria::exclusao($this->table, $linha);
        }

        return $afetadas;
    }

    /** Linhas completas que o WHERE atual alcança (para a auditoria comparar antes e depois). */
    private function linhasAtuais(): array
    {
        return DB::select('SELECT * FROM ' . $this->quote($this->table) . $this->whereSql(), $this->bindings);
    }

    /** Escapa % _ e ! de um texto que vai dentro de um padrão LIKE. */
    public static function escaparLike(string $texto): string
    {
        return strtr($texto, ['!' => '!!', '%' => '!%', '_' => '!_']);
    }

    /** "coluna operador ?", com LIKE sem diferenciar maiúsculas e com escape '!'. */
    private function condition(string $column, string $operator): string
    {
        $operator = strtoupper($operator);
        if (!in_array($operator, self::OPERATORS, true)) {
            throw new InvalidArgumentException("Operador inválido: $operator");
        }

        $sql = $this->quote($column) . ' ';
        if (!str_ends_with($operator, 'LIKE')) {
            return $sql . "$operator ?";
        }

        if (DB::driver() === 'pgsql') {
            $operator = str_replace('LIKE', 'ILIKE', $operator);
        }

        return $sql . "$operator ? ESCAPE '!'";
    }

    private function toSelectSql(): string
    {
        $columns = implode(', ', array_map([$this, 'quote'], $this->columns));
        $sql = "SELECT $columns FROM " . $this->quote($this->table) . $this->whereSql();

        if ($this->orders) {
            $sql .= ' ORDER BY ' . implode(', ', $this->orders);
        }
        if ($this->limit !== null) {
            $sql .= ' LIMIT ' . $this->limit;
        }
        if ($this->offset !== null) {
            $sql .= ' OFFSET ' . $this->offset;
        }

        return $sql;
    }

    private function whereSql(): string
    {
        return $this->wheres ? ' WHERE ' . implode(' AND ', $this->wheres) : '';
    }

    /** Coloca aspas no identificador conforme o banco: `coluna` (MySQL) ou "coluna" (PostgreSQL). */
    private function quote(string $identifier): string
    {
        if ($identifier === '*') {
            return $identifier;
        }

        self::assertIdentifier($identifier);
        $q = DB::driver() === 'pgsql' ? '"' : '`';

        return implode('.', array_map(fn ($part) => $q . $part . $q, explode('.', $identifier)));
    }

    private static function assertIdentifier(string $identifier): void
    {
        if ($identifier !== '*' && !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(\.[a-zA-Z_][a-zA-Z0-9_]*)?$/', $identifier)) {
            throw new InvalidArgumentException("Nome de tabela/coluna inválido: $identifier");
        }
    }

    private function assertHasWhere(string $operation): void
    {
        if (!$this->wheres) {
            throw new LogicException("$operation sem where não é permitido. Use SQL cru se for intencional.");
        }
    }
}
