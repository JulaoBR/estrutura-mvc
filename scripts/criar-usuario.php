<?php

// Cria um usuário com senha (password_hash), no perfil Administrador.
// Uso: APP_HOST=<dominio> php scripts/criar-usuario.php <login> "<nome>" [email]

use config\Config;
use core\database\DB;
use src\modules\auth\models\Usuario;

require dirname(__DIR__) . '/vendor/autoload.php';

ErrorHandling::register();
Config::host(); // falha logo se APP_HOST não foi informado

[, $login, $nome, $email] = $argv + [null, null, null, null];

if (!$login || !$nome) {
    fwrite(STDERR, "Uso: APP_HOST=<dominio> php scripts/criar-usuario.php <login> \"<nome>\" [email]\n");
    exit(1);
}

echo 'Senha (mínimo 8 caracteres): ';
@shell_exec('stty -echo 2>/dev/null');
$senha = trim((string) fgets(STDIN));
@shell_exec('stty echo 2>/dev/null');
echo PHP_EOL;

if (mb_strlen($senha) < 8) {
    fwrite(STDERR, "Senha muito curta.\n");
    exit(1);
}

$email = $email ? mb_strtolower(trim($email)) : null;
if ($email && Usuario::emailEmUso($email)) {
    fwrite(STDERR, "Já existe um usuário com o e-mail $email.\n");
    exit(1);
}

$perfil = DB::table('perfis')->select('id')->where('nome', 'Administrador')->first();
if (!$perfil) {
    fwrite(STDERR, "Perfil 'Administrador' não encontrado. Rode php scripts/migrar.php.\n");
    exit(1);
}

$id = Usuario::create([
    'nome' => $nome,
    'login' => $login,
    'email' => $email,
    'senha_hash' => password_hash($senha, PASSWORD_DEFAULT),
    'perfil_id' => $perfil['id'],
]);

echo "Usuário '$login' criado (id $id)." . PHP_EOL;
