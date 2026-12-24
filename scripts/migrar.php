<?php

// Aplica os scripts pendentes de database/<driver>/ no banco de cada domínio e os de
// database/auditoria/<driver>/ no banco de auditoria (AUDITORIA_DB_*; sem ele, o mesmo banco).
// Uso: php scripts/migrar.php                     (todos os domínios de config/clients/)
//      APP_HOST=<dominio> php scripts/migrar.php  (só esse domínio)

use config\Config;
use core\database\DB;

$root = dirname(__DIR__);
require "$root/vendor/autoload.php";

ErrorHandling::register();

// Sem APP_HOST: roda este script uma vez por domínio, cada um no seu processo
// (Config e DB guardam o domínio e a conexão do processo).
if (!getenv('APP_HOST')) {
    $falhas = 0;

    foreach (glob("$root/config/clients/*/.env") as $env) {
        $dominio = basename(dirname($env));
        putenv("APP_HOST=$dominio");
        passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__), $codigo);
        $falhas += $codigo === 0 ? 0 : 1;
    }

    exit($falhas === 0 ? 0 : 1);
}

$dominio = Config::host();

try {
    $aplicados = [...DB::migrar(), ...DB::em('auditoria', fn () => DB::migrar('auditoria'))];
} catch (Throwable $e) {
    fwrite(STDERR, "[$dominio] ERRO: {$e->getMessage()}" . PHP_EOL);
    exit(1);
}

echo "[$dominio] " . ($aplicados ? 'aplicados: ' . implode(', ', $aplicados) : 'nada pendente') . PHP_EOL;
