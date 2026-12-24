# Roadmap de features

Propostas de novas features para a estrutura, em ordem de prioridade. Marque `[x]` quando um item for concluído e atualize a documentação correspondente no mesmo trabalho.

A ordem segue dois critérios:

1. primeiro, o que **destrava o resto**;
2. depois, o que todo sistema vai precisar para ter governança: **quem pode fazer o quê** e **quem mudou o quê**.

Vale para todos os itens a regra do projeto: nada é criado sem uso real (ver [CLAUDE.md](../CLAUDE.md)).

## Ponto de partida

**O que a estrutura já tem:**

- Login com CSRF, limite de tentativas e recuperação de senha por e-mail.
- Vários clientes com o mesmo código, um por domínio.
- Logs configuráveis.
- Migrações: `php scripts/migrar.php` aplica os scripts SQL pendentes em todos os bancos.
- Menu de até 3 níveis vindo do backend, com pesquisa.
- Menu do usuário e Meu perfil (abas Informações e Segurança): o próprio usuário altera nome, e-mail, senha e a verificação em 2 etapas.
- Sessão única: entrar em outro dispositivo derruba a sessão anterior. Trocar a senha derruba os outros dispositivos.
- Verificação em 2 etapas opcional, por e-mail ou app autenticador (TOTP), que o administrador pode desligar.
- E-mail único entre os usuários.
- Perfis e permissões: middleware `permissao:<nome>` nas rotas e filtro do menu.
- Listagem padrão (`Listagem::consultar()` + `<Grade>`): busca, condições, ordenação, até 2000 linhas por página e botões por linha.
- Cadastro de usuários na tela: criar, editar, ativar, desativar e enviar o link de "definir senha".
- Padrão de telas de cadastro (`components/Formulario.tsx` + `src/cadastros.ts`): o formulário abre como tela ou modal, conforme o botão no controller.
- Componentes `Modal`, `Confirmar` e `avisar()`; `get`, `post`, `put` e `del` no `api.ts`.
- Notificações no frontend, ainda com dados de exemplo.
- Página de erro única: endereço inexistente, tela que não carregou (com a mensagem do backend) e erro de programação.
- Auditoria de inclusões, alterações e exclusões (também virtuais), com DE → PARA, banco próprio opcional e plano B em arquivo.

**O que falta:**

- Não há testes automatizados.
- Notificações e dados da empresa ainda não têm backend.

---

## Fase 1: fundação

Estes itens destravam os das fases seguintes.

### [x] 1. Migrações automáticas

**Por quê:** hoje, cada script novo (`002_...sql`, `003_...sql`) precisa ser aplicado à mão no banco de cada cliente. É fácil esquecer algum.

**Como:**

- Criar a tabela `migracoes`, com o nome do script e a data em que foi aplicado.
- Criar o comando `php scripts/migrar.php`:
  - roda os scripts pendentes de `database/<driver>/` no banco de cada domínio em `config/clients/*`;
  - com `APP_HOST=<dominio>`, roda só para aquele domínio.
- Um banco SQLite novo continua sendo criado sozinho, já registrando os scripts como aplicados.
- Reaproveitar `DB::driver()`, `DB::transaction()` e o laço de scripts que já existe em `DB::sqlite()` (`core/database/DB.php`).

**Pronto quando:** rodar `migrar.php` duas vezes seguidas e a segunda vez não aplicar nada.

### [x] 2. Perfis e permissões

**Por quê:** hoje qualquer usuário logado faz tudo. É a base para administrar usuários, editar os dados da empresa e esconder itens do menu.

**Como:**

- **Banco:**
  - tabela `perfis`;
  - tabela `perfil_permissoes` (`perfil_id`, `permissao`);
  - coluna `usuarios.perfil_id`;
  - perfil inicial "Administrador", com a permissão `*` (tudo).
- **API:** middleware de permissão nas rotas: `['auth', 'permissao:usuarios']`. O `core/Router.php` precisa de um ajuste pequeno para aceitar parâmetro no middleware.
- **Menu:** chave `'permissao'` nos itens de `config/menu.php`. O `MenuService` remove o que o usuário não pode ver, e um grupo que ficar vazio some junto.
- **Frontend:** `/api/auth/me` passa a devolver `permissoes`. O hook `usePermissao()` ficou para o item 3, junto com o primeiro botão que vai usá-lo.

> Esconder do menu não é proteger. A proteção de verdade é o middleware na rota da API.

### 3. Tela de usuários (cadastro completo)

**Por quê:** criar e gerenciar usuários sem terminal. Também é o primeiro cadastro completo do sistema e vira o modelo para os próximos.

#### [x] 3a. Listagem padrão + consulta de usuários

- Colunas em `config/grades/<nome>.php`, que um cliente pode substituir. Cada coluna tem tipo (texto, inteiro, decimal, data, datetime, booleano, lista) e marcas de filtro, ordenação e busca. O `id` é sempre a primeira coluna.
- `core/Listagem.php` no backend; `components/Grade.tsx` e `FiltroAvancado.tsx` no frontend.
- A grade tem pesquisa simples, montador de condições, ordenação e de 20 a 2000 linhas por página.
- Ao abrir a tela, uma única requisição traz a definição, as opções e os dados. Ver [API.md](API.md#listagens) e [FRONTEND.md](FRONTEND.md#grade-listagens).
- `GET /api/usuarios` com `permissao:usuarios`; tela `/usuarios` no grupo "Administração" do menu.

#### [x] 3b. Cadastro

**O que a tela faz:**

- criar e editar;
- ativar e desativar;
- escolher o perfil;
- enviar o link de "definir senha", reaproveitando o `SenhaService`.

**Como:**

- Backend em `src/modules/usuarios/` (o `UsuarioController` já existe), reaproveitando o model `Usuario` (`src/modules/auth/models/Usuario.php`) e o `Validator`.
- Junto com esta etapa, porque ela precisa, entram:
  - `put` e `del` em `frontend/src/api.ts`;
  - hook `usePermissao('usuarios')`, para esconder botões (lê `usuario.permissoes` do `useAuth()`; `*` = tudo);
  - **botões por linha na `<Grade>`**, definidos no controller e enviados na `definicao`:

    ```php
    Listagem::consultar('usuarios', Usuario::query(), $request, opcoes: [...], acoes: [
        ['acao' => 'editar', 'rotulo' => 'Editar', 'permissao' => 'usuarios'],
        ['acao' => 'desativar', 'rotulo' => 'Desativar', 'api' => 'PUT /usuarios/{id}/desativar',
         'confirmar' => 'Desativar {nome}?', 'se' => ['ativo' => 1]],
    ]);
    ```

    - O backend remove os botões cuja `permissao` o usuário não tem.
    - Um botão com `api` é executado pela própria `<Grade>`: confirmação, chamada ajax e recarga da página atual.
    - Um botão com `formulario` abre a tela de cadastro, como tela ou modal (`modo`). Ver o padrão em [FRONTEND.md](FRONTEND.md#telas-de-cadastro).
    - `se` mostra o botão só nas linhas em que o campo tem aquele valor.
  - componentes reutilizáveis em `frontend/src/components/`:
    - **Modal**;
    - **Confirmar** ("Deseja desativar?");
    - **Aviso**, a mensagem rápida "Salvo com sucesso".

**Como ficou:**

- O usuário novo nasce sem senha conhecida, e o link de "definir senha" vai para o e-mail, que por isso é obrigatório no cadastro.
- Ninguém desativa a si mesmo nem muda o próprio perfil.
- Usuário desativado perde a sessão aberta na hora: o `AuthMiddleware` confere `ativo` no banco a cada requisição.
- O formulário virou padrão de cadastro: abre no lugar da grade (`/usuarios/novo`, `/usuarios/5`), mantendo o menu, ou num modal. Quem decide é o `'modo'` do botão no controller. Cancelar e Salvar voltam para a grade com a mesma consulta, e Cancelar com alterações pergunta antes. Ver [FRONTEND.md](FRONTEND.md#telas-de-cadastro).
- Na grade, os botões por linha são só ícones, à esquerda. Enviar link, Desativar e Ativar ficam no rodapé do formulário de edição, porque são ações do registro.
- **Ficaram para quando houver uso real** o hook `usePermissao()` e a chave `permissao` nos botões. Hoje, tudo na tela exige a mesma permissão da rota (`usuarios`), então nenhum dos dois esconderia nada. Eles entram junto com a primeira tela que tiver botões com permissões diferentes.

### [x] 4. Meu perfil completo

- Trocar a senha. Pede a senha atual.
- Editar nome e e-mail.
- A foto fica para depois, junto com o upload da logo da empresa (item 8), porque o mesmo código de upload serve aos dois.

**Como ficou:** `PUT /api/perfil` e `PUT /api/perfil/senha` (módulo `src/modules/perfil/`), só com login, sem permissão. A senha atual errada conta num limite de 5 em 15 minutos. Trocar a senha invalida os links de "definir senha" pendentes e renova a sessão. As outras sessões abertas do usuário continuam: encerrá-las é o item 11. Login e perfil continuam mudando só pela tela de usuários.

### [x] 5. Página "não encontrada"

Uma tela dentro do layout, no lugar do redirecionamento para o início. Ajuda a perceber um link errado no `menu.php`.

**Como ficou:** virou a página de erro do sistema (`components/PaginaErro.tsx`). Cobre endereço inexistente, tela que não carregou (403, 404, 500, demora de 30 s, sem rede) e erro de programação, sempre no lugar do conteúdo e com "Tentar de novo". A mensagem vem do `HttpException` do controller. Se o sistema não consegue nem perguntar quem está logado, mostra "Sem conexão", em vez de mandar para o login. Ver [FRONTEND.md](FRONTEND.md#página-de-erro).

---

## Fase 2: governança e produto

### [x] 6. Auditoria

**Por quê:** números confiáveis exigem saber **quem alterou o quê e quando**.

**Como ficou** (detalhes em [AUDITORIA.md](AUDITORIA.md)):

- **Captura central:** é feita no `QueryBuilder` (`insert`/`update`/`delete`), só nas tabelas de `config/auditoria.php`, sem código nos services. Hoje, `usuarios`.
- **Tabela única `auditoria`:**
  - uma linha por registro alterado, com o DE → PARA legível (`resumo`, pesquisável) e o antes/depois em JSON;
  - o que uma requisição grava fica agrupado pela `operacao`;
  - um rollback descarta a auditoria do que foi desfeito.
- **Ações:** inclusão, alteração, exclusão (com a foto da linha), **exclusão virtual** e restauração (campo configurável por tabela).
- **Banco próprio opcional** (`AUDITORIA_DB_*`, `DB::em('auditoria', ...)`). Se ele falhar, os registros vão para um arquivo na pasta de logs, a requisição não espera mais que 2 s, uma vez por minuto, e o reenvio é automático.
- **Tela `/auditoria`** (permissão `auditoria`): grade com filtros e detalhes em modal, com o DE → PARA, a vida do registro e o que foi gravado junto.

### [ ] 7. Backend das notificações

O frontend já está pronto, e o formato esperado da API está em [FRONTEND.md](FRONTEND.md#notificações).

- Tabela `notificacoes` e rotas para listar, contar as não lidas e marcar como lida.
- Função `notificar($usuarioId, $titulo, $mensagem, $link)`, para qualquer módulo gerar notificações.
- No final, apagar `USAR_EXEMPLO` e as funções `exemplo*()` de `Notificacoes.tsx`.
- **Decisão pendente:** se abrir a lista zera o contador, ou se o número só diminui ao clicar em cada notificação.

### [ ] 8. Dados da empresa

**Por quê:** cada cliente edita nome, logo e dados da empresa numa página, sem precisar de `.env` nem de um novo build.

**Como:**

- Tabela `empresa`, com uma linha por banco (cada cliente já tem o seu banco): nome, CNPJ, e-mail, telefone, logo e cor principal.
- Upload da logo: PNG, JPG ou WebP, até 1 MB. SVG fica de fora, porque pode conter script.
  - O arquivo fica fora da `public/` e é entregue por uma rota da API.
- Rotas:
  - `GET /api/empresa`: pública, porque a tela de login precisa do nome e da logo;
  - edição exige a permissão `empresa`.
- Frontend:
  - o card de login (`TelaAcesso`) e o topo usam o nome e a logo;
  - a cor principal entra na variável `--cor-primaria`;
  - a página de edição fica em `/empresa`.
- Os e-mails passam a usar esse nome, e não o `APP_NAME` do `.env`.

### [ ] 9. Exportar para CSV

- Botão "Exportar" nas listagens.
- Feito em PHP puro, sem dependência.
- Usa `;` como separador e BOM UTF-8, para abrir direto no Excel com acentos corretos.

---

## Fase 3: qualidade e operação

### [ ] 10. Testes automatizados

- PHPUnit com SQLite em memória, cobrando:
  - `Validator`;
  - `QueryBuilder`;
  - `AuthService`;
  - `SenhaService`;
  - `MenuService`.
- Comando `composer test`.
- No frontend, a checagem de tipos do `npm run build` continua sendo suficiente por enquanto.

### [ ] 11. Segurança extra

- Headers `Content-Security-Policy` e `Strict-Transport-Security` (HSTS) em `public/index.php`.
- ~~Encerrar as sessões abertas quando a senha muda~~: feito com a sessão única (`usuarios.sessao_hash`, script 004).

### [ ] 12. Rota de status

- `GET /api/status`, pública.
- Responde se o banco está conectado e qual é a versão do sistema.
- Serve para monitoramento e alerta de sistema fora do ar.

---

## Fora do roadmap, por enquanto

Estes itens só entram se aparecer uma demanda real:

- modo escuro;
- outros idiomas;
- filas e tarefas em segundo plano;
- notificações em tempo real (WebSocket);
- uso offline (PWA).

## Ao concluir um item

1. Marque `[x]` no título do item.
2. Atualize os documentos afetados em `docs/` e o `CLAUDE.md`, se mudar alguma convenção.
3. Teste os scripts SQL nos três bancos: SQLite, MySQL e PostgreSQL.
