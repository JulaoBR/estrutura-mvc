<?php

namespace src\modules\auth\controller;

use core\Request;
use core\Response;
use core\Validator;
use src\modules\auth\services\AuthService;

class AuthController
{
    public function login(Request $request): void
    {
        $dados = Validator::validate($request->input(), [
            'login' => 'required|max:100',
            'senha' => 'required|max:255',
        ]);

        $usuario = AuthService::login($dados['login'], $dados['senha'], $request->ip());

        Response::ok($usuario, 'Login realizado com sucesso.');
    }

    public function logout(): void
    {
        AuthService::logout();

        Response::ok(null, 'Sessão encerrada.');
    }

    /** Usuário da sessão atual ou null. Rota pública: o frontend usa para saber se está logado. */
    public function me(): void
    {
        Response::ok(AuthService::usuarioLogado());
    }
}
