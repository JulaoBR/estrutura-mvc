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
    ├── auth/AuthContext.tsx
    ├── components/Layout.tsx   topo + menu hambúrguer + conteúdo
    └── pages/              Login.tsx, Home.tsx
```

Quando um módulo crescer, por exemplo com várias telas e componentes próprios, agrupe em `src/modules/<modulo>/`. Até lá, `pages/` basta.

## Desenvolvimento e build

```bash
cd frontend
npm install
npm run dev     # http://localhost:5173
npm run build   # checa tipos (tsc) e gera public/index.html + public/assets/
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
- O `App.tsx` monta conjuntos de rotas diferentes conforme o login: deslogado, só existe `/login`; logado, tudo fica dentro do `Layout`.

## Layout e menu hambúrguer

O comportamento fica em `components/Layout.tsx`:

| | Desktop (> 900px) | Mobile (≤ 900px) |
|---|---|---|
| Estado inicial | aberto (ou como o usuário deixou, salvo no `localStorage`) | fechado |
| Botão ☰ | abre/fecha e empurra o conteúdo | abre por cima do conteúdo, com fundo escuro |
| Fechar | botão | botão, clique no fundo, tecla `Esc` ou navegar para outra tela |

- **Acessibilidade:** o botão tem `aria-expanded` e `aria-controls`. Com o menu fechado, os links ficam `visibility: hidden` e saem da navegação por teclado.
- **Para adicionar uma tela:** crie a página, adicione a rota em `App.tsx` e o item em `MENU` no `Layout.tsx`.

## Estilo

- CSS próprio em `styles.css`, sem biblioteca de UI.
- Cores, raio, sombra e medidas ficam nas variáveis do `:root`. Para mudar a identidade visual, mude as variáveis.
- Classes reutilizáveis: `card`, `campo`, `btn-primario`, `btn-secundario`, `alerta-erro`, `texto-suave`, `grade-cards`.
- Crie uma classe nova só quando nenhuma existente servir.
