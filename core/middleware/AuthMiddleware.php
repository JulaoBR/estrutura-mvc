<?php

namespace core\middleware;

use core\HttpException;
use core\Request;
use src\modules\auth\services\AuthService;

/** Exige sessão de um usuário que ainda existe e está ativo; caso contrário, 401. */
class AuthMiddleware
{
    public function handle(Request $request): void
    {
        if (!AuthService::usuarioLogado()) {
            throw new HttpException(AuthService::motivoSaida() ?? 'Sessão expirada. Faça login novamente.', 401);
        }
    }
}
