<?php

namespace src\modules\auth\controller;

use core\Request;
use core\Response;
use core\Validator;
use src\modules\auth\services\AuthService;
use src\modules\auth\services\SenhaService;

class AuthController
{
    public function login(Request $request): void
    {
        $dados = Validator::validate($request->input(), [
            'login' => 'required|max:100',
            'senha' => 'required|max:255',
        ]);

        $usuario = AuthService::login($dados['login'], $dados['senha'], Request::ip());

        Response::ok($usuario, 'Login realizado com sucesso.');
    }

    public function logout(): void
    {
        AuthService::logout();

        Response::ok(null, 'Sessão encerrada.');
    }

    public function esqueciSenha(Request $request): void
    {
        $dados = Validator::validate($request->input(), ['email' => 'required|email|max:150']);

        SenhaService::solicitar($dados['email'], Request::ip());

        Response::ok(null, 'Se o e-mail estiver cadastrado, você vai receber um link para criar uma nova senha.');
    }

    public function redefinirSenha(Request $request): void
    {
        $dados = Validator::validate($request->input(), [
            'token' => 'required|max:64',
            'senha' => 'required|min:8|max:255',
        ]);

        SenhaService::redefinir($dados['token'], $dados['senha']);

        Response::ok(null, 'Senha alterada. Entre com a nova senha.');
    }

    /** Usuário da sessão atual ou null. Rota pública: o frontend usa para saber se está logado. */
    public function me(): void
    {
        Response::ok(AuthService::usuarioLogado());
    }
}
