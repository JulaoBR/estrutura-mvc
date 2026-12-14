<?php

/**
 * Rotas da API. Por padrão toda rota exige login ('auth').
 * Rota pública: passe [] como terceiro argumento.
 * POST/PUT/PATCH/DELETE sempre validam o token CSRF.
 *
 * @var core\Router $router
 */

use src\modules\auth\controller\AuthController;
use src\modules\home\controller\HomeController;
use src\modules\menu\controller\MenuController;
use src\modules\usuarios\controller\UsuarioController;

// Autenticação
$router->get('/api/auth/me', [AuthController::class, 'me'], []);
$router->post('/api/auth/login', [AuthController::class, 'login'], []);
$router->post('/api/auth/logout', [AuthController::class, 'logout']);
$router->post('/api/auth/esqueci-senha', [AuthController::class, 'esqueciSenha'], []);
$router->post('/api/auth/redefinir-senha', [AuthController::class, 'redefinirSenha'], []);

// Menu lateral (config/menu.php ou config/clients/<dominio>/menu.php)
$router->get('/api/menu', [MenuController::class, 'index']);

// Home
$router->get('/api/home', [HomeController::class, 'index']);

// Usuários
$router->get('/api/usuarios', [UsuarioController::class, 'index'], ['auth', 'permissao:usuarios']);
$router->get('/api/usuarios/perfis', [UsuarioController::class, 'perfis'], ['auth', 'permissao:usuarios']);
