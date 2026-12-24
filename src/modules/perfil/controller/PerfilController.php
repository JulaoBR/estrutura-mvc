<?php

namespace src\modules\perfil\controller;

use core\HttpException;
use core\Request;
use core\Response;
use core\Validator;
use src\modules\perfil\services\PerfilService;

/** Tela "Meu perfil": só o próprio usuário logado (rotas com 'auth', sem permissão). */
class PerfilController
{
    public function update(Request $request): void
    {
        $dados = Validator::validate($request->input(), [
            'nome' => 'required|max:150',
            'email' => 'email|max:150',
        ]);

        Response::ok(PerfilService::atualizar($dados), 'Dados salvos.');
    }

    public function senha(Request $request): void
    {
        $dados = Validator::validate($request->input(), [
            'senha_atual' => 'required|max:255',
            'senha' => 'required|min:8|max:255',
        ]);

        PerfilService::trocarSenha($dados['senha_atual'], $dados['senha'], Request::ip());

        Response::ok(null, 'Senha alterada. Se você estava logado em outro dispositivo, a sessão de lá foi encerrada.');
    }

    public function iniciarDoisFatores(Request $request): void
    {
        $dados = Validator::validate($request->input(), [
            'metodo' => 'required',
            'senha_atual' => 'required|max:255',
        ]);
        if (!in_array($dados['metodo'], ['email', 'app'], true)) {
            throw new HttpException('Verifique os campos informados.', 422, ['metodo' => 'Escolha e-mail ou app autenticador.']);
        }

        $resultado = PerfilService::iniciarDoisFatores($dados['metodo'], $dados['senha_atual'], Request::ip());

        Response::ok($resultado, $dados['metodo'] === 'email' ? "Enviamos um código para {$resultado['email']}." : 'Leia o QR code no app autenticador.');
    }

    public function confirmarDoisFatores(Request $request): void
    {
        $dados = Validator::validate($request->input(), ['codigo' => 'required|max:10']);

        Response::ok(PerfilService::confirmarDoisFatores($dados['codigo']), 'Verificação em 2 etapas ligada.');
    }

    public function desligarDoisFatores(Request $request): void
    {
        $dados = Validator::validate($request->input(), ['senha_atual' => 'required|max:255']);

        Response::ok(PerfilService::desligarDoisFatores($dados['senha_atual'], Request::ip()), 'Verificação em 2 etapas desligada.');
    }
}
