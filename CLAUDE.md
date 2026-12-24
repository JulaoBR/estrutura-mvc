# CLAUDE.md

Estrutura base de sistemas web: API PHP (JSON) em `/api/*` + SPA React (TS + Vite) no mesmo projeto. Detalhes em [README.md](README.md) e [docs/](docs/).

## Regra principal: sem excesso de engenharia

- Não crie arquivo, classe, função, interface ou pasta sem uso real **agora**.
- Não crie camadas que só repassam chamadas. Interface só com 2+ implementações reais.
- Prefira função simples a padrão de projeto. Não adicione dependência (composer/npm) sem necessidade clara.
- Remova código morto (funções, imports, arquivos sem uso) no mesmo trabalho.
- Antes de terminar, revise: dá para fazer com menos arquivos/código sem perder clareza ou segurança?

## Convenções do backend

- Fluxo: `routes/api.php` → middlewares → `Controller` → `Service` (regra de negócio) → `Model`/`DB`.
- Controller: lê a entrada (`Validator::validate`), chama o service, responde com `Response::ok()`. **Sem try/catch.**
- Erros esperados: `throw new HttpException('mensagem', status, errors)`. O `ErrorHandling` converte em JSON.
- Banco: **somente** via `core/database` (`Model`, `DB::table()`, `DB::select()`...). Nunca `new PDO` fora de `DB.php`. Nunca concatenar valores em SQL; sempre parâmetros.
- O SQL precisa funcionar em SQLite, MySQL **e** PostgreSQL; quando não der, use `DB::driver()` e documente. Scripts de estrutura em `database/{sqlite,mysql,pgsql}/`, mesmo nome nos três; nunca edite um script já aplicado, crie outro.
- Configuração por domínio: `config/clients/<dominio>/.env` (modelo em `config/.env.example`), lida por `Config::get()`. O domínio vem do Host; no terminal, de `APP_HOST`.
- Sem banco configurado: `DB_DRIVER=sqlite` cria `database/sqlite/<dominio>.sqlite` sozinho, com o usuário admin/admin.
- Rotas exigem login por padrão; rota pública passa `[]` explicitamente. Mutações sempre passam pelo CSRF.
- Rota de módulo restrito: `['auth', 'permissao:<nome>']` (`*` no perfil = tudo). No menu, `'permissao'` só esconde; a proteção é a rota. Em service: `AuthService::pode('<nome>')`.
- IP do cliente: sempre `Request::ip()` (trata proxy via `TRUSTED_PROXIES`), nunca `$_SERVER['REMOTE_ADDR']`.
- E-mail: somente via `core\Mail::send()` (SMTP do `.env`).
- Auditoria: tabelas listadas em `config/auditoria.php` são auditadas sozinhas pelo `QueryBuilder`/`Model` (senhas e tokens em `ignorar`/`ocultar`). Nelas, nunca grave com SQL cru (`DB::execute`), que não é auditado. Outra conexão: `DB::em('auditoria', fn () => ...)`. Ver `docs/AUDITORIA.md`.
- Logs: `sys_info()`, `sys_log()`, `sys_security()`, `log_exception()`. Nunca logar senha ou token.
- Namespaces em minúsculas seguindo as pastas (`src\modules\auth\services`). Módulos em `src/modules/<modulo>/{controller,services,models}`, só com as pastas usadas.
- Textos para o usuário em português.

## Convenções do frontend

- Chamadas à API só por `get`/`post`/`put`/`del` de `frontend/src/api.ts` (já tratam CSRF, 401 e o formato `{success,data}`). `post`/`put`/`del` devolvem `{ dados, mensagem }`.
- Erro para o usuário: `mensagemErro(erro)`; erros por campo (422): `errosDosCampos(erro)`. Sucesso: `avisar(mensagem)` (`components/Aviso.tsx`).
- Janela: `components/Modal.tsx`; pergunta antes de agir: `components/Confirmar.tsx`. Não crie outros.
- Tela que não carregou: `.catch(falhou)` com `useFalhaNaTela()` (`components/PaginaErro.tsx`), que mostra a página de erro com a mensagem do `HttpException`. Não crie outras telas de erro.
- Estado de login: `useAuth()`. Estilo: classes em `styles.css` usando as variáveis CSS; sem biblioteca de UI.
- Telas organizadas por módulo, como no backend: `src/modules/<modulo>/` (ex.: `modules/auth/Login.tsx`). Compartilhado entre módulos fica em `src/components/`.
- Listagem: colunas em `config/grades/<nome>.php` + `Listagem::consultar('<nome>', ...)` no controller + `<Grade url>` no frontend; não crie paginação/busca/ordenação próprias. Botões: `topo` (texto) e `acoes` (só ícone, `'icone'` obrigatório, na coluna à esquerda) no `Listagem::consultar()`; soltos ou em grupo (item com `'itens'` = dropdown) (com `api`, a Grade chama a rota; com `formulario`, abre o cadastro). Toda grade começa pela coluna `id`, declarada no arquivo da grade (obrigatória).
- Cadastro (criar/editar): `Form<Nome>.tsx` com `Formulario`/`Campo`/`useDados` (`components/Formulario.tsx`), registrado em `src/cadastros.ts`. Tela ou modal é o `'modo'` do botão no controller (`pagina` padrão). Modelo: `modules/usuarios/FormUsuario.tsx`. Não crie formulário fora desse padrão. Ações sobre o registro (desativar, enviar e-mail...) ficam no rodapé do formulário (`acoes` do `<Formulario>`), não na grade.
- Nova tela: arquivo no módulo, rota em `App.tsx`, item no menu em `config/menu.php` (backend; o frontend só renderiza o que vem de `GET /api/menu`).

## Comandos

- PHP no ambiente dev: `docker exec -w /var/www/html/estrutura-mvc dev-php <comando>` (ex.: `composer install`, `php -l arquivo.php`).
- API dev: `http://127.0.0.1:8083/estrutura-mvc/api/...`
- Frontend: `cd frontend && npm run dev` (dev) / `npm run build` (gera `public/index.html` + `public/assets/`, commitados).
- Aplicar scripts SQL pendentes: `php scripts/migrar.php` (todos os domínios; também os de `database/auditoria/`) ou `APP_HOST=<dominio> php scripts/migrar.php`.
- Reenviar a auditoria que ficou no arquivo (banco de auditoria esteve fora): `APP_HOST=<dominio> php scripts/auditoria-pendentes.php`.
- Novo usuário: pela tela `/usuarios` ou, sem acesso à tela (primeiro admin), `APP_HOST=<dominio> php scripts/criar-usuario.php <login> "<nome>" [email]`.
- Testar a API com outro domínio: `curl -H 'Host: localhost' http://127.0.0.1:8083/estrutura-mvc/api/auth/me`.

## Documentação

Ao mudar arquitetura, regras ou convenções, atualize o documento correspondente em `docs/` no mesmo trabalho.
