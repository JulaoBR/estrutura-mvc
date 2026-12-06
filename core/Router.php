<?php

namespace core;

use core\middleware\AuthMiddleware;
use core\middleware\CsrfMiddleware;

/**
 * Rotas da API.
 *
 * $router->get('/api/usuarios/{id}', [UsuarioController::class, 'show']);         // exige login (padrão)
 * $router->post('/api/auth/login', [AuthController::class, 'login'], []);         // pública
 * $router->delete('/api/x/{id}', [XController::class, 'destroy'], ['auth', AdminMiddleware::class]);
 *
 * Middlewares: apelidos de MIDDLEWARES ou nome de classe com método handle(Request).
 * POST/PUT/PATCH/DELETE sempre passam pelo CSRF, inclusive rotas públicas.
 */
class Router
{
    private const MIDDLEWARES = [
        'auth' => AuthMiddleware::class,
        'csrf' => CsrfMiddleware::class,
    ];

    private array $routes = [];

    public function get(string $path, array $action, array $middleware = ['auth']): void
    {
        $this->add('GET', $path, $action, $middleware);
    }

    public function post(string $path, array $action, array $middleware = ['auth']): void
    {
        $this->add('POST', $path, $action, $middleware);
    }

    public function put(string $path, array $action, array $middleware = ['auth']): void
    {
        $this->add('PUT', $path, $action, $middleware);
    }

    public function patch(string $path, array $action, array $middleware = ['auth']): void
    {
        $this->add('PATCH', $path, $action, $middleware);
    }

    public function delete(string $path, array $action, array $middleware = ['auth']): void
    {
        $this->add('DELETE', $path, $action, $middleware);
    }

    public function dispatch(Request $request): void
    {
        $path = $request->path();
        $method = $request->method();
        $pathExists = false;

        foreach ($this->routes as [$routeMethod, $pattern, $action, $middleware]) {
            if (!preg_match($pattern, $path, $matches)) {
                continue;
            }

            if ($routeMethod !== $method) {
                $pathExists = true;
                continue;
            }

            $request->params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);

            foreach ($middleware as $name) {
                $class = self::MIDDLEWARES[$name] ?? $name;
                (new $class())->handle($request);
            }

            [$controller, $function] = $action;
            (new $controller())->$function($request);
            return;
        }

        throw $pathExists
            ? new HttpException('Método não permitido.', 405)
            : new HttpException('Rota não encontrada.', 404);
    }

    private function add(string $method, string $path, array $action, array $middleware): void
    {
        if ($method !== 'GET') {
            array_unshift($middleware, 'csrf');
        }

        $pattern = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', '/' . trim($path, '/')) . '$#';
        $this->routes[] = [$method, $pattern, $action, array_unique($middleware)];
    }
}
