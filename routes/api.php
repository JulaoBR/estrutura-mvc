<?php

/**
 * Rotas da API. Por padrão toda rota exige login ('auth').
 * Rota pública: passe [] como terceiro argumento.
 * POST/PUT/PATCH/DELETE sempre validam o token CSRF.
 *
 * @var core\Router $router
 */

use src\modules\auditoria\controller\AuditoriaController;
use src\modules\auth\controller\AuthController;
use src\modules\home\controller\HomeController;
use src\modules\menu\controller\MenuController;
use src\modules\perfil\controller\PerfilController;
use src\modules\usuarios\controller\UsuarioController;

// Autenticação
$router->get('/api/auth/me', [AuthController::class, 'me'], []);
$router->post('/api/auth/login', [AuthController::class, 'login'], []);
$router->post('/api/auth/codigo', [AuthController::class, 'codigo'], []); // 2ª etapa do login
$router->post('/api/auth/codigo/reenviar', [AuthController::class, 'reenviarCodigo'], []);
$router->post('/api/auth/logout', [AuthController::class, 'logout']);
$router->post('/api/auth/esqueci-senha', [AuthController::class, 'esqueciSenha'], []);
$router->post('/api/auth/redefinir-senha', [AuthController::class, 'redefinirSenha'], []);

// Menu lateral (config/menu.php ou config/clients/<dominio>/menu.php)
$router->get('/api/menu', [MenuController::class, 'index']);

// Home
$router->get('/api/home', [HomeController::class, 'index']);

// Meu perfil: o próprio usuário logado (sem permissão)
$router->put('/api/perfil', [PerfilController::class, 'update']);
$router->put('/api/perfil/senha', [PerfilController::class, 'senha']);
$router->post('/api/perfil/dois-fatores', [PerfilController::class, 'iniciarDoisFatores']);
$router->post('/api/perfil/dois-fatores/confirmar', [PerfilController::class, 'confirmarDoisFatores']);
$router->put('/api/perfil/dois-fatores/desligar', [PerfilController::class, 'desligarDoisFatores']);

// Usuários
$usuarios = ['auth', 'permissao:usuarios'];
$router->get('/api/usuarios', [UsuarioController::class, 'index'], $usuarios);
$router->get('/api/usuarios/perfis', [UsuarioController::class, 'perfis'], $usuarios); // antes de {id}
$router->get('/api/usuarios/{id}', [UsuarioController::class, 'show'], $usuarios);
$router->post('/api/usuarios', [UsuarioController::class, 'store'], $usuarios);
$router->put('/api/usuarios/{id}', [UsuarioController::class, 'update'], $usuarios);
$router->put('/api/usuarios/{id}/ativar', [UsuarioController::class, 'ativar'], $usuarios);
$router->put('/api/usuarios/{id}/desativar', [UsuarioController::class, 'desativar'], $usuarios);
$router->post('/api/usuarios/{id}/enviar-link', [UsuarioController::class, 'enviarLink'], $usuarios);
$router->put('/api/usuarios/{id}/desligar-dois-fatores', [UsuarioController::class, 'desligarDoisFatores'], $usuarios);

// Auditoria: somente leitura (não há rota para alterar ou apagar)
$auditoria = ['auth', 'permissao:auditoria'];
$router->get('/api/auditoria', [AuditoriaController::class, 'index'], $auditoria);
$router->get('/api/auditoria/{id}', [AuditoriaController::class, 'show'], $auditoria);
