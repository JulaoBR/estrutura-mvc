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
    ├── cadastros.ts        registro dos formulários de cadastro (gera as rotas /<rota>/novo e /<rota>/:id)
    ├── api.ts              get/post/put/del, mensagemErro, errosDosCampos, tratamento de 401
    ├── styles.css          variáveis e estilos
    ├── components/         usados por mais de um módulo
    │   ├── Layout.tsx      topo (menu do usuário) + menu lateral + conteúdo
    │   ├── MenuLateral.tsx desenha o menu vindo de GET /api/menu (até 3 níveis)
    │   ├── icones.tsx      ícones por nome: 1º nível do menu e botões da grade
    │   ├── useSuspenso.ts  abrir/fechar dos menus suspensos do topo
    │   ├── Grade.tsx       listagem padrão: busca, filtros, ordenação, paginação
    │   ├── FiltroAvancado.tsx  montador de condições da Grade
    │   ├── Formulario.tsx  padrão de cadastro: AbrirFormulario, TelaFormulario, Formulario, Campo, useDados
    │   ├── Modal.tsx       janela sobre a tela (<dialog>)
    │   ├── Confirmar.tsx   "Deseja desativar?", em cima do Modal
    │   ├── Aviso.tsx       avisar('Salvo.'): mensagem rápida no canto; <Avisos /> no Layout
    │   ├── PaginaErro.tsx  página de erro: não encontrada, tela que não carregou, erro de programação
    │   └── Avatar.tsx      círculo com as iniciais do usuário
    └── modules/            mesmos módulos do backend (src/modules/)
        ├── auditoria/      Auditoria.tsx (grade), DetalheAuditoria.tsx (detalhes em modal, somente leitura)
        ├── auth/           AuthContext, Login, VerificarCodigo, EsqueciSenha, RedefinirSenha, TelaAcesso, CampoSenha
        ├── home/           Home.tsx
        ├── notificacoes/   Notificacoes.tsx (sino no topo)
        ├── perfil/         Perfil.tsx
        └── usuarios/       Usuarios.tsx (listagem), FormUsuario.tsx (criar/editar)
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
import { get, post, put, del, mensagemErro, errosDosCampos } from '../api'

const produtos = await get<Produto[]>('/produtos')                     // só o data
const { dados, mensagem } = await post<Produto>('/produtos', { nome })  // data + message
await put(`/produtos/${id}`, { nome })
await del(`/produtos/${id}`)

try { ... } catch (e) {
  setErro(mensagemErro(e))       // mensagem do backend, pronta para exibir
  setErros(errosDosCampos(e))    // 422: { campo: 'mensagem' }, para mostrar embaixo de cada campo
}
```

- `get` devolve só o `data` da resposta.
- `post`, `put` e `del` devolvem `{ dados, mensagem }`: a `mensagem` do backend ("Usuário salvo.") vai direto para o `avisar()`.
- Todos enviam o cookie de sessão e o header CSRF (o axios faz isso sozinho na mesma origem).
- Num 401 fora de `/auth/*`, disparam o evento `sessao-expirada`, que o `AuthContext` usa para voltar ao login.
- Sem resposta em 30 s (`timeout` do axios), a chamada falha. O `mensagemErro()` devolve "O servidor demorou para responder"; sem rede, "Não foi possível conectar ao servidor".

## Autenticação

O `useAuth()` devolve `{ usuario, carregando, falha, saida, entrar, confirmarCodigo, sair, atualizar }`.

- `entrar(login, senha)` devolve `null` quando já logou, ou `'email'`/`'app'` quando a verificação em 2 etapas está ligada: aí o `Login` vai para `/login/codigo` (`VerificarCodigo.tsx`), que termina com `confirmarCodigo(codigo)`.
- `saida`: por que a sessão caiu. Um 401 fora de `/auth/*` dispara o evento `sessao-expirada` com a mensagem do backend (ex.: "Sua conta foi acessada em outro dispositivo..."); o contexto limpa o usuário e o `Login` mostra a mensagem. Como a sessão é única, isso acontece na próxima ação do dispositivo que ficou para trás.
- `atualizar(usuario)` troca o usuário guardado depois de uma alteração do próprio cadastro (ex.: o nome no topo, depois de salvar em Meu perfil).

- Ao abrir, chama `GET /api/auth/me`. A sessão no servidor é a fonte da verdade: nada de token no `localStorage`.
- `falha`: o `/auth/me` não respondeu (servidor fora, sem rede, demora, 500). O `App.tsx` mostra a [página de erro](#página-de-erro) com "Tentar de novo" (recarrega), em vez de mandar para o login como se a pessoa estivesse deslogada.
- O `App.tsx` monta conjuntos de rotas diferentes conforme o login: deslogado, só existem as telas de acesso (`/login`, `/esqueci-senha`, `/redefinir-senha`); logado, tudo fica dentro do `Layout`.

### Telas de acesso

- **`TelaAcesso`:** card centralizado usado pelas telas de acesso. O topo do card (`.login-logo`) é a área da logo da empresa; por enquanto mostra as iniciais de `VITE_APP_NAME`.
- **`CampoSenha`:** campo de senha com botão de mostrar/ocultar (`aria-pressed`) e, opcional, o erro do campo (`erro`). Também usado em Meu perfil.
- **Lembrar meu login:** guarda só o login no `localStorage` (`login-lembrado`) e preenche o campo na próxima vez. A senha **nunca** é guardada pelo sistema; o gerenciador de senhas do navegador continua funcionando pelos `autocomplete`.
- **Código de verificação (`/login/codigo`):** 2ª etapa do login para quem ligou a verificação em 2 etapas. Campo de 6 dígitos (`autocomplete="one-time-code"`), "Reenviar código" no método e-mail e "Voltar para o login". Aberta sem o método no `state` (link direto), volta para o login.
- **Esqueci minha senha:** `/esqueci-senha` pede o e-mail; o backend manda um link `/redefinir-senha?token=...`, que abre a tela de nova senha. Depois de salvar, volta para o login com aviso de sucesso.

## Layout

O comportamento fica em `components/Layout.tsx`.

### Página de erro

Uma só para o sistema todo (`components/PaginaErro.tsx`). Abre **no lugar do conteúdo**: o menu e o topo continuam, e o endereço não muda, então F5 e "Tentar de novo" funcionam. Não crie outras telas de erro.

| Situação | Título | Mensagem |
|---|---|---|
| Endereço inexistente (rota `*` dentro do `Layout`) | Página não encontrada | "O endereço /xyz não existe." |
| 404 da API | Não encontrado | a do backend |
| 403 | Sem permissão | a do backend |
| 500 ou mais | Erro no servidor | a do backend |
| Sem resposta em 30 s | Sem resposta | "O servidor demorou para responder." |
| Sem rede | Sem conexão | "Não foi possível conectar ao servidor." |
| Erro de programação (exceção na renderização) | Algo deu errado | genérica; o detalhe fica no console |

- **Mensagem personalizada:** vem do controller, com `throw new HttpException('Este pedido foi excluído.', 404)`. O título sai do status e o texto é a mensagem. Não precisa de código no frontend.
- **Tela que não carregou:** chame `falhou(erro)`, de `useFalhaNaTela()`:

  ```tsx
  const falhou = useFalhaNaTela()
  useEffect(() => {
    get<Dados>(`/pedidos/${id}`).then(carregar).catch(falhou)
  }, [id])
  ```

  O erro sobe até a `<ProtecaoTela>` do `Layout`, que mostra a página. Ela volta ao normal ao clicar em "Tentar de novo" (a tela monta de novo e busca outra vez) ou ao mudar de endereço.
- **Onde já é usado:**
  - a `<Grade>`, na **primeira** carga: sem permissão, servidor fora ou demora. Uma consulta do link que não vale mais (422) e os erros com a grade já aberta (filtro, troca de página) continuam no alerta, para não perder a tela;
  - o `FormUsuario`, ao buscar o registro e os perfis (ex.: `/usuarios/999`). Aberto em modal, a página de erro toma o lugar da grade inteira.
- Erro ao **salvar** ou ao executar uma ação não é falha de carga: continua no alerta do formulário ou no `avisar()`.
- Deslogado, endereço inexistente continua indo para o login.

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

### Meu perfil

`modules/perfil/Perfil.tsx`, em `/perfil`, tem duas abas (`role="tablist"`, setas ←/→). A aba fica na URL (`/perfil?aba=seguranca`), então F5 e link direto abrem a aba certa.

- **Informações:** nome e e-mail (`PUT /api/perfil`). O login aparece, mas só muda pela tela de usuários. Ao salvar, o `atualizar()` do `useAuth()` troca o nome no topo na hora.
- **Segurança**, dois blocos lado a lado (um embaixo do outro em tela estreita):
  - **Trocar a senha:** senha atual, nova e repetição (`PUT /api/perfil/senha`). A repetição é conferida no navegador; o resto, no backend, com o erro embaixo de cada campo. Depois de trocar, os campos são limpos e a sessão continua aberta (as de outros dispositivos caem).
  - **Verificação em 2 etapas:** mostra se está ligada e por qual método. Ligar: escolher app autenticador ou e-mail + senha atual; no app, aparece o QR code (pacote `qrcode`, a partir da `uri` `otpauth://`) com a chave em texto embaixo; depois, o código de 6 dígitos. Desligar pede a senha atual.

Não é uma tela de cadastro (não tem grade para voltar), por isso não usa o `Formulario`.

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
  | `inteiro` | `1234`, sem separador de milhar (é o caso do `id`), alinhado à direita |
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
- **Totais:** com alguma coluna `total: true` ([API.md](API.md#arquivo-da-grade-configgradesnomephp)), o rodapé da tabela soma essas colunas **nas linhas da página**, que já respeitam a pesquisa e os filtros. A soma é feita na própria `<Grade>`, sem consulta extra, e formatada como a coluna. Sem linhas, o rodapé não aparece.
- **Estado na URL:** `?pagina=2&porPagina=50&ordem=-nome&busca=ana&filtros=[...]`.
  - Recarregar a página, voltar no navegador e compartilhar o link mantêm a consulta.
  - Se o link tiver uma consulta que não vale mais (ex.: coluna removida da grade), a tela mostra o erro com o botão "Limpar a consulta".
- Mudar a busca, os filtros, a ordem ou o tamanho da página volta para a página 1.
- Como o estado fica na URL, use uma `<Grade>` por tela.

### Botões

Os botões vêm do controller (`acoes` e `topo`, ver [API.md](API.md#botões-acoes-e-topo)). A tela não escreve nada além de `<Grade url="/usuarios" />`.

- **Primeira coluna:** os botões por linha aparecem como ícones, na coluna mais à esquerda. Logo depois vem o `id`, que toda grade tem ([API.md](API.md#arquivo-da-grade-configgradesnomephp)). O `rotulo` vira a dica ao passar o mouse. O cabeçalho da coluna mostra o `rotulo` quando há um só botão (ex.: "Editar") e "Ações" quando há mais.
- **Dropdown:** um item com `itens` vira um gatilho (o ícone na linha; o rótulo com ▾ no topo) que abre a lista dos botões (`MenuBotoes`, em `Grade.tsx`). A lista não é cortada pela rolagem da tabela, e fecha ao escolher, ao clicar fora, com Esc ou ao rolar a tela. As setas ↑/↓ andam entre os itens. Cada item funciona como um botão solto (`api` ou `formulario`).
- **Com `api`:** a `<Grade>` abre o `Confirmar` (se houver `confirmar`), chama a rota, mostra a mensagem com `avisar()` e recarrega a página atual. Um erro aparece como aviso vermelho.
- **Com `formulario`:** abre a tela de cadastro ([abaixo](#telas-de-cadastro)), como tela (`modo: 'pagina'`) ou modal (`modo: 'modal'`).
- `se` esconde o botão nas linhas que não têm o valor (ex.: "Ativar" só nas inativas).
- Os botões do `topo` aparecem com texto, à direita, acima da grade.
- Ações sobre o registro (desativar, enviar e-mail...) não vão na grade: ficam no formulário ([Ações do registro](#ações-do-registro)).

## Telas de cadastro

Todo criar/editar segue o mesmo padrão (`components/Formulario.tsx`). O **mesmo** formulário abre de duas formas, e quem escolhe é o botão no controller:

| `modo` | Onde abre | Ao cancelar ou salvar |
|---|---|---|
| `pagina` (padrão) | no lugar da grade, dentro da área de conteúdo; menu e topo continuam. URL `/usuarios/novo` ou `/usuarios/5` | volta para a grade **com a mesma consulta** (página, busca, filtros, ordem), com os dados recarregados |
| `modal` | por cima da grade; a URL não muda | fecha; ao salvar, recarrega a página atual da grade |

A troca de tela é feita pelo React Router: só o conteúdo de `<main className="conteudo">` muda, sem recarregar a página, e os dados vêm por `get()`.

### 1. Registre o formulário em `src/cadastros.ts`

```ts
export const CADASTROS: Cadastro[] = [
  { rota: '/usuarios', formulario: FormUsuario, titulos: ['Novo usuário', 'Editar usuário'] },
]
```

As rotas `/usuarios/novo` (id `null`) e `/usuarios/:id` são criadas sozinhas em `App.tsx`. No menu, "Usuários" continua destacado enquanto o formulário está aberto.

### 2. Escreva o formulário: `modules/<modulo>/Form<Nome>.tsx`

```tsx
export default function FormUsuario({ id }: { id: string | null }) {
  const { dados, carregar, alterar } = useDados<Dados>(id ? null : VAZIO)
  const falhou = useFalhaNaTela() // não carregou: página de erro (ver "Página de erro")

  useEffect(() => {
    if (id) get<Dados>(`/usuarios/${id}`).then(carregar).catch(falhou)
  }, [id])

  return (
    <Formulario carregando={!dados}
                salvar={() => (id ? put(`/usuarios/${id}`, dados) : post('/usuarios', dados))}>
      {dados && (
        <Campo nome="nome" rotulo="Nome">
          <input value={dados.nome} onChange={(e) => alterar('nome', e.target.value)} />
        </Campo>
      )}
    </Formulario>
  )
}
```

- **`useDados(inicial)`:** guarda os dados e o original (o que veio do banco). `carregar(d)` define os dois e `alterar(campo, valor)` muda um campo. Ao alterar um campo, o erro dele some.
- **`<Formulario>`:** desenha o `<form>` com **Cancelar** e **Salvar**. Enquanto `carregando`, mostra "Carregando…" e um botão Voltar.
  - No sucesso de `salvar()`, mostra a mensagem do backend com `avisar()` e volta para a grade.
  - No erro, mostra a mensagem no `alerta-erro` e manda os erros do 422 para cada `<Campo>`.
  - `acoes`: botões do registro no rodapé, à esquerda ([abaixo](#ações-do-registro)).
- **`<Campo nome rotulo dica>`:** rótulo + campo. Embaixo, mostra o erro do backend para `nome` ou, sem erro, a `dica`.
- **Alterações não salvas:** Cancelar, o X e o Esc perguntam "Descartar as alterações?". Clicar no menu ou no Voltar do navegador sai sem perguntar.
- Na tela, o título (`titulos` do registro) fica no `<h1>`. No modal, fica no título da janela.
- F5 ou link direto em `/usuarios/5` abrem o formulário. Sem ter passado pela grade, Cancelar leva a `/usuarios`.

### Ações do registro

Desativar, ativar, enviar e-mail e outras ações sobre um registro ficam **dentro do formulário de edição**, no rodapé, à esquerda de Cancelar/Salvar. Não ficam na grade.

```tsx
const acoes: AcaoFormulario[] = []
if (situacao?.ativo && !proprio) {
  acoes.push({
    rotulo: 'Desativar',
    confirmar: `Desativar ${dados?.nome}? O acesso é bloqueado na hora.`,   // opcional
    executar: async () => {
      const resultado = await put(`/usuarios/${id}/desativar`)
      setSituacao({ ...situacao, ativo: false })   // o botão troca para "Ativar" sem recarregar o formulário
      return resultado
    },
  })
}

<Formulario ... acoes={acoes}>
```

- O formulário decide quais botões mostrar, com o estado gravado no banco (ex.: `ativo`, o e-mail salvo), e não com o que está sendo digitado.
- `executar()` chama a API. O `<Formulario>` pergunta antes (se houver `confirmar`), mostra a mensagem com `avisar()` e, num erro, um aviso vermelho.
- A ação vale na hora e fica gravada mesmo que o usuário saia por Cancelar. Por isso, ao sair, a grade é recarregada (no modal também).
- Modelo: `modules/usuarios/FormUsuario.tsx` (Enviar link de senha, Desativar e Ativar).

### 3. Botões no controller

```php
topo: [['acao' => 'novo', 'rotulo' => 'Novo usuário', 'formulario' => '/usuarios/novo']],
acoes: [['acao' => 'editar', 'rotulo' => 'Editar', 'icone' => 'editar', 'formulario' => '/usuarios/{id}']],   // + 'modo' => 'modal'
```

### Tela só de leitura (detalhes)

O mesmo registro em `src/cadastros.ts` serve para mostrar detalhes sem editar: o componente não usa `<Formulario>`, então não tem Salvar, e o modal fecha pelo X ou pelo Esc. Modelo: `modules/auditoria/DetalheAuditoria.tsx`, aberto pelo botão `'formulario' => '/auditoria/{id}', 'modo' => 'modal'`.

## Auditoria

`modules/auditoria/Auditoria.tsx`, em `/auditoria` (permissão `auditoria`), é uma `<Grade url="/auditoria">` com uma linha por registro alterado. O botão Detalhes abre o `DetalheAuditoria` em modal, mais largo que os outros (`.modal:has(.auditoria-detalhe)`), com:

- quem, quando, origem e IP;
- a tabela **Campo | De | Para**, com os alterados em destaque (`--cor-destaque-fundo`). Na inclusão não há "De", e na exclusão não há "Para";
- a **vida do registro** e o que foi **gravado junto**. Clicar num evento mostra os detalhes dele no mesmo modal.

Como a auditoria é gravada: [AUDITORIA.md](AUDITORIA.md).

## Modal, Confirmar e Aviso

Os formulários já usam esses componentes por dentro. Use direto só fora do padrão de cadastro.

```tsx
import Modal from '../../components/Modal'
import Confirmar from '../../components/Confirmar'
import { avisar } from '../../components/Aviso'

{aberto && <Modal titulo="Detalhes" onFechar={() => setAberto(false)}>...</Modal>}

{perguntando && <Confirmar mensagem="Desativar Ana?" rotulo="Desativar"
                  onConfirmar={async () => { await put(...); setPerguntando(false) }}
                  onCancelar={() => setPerguntando(false)} />}

avisar('Usuário salvo.')               // verde, some em 4 s
avisar(mensagemErro(e), 'erro')        // vermelho
```

- **Modal:** usa o `<dialog>` do navegador, que prende o foco e escurece o fundo. Esc ou o X chamam `onFechar`. Ao fechar, o foco volta para o botão que abriu. Renderize só quando estiver aberto.
- **Confirmar:** enquanto o `onConfirmar` roda, os botões ficam desabilitados ("Aguarde…").
- **Aviso:** `avisar()` funciona em qualquer tela. O `<Avisos />` já está no `Layout`.

## Estilo

- CSS próprio em `styles.css`, sem biblioteca de UI.
- Cores, raio, sombra e medidas ficam nas variáveis do `:root`. Para mudar a identidade visual, mude as variáveis.
- Classes reutilizáveis: `card`, `campo` (com `campo-erro` e `campo-dica` embaixo), `btn-primario`, `btn-icone`, `link-botao`, `avatar`, `alerta-erro`, `alerta-sucesso`, `link`, `campo-check`, `texto-suave`, `grade-cards`, `btn-secundario`, `rodape-acoes` (Cancelar + ação principal, à direita; `rodape-acoes-registro` à esquerda), `menu-botoes` (lista do dropdown).
- Crie uma classe nova só quando nenhuma existente servir.
