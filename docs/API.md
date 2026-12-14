# API

## Declarando rotas

Todas as rotas ficam em `routes/api.php`:

```php
$router->get('/api/produtos', [ProdutoController::class, 'index']);            // exige login (padrão)
$router->get('/api/produtos/{id}', [ProdutoController::class, 'show']);
$router->post('/api/produtos', [ProdutoController::class, 'store']);
$router->put('/api/produtos/{id}', [ProdutoController::class, 'update']);
$router->delete('/api/produtos/{id}', [ProdutoController::class, 'destroy']);

$router->get('/api/status', [StatusController::class, 'index'], []);           // pública
```

- O terceiro argumento é a lista de middlewares. O padrão é `['auth']`; passe `[]` para uma rota pública.
- POST, PUT, PATCH e DELETE **sempre** passam pelo `csrf`, inclusive em rotas públicas.
- Parâmetros da URL chegam em `$request->params['id']`.
- O controller recebe o `Request` como argumento.

## Middlewares

Um middleware é uma classe com o método `handle(Request $request): void`. Para barrar a requisição, ele lança `HttpException`. Se não lançar nada, a requisição segue.

| Apelido | Classe | Faz |
|---|---|---|
| `auth` | `core\middleware\AuthMiddleware` | exige usuário logado; caso contrário, 401 |
| `csrf` | `core\middleware\CsrfMiddleware` | confere o header `X-XSRF-TOKEN`; caso contrário, 403 |
| `permissao:<nome>` | `core\middleware\PermissaoMiddleware` | exige a permissão no perfil do usuário (ou `*`); caso contrário, 403 e registro no log de segurança |

### Permissões

Cada usuário tem um perfil (`usuarios.perfil_id`), e cada perfil tem uma lista de permissões (`perfil_permissoes`). A permissão é um nome livre, normalmente o do módulo: `usuarios`, `empresa`, `auditoria`. A permissão `*` libera tudo (perfil "Administrador").

```php
$router->get('/api/usuarios', [UsuarioController::class, 'index'], ['auth', 'permissao:usuarios']);
```

- Coloque `auth` antes de `permissao:`: sem login, a resposta é 401, e não 403.
- Dentro de um service, para uma regra que depende de permissão: `AuthService::pode('usuarios')`.
- As permissões são lidas do banco a cada requisição, então uma mudança no perfil vale na hora, sem novo login.
- Esconder um item do menu (`'permissao'` em `config/menu.php`) **não** protege nada. A proteção é sempre o middleware na rota.

### Middleware novo

Uma classe com `handle(Request $request)`, passada pelo nome da classe: `['auth', MeuMiddleware::class]`. Com `'nome:parametro'`, o parâmetro chega no construtor. O apelido (em `Router::MIDDLEWARES`) só vale a pena quando o middleware é usado em muitas rotas.

## Lendo a entrada

```php
$request->input();                 // corpo inteiro (JSON ou formulário)
$request->input('nome');           // um campo
$request->query('page', 1);        // query string
$request->params['id'];            // parâmetro da rota
$request->header('X-Algo');
Request::ip();                     // IP real do cliente (considera proxy; ver docs/SEGURANCA.md)
```

Valide antes de usar. O `Validator` devolve só os campos declarados e já sem espaços nas pontas:

```php
$dados = Validator::validate($request->input(), [
    'nome'  => 'required|max:150',
    'email' => 'required|email',
    'senha' => 'required|min:8',
]);
```

As regras são `required`, `email`, `min:N` e `max:N`. Quando há erro, o `Validator` lança 422 com a mensagem de cada campo.

## Formato das respostas

Toda resposta é JSON (`Content-Type: application/json; charset=utf-8`).

**Sucesso**, gerado por `Response::ok($data, $mensagem = null, $status = 200)`:

```json
{ "success": true, "data": { "id": 1, "nome": "Ana" }, "message": "Salvo com sucesso." }
```

**Erro**, gerado por `throw new HttpException(...)` ou `Response::error(...)`:

```json
{ "success": false, "message": "Verifique os campos informados.", "errors": { "email": "E-mail inválido." } }
```

**Lista paginada**, gerada por `->paginate($page, $perPage)` (e pelo `Listagem::consultar()`):

```json
{ "success": true, "data": { "items": [ ... ], "total": 42, "page": 1, "perPage": 20 } }
```

## Listagens

Toda tela de listagem usa o mesmo padrão: `Listagem::consultar()` (`core/Listagem.php`) no backend e o componente `<Grade>` no frontend ([FRONTEND.md](FRONTEND.md#grade-listagens)). Não crie paginação, busca ou ordenação própria.

```php
public function index(Request $request): void
{
    Response::ok(Listagem::consultar(Usuario::query(), $request,
        campos: ['nome' => 'texto', 'perfil_id' => 'lista', 'ativo' => 'booleano', 'criado_em' => 'data'],
        busca: ['nome', 'login', 'email'],   // colunas da pesquisa simples
        ordem: 'nome',                       // ordem padrão ('-nome' = decrescente)
    ));
}
```

- `campos` é a **lista branca**: só esses campos podem ser filtrados e ordenados. Nunca coloque ali colunas sensíveis (`senha_hash`).
- A tabela precisa ter `id`, que é usado para desempatar a ordenação e deixar a paginação estável.
- Sem regra de negócio, o controller chama o `Listagem` direto, sem service.

**Parâmetros (query string):**

| Parâmetro | Exemplo | Regra |
|---|---|---|
| `pagina` | `2` | a partir de 1 |
| `porPagina` | `50` | 1 a 2000; padrão 20 |
| `busca` | `ana` | "contém" em qualquer coluna de `busca`; até 100 caracteres |
| `ordem` | `nome`, `-criado_em` | um campo de `campos`; `-` = decrescente |
| `filtros` | `[{"campo":"ativo","op":"igual","valor":"1"}]` | JSON, até 10 condições, combinadas com E |

**Operadores por tipo:**

| Tipo | Operadores | Valor |
|---|---|---|
| `texto` | `contem`, `nao_contem`, `igual`, `diferente`, `comeca` | texto, até 100 caracteres; sem diferenciar maiúsculas |
| `data` | `igual` (o dia inteiro), `apartir`, `ate`, `entre` | `AAAA-MM-DD`; `entre` usa `valor` e `valor2` |
| `booleano` | `igual` | `1` ou `0` |
| `lista` | `igual`, `diferente` | o valor da opção, ex.: id do perfil |

- `nao_contem` e `diferente` também trazem as linhas em que o campo está vazio (NULL).
- Parâmetro inválido (campo fora da lista, operador de outro tipo, data inválida, `porPagina` acima de 2000...) responde **422** com a mensagem, ex.: `Verifique a consulta: condição 1: campo inválido.`
- Um tipo novo (ex.: número) entra em `Listagem::OPERADORES` e em `OPERADORES` de `FiltroAvancado.tsx` quando a primeira tela precisar.

## Status HTTP

| Status | Quando |
|---|---|
| 200 | sucesso |
| 201 | registro criado (`Response::ok($dados, 'Criado.', 201)`) |
| 401 | não logado ou sessão expirada |
| 403 | token CSRF inválido ou sem permissão |
| 404 | rota ou registro não encontrado |
| 405 | rota existe, mas com outro método |
| 422 | dados inválidos (`errors` por campo) |
| 429 | excesso de tentativas (login) |
| 500 | erro inesperado; detalhes só no log. Com `APP_DEBUG=true`, a mensagem real aparece na resposta |

## Erros: sem try/catch no controller

```php
public function show(Request $request): void
{
    $produto = Produto::find($request->params['id']);
    if (!$produto) {
        throw new HttpException('Produto não encontrado.', 404);
    }

    Response::ok($produto);
}
```

Use try/catch só quando for **tratar** o erro de verdade, por exemplo tentar outra opção. Nunca use try/catch só para logar e responder: o `ErrorHandling` já faz isso.

## Rotas existentes

| Método | Rota | Acesso | Descrição |
|---|---|---|---|
| GET | `/api/auth/me` | pública | usuário logado (com `permissoes`, ex.: `["*"]`) ou `null` |
| POST | `/api/auth/login` | pública | `{ login, senha }` → usuário, no mesmo formato do `/me` |
| POST | `/api/auth/logout` | logado | encerra a sessão |
| POST | `/api/auth/esqueci-senha` | pública | `{ email }` → envia o link de nova senha (resposta igual exista ou não o e-mail) |
| POST | `/api/auth/redefinir-senha` | pública | `{ token, senha }` → troca a senha (mínimo 8 caracteres) |
| GET | `/api/menu` | logado | menu lateral (`config/menu.php` ou o do cliente), só com os itens que o usuário pode ver |
| GET | `/api/home` | logado | dados da tela inicial |
| GET | `/api/usuarios` | `usuarios` | listagem de usuários ([Listagens](#listagens)) |
| GET | `/api/usuarios/perfis` | `usuarios` | `[{ id, nome }]` dos perfis, para o filtro e a coluna Perfil |
