<?php

// Reenvia para o banco de auditoria o que ficou no arquivo pendente (quando o banco esteve fora).
// O sistema já faz isso sozinho na próxima gravação que der certo; use este script à mão ou por cron.
// Rode com o mesmo usuário do servidor web (ex.: www-data), para não mudar o dono do arquivo.
// Uso: APP_HOST=<dominio> php scripts/auditoria-pendentes.php

use config\Config;
use core\Auditoria;

require dirname(__DIR__) . '/vendor/autoload.php';

ErrorHandling::register();

try {
    $total = Auditoria::reenviarPendentes();
} catch (Throwable $e) {
    fwrite(STDERR, '[' . Config::host() . "] ERRO: {$e->getMessage()}" . PHP_EOL);
    exit(1);
}

echo '[' . Config::host() . '] ' . ($total ? "$total registro(s) reenviado(s)" : 'nada pendente (ou outro processo está reenviando)') . PHP_EOL;
