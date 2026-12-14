<?php

namespace core\middleware;

use core\HttpException;
use core\Request;
use src\modules\auth\services\AuthService;

/** Uso na rota: ['auth', 'permissao:usuarios']. Sem a permissão (ou '*') no perfil: 403. */
class PermissaoMiddleware
{
    public function __construct(private string $permissao)
    {
    }

    public function handle(Request $request): void
    {
        if (!AuthService::pode($this->permissao)) {
            sys_security("Acesso negado: sem a permissão '{$this->permissao}'");
            throw new HttpException('Você não tem permissão para acessar este recurso.', 403);
        }
    }
}
