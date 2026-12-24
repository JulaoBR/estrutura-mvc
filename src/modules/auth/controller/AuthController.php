<?php

namespace src\modules\auth\controller;

use core\Request;
use core\Response;
use core\Validator;
use src\modules\auth\services\AuthService;
use src\modules\auth\services\DoisFatoresService;
use src\modules\auth\services\SenhaService;

class AuthController
{
    public function login(Request $request): void
    {
        $dados = Validator::validate($request->input(), [
            'login' => 'required|max:100',
            'senha' => 'required|max:255',
        ]);

        $resultado = AuthService::login($dados['login'], $dados['senha'], Request::ip());

        // Com a verificação em 2 etapas ligada, vem { dois_fatores } e o login termina em /api/auth/codigo.
        Response::ok($resultado, isset($resultado['dois_fatores']) ? 'Informe o código de verificação.' : 'Login realizado com sucesso.');
    }

    public function codigo(Request $request): void
    {
        $dados = Validator::validate($request->input(), ['codigo' => 'required|max:10']);

        Response::ok(DoisFatoresService::confirmarLogin($dados['codigo']), 'Login realizado com sucesso.');
    }

    public function reenviarCodigo(): void
    {
        DoisFatoresService::reenviarCodigo();

        Response::ok(null, 'Enviamos um novo código para o seu e-mail.');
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
