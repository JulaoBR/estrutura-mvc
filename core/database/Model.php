<?php

namespace core\database;

/**
 * Base dos models: liga uma classe a uma tabela.
 *
 * class Produto extends Model {
 *     protected static string $table = 'produtos';
 *     protected static array $columns = ['id', 'nome', 'preco'];   // colunas devolvidas por padrão
 *     protected static array $fillable = ['nome', 'preco'];        // colunas aceitas em create/update
 * }
 *
 * Produto::find(1);  Produto::where('preco', '>', 10)->get();  Produto::create([...]);
 * Para consultas que fogem disso, use Produto::query() ou SQL cru com DB::select().
 */
abstract class Model
{
    protected static string $table;
    protected static string $primaryKey = 'id';
    protected static array $columns = ['*'];
    protected static array $fillable = [];

    public static function query(): QueryBuilder
    {
        return DB::table(static::$table)->select(...static::$columns);
    }

    public static function find(int|string $id): ?array
    {
        return static::query()->where(static::$primaryKey, $id)->first();
    }

    public static function where(string $column, mixed $operator, mixed $value = null): QueryBuilder
    {
        return static::query()->where(...func_get_args());
    }

    /** Insere só as colunas de $fillable e devolve o id. */
    public static function create(array $data): int|string
    {
        return DB::table(static::$table)->insert(static::fillable($data), static::$primaryKey);
    }

    public static function update(int|string $id, array $data): int
    {
        return DB::table(static::$table)->where(static::$primaryKey, $id)->update(static::fillable($data));
    }

    public static function delete(int|string $id): int
    {
        return DB::table(static::$table)->where(static::$primaryKey, $id)->delete();
    }

    private static function fillable(array $data): array
    {
        return array_intersect_key($data, array_flip(static::$fillable));
    }
}
