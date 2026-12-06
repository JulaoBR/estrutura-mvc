<?php

namespace core\middleware;

use core\HttpException;
use core\Request;

class AuthMiddleware
{
    public function handle(Request $request): void
    {
        if (empty($_SESSION['user_id'])) {
            throw new HttpException('Sessão expirada. Faça login novamente.', 401);
        }
    }
}
