# Auditoria

Registra **quem incluiu, alterou, excluiu ou excluiu virtualmente** cada registro, quando e de onde, com o DE → PARA de cada campo. A consulta fica na tela `/auditoria`, com a permissão `auditoria`.

**Modelo de mercado:**
- **SAP change documents:** cada operação é um cabeçalho, com o DE→PARA de cada campo.
- **Laravel Auditing / spatie activitylog:** os valores antigos e novos ficam em JSON, e um id agrupa a operação.
- **Padrão outbox:** quando o banco falha, grava num lugar confiável e reenvia depois.

## Como funciona

1. **Captura central:** o `QueryBuilder` (`insert`, `update`, `delete`) chama o `core/Auditoria.php`, só nas tabelas de `config/auditoria.php`. Assim `Model::create/update/delete` e `DB::table()` são auditados sem nenhuma linha nos services.
2. **Antes e depois:**
   - **`update`:** lê as linhas com o mesmo `WHERE` antes de gravar e compara campo a campo;
   - **`delete`:** guarda a foto completa da linha;
   - **`insert`:** guarda os valores criados.
3. **Na memória até o fim da requisição:** tudo o que uma requisição grava recebe a mesma `operacao`. Um pedido com itens em duas tabelas fica agrupado, e a tela de detalhes mostra o que foi "gravado junto".
4. **Rollback:** se um `DB::transaction` for desfeito, a auditoria do que foi feito dentro dele é descartada.
5. **Gravação no fim:** o `register_shutdown_function` grava na conexão `auditoria`.

| Ação | Quando |
|---|---|
| Inclusão | `insert` |
| Alteração | `update` que muda algum campo auditado (salvar sem mudar nada não gera registro) |
| Exclusão | `delete`; o "antes" guarda a linha inteira |
| Exclusão virtual | `update` que marca o campo de `exclusao_virtual` (a linha continua no banco, oculta) |
| Restauração | `update` que desmarca esse campo |

**SQL cru (`DB::execute`) não é auditado.** Numa tabela auditada, grave sempre por `Model` ou `DB::table()`.

## Configuração: `config/auditoria.php`

Só as tabelas listadas são auditadas. Um cliente pode ter o próprio arquivo em `config/clients/<dominio>/auditoria.php`, que **substitui** o padrão inteiro, então repita nele as tabelas do padrão.

```php
'pedidos' => [
    'titulo' => 'Pedidos',                                    // nome na tela
    'campos' => ['cliente_id' => 'Cliente', 'valor' => 'Valor'], // títulos no DE → PARA
    'ignorar' => ['atualizado_em'],                           // fora da auditoria; mudar só eles não gera registro
    'ocultar' => ['token'],                                   // sensíveis: grava "(oculto)" / "(alterado)", nunca o valor
    'valores' => ['ativo' => ['1' => 'Sim', '0' => 'Não']],   // como mostrar valores fixos
    'exclusao_virtual' => ['campo' => 'excluido_em'],         // preenchido = excluído
    // ou: 'exclusao_virtual' => ['campo' => 'situacao', 'valor' => 'excluido'],
],
```

- A chave do registro é a coluna `id`.
- **Senhas, tokens e segredos** vão sempre em `ignorar` ou `ocultar`. O hash da senha do usuário está em `ocultar`: a auditoria mostra *quando* a senha mudou, nunca o valor.
- Esconder da grade os registros com exclusão virtual é responsabilidade da consulta da tela (ex.: `->whereNull('excluido_em')`).

## Tabela `auditoria`

Script `database/auditoria/<driver>/001_auditoria.sql`, aplicado pelo `php scripts/migrar.php`. São uma linha por registro alterado e uma tabela só, sem joins:

| Coluna | Conteúdo |
|---|---|
| `operacao`, `sequencia` | agrupam e ordenam o que uma requisição gravou. A combinação é única, o que evita duplicar no reenvio |
| `criado_em` | data e hora no `APP_TIMEZONE`, também no terminal |
| `usuario_id`, `usuario_nome` | quem fez; o nome é guardado como era na hora. Vazio no terminal e em rotas públicas |
| `ip`, `origem` | `PUT /api/usuarios/5`, ou `terminal: scripts/criar-usuario.php` |
| `acao`, `tabela`, `registro_id` | o que aconteceu e com qual registro |
| `campos` | títulos dos campos alterados: `Nome, E-mail` |
| `resumo` | DE → PARA legível: `Nome: Ana → Ana Maria · E-mail: (vazio) → ana@x.com` |
| `antes`, `depois` | as linhas completas em JSON, para a tela de detalhes |

**Pesquisa:** a grade usa o filtro "contém" em `campos` e `resumo`, por exemplo "Alterações contém `Ana Maria`" ou "Campos alterados contém `E-mail`". Não usa funções JSON do banco, que mudam entre SQLite, MySQL e PostgreSQL.

## Banco próprio (opcional)

Sem configuração, a tabela fica no banco do cliente. Para separar, use no `.env` do domínio:

```
AUDITORIA_DB_DRIVER=mysql      # sqlite, mysql ou pgsql
AUDITORIA_DB_HOST=10.0.0.9
AUDITORIA_DB_PORT=3306
AUDITORIA_DB_DATABASE=auditoria_cliente
AUDITORIA_DB_USERNAME=usuario
AUDITORIA_DB_PASSWORD=senha
```

- **SQLite sem `AUDITORIA_DB_DATABASE`:** usa `database/sqlite/<dominio>-auditoria.sqlite`, criado sozinho com a tabela.
- **Um banco por cliente:** a tabela não tem coluna de domínio.
- **No código:** `DB::em('auditoria', fn () => ...)` roda consultas nessa conexão (ver [BANCO-DE-DADOS.md](BANCO-DE-DADOS.md#mais-de-uma-conexão)).

## Se o banco de auditoria falhar

O sistema **não trava e não mostra erro**:

1. **Espera curta:** a conexão de auditoria espera no máximo 2 s pelo servidor.
2. **Plano B:** se falhar, os registros vão para `<pasta de logs>/auditoria-pendente-<dominio>.jsonl` (`LOG_PATH`, ver [LOGS.md](LOGS.md)), e o erro aparece **uma vez** no log.
3. **Pausa de 60 s:** nesse tempo, as requisições gravam direto no arquivo, sem tentar o banco. Assim só uma requisição por minuto espera os 2 s.
4. **Reenvio automático:** na primeira gravação que der certo depois disso, o arquivo é reenviado e esvaziado.
   - O que já estiver no banco é pulado.
   - Para reenviar à mão ou por cron, rode `APP_HOST=<dominio> php scripts/auditoria-pendentes.php` com o mesmo usuário do servidor web (ex.: `www-data`), para não mudar o dono do arquivo.
5. **Última saída:** se nem o arquivo puder ser gravado, os registros vão para o log, sem `antes`/`depois`.

## Tela

`/auditoria`, no menu Administração, com a permissão `auditoria`:

- **Grade** (`config/grades/auditoria.php`): data, usuário, ação, tabela, registro, campos alterados, alterações, origem e IP. Abre com os mais novos primeiro.
- **Detalhes** (botão da linha, em modal: `modules/auditoria/DetalheAuditoria.tsx`):
  - o cabeçalho com quem, quando e de onde;
  - a tabela **Campo | De | Para**, com os campos alterados em destaque;
  - a **vida do registro**: todos os eventos daquela tabela e daquele id, cada um clicável;
  - o que foi **gravado junto**, na mesma operação.
- **Somente leitura:** não existe rota para alterar ou apagar a auditoria.

API: `GET /api/auditoria` (listagem) e `GET /api/auditoria/{id}` (detalhes), em [API.md](API.md#rotas-existentes).

## Ideias para depois

- **Pai e filho na config** (itens → pedido): a vida do pedido traria as mudanças dos itens.
- **Rótulo para campos de lista** (`perfil_id` 1 → "Administrador").
- **Encadeamento por hash** entre os registros, para detectar adulteração.
- **Login e logout na auditoria:** hoje ficam no log.
- **Política de retenção.**
