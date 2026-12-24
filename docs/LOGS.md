# Logs

## Onde ficam

Definido no `.env` do domínio (`config/clients/<dominio>/.env`):

| Variável | Vazio (padrão) | Exemplo |
|---|---|---|
| `LOG_PATH` | pasta de logs do Apache (`APACHE_LOG_DIR`, normalmente `/var/log/apache2`) | `/var/log/sistemas` ou `logs` (relativo à raiz do projeto) |
| `LOG_FILE` | `<dominio>-{data}.log` | `financeiro-{data}.log` ou `financeiro.log` |

- `{data}` no nome vira `AAAA-MM-DD`: um arquivo por dia. Sem `{data}`, tudo vai para um arquivo só (use o logrotate).
- A pasta é criada automaticamente com permissão `0750`. O usuário do Apache (`www-data`) precisa poder gravar nela.
- Se não der para gravar (pasta sem permissão, por exemplo), a linha vai para o log de erros do PHP/Apache, então nada se perde.
- Se o domínio não tiver `.env` (ou o Host for inválido), vale o padrão: pasta do Apache e `<dominio>-{data}.log` (ou `sistema-{data}.log`).
- **Docker:** a imagem oficial do PHP não guarda `/var/log/apache2` fora do container (some ao recriá-lo). Aponte `LOG_PATH` para uma pasta montada como volume.
- `logs/` dentro do projeto continua no `.gitignore` e bloqueada para a web, caso use `LOG_PATH=logs`.
- A mesma pasta guarda o arquivo de reserva da auditoria (`auditoria-pendente-<dominio>.jsonl`) e a marca de falha (`auditoria-falha-<dominio>`), quando o banco de auditoria fica fora. Ver [AUDITORIA.md](AUDITORIA.md#se-o-banco-de-auditoria-falhar).

## Formato

```
2026-12-06 17:18:08 [0d155fbf] [ERROR] [cliente.com.br] [POST /api/auth/login] [172.18.0.1] /caminho/DB.php:99 PDOException: Connection refused
#0 /caminho/DB.php(66): core\database\DB::pdo()
...
```

| Parte | Significado |
|---|---|
| `[0d155fbf]` | id da requisição: todas as linhas do mesmo acesso têm o mesmo id |
| `[ERROR]` | nível |
| `[cliente.com.br]` | domínio (cliente) da requisição |
| `[POST /api/...]` | método e rota (no terminal aparece `[CLI dominio]`) |
| `[172.18.0.1]` | IP do cliente |
| `arquivo:linha` | onde o log foi gerado |

## Níveis

| Nível | Uso |
|---|---|
| `L_ERROR` | exceção não tratada, erro fatal (automático pelo `ErrorHandling`) |
| `L_WARN`, `L_NOTICE`, `L_DEPRECATED` | avisos do PHP (automático) |
| `L_INFO` | informação útil para acompanhar o sistema |
| `L_SECURITY` | falha de login, CSRF inválido, acesso negado |

## Funções

```php
sys_info('Importação concluída: 120 registros');
sys_info(['pedido' => $id, 'itens' => $itens]);    // arrays são formatados
sys_log(L_WARN, 'Estoque negativo no produto ' . $id);
sys_log(L_INFO, 'Chegou aqui', true);               // true = inclui o stack trace
sys_security('Tentativa de acesso ao pedido de outro usuário: ' . $id);
log_exception($e);                                   // classe, mensagem, arquivo:linha e trace
```

## Captura automática (`syslog/ErrorHandling.php`)

| Situação | O que acontece |
|---|---|
| Aviso/notice do PHP | vai para o log e a execução continua |
| `@` na frente da expressão | ignorado |
| `HttpException` | resposta com o status dela; só entra no log se o status for 500 ou maior |
| Outra exceção | `L_ERROR` com o trace e resposta 500 genérica (com `APP_DEBUG=true`, a mensagem real aparece) |
| Erro fatal (parse, memória...) | capturado no shutdown, `L_ERROR` e resposta 500 |

## Proteções

- **Traces sem argumentos:** `zend.exception_ignore_args`. Senhas passadas para funções não aparecem no log.
- **Mascaramento:** ao logar arrays, chaves com `senha`, `password`, `token` ou `secret` viram `***`.
- **Mesmo assim, nunca logue dados sensíveis de propósito.**
