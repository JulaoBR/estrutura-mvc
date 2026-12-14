# Frontend

React 18 + TypeScript + Vite, em `frontend/`. O build vai para `public/`.

## Estrutura

```
frontend/
├── .env                    VITE_APP_NAME, VITE_BASE, VITE_API_TARGET (públicas)
├── index.html
├── vite.config.ts          proxy /api no dev; build em ../public
└── src/
    ├── main.tsx            BrowserRouter + AuthProvider
    ├── App.tsx             rotas: deslogado (login) x logado (layout)
    ├── api.ts              get/post, mensagemErro, tratamento de 401
    ├── styles.css          variáveis e estilos
    ├── components/         usados por mais de um módulo
    │   ├── Layout.tsx      topo (menu do usuário) + menu lateral + conteúdo
    │   ├── MenuLateral.tsx desenha o menu vindo de GET /api/menu (até 3 níveis)
    │   ├── icones.tsx      ícones do 1º nível do menu, por nome
    │   ├── useSuspenso.ts  abrir/fechar dos menus suspensos do topo
    │   ├── Grade.tsx       listagem padrão: busca, filtros, ordenação, paginação
    │   ├── FiltroAvancado.tsx  montador de condições da Grade
    │   └── Avatar.tsx      círculo com as iniciais do usuário
    └── modules/            mesmos módulos do backend (src/modules/)
        ├── auth/           AuthContext, Login, EsqueciSenha, RedefinirSenha, TelaAcesso, CampoSenha
        ├── home/           Home.tsx
        ├── notificacoes/   Notificacoes.tsx (sino no topo)
        ├── perfil/         Perfil.tsx
        └── usuarios/       Usuarios.tsx (listagem)
```

- Cada módulo é uma pasta em `src/modules/<modulo>/`, com o mesmo nome do módulo no backend quando houver API.
- Os arquivos ficam direto na pasta do módulo. Crie subpastas (ex.: `components/`) só quando o módulo tiver muitos arquivos.
- O que for usado por **mais de um** módulo vai para `src/components/`.

## Desenvolvimento e build

```bash
cd frontend
npm install
npm run dev     # http://localhost:5173
npm run build   # checa tipos (tsc), limpa public/assets/ e gera public/index.html + public/assets/
```

- **No dev**, o Vite repassa `/api` para `VITE_API_TARGET` e reescreve o path dos cookies para `/`. Assim a sessão funciona em `localhost:5173`. O Host `localhost` é mantido, então o PHP usa `config/clients/localhost/.env`.
- **No build**, `VITE_BASE` define a subpasta de publicação: `/` na raiz do domínio, `/estrutura-mvc/` em subpasta. O `BrowserRouter` e o `api.ts` usam esse mesmo valor (`import.meta.env.BASE_URL`).

## Chamando a API

```ts
import { get, post, mensagemErro } from '../api'

const produtos = await get<Produto[]>('/produtos')
const criado = await post<Produto>('/produtos', { nome, preco })

try { ... } catch (e) { setErro(mensagemErro(e)) }   // mensagem do backend, pronta para exibir
```

O que `get` e `post` já fazem:

- devolvem só o `data` da resposta;
- enviam o cookie de sessão e o header CSRF (o axios faz isso sozinho na mesma origem);
- num 401 fora de `/auth/*`, disparam o evento `sessao-expirada`, que o `AuthContext` usa para voltar ao login.

Para PUT ou DELETE, siga o mesmo padrão em `api.ts` **quando a primeira tela precisar**.

## Autenticação

O `useAuth()` devolve `{ usuario, carregando, entrar, sair }`.

- Ao abrir, chama `GET /api/auth/me`. A sessão no servidor é a fonte da verdade: nada de token no `localStorage`.
- O `App.tsx` monta conjuntos de rotas diferentes conforme o login: deslogado, só existem as telas de acesso (`/login`, `/esqueci-senha`, `/redefinir-senha`); logado, tudo fica dentro do `Layout`.

### Telas de acesso

- **`TelaAcesso`:** card centralizado usado pelas três telas. O topo do card (`.login-logo`) é a área da logo da empresa; por enquanto mostra as iniciais de `VITE_APP_NAME`.
- **`CampoSenha`:** campo de senha com botão de mostrar/ocultar (`aria-pressed`).
- **Lembrar meu login:** guarda só o login no `localStorage` (`login-lembrado`) e preenche o campo na próxima vez. A senha **nunca** é guardada pelo sistema; o gerenciador de senhas do navegador continua funcionando pelos `autocomplete`.
- **Esqueci minha senha:** `/esqueci-senha` pede o e-mail; o backend manda um link `/redefinir-senha?token=...`, que abre a tela de nova senha. Depois de salvar, volta para o login com aviso de sucesso.

## Layout

O comportamento fica em `components/Layout.tsx`.

### Menu lateral

| | Desktop (> 900px) | Mobile (≤ 900px) |
|---|---|---|
| Estado inicial | aberto (ou como o usuário deixou, salvo no `localStorage`) | fechado |
| Botão de painel (seta para recolher/abrir) | abre/fecha e empurra o conteúdo | abre por cima do conteúdo, com fundo escuro |
| Fechar | botão | botão, clique no fundo, tecla `Esc` ou navegar para outra tela |

- **Acessibilidade:** o botão tem `aria-expanded` e `aria-controls`. Com o menu fechado, os links ficam `visibility: hidden` e saem da navegação por teclado.
- **Para adicionar uma tela:** crie o arquivo no módulo (`src/modules/<modulo>/`), adicione a rota em `App.tsx` e o item em `config/menu.php`.

### Itens do menu (`config/menu.php`)

O menu é configurado **no backend** e o frontend só desenha o que recebe de `GET /api/menu`.

```php
return [
    ['rotulo' => 'Início', 'rota' => '/', 'icone' => 'casa'],
    ['rotulo' => 'Cadastros', 'icone' => 'pasta', 'itens' => [
        ['rotulo' => 'Clientes', 'rota' => '/clientes'],
        ['rotulo' => 'Produtos', 'itens' => [
            ['rotulo' => 'Lista', 'rota' => '/produtos'],
            ['rotulo' => 'Categorias', 'rota' => '/produtos/categorias'],
        ]],
    ]],
];
```

- Cada item tem `rotulo` e **ou** `rota` (link) **ou** `itens` (submenu). Até 3 níveis.
- `icone` só no 1º nível. Nomes: `casa`, `pasta`, `usuarios`, `usuario`, `grafico`, `configuracoes`, `dinheiro`, `documento`, `calendario`, `caixa`, `carrinho`, `ajuda`. Para criar outro, acrescente em `components/icones.tsx`. Nome inexistente: o item aparece sem ícone e há um aviso no console do navegador.
- **Permissão:** `'permissao' => 'usuarios'`, em qualquer nível, esconde o item (com os subitens) de quem não tem essa permissão no perfil. Um grupo que fica sem itens some junto. O filtro é feito no backend (`MenuService`), e a chave não chega ao frontend. Esconder não é proteger: a rota da API também precisa de `['auth', 'permissao:usuarios']` (ver [API.md](API.md#permissões)).
- **Menu por cliente:** se existir `config/clients/<dominio>/menu.php`, ele substitui o `config/menu.php` para aquele domínio.
- **Validação:** o `MenuService` confere a estrutura (chaves conhecidas, níveis, `rota` começando com `/`). Erro no arquivo vira resposta 500, e o log aponta o item, ex.: `menu[1].itens[0]: 'icone' só pode ser usado no 1º nível.`
- **Grupos:** abrem e fecham com clique na seta. O grupo que contém a tela atual já abre expandido e fica destacado.
- **Pesquisa:** o campo acima do menu lista só as páginas com link, cada uma com o caminho embaixo (ex.: `Financeiro › Contas a receber`). Ignora acentos, maiúsculas e caracteres especiais, e cada palavra digitada precisa aparecer no nome ou no caminho: `receber lanc` acha *Contas a receber › Lançamentos*. `Enter` abre o primeiro resultado; `Esc` limpa a pesquisa.
- **Nome do sistema no topo:** é um link para o início (`/`). O item "Início" no `menu.php` é opcional.
- O menu só cria **links**: a tela precisa existir no frontend. Uma rota sem tela cai no redirecionamento para o início.

### Menu do usuário

No canto direito do topo fica o avatar (iniciais do nome; no desktop, também o nome). Ao clicar, abre um menu com **Meu perfil** (`/perfil`) e **Sair**.

- Fecha ao clicar fora, com `Esc` (o foco volta ao botão) ou ao navegar.
- Para um novo item, adicione um `Link` com `role="menuitem"` e a classe `menu-suspenso-item` em `MenuUsuario`.
- **Foto:** hoje o avatar mostra as iniciais. Quando o usuário tiver foto, ela entra no componente `Avatar`.

### Notificações

O sino fica no topo, à esquerda do avatar (`modules/notificacoes/Notificacoes.tsx`).

- Cada vez que abre, busca a 1ª página de novo, para mostrar sempre as mais recentes. **Carregar mais** traz a próxima página e some quando não há mais.
- **Contador no sino:** número de não lidas (acima de 99 mostra `99+`; com zero, some). Atualiza ao entrar no sistema, a cada 1 minuto com a aba visível, ao voltar para a aba e ao abrir a lista. Se a consulta falhar, o número só não muda: nenhum erro aparece na tela.
- Não lidas têm um ponto e fundo destacado. Com `link`, a notificação vira um link para aquela tela.
- Fecha como o menu do usuário (`useSuspenso`): clique fora, `Esc` ou navegação. No celular, ocupa a largura da tela.
- **Backend ainda não existe:** o componente usa dados de exemplo (`USAR_EXEMPLO = true`). Ao criar a API, apague essa constante e as funções `exemplo()` e `exemploNaoLidas()`.

Contrato esperado (o mesmo formato do `paginate()` do QueryBuilder):

```
GET /api/notificacoes?pagina=1   (logado)

{ "items": [ { "id": 1, "titulo": "...", "mensagem": "...", "link": "/financeiro/pagar" | null,
               "lida": false, "criado_em": "2026-12-14 16:30:00" } ],
  "total": 23, "page": 1, "perPage": 10 }
```

Ordenado da mais recente para a mais antiga, só do usuário logado.

```
GET /api/notificacoes/nao-lidas   (logado)

{ "total": 3 }
```

Essa rota é chamada a cada minuto por usuário com a aba aberta: precisa ser um `COUNT` simples, com índice em `(usuario_id, lida)`.

## Grade (listagens)

Toda listagem usa o `<Grade>` (`components/Grade.tsx`). A tela só informa a URL da API:

```tsx
<Grade url="/usuarios" />
```

- **Colunas:** vêm do backend (`config/grades/<nome>.php`), e não do `.tsx`. Títulos, tipos, o que filtra, o que ordena e o que entra na busca estão descritos em [API.md](API.md#listagens).
- **Uma requisição ao abrir:** a primeira chamada leva `definicao=1` e recebe, de uma vez, as colunas, as opções das listas e a primeira página. As seguintes (página, filtros, ordem) trazem só os dados.
- **Formatação, pelo tipo:**

  | Tipo | Exibição |
  |---|---|
  | `decimal` | `1.234,50`, com as `casas` da coluna, alinhado à direita |
  | `data` | `DD/MM/AAAA` |
  | `datetime` | `DD/MM/AAAA HH:MM` |
  | `booleano` | os `rotulos` (padrão Sim/Não) |
  | `lista` | o rótulo da opção |

  Vazio aparece como `—`.
- **Pesquisa simples:** o campo do topo busca nas colunas com `busca: true`, 400 ms depois da última tecla. Se nenhuma coluna tem `busca`, o campo não aparece.
- **Filtros:** o botão abre o montador de condições (`FiltroAvancado.tsx`):
  - só oferece as colunas com `filtro: true`;
  - cada linha tem *campo + operador + valor*, e as linhas são combinadas com E;
  - o operador e o campo de valor mudam conforme o tipo: texto, número, calendário, Sim/Não, lista;
  - só valem depois de "Aplicar";
  - uma linha sem valor é ignorada.
- **Ordenação:** clique no título de uma coluna com `ordenar: true` (▲ crescente, ▼ decrescente). Vazios ficam sempre no fim.
- **Paginação:** 20, 50, 100, 500, 1000 ou 2000 linhas por página.
- **Estado na URL:** `?pagina=2&porPagina=50&ordem=-nome&busca=ana&filtros=[...]`.
  - Recarregar a página, voltar no navegador e compartilhar o link mantêm a consulta.
  - Se o link tiver uma consulta que não vale mais (ex.: coluna removida da grade), a tela mostra o erro com o botão "Limpar a consulta".
- Mudar a busca, os filtros, a ordem ou o tamanho da página volta para a página 1.
- Como o estado fica na URL, use uma `<Grade>` por tela.

## Estilo

- CSS próprio em `styles.css`, sem biblioteca de UI.
- Cores, raio, sombra e medidas ficam nas variáveis do `:root`. Para mudar a identidade visual, mude as variáveis.
- Classes reutilizáveis: `card`, `campo`, `btn-primario`, `btn-icone`, `link-botao`, `avatar`, `alerta-erro`, `alerta-sucesso`, `link`, `campo-check`, `texto-suave`, `grade-cards`, `btn-secundario`.
- Crie uma classe nova só quando nenhuma existente servir.
