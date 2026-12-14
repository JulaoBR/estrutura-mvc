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

use core\Request;
use core\Response;
use core\Validator;
use src\modules\produto\models\Produto;
use src\modules\produto\services\ProdutoService;

class ProdutoController
{
    public function index(Request $request): void
    {
        Response::ok(Produto::query()->orderBy('nome')->paginate((int) $request->query('page', 1)));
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
import { useEffect, useState } from 'react'
import { get, mensagemErro } from '../../api'

type Produto = { id: number; nome: string; preco: string }
type Pagina<T> = { items: T[]; total: number; page: number; perPage: number }

export default function Produtos() {
  const [pagina, setPagina] = useState<Pagina<Produto> | null>(null)
  const [erro, setErro] = useState('')

  useEffect(() => {
    get<Pagina<Produto>>('/produtos').then(setPagina).catch((e) => setErro(mensagemErro(e)))
  }, [])

  if (erro) return <div className="alerta-erro">{erro}</div>
  if (!pagina) return <p className="texto-suave">Carregando…</p>

  return (
    <>
      <h1>Produtos</h1>
      <div className="card">
        {pagina.items.map((p) => (
          <div key={p.id}>{p.nome} — R$ {p.preco}</div>
        ))}
      </div>
    </>
  )
}
```

Depois, registre a tela:

- **Rota:** em `App.tsx`, `<Route path="produtos" element={<Produtos />} />`, dentro do `Layout`.
- **Menu:** em `config/menu.php`, adicione `['rotulo' => 'Produtos', 'rota' => '/produtos', 'icone' => 'caixa']`.

## 7. Checklist

- [ ] SQL criado para SQLite, MySQL **e** PostgreSQL, e aplicado com `php scripts/migrar.php`
- [ ] Model com `$columns` sem campos sensíveis e `$fillable` correto
- [ ] Rotas protegidas; rota pública só com motivo
- [ ] Entrada validada no controller
- [ ] Registros de um usuário filtrados pelo dono
- [ ] Nenhum arquivo, função ou import sem uso
- [ ] `docs/API.md` atualizado com as rotas novas
