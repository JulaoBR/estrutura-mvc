# Arquitetura

## Visão geral

```
Navegador
   │
   ├── /api/*  ──► public/index.php ──► Router ──► Middlewares ──► Controller ──► Service ──► Model / DB ──► Banco
   │                                                                   │
   │                                                          Response::ok() / HttpException
   │
   └── resto   ──► public/index.html + assets/ (React) — servido direto pelo Apache
```

Um único projeto, publicado em um único lugar:

- O `.htaccess` da raiz manda tudo para `public/`. O restante (`.env`, `logs/`, `src/`...) nunca fica acessível pela web.
- `public/.htaccess` decide para onde vai cada requisição:
  - `/api/...` vai para o `index.php`;
  - um arquivo que existe (assets) é servido direto;
  - qualquer outra rota vai para o `index.html`, e o React cuida da navegação.

## Ciclo de uma requisição da API

1. **`public/index.php`**
   - carrega o autoload do composer, que também inclui `syslog/` e `src/helpers/`;
   - registra o `ErrorHandling`;
   - envia os headers de segurança;
   - inicia a sessão (`Session::start()`);
   - carrega `routes/api.php` e chama `$router->dispatch()`.
2. **`Router`** encontra a rota pelo método e pelo caminho e preenche `$request->params` com os parâmetros (`{id}`).
3. **Middlewares** da rota rodam em ordem: `csrf` (automático em POST/PUT/PATCH/DELETE), depois `auth` (padrão) e os demais. Para barrar a requisição, um middleware lança `HttpException`.
4. **Controller** valida a entrada, chama o service e responde com `Response::ok()`.
5. **Service** concentra a regra de negócio e usa `Model`/`DB` para acessar o banco.
6. **Erros:** qualquer exceção sobe até o `ErrorHandling`.
   - `HttpException` vira uma resposta com o status dela.
   - Qualquer outra exceção é gravada no log e vira um 500 genérico.

## Camadas e responsabilidades

| Camada | Onde | Faz | Não faz |
|---|---|---|---|
| Rotas | `routes/api.php` | liga URL → controller + middlewares | regra de negócio |
| Middleware | `core/middleware/` | barra ou libera a requisição (login, CSRF, permissão) | acessar dados do módulo |
| Controller | `src/modules/*/controller/` | valida a entrada, chama o service, monta a resposta | SQL, try/catch |
| Service | `src/modules/*/services/` | regra de negócio, transações, decisões | ler `$_POST`, responder HTTP |
| Model | `src/modules/*/models/` | define tabela, colunas devolvidas e colunas graváveis | regra de negócio |
| DB / QueryBuilder | `core/database/` | único acesso ao banco | — |

Um módulo simples pode ir do controller direto ao model, sem service. **Crie o service quando houver regra de negócio**, não por padrão.

## Núcleo (`core/`)

| Arquivo | Papel |
|---|---|
| `Router.php` | registra rotas (`get/post/put/patch/delete`), executa middlewares, devolve 404/405 |
| `Request.php` | método, caminho, query string, corpo (JSON ou formulário), headers, IP |
| `Response.php` | `ok()` e `error()` no formato padrão da API |
| `HttpException.php` | erro esperado com status HTTP e erros por campo |
| `Session.php` | sessão segura, regeneração de id, token CSRF |
| `Validator.php` | valida a entrada e devolve só os campos declarados |
| `Listagem.php` | padrão de toda listagem: paginação, pesquisa simples, condições e ordenação (ver [API.md](API.md#listagens)) |
| `Mail.php` | envio de e-mail por SMTP (PHPMailer), configurado pelo `MAIL_*` do `.env` |
| `Auditoria.php` | auditoria das tabelas de `config/auditoria.php`, chamada pelo `QueryBuilder`; grava no fim da requisição, com arquivo de reserva (ver [AUDITORIA.md](AUDITORIA.md)) |
| `database/DB.php` | conexões PDO (SQLite/MySQL/PostgreSQL; a principal e a `auditoria`, `DB::em()`), SQL cru, transações, migrações |
| `database/QueryBuilder.php` | consultas montadas com bind em todos os valores |
| `database/Model.php` | base dos models |

## Configuração

- **Backend:** um `.env` por domínio, em `config/clients/<dominio>/.env`, lido por `config\Config::get('CHAVE', padrao)`. Valores `true`/`false` viram booleanos. O modelo fica em `config/.env.example`.
  - **Origem do domínio:** na web, vem do header `Host`, sem porta e em minúsculas; no terminal, vem de `APP_HOST`.
  - **Mesmo código, vários clientes:** cada domínio aponta para o seu banco. Com SQLite, cada domínio tem o seu arquivo.
  - **Domínio sem pasta:** a API responde 500, e o log explica o motivo.
- **Menu:** `config/menu.php`, ou `config/clients/<dominio>/menu.php` para um cliente com menu próprio. Ver [FRONTEND.md](FRONTEND.md#itens-do-menu-configmenuphp).
- **Auditoria:** `config/auditoria.php`, ou `config/clients/<dominio>/auditoria.php` (substitui o padrão inteiro). Ver [AUDITORIA.md](AUDITORIA.md).
- **Grades (listagens):** `config/grades/<nome>.php`, ou `config/clients/<dominio>/grades/<nome>.php` para um cliente com colunas próprias. Ver [API.md](API.md#listagens).
- Arquivos que um cliente pode substituir são lidos por `Config::arquivo('menu.php')`: o do cliente, se existir, ou o padrão.
- **Frontend:** `frontend/.env`, com as variáveis `VITE_*`. São públicas: tudo nesse arquivo vai para o navegador.

## Decisões

- **Sem framework PHP:** o núcleo tem poucos arquivos e é fácil de ler inteiro.
- **Controllers sem try/catch:** um tratamento central evita o mesmo bloco repetido em cada ação.
- **Models devolvem arrays:** saída previsível e direta para `json_encode`, sem objetos de entidade.
- **Sessão em vez de JWT:** frontend e API ficam na mesma origem, e a sessão com cookie httponly é mais simples e segura.
- **Build do React commitado:** o servidor de produção não precisa ter Node.
