<?php

namespace core\middleware;

use core\HttpException;
use core\Request;
use core\Session;

class CsrfMiddleware
{
    public function handle(Request $request): void
    {
        $token = $request->header('X-XSRF-TOKEN') ?? '';

        if ($token === '' || !hash_equals(Session::csrfToken(), $token)) {
            sys_security('Token CSRF inválido');
            throw new HttpException('Token de segurança inválido. Recarregue a página.', 403);
        }
    }
}
