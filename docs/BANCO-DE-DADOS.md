# Banco de dados

Todo acesso ao banco passa por `core/database/`. Isso centraliza a conexão, garante parâmetros (bind) em todas as consultas e padroniza a saída: **arrays associativos**.

## Configuração

### SQLite: para começar, sem servidor de banco

É o padrão do `config/.env.example`:

```
DB_DRIVER=sqlite
DB_DATABASE=        # vazio = database/sqlite/<dominio>.sqlite; ou caminho relativo à raiz / absoluto
```

- **Criação automática:** na primeira conexão, o arquivo é criado e todos os scripts de `database/sqlite/*.sql` são aplicados em ordem (e registrados em `migracoes`, ver [Scripts SQL](#scripts-sql-e-migrações)).
- **Usuário inicial:** o script `001_usuarios.sql` já cria o usuário **admin / admin**, e o `003_perfis.sql` o coloca no perfil Administrador.
- **Permissão:** a pasta `database/sqlite/` precisa ser gravável pelo servidor web.
- **Recomeçar do zero:** apague o arquivo `.sqlite`.
- **Script novo:** num banco que já existe, rode `php scripts/migrar.php`.

O SQLite serve bem para protótipos e sistemas pequenos. Para produção com vários usuários simultâneos, use MySQL/MariaDB ou PostgreSQL.

### MySQL/MariaDB ou PostgreSQL

No `.env` do domínio (`config/clients/<dominio>/.env`):

```
DB_DRIVER=mysql        # mysql (MySQL/MariaDB) ou pgsql (PostgreSQL)
DB_HOST=127.0.0.1
DB_PORT=3306           # 5432 no PostgreSQL
DB_DATABASE=estrutura_mvc
DB_USERNAME=usuario
DB_PASSWORD=senha
```

A conexão só é aberta na primeira consulta da requisição. Com o banco vazio já criado, rode `php scripts/migrar.php` para criar as tabelas.

### Mais de uma conexão

Além da principal (`DB_*`), existe a conexão `auditoria` (`AUDITORIA_DB_*`, ver [AUDITORIA.md](AUDITORIA.md#banco-próprio-opcional)). Sem `AUDITORIA_DB_DRIVER`, ela usa a mesma conexão da principal.

```php
DB::em('auditoria', fn () => DB::select('SELECT COUNT(*) AS n FROM auditoria'));
```

- Tudo dentro do callback (`select`, `table`, `Listagem`, `migrar`...) usa aquela conexão. Ao sair, volta a anterior.
- Conexões que não são a principal esperam no máximo 2 s pelo servidor.
- Uma conexão nova só entra com uso real, lendo `<NOME>_DB_*` do `.env`.

## Três formas de consultar

### 1. Model (o caso mais comum)

```php
namespace src\modules\produto\models;

use core\database\Model;

class Produto extends Model
{
    protected static string $table = 'produtos';
    protected static array $columns = ['id', 'nome', 'preco', 'ativo'];  // devolvidas por padrão
    protected static array $fillable = ['nome', 'preco', 'ativo'];       // aceitas em create/update
}
```

```php
Produto::find(5);                                   // ?array
Produto::where('ativo', 1)->orderBy('nome')->get(); // array de linhas
Produto::where('preco', '>', 100)->first();
Produto::query()->whereIn('id', [1, 2, 3])->get();
Produto::query()->paginate($page, 20);              // { items, total, page, perPage }; até 2000 por página
Produto::create(['nome' => 'Caneta', 'preco' => 2.5]);  // devolve o id
Produto::update(5, ['preco' => 3]);                     // linhas afetadas
Produto::delete(5);
```

- `$columns` define o que sai por padrão. Deixe fora colunas sensíveis, como `senha_hash`, e peça explicitamente só quando precisar: `->select('id', 'senha_hash')`.
- `$fillable` filtra o que entra em `create`/`update`. Chaves fora da lista são ignoradas.

### 2. Query builder (tabela sem model)

```php
DB::table('login_tentativas')->where('ip', $ip)->where('criado_em', '>=', $desde)->count();
DB::table('logs_acesso')->insert(['usuario_id' => 1, 'acao' => 'login']);
DB::table('sessoes')->where('expira_em', '<', $agora)->delete();
```

| Método | Observação |
|---|---|
| `select(...$colunas)` | |
| `where($col, $valor)`, `where($col, $op, $valor)` | operadores: `= != <> < > <= >= LIKE NOT LIKE` |
| `whereIn($col, $lista)`, `whereNull($col)` | |
| `whereAny([$col1, $col2], $op, $valor)` | `(col1 op ? OR col2 op ?)`, para buscar em várias colunas |
| `whereNullOr($col, $op, $valor)` | `(col IS NULL OR col op ?)`, para "diferente" não esconder os vazios |
| `orderBy($col, 'ASC'\|'DESC', nullsLast: false)` | `nullsLast: true`: vazios sempre no fim (cada banco tem a sua regra para NULL) |
| `limit($n)`, `offset($n)` | |
| `get()`, `first()`, `count()`, `paginate($page, $perPage)` | `perPage` no máximo 2000 (`QueryBuilder::MAX_POR_PAGINA`) |
| `insert($dados)`, `update($dados)`, `delete()` | `update`/`delete` **exigem** `where` |

**LIKE:** `LIKE` e `NOT LIKE` não diferenciam maiúsculas nos três bancos (no PostgreSQL viram `ILIKE`) e usam `!` como caractere de escape. Texto digitado pelo usuário passa por `QueryBuilder::escaparLike($texto)`, para que `%` e `_` sejam procurados literalmente: `->where('nome', 'LIKE', '%' . QueryBuilder::escaparLike($busca) . '%')`. Acentos: o MySQL (`utf8mb4_unicode_ci`) ignora, o SQLite e o PostgreSQL não.

Por segurança, nomes de tabela e coluna são validados (só letras, números, `_` e `tabela.coluna`). Valores sempre vão como parâmetro.

### 3. SQL cru (joins, agregações, relatórios)

Para qualquer coisa além do query builder, escreva o SQL inteiro:

```php
$linhas = DB::select(
    'SELECT p.id, p.nome, c.nome AS categoria, SUM(v.total) AS vendido
       FROM produtos p
       JOIN categorias c ON c.id = p.categoria_id
       LEFT JOIN vendas v ON v.produto_id = p.id
      WHERE p.ativo = :ativo
      GROUP BY p.id, p.nome, c.nome
      ORDER BY vendido DESC',
    ['ativo' => 1]
);

$um    = DB::first('SELECT * FROM produtos WHERE id = ?', [$id]);
$total = DB::execute('UPDATE produtos SET ativo = 0 WHERE estoque = 0');  // linhas afetadas
```

**Regra absoluta:** valor nunca é concatenado no SQL. Sempre use `?` ou `:nome`.

## Transações

```php
DB::transaction(function () use ($pedido, $itens) {
    $id = Pedido::create($pedido);
    foreach ($itens as $item) {
        DB::table('pedido_itens')->insert([...$item, 'pedido_id' => $id]);
    }
    return $id;
});
```

Uma exceção dentro da função desfaz tudo (e descarta a auditoria do que foi feito dentro dela) e sobe para o `ErrorHandling`.

## Auditoria

`insert`, `update` e `delete` do query builder (e do `Model`) nas tabelas de `config/auditoria.php` geram a auditoria sozinhos. **Numa tabela auditada, não grave com SQL cru (`DB::execute`)**: ele não é auditado. Ver [AUDITORIA.md](AUDITORIA.md).

## MySQL x PostgreSQL x SQLite

O código acima funciona nos três bancos. O query builder resolve sozinho as diferenças de aspas nos nomes e de id no insert (`RETURNING` no PostgreSQL). No SQL cru, quem escreve é responsável por manter a compatibilidade:

| Cuidado | Faça |
|---|---|
| Datas "agora" | calcule no PHP (`date('Y-m-d H:i:s')`) e passe como parâmetro, em vez de `NOW()`/funções do banco (no SQLite, `CURRENT_TIMESTAMP` é UTC) |
| Booleanos | grave e filtre com `1`/`0` (o PDO envia `false` como texto vazio, que o PostgreSQL rejeita) |
| Aspas em nomes | evite nomes reservados; no SQL cru, não use `` ` `` (só MySQL) |
| `LIMIT x, y` | use `LIMIT x OFFSET y` (funciona nos dois) |
| `ILIKE`, `GROUP_CONCAT`, `STRING_AGG` | são específicos; se precisar, use `DB::driver()` e comente |
| Maiúsculas no `LIKE` | MySQL ignora maiúsculas por padrão e PostgreSQL diferencia; use `LOWER(coluna) LIKE LOWER(?)` |

## Scripts SQL e migrações

Ficam em `database/sqlite/`, `database/mysql/` e `database/pgsql/` (os da auditoria, em `database/auditoria/<driver>/`), numerados (`001_usuarios.sql`, `002_produtos.sql`...). Toda mudança de estrutura ganha um arquivo novo **para cada banco**, com o mesmo nome nos três. Nunca edite um arquivo que já foi aplicado: crie outro.

Para aplicar os scripts pendentes:

```bash
php scripts/migrar.php                                   # todos os domínios de config/clients/
APP_HOST=sistema.cliente.com.br php scripts/migrar.php   # só um domínio
```

- Cada banco tem a tabela `migracoes` (`script`, `aplicado_em`), criada pelo próprio comando. Script que já está nela não roda de novo; rodar o comando duas vezes seguidas não aplica nada na segunda.
- Os scripts rodam em ordem de nome, cada um seguido do seu registro em `migracoes`.
- Se um script falha, o comando para naquele domínio, mostra o erro e segue para os próximos domínios (saída com código 1). No SQLite e no PostgreSQL o script com erro é desfeito inteiro. **No MySQL não:** `CREATE`/`ALTER` fazem commit sozinhos, então corrija à mão o que ficou pela metade antes de rodar de novo.
- O código fica em `DB::migrar()` (`core/database/DB.php`), o mesmo usado na criação automática do SQLite.
- O comando também aplica `database/auditoria/<driver>/` na conexão `auditoria`, que é o mesmo banco quando não há `AUDITORIA_DB_*`. Esses scripts são registrados com a pasta na frente: `auditoria/001_auditoria.sql`.

## Tabelas do sistema

| Tabela | Script | Para quê |
|---|---|---|
| `usuarios` | 001 | login, nome, e-mail (único, em minúsculas, 004), hash da senha, `ativo`, `perfil_id` (003), `sessao_hash` e as colunas `dois_fatores*` (004) |
| `login_tentativas` | 001 | falhas de login, para o limite de tentativas |
| `senha_recuperacoes` | 002 | links de "esqueci minha senha" (só o hash do token) |
| `perfis` | 003 | perfis de acesso; o script cria o "Administrador" |
| `perfil_permissoes` | 003 | `perfil_id` + `permissao` (nome livre; `*` = tudo) |
| `migracoes` | `migrar.php` | scripts já aplicados |
| `auditoria` | `auditoria/001` | quem incluiu, alterou ou excluiu cada registro ([AUDITORIA.md](AUDITORIA.md)); no banco de auditoria, se houver |

O `004_seguranca.sql` grava os e-mails em minúsculas e cria o índice único `uq_usuarios_email`. Se o banco tiver e-mails repetidos, o script falha naquele domínio. Para achar os repetidos, corrija os cadastros e rode o `migrar.php` de novo:

```sql
SELECT LOWER(TRIM(email)) AS email, COUNT(*) FROM usuarios
WHERE email IS NOT NULL GROUP BY LOWER(TRIM(email)) HAVING COUNT(*) > 1;
```

Ao publicar o 004, todos os usuários logados precisam entrar de novo uma vez (as sessões antigas não têm o token da sessão única).

O `003_perfis.sql` colocou no perfil Administrador todos os usuários que já existiam, para ninguém perder o acesso que tinha. Usuário com `perfil_id` nulo não tem nenhuma permissão: só vê o que não exige permissão.
