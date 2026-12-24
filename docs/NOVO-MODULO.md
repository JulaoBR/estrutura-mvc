# Criando um módulo

Exemplo: cadastro de **produtos**, com listagem e criação. Crie só os arquivos que o módulo usa.

## 1. Banco

Crie `database/mysql/002_produtos.sql`:

```sql
CREATE TABLE produtos (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome      VARCHAR(150) NOT NULL,
    preco     DECIMAL(10,2) NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Crie também `database/pgsql/002_produtos.sql` (`GENERATED ALWAYS AS IDENTITY`, `TIMESTAMP`) e `database/sqlite/002_produtos.sql` (`INTEGER PRIMARY KEY AUTOINCREMENT`). Depois aplique nos bancos com `php scripts/migrar.php`.

**Auditoria:** para saber quem incluiu, alterou ou excluiu cada produto, acrescente a tabela em `config/auditoria.php`. Não precisa de mais nada no código, desde que as gravações passem pelo `Model` ou por `DB::table()`, nunca por SQL cru. Ver [AUDITORIA.md](AUDITORIA.md).

```php
'produtos' => ['titulo' => 'Produtos', 'campos' => ['nome' => 'Nome', 'preco' => 'Preço'], 'ignorar' => ['criado_em']],
```

## 2. Model: `src/modules/produto/models/Produto.php`

```php
<?php

namespace src\modules\produto\models;

use core\database\Model;

class Produto extends Model
{
    protected static string $table = 'produtos';
    protected static array $columns = ['id', 'nome', 'preco', 'criado_em'];
    protected static array $fillable = ['nome', 'preco'];
}
```

## 3. Service (só se houver regra de negócio): `src/modules/produto/services/ProdutoService.php`

```php
<?php

namespace src\modules\produto\services;

use core\HttpException;
use src\modules\produto\models\Produto;

class ProdutoService
{
    public static function criar(array $dados): array
    {
        if (Produto::where('nome', $dados['nome'])->first()) {
            throw new HttpException('Já existe um produto com esse nome.', 422, ['nome' => 'Nome já cadastrado.']);
        }

        return Produto::find(Produto::create($dados));
    }
}
```

Sem regra de negócio, o controller chama o model direto e esse arquivo não existe.

## 4. Controller: `src/modules/produto/controller/ProdutoController.php`

```php
<?php

namespace src\modules\produto\controller;

use core\Listagem;
use core\Request;
use core\Response;
use core\Validator;
use src\modules\produto\models\Produto;
use src\modules\produto\services\ProdutoService;

class ProdutoController
{
    public function index(Request $request): void
    {
        // Listagem padrão; colunas em config/grades/produtos.php (docs/API.md#listagens)
        Response::ok(Listagem::consultar('produtos', Produto::query(), $request));
    }

    public function store(Request $request): void
    {
        $dados = Validator::validate($request->input(), [
            'nome' => 'required|max:150',
            'preco' => 'required',
        ]);

        Response::ok(ProdutoService::criar($dados), 'Produto criado.', 201);
    }
}
```

## 5. Rotas: `routes/api.php`

```php
use src\modules\produto\controller\ProdutoController;

$router->get('/api/produtos', [ProdutoController::class, 'index']);
$router->post('/api/produtos', [ProdutoController::class, 'store']);
```

## 6. Frontend: `frontend/src/modules/produtos/Produtos.tsx`

O frontend segue os mesmos módulos do backend: cada módulo é uma pasta em `src/modules/`.

```tsx
import Grade from '../../components/Grade'

// Colunas e filtros: config/grades/produtos.php (backend).
export default function Produtos() {
  return (
    <>
      <h1>Produtos</h1>
      <Grade url="/produtos" />
    </>
  )
}
```

E as colunas, em `config/grades/produtos.php`:

```php
return [
    'ordem' => ['campo' => 'nome', 'sentido' => 'asc'], // opcional; sem ela, id decrescente (mais novos primeiro)
    'colunas' => [
        ['campo' => 'id', 'titulo' => 'ID', 'tipo' => 'inteiro'],
        ['campo' => 'nome', 'titulo' => 'Nome', 'tipo' => 'texto', 'busca' => true],
        ['campo' => 'preco', 'titulo' => 'Preço', 'tipo' => 'decimal', 'casas' => 2],
        ['campo' => 'ativo', 'titulo' => 'Ativo', 'tipo' => 'booleano'],
    ],
];
```

Ver [API.md](API.md#listagens) (chaves das colunas e tipos) e [FRONTEND.md](FRONTEND.md#grade-listagens).

Depois, registre a tela:

- **Rota:** em `App.tsx`, `<Route path="produtos" element={<Produtos />} />`, dentro do `Layout`.
- **Menu:** em `config/menu.php`, adicione `['rotulo' => 'Produtos', 'rota' => '/produtos', 'icone' => 'caixa']`.

**Criar e editar** (modelo: tela de usuários):

1. `modules/produtos/FormProduto.tsx` com `Formulario`, `Campo` e `useDados` ([FRONTEND.md](FRONTEND.md#telas-de-cadastro)).
2. Registro em `src/cadastros.ts`: `{ rota: '/produtos', formulario: FormProduto, titulos: ['Novo produto', 'Editar produto'] }`. As rotas `/produtos/novo` e `/produtos/:id` saem sozinhas.
3. Botões no `index()` do controller ([API.md](API.md#botões-acoes-e-topo)):
   ```php
   topo: [['acao' => 'novo', 'rotulo' => 'Novo produto', 'formulario' => '/produtos/novo']],
   acoes: [['acao' => 'editar', 'rotulo' => 'Editar', 'icone' => 'editar', 'formulario' => '/produtos/{id}']],  // 'modo' => 'modal' para abrir por cima
   ```
   Para agrupar botões num dropdown, use um item com `itens`: `['acao' => 'mais', 'rotulo' => 'Mais ações', 'icone' => 'mais', 'itens' => [...]]`.
4. Rotas da API `GET /api/produtos/{id}`, `POST /api/produtos` e `PUT /api/produtos/{id}`.
5. Ações sobre o registro (desativar, enviar e-mail...) vão no rodapé do formulário (`acoes` do `<Formulario>`), não na grade ([FRONTEND.md](FRONTEND.md#ações-do-registro)).

A grade sempre começa pela coluna `id`, declarada no arquivo (ver [API.md](API.md#arquivo-da-grade-configgradesnomephp)).

## 7. Checklist

- [ ] SQL criado para SQLite, MySQL **e** PostgreSQL, e aplicado com `php scripts/migrar.php`
- [ ] Model com `$columns` sem campos sensíveis e `$fillable` correto
- [ ] Tabela em `config/auditoria.php`, se as alterações precisam de rastro (campos sensíveis em `ignorar`/`ocultar`)
- [ ] Rotas protegidas; rota pública só com motivo
- [ ] Entrada validada no controller
- [ ] Registros de um usuário filtrados pelo dono
- [ ] Nenhum arquivo, função ou import sem uso
- [ ] `docs/API.md` atualizado com as rotas novas
