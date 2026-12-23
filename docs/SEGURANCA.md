# Segurança

## O que já está implementado

| Proteção | Onde | Como |
|---|---|---|
| Sessão segura | `core/Session.php` | cookie `httponly`, `SameSite=Lax`, `secure` em HTTPS, `use_strict_mode`, com path limitado à pasta do sistema |
| Fixação de sessão | `AuthService::login` | `session_regenerate_id(true)` no login e no logout |
| CSRF | `core/middleware/CsrfMiddleware.php` | token na sessão + cookie `XSRF-TOKEN`; o axios devolve no header `X-XSRF-TOKEN`; comparação com `hash_equals`. Vale para toda mutação, inclusive o login |
| Senhas | `AuthService` / `scripts/criar-usuario.php` | `password_hash` / `password_verify`, com rehash automático quando o algoritmo padrão muda |
| Força bruta | `AuthService::login` | 5 tentativas erradas por login+IP em 15 min → 429 |
| IP do cliente | `Request::ip()` | `X-Forwarded-For` só é lido quando a requisição vem de um proxy listado em `TRUSTED_PROXIES`; sem isso, o header seria forjável e burlaria o limite de tentativas |
| Enumeração de usuários | `AuthService::login` | mesma mensagem e mesmo tempo para login inexistente e senha errada |
| Esqueci minha senha | `SenhaService` | resposta igual exista ou não o e-mail; o banco guarda só o hash SHA-256 do token; link vale 60 min e uma única vez; trocar a senha invalida os outros links do usuário; limite de 3 pedidos em 15 min por IP (todo pedido conta) e por usuário |
| Senha no navegador | `Login.tsx` | "Lembrar meu login" guarda só o login no `localStorage`, nunca a senha |
| SQL injection | `core/database/` | bind em todos os valores; nomes de tabela/coluna validados; operadores em lista fechada |
| Exposição de dados | `Model::$columns` | `senha_hash` nunca sai nas consultas padrão |
| Rotas protegidas | `Router` | toda rota exige login, a menos que seja declarada pública |
| Usuário desativado | `AuthMiddleware` / `AuthService::usuarioLogado()` | o usuário é relido do banco a cada requisição: desativado ou removido, a sessão cai na hora. Ninguém desativa a si mesmo nem muda o próprio perfil (`UsuarioService`) |
| Novo usuário | `UsuarioService::criar` | nasce com uma senha aleatória que ninguém conhece e recebe o link de "definir senha" por e-mail (mesmas regras do link de recuperação); o administrador nunca vê nem digita a senha |
| Permissões | `PermissaoMiddleware` / `AuthService::pode()` | `['auth', 'permissao:<nome>']` na rota → 403 e registro no log de segurança para quem não tem a permissão no perfil; lidas do banco a cada requisição |
| Vazamento de erros | `ErrorHandling` | `display_errors=0`; o cliente recebe mensagem genérica e o detalhe vai para o log |
| Headers | `public/index.php` | `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: same-origin` |
| Arquivos internos | `.htaccess` | só `public/` é acessível; `config/`, `logs/`, `src/` ficam fora |
| Domínio (Host) | `config/Config.php` | o Host vem do cliente: só são aceitos letras, números, ponto e hífen, o que bloqueia `../`; domínio sem pasta em `config/clients/` não acessa nenhuma configuração |
| Logs | `syslog/SystemLog.php` | traces sem argumentos de função; chaves `senha/password/token/secret` mascaradas |
| XSS | React | o React escapa tudo que renderiza |

## Regras obrigatórias

1. **SQL:** nunca concatene valores. Use `?`/`:nome` ou o query builder.
2. **Rota pública** é exceção e precisa de motivo. Ao criar uma, revise o que ela devolve.
3. **Entrada:** valide com `Validator` no controller. Não confie em nada vindo do cliente, nem em campos "escondidos".
4. **Escape na saída, não na entrada:** não aplique `htmlspecialchars` em dados que vão para o banco. O React já escapa. Nunca use `dangerouslySetInnerHTML` com dado do usuário.
5. **Permissão na rota, não só no menu:** esconder um item do menu ou um botão não protege nada. Toda rota de um módulo restrito leva `permissao:<nome>`.
6. **Dados por usuário:** quando um registro pertence a alguém, filtre sempre pelo dono (`where('usuario_id', $_SESSION['user_id'])`), inclusive em `find`, `update` e `delete`.
7. **IP do cliente:** use sempre `Request::ip()`, nunca `$_SERVER['REMOTE_ADDR']` ou `X-Forwarded-For` direto. Atrás de proxy, coloque o IP do proxy em `TRUSTED_PROXIES`.
8. **Logs:** nunca grave senha, token, número de cartão ou documento completo.
9. **Usuário inicial `admin` / `admin`:** existe só no banco SQLite criado automaticamente, para testar o esqueleto. Nunca publique com ele.
10. **Segredos** ficam só nos `.env` de `config/clients/`, que nunca são commitados. `frontend/.env` é público e não pode ter segredos.
11. **Produção:** `APP_DEBUG=false`, HTTPS obrigatório (o cookie vira `secure` automaticamente) e a pasta de logs (`LOG_PATH`) fora do alcance da web.
12. **Upload de arquivos (quando houver):** valide tipo e tamanho, gere um nome novo e salve fora de `public/`.

## Checklist de publicação

- [ ] Usuário `admin` / `admin` (criado pelo SQLite inicial) removido, ou com a senha trocada
- [ ] `config/clients/<dominio>/.env` de produção com `APP_DEBUG=false` e um usuário de banco com permissões mínimas (sem `root`)
- [ ] HTTPS ativo
- [ ] `composer install --no-dev --optimize-autoloader`
- [ ] Build do frontend atualizado (`npm run build`)
- [ ] OPcache ligado no PHP
- [ ] pasta de logs (`LOG_PATH`) com permissão só para o usuário do servidor web
- [ ] SMTP configurado (`MAIL_*`) e `APP_URL` preenchido, se houver proxy/HTTPS na frente: o link de nova senha usa esse endereço
