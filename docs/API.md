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
| `auth` | `core\middleware\AuthMiddleware` | exige usuário logado **e ativo** (conferido no banco a cada requisição); caso contrário, encerra a sessão e responde 401 |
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

Toda tela de listagem segue o mesmo padrão, em três partes. Não crie paginação, busca ou ordenação própria.

1. **Colunas:** em `config/grades/<nome>.php`.
2. **Backend:** `Listagem::consultar()` (`core/Listagem.php`) no controller.
3. **Frontend:** `<Grade url="..." />` ([FRONTEND.md](FRONTEND.md#grade-listagens)).

### Arquivo da grade: `config/grades/<nome>.php`

- **Ordem ao abrir:** `'ordem' => ['campo' => 'criado_em', 'sentido' => 'desc']`. `sentido` é `asc` (crescente: 1, 2, 3 / A a Z / datas antigas primeiro) ou `desc` (decrescente). A coluna precisa estar em `colunas` com `ordenar`. Sem `'ordem'`, a grade abre pelo `id` decrescente, com os registros mais novos primeiro. O usuário ainda pode mudar a ordem clicando no título da coluna (na URL, `?ordem=nome` ou `?ordem=-nome`).

```php
return [
    'ordem' => ['campo' => 'nome', 'sentido' => 'asc'],   // opcional; sem ela: id decrescente (mais novos primeiro)
    'colunas' => [
        ['campo' => 'id',        'titulo' => 'ID',        'tipo' => 'inteiro'],   // obrigatória, sempre a primeira
        ['campo' => 'nome',      'titulo' => 'Nome',      'tipo' => 'texto', 'busca' => true],
        ['campo' => 'perfil_id', 'titulo' => 'Perfil',    'tipo' => 'lista', 'ordenar' => false],
        ['campo' => 'ativo',     'titulo' => 'Situação',  'tipo' => 'booleano', 'rotulos' => ['Ativo', 'Inativo']],
        ['campo' => 'criado_em', 'titulo' => 'Criado em', 'tipo' => 'datetime'],
    ],
];
```

| Chave | Obrigatória | Padrão | Para quê |
|---|---|---|---|
| `campo` | sim | | coluna do banco |
| `titulo` | sim | | título no cabeçalho |
| `tipo` | sim | | `texto`, `inteiro`, `decimal`, `data` (DATE), `datetime`, `booleano` ou `lista` |
| `filtro` | não | `true` | `false` deixa a coluna só para visualização (fora dos filtros) |
| `ordenar` | não | `true` | permite ordenar pela coluna |
| `busca` | não | `false` | coluna entra na pesquisa simples; só no tipo `texto` |
| `casas` | não | 2 | casas decimais do tipo `decimal` (0 a 6) |
| `rotulos` | não | `['Sim', 'Não']` | rótulos do tipo `booleano` |
| `total` | não | — | `true` em coluna `inteiro` ou `decimal` (não no `id`): o rodapé da grade mostra a soma das linhas da página, já com a pesquisa e os filtros. Ex.: `['campo' => 'valor', 'titulo' => 'Valor', 'tipo' => 'decimal', 'total' => true]` |

- **Lista branca:** o `SELECT` traz só as colunas do arquivo. Uma coluna que não está ali, como `senha_hash`, nunca sai na resposta, e filtro e ordenação também só aceitam essas colunas.
- **Por cliente:** `config/clients/<dominio>/grades/<nome>.php`, se existir, substitui o arquivo padrão. Serve, por exemplo, para esconder colunas de um cliente.
- **Validação:** erro no arquivo (tipo desconhecido, chave a mais, `busca` em coluna que não é texto...) vira 500, e o log aponta a posição, ex.: `Grade inválida em .../grades/usuarios.php, colunas[3]: tipo desconhecido 'numero'.`
- **O `id` é obrigatório e é sempre a primeira coluna** do arquivo, ex.: `['campo' => 'id', 'titulo' => 'ID', 'tipo' => 'inteiro']`. A tabela precisa ter `id`: ele desempata a ordenação (a paginação fica estável) e é usado pelos botões (`{id}`).
  - O resto da coluna é configurável como qualquer outra: título (ex.: `Código`), `filtro`, `ordenar`.
  - Sem o `id` na primeira posição, a grade dá erro 500.

### Controller

```php
public function index(Request $request): void
{
    Response::ok(Listagem::consultar('usuarios', Usuario::query(), $request, opcoes: [
        'perfil_id' => fn () => DB::select('SELECT id AS valor, nome AS rotulo FROM perfis ORDER BY nome'),
    ]));
}
```

- O controller informa só a consulta base e as `opcoes` de cada coluna do tipo `lista`: uma função que devolve `[['valor' => .., 'rotulo' => ..]]`. Uma coluna `lista` sem opções é erro de programação (500).
- As opções só são consultadas quando a tela pede a definição.
- Para restringir os registros (ex.: só os do usuário), aplique o `where` na consulta base: `Pedido::where('usuario_id', $id)`.
- Sem regra de negócio, o controller chama o `Listagem` direto, sem service.

#### Botões (`acoes` e `topo`)

```php
Listagem::consultar('usuarios', Usuario::query(), $request, opcoes: [...],
    topo: [
        ['acao' => 'novo', 'rotulo' => 'Novo usuário', 'formulario' => '/usuarios/novo'],
    ],
    acoes: [
        ['acao' => 'editar', 'rotulo' => 'Editar', 'icone' => 'editar', 'formulario' => '/usuarios/{id}'],  // abre como tela
        // ['acao' => 'editar', ..., 'formulario' => '/usuarios/{id}', 'modo' => 'modal'],                   // abre por cima
        // ['acao' => 'excluir', 'rotulo' => 'Excluir', 'icone' => '...', 'api' => 'DELETE /produtos/{id}',
        //  'confirmar' => 'Excluir {nome}?', 'se' => ['ativo' => 1]],
    ],
);
```

**Grupo (dropdown).** Em `acoes` ou `topo`, um item com `itens` vira um botão que abre uma lista de botões:

```php
acoes: [
    ['acao' => 'editar', 'rotulo' => 'Editar', 'icone' => 'editar', 'formulario' => '/produtos/{id}'],
    ['acao' => 'mais', 'rotulo' => 'Mais ações', 'icone' => 'mais', 'itens' => [          // ⋮
        ['acao' => 'excluir', 'rotulo' => 'Excluir', 'api' => 'DELETE /produtos/{id}', 'confirmar' => 'Excluir {nome}?'],
        ['acao' => 'ver', 'rotulo' => 'Ver detalhes', 'icone' => 'documento', 'formulario' => '/produtos/{id}', 'modo' => 'modal'],
    ]],
],
topo: [
    ['acao' => 'novo', 'rotulo' => 'Novo produto', 'formulario' => '/produtos/novo'],
    ['acao' => 'exportar', 'rotulo' => 'Exportar', 'itens' => [ /* botões */ ]],          // "Exportar ▾"
],
```

- O grupo aceita só `acao`, `rotulo`, `icone` e `itens`. Na linha, `icone` é obrigatório (é o gatilho, ex.: `mais` = ⋮). No topo, `icone` é proibido: o gatilho é o `rotulo` com ▾.
- `itens` é uma lista não vazia de botões comuns (tabela abaixo), sem grupo dentro de grupo. Na lista, cada item mostra o `rotulo` e, se houver, o `icone` (opcional nos itens).
- O `se` vale por item. Um grupo que fica sem itens visíveis numa linha não aparece nela.
- Cada controller escolhe o que fica solto e o que vai no grupo, e pode ter mais de um grupo.

- `acoes`: botões por linha. Aparecem **só como ícone**, na coluna mais à esquerda, e o `rotulo` vira a dica ao passar o mouse.
- `topo`: botões acima da grade, à direita (ex.: "Novo"), com o texto do `rotulo`. Não têm linha, então não aceitam `{campo}`, `se` nem `icone`.
- **Ações sobre um registro** (desativar, enviar e-mail, aprovar...) ficam **dentro do formulário de edição** (`acoes` do `<Formulario>`, ver [FRONTEND.md](FRONTEND.md#ações-do-registro)). Na grade, deixe só o que abre o registro (ex.: Editar).

| Chave | Obrigatória | Para quê |
|---|---|---|
| `acao` | sim | nome do botão (identifica o botão na tela) |
| `rotulo` | sim | texto do botão do topo; na linha, a dica do ícone (e o nome para leitor de tela) |
| `icone` | só na linha (opcional nos itens de um grupo) | nome do ícone em `frontend/src/components/icones.tsx`, ex.: `editar`. Para um ícone novo, acrescente o SVG lá |
| `api` | `api` **ou** `formulario` | `POST`, `PUT` ou `DELETE` + caminho. A própria `<Grade>` chama, mostra a mensagem da resposta e recarrega a página atual |
| `confirmar` | não | só com `api`: pergunta antes de executar |
| `formulario` | `api` **ou** `formulario` | caminho da tela de cadastro no frontend, ex.: `/usuarios/{id}` ou `/usuarios/novo`. O formulário precisa estar registrado em `frontend/src/cadastros.ts` ([FRONTEND.md](FRONTEND.md#telas-de-cadastro)) |
| `modo` | não | só com `formulario`: `pagina` (padrão) abre o formulário no lugar da grade, mantendo o menu; `modal` abre por cima da grade |
| `se` | não | `['campo' => valor]`: o botão só aparece nas linhas com esse valor (booleano: `1`/`0`) |

- `{campo}` em `api`, `formulario` e `confirmar` é trocado pelo valor da linha.
- Os campos usados em `{campo}` e em `se` saem do banco mesmo que a grade (do cliente) não tenha a coluna.
- Os botões vão na `definicao` (`definicao.acoes` e `definicao.topo`, com `modo` já preenchido). Erro de formato é erro de programação (500, com a posição no log), ex.: `Listagem: acoes[0]: informe 'api' (chamada à API) ou 'formulario' (tela de cadastro), um dos dois.`
- Trocar `modo` entre `pagina` e `modal` muda só o controller: não precisa de novo build.
- O botão só chama a rota ou abre a tela: a permissão e as regras (ex.: não desativar o próprio usuário) ficam na rota e no service.

### Requisição e resposta

| Parâmetro | Exemplo | Regra |
|---|---|---|
| `definicao` | `1` | primeira carga da tela: a resposta traz também a `definicao` |
| `pagina` | `2` | a partir de 1 |
| `porPagina` | `50` | 1 a 2000; padrão 20 |
| `busca` | `ana` | "contém" em qualquer coluna com `busca`; até 100 caracteres |
| `ordem` | `nome`, `-criado_em` | uma coluna com `ordenar`; `-` = decrescente. Vazios ficam sempre no fim |
| `filtros` | `[{"campo":"ativo","op":"igual","valor":"1"}]` | JSON, até 10 condições, combinadas com E; só colunas com `filtro` |

```json
{ "success": true, "data": {
    "definicao": { "ordem": "nome", "colunas": [ { "campo": "perfil_id", "titulo": "Perfil", "tipo": "lista",
                   "filtro": true, "ordenar": false, "busca": false,
                   "opcoes": [ { "valor": "1", "rotulo": "Administrador" } ] } ] },
    "items": [ ... ], "total": 42, "page": 1, "perPage": 20 } }
```

Ao abrir a tela, há **uma única requisição** (`definicao=1`) com a definição, as opções e a primeira página. Depois, paginar, filtrar e ordenar trazem só `items`, `total`, `page` e `perPage`.

### Operadores por tipo

| Tipo | Operadores | Valor |
|---|---|---|
| `texto` | `contem`, `nao_contem`, `igual`, `diferente`, `comeca` | texto, até 100 caracteres; sem diferenciar maiúsculas |
| `inteiro` | `igual`, `diferente`, `maior`, `menor`, `entre` | número inteiro, ex.: `42`; `entre` inclui os extremos |
| `decimal` | `igual`, `diferente`, `maior`, `menor`, `entre` | número com ponto, ex.: `10.5`; `entre` inclui os extremos |
| `data` | `igual`, `apartir`, `ate`, `entre` | `AAAA-MM-DD` |
| `datetime` | `igual` (o dia inteiro), `apartir`, `ate`, `entre` | `AAAA-MM-DD` |
| `booleano` | `igual` | `1` ou `0` |
| `lista` | `igual`, `diferente` | o valor da opção, ex.: id do perfil |

- `entre` usa `valor` e `valor2`.
- `nao_contem` e `diferente` também trazem as linhas em que o campo está vazio (NULL).
- Parâmetro inválido responde **422** com a mensagem. Exemplos: coluna fora da grade ou com `filtro: false`, operador de outro tipo, data ou número inválido, `porPagina` acima de 2000. Uma das mensagens: `Verifique a consulta: condição 1: campo inválido.`
- **Tipo novo:** entra em `Listagem::OPERADORES`, em `OPERADORES` de `FiltroAvancado.tsx` e em `formatar()` de `Grade.tsx`.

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
| 429 | excesso de tentativas (login, links de senha) |
| 503 | serviço externo falhou, ex.: o e-mail não saiu (o detalhe vai para o log) |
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

Na tela, a mensagem do `HttpException` aparece para o usuário. Se a falha for ao **carregar** a tela (403, 404, 500), ela vai para a página de erro do frontend, com o título tirado do status ("Não encontrado", "Sem permissão", "Erro no servidor"). Então escreva a mensagem pensando em quem vai ler: `'Este pedido foi excluído em 10/12.'` é melhor que `'Registro não encontrado.'`. Ver [FRONTEND.md](FRONTEND.md#página-de-erro).

Use try/catch só quando for **tratar** o erro de verdade, por exemplo tentar outra opção. Nunca use try/catch só para logar e responder: o `ErrorHandling` já faz isso.

## Rotas existentes

| Método | Rota | Acesso | Descrição |
|---|---|---|---|
| GET | `/api/auth/me` | pública | usuário logado (com `permissoes`, ex.: `["*"]`, e `dois_fatores`: `null`, `'email'` ou `'app'`) ou `null` |
| POST | `/api/auth/login` | pública | `{ login, senha }` → usuário, no mesmo formato do `/me`. Com a verificação em 2 etapas ligada, devolve `{ dois_fatores: 'email' \| 'app' }` e ainda não loga (e-mail: o código já foi enviado; 503 se o envio falhar). Entrar derruba a sessão do mesmo usuário em outro dispositivo |
| POST | `/api/auth/codigo` | pública | `{ codigo }` → 2ª etapa do login: usuário logado. Código errado: 422 em `codigo`; 5 erros → 429 e precisa entrar de novo; tentativa expirada (10 min) ou inexistente → 400 |
| POST | `/api/auth/codigo/reenviar` | pública | novo código por e-mail para o login pendente (até 3) |
| POST | `/api/auth/logout` | logado | encerra a sessão |
| POST | `/api/auth/esqueci-senha` | pública | `{ email }` → envia o link de nova senha (resposta igual exista ou não o e-mail) |
| POST | `/api/auth/redefinir-senha` | pública | `{ token, senha }` → troca a senha (mínimo 8 caracteres) |
| GET | `/api/menu` | logado | menu lateral (`config/menu.php` ou o do cliente), só com os itens que o usuário pode ver |
| GET | `/api/home` | logado | dados da tela inicial |
| PUT | `/api/perfil` | logado | `{ nome, email }` do próprio usuário → usuário, no mesmo formato do `/me`. E-mail opcional (vazio = sem e-mail), único no sistema e gravado em minúsculas; não pode ficar vazio com a verificação por e-mail ligada. Login e perfil só mudam por `/api/usuarios` |
| PUT | `/api/perfil/senha` | logado | `{ senha_atual, senha }` → troca a própria senha (mínimo 8 caracteres, diferente da atual). Senha atual errada: 422 em `senha_atual`; 5 erros em 15 min → 429. Invalida os links de "definir senha" pendentes, renova a sessão e derruba as dos outros dispositivos |
| POST | `/api/perfil/dois-fatores` | logado | `{ metodo: 'email' \| 'app', senha_atual }` → 1º passo para ligar a verificação em 2 etapas. App: `{ segredo, uri }` (a `uri` `otpauth://` vira o QR code); e-mail: `{ email }`, com o código enviado. Senha conferida como em `/perfil/senha` |
| POST | `/api/perfil/dois-fatores/confirmar` | logado | `{ codigo }` → liga a verificação; devolve o usuário (`dois_fatores` preenchido). Mesmos limites do `/auth/codigo` |
| PUT | `/api/perfil/dois-fatores/desligar` | logado | `{ senha_atual }` → desliga; devolve o usuário |
| GET | `/api/usuarios` | `usuarios` | listagem de usuários ([Listagens](#listagens), grade `config/grades/usuarios.php`), com o botão Editar (Enviar link, Desativar e Ativar ficam no formulário) |
| GET | `/api/usuarios/perfis` | `usuarios` | `[{ id, nome }]` para o campo Perfil do formulário |
| GET | `/api/usuarios/{id}` | `usuarios` | um usuário (sem a senha) |
| POST | `/api/usuarios` | `usuarios` | `{ nome, login, email, perfil_id }` → cria **sem senha** e envia o link para definir a senha. E-mail obrigatório e único (gravado em minúsculas). Se o e-mail não sair, o usuário é criado assim mesmo e a mensagem avisa |
| PUT | `/api/usuarios/{id}` | `usuarios` | `{ nome, login, email, perfil_id }`. Login e e-mail únicos (sem diferenciar maiúsculas). Ninguém muda o próprio perfil |
| PUT | `/api/usuarios/{id}/desativar` | `usuarios` | bloqueia o login, e a sessão aberta cai na próxima requisição. Ninguém desativa a si mesmo |
| PUT | `/api/usuarios/{id}/ativar` | `usuarios` | libera o acesso de novo |
| PUT | `/api/usuarios/{id}/desligar-dois-fatores` | `usuarios` | desliga a verificação em 2 etapas do usuário (perdeu o celular ou o e-mail): ele volta a entrar só com a senha |
| POST | `/api/usuarios/{id}/enviar-link` | `usuarios` | envia o link de "definir senha" (usuário ativo e com e-mail; até 3 em 15 min; 503 se o e-mail falhar) |
| GET | `/api/auditoria` | `auditoria` | listagem da auditoria ([Listagens](#listagens), grade `config/grades/auditoria.php`), com o botão Detalhes. Ver [AUDITORIA.md](AUDITORIA.md) |
| GET | `/api/auditoria/{id}` | `auditoria` | um registro com `valores` (`[{ campo, titulo, de, para, mudou }]`), `historico` (a vida do registro: todos os eventos da mesma tabela e id) e `mesma_operacao` (o que foi gravado na mesma requisição). Não há rota para alterar ou apagar |
