# Estrutura MVC

Estrutura base para montar sistemas web rápidos, simples e seguros.
Um único projeto entrega:

- **API em PHP** (`/api/*`), que responde sempre em JSON;
- **frontend em React** (TypeScript + Vite), que consome a API e renderiza as telas.

O Apache serve os dois do mesmo lugar: o que começa com `/api` vai para o PHP e todo o resto vai para o React.

## Stack

| Camada | Tecnologia |
|---|---|
| Backend | PHP 8.4+, PDO, sem framework |
| Banco | SQLite para começar (sem servidor); MySQL/MariaDB ou PostgreSQL em produção (escolhido no `.env` de cada domínio) |
| Frontend | React 18, TypeScript, Vite, react-router, axios |
| Estilo | CSS próprio com variáveis (sem biblioteca de UI) |
| Servidor | Apache com `mod_rewrite` |

## O que já vem pronto

- Roteador com parâmetros (`/api/usuarios/{id}`) e middlewares por rota.
- Login funcional:
  - sessão PHP com cookie seguro;
  - proteção CSRF;
  - senhas com `password_hash`;
  - limite de tentativas.
- ORM simples (query builder + models) e SQL cru, os dois passando pelo mesmo ponto.
- Respostas JSON padronizadas, com tratamento de erros centralizado (controllers sem try/catch).
- Auditoria de inclusões, alterações e exclusões (também virtuais), com DE → PARA, tela de consulta e banco próprio opcional.
- Página de erro única no frontend (endereço inexistente, tela que não carregou, demora, sem rede), com a mensagem do `HttpException`.
- Logs diários em arquivo, com id da requisição e mascaramento de senhas.
- Tela de login, home e perfil, com menu lateral recolhível e menu do usuário (avatar) no topo.
- Sessão única por usuário e verificação em 2 etapas opcional (código por e-mail ou app autenticador).
- Vários clientes com o mesmo código: cada domínio tem o seu `.env` em `config/clients/<dominio>/`, com o seu próprio banco.

## Primeiros passos

**Requisitos:** PHP 8.4+ (extensões `mbstring`, `session`, `pdo`) com `pdo_sqlite` (ou `pdo_mysql`/`pdo_pgsql`), Composer, Node 18+ e Apache com `mod_rewrite`.

### Começo rápido (sem banco)

1. **Configuração do domínio e autoload.** O sistema escolhe a configuração pelo domínio acessado. Crie uma pasta com o nome do domínio (sem porta) e copie o modelo para ela. O modelo já usa SQLite. Este projeto não tem dependências externas no composer.
   ```bash
   mkdir -p config/clients/localhost
   cp config/.env.example config/clients/localhost/.env
   composer install
   ```
2. **Entre com `admin` / `admin`.** No primeiro acesso, o banco é criado sozinho em `database/sqlite/localhost.sqlite`, já com esse usuário. A pasta `database/sqlite/` precisa ter permissão de escrita para o servidor web.

### Usando MySQL/MariaDB ou PostgreSQL

1. No `.env` do domínio, troque `DB_DRIVER` para `mysql` ou `pgsql` e preencha `DB_DATABASE`, `DB_HOST`, `DB_PORT`, `DB_USERNAME` e `DB_PASSWORD`.
2. Crie as tabelas: `APP_HOST=sistema.cliente.com.br php scripts/migrar.php` (ver [docs/BANCO-DE-DADOS.md](docs/BANCO-DE-DADOS.md#scripts-sql-e-migrações)).
3. Crie o primeiro usuário. O script pede a senha:
   ```bash
   APP_HOST=sistema.cliente.com.br php scripts/criar-usuario.php admin "Administrador" admin@empresa.com
   ```

### Frontend

- **Desenvolvimento:**
  ```bash
  cd frontend
  npm install
  npm run dev        # http://localhost:5173 — /api é repassado ao PHP
  ```
- **Build para publicar:**
  ```bash
  cd frontend
  npm run build
  ```
  O build gera `public/index.html` e `public/assets/` e não apaga o `index.php`. Ele é commitado, para que o servidor de produção não precise de Node.

### Vários clientes (um domínio por cliente)

Cada domínio que aponta para o sistema precisa da sua pasta:

```
config/clients/
├── localhost/.env                   desenvolvimento
├── sistema.clientea.com.br/.env     cliente A (banco A)
└── sistema.clienteb.com.br/.env     cliente B (banco B)
```

- **Domínio sem pasta:** a API responde erro 500, e o log explica o motivo.
- **No terminal:** informe o domínio com `APP_HOST=<dominio>`.

**Subpasta ou raiz:** ajuste `VITE_BASE` em `frontend/.env`. Use `/` para publicar na raiz do domínio e `/nome-da-pasta/` para publicar em subpasta.

## Estrutura de pastas

```
config/Config.php        lê o .env do domínio acessado
config/.env.example      modelo de configuração
config/clients/<dominio>/.env   configuração de cada cliente (fora do git)
core/                    núcleo: Router, Request, Response, Session, Validator, HttpException
core/database/           DB (conexão + SQL cru), QueryBuilder, Model
core/middleware/         AuthMiddleware, CsrfMiddleware
syslog/                  SystemLog (arquivos de log) e ErrorHandling (captura de erros)
routes/api.php           todas as rotas da API
src/modules/<modulo>/    controller/, services/, models/ — só as pastas que o módulo usa
src/helpers/             funções auxiliares globais
database/<banco>/        scripts SQL por banco
scripts/                 scripts de linha de comando
public/                  index.php (API) + build do React
frontend/                código-fonte do React
docs/                    arquitetura e regras do sistema
logs/                    logs, se LOG_PATH=logs (fora do git; padrão é a pasta do Apache)
```

## Princípios: sem excesso de engenharia

Este projeto existe para ser **simples de entender e rápido de usar**. Toda mudança precisa seguir estas regras:

1. **Só existe o que é usado hoje.** Não crie arquivo, classe, função, interface ou pasta "para o futuro". Quando a necessidade aparecer, crie nesse momento.
2. **Nada de camada que só repassa chamada.** Se uma classe só chama outra sem acrescentar regra, ela não deve existir.
3. **Interface só com duas ou mais implementações reais.** Com uma implementação, use a classe direto.
4. **Função simples antes de padrão de projeto.** Factory, repository, DI container, eventos e afins só entram se resolverem um problema concreto que o código simples não resolve.
5. **Um lugar para cada coisa.** Banco em `core/database`, rotas em `routes/api.php`, regra de negócio em `services`, funções auxiliares em `src/helpers`. Não duplique.
6. **Código morto sai no mesmo commit.** Removeu um uso? Remova também a função, o import e o arquivo que ficaram sem uso.
7. **Módulo com só as pastas que usa.** Um módulo sem regra de negócio não precisa de `services/`; um sem tabela não precisa de `models/`.
8. **Sem dependência por conveniência.** Biblioteca nova (composer ou npm) só quando fazer à mão for claramente pior.
9. **Nomes claros em vez de comentários longos.** Comente o *porquê* quando não for óbvio; o *o quê* o código já mostra.

Antes de abrir um PR, faça a pergunta: *"dá para fazer isso com menos arquivos e menos código, sem perder clareza ou segurança?"*

## Documentação

| Documento | Assunto |
|---|---|
| [docs/ARQUITETURA.md](docs/ARQUITETURA.md) | ciclo da requisição, camadas, pastas |
| [docs/API.md](docs/API.md) | rotas, middlewares, formato das respostas, erros |
| [docs/BANCO-DE-DADOS.md](docs/BANCO-DE-DADOS.md) | ORM, SQL cru, transações, MySQL x PostgreSQL, migrações |
| [docs/SEGURANCA.md](docs/SEGURANCA.md) | sessão, CSRF, senhas, regras obrigatórias |
| [docs/LOGS.md](docs/LOGS.md) | níveis, funções de log, formato dos arquivos |
| [docs/AUDITORIA.md](docs/AUDITORIA.md) | quem alterou o quê: configuração, banco próprio, falhas, tela |
| [docs/FRONTEND.md](docs/FRONTEND.md) | estrutura do React, autenticação, menu, build |
| [docs/NOVO-MODULO.md](docs/NOVO-MODULO.md) | passo a passo para criar um módulo (back + front) |
| [docs/ROADMAP.md](docs/ROADMAP.md) | propostas de novas features, por fase, com checklist |
