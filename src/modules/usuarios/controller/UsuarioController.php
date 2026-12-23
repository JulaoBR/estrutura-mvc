<?php

namespace src\modules\usuarios\controller;

use core\database\DB;
use core\Listagem;
use core\Request;
use core\Response;
use core\Validator;
use src\modules\auth\models\Usuario;
use src\modules\usuarios\services\UsuarioService;

class UsuarioController
{
    /** Listagem: colunas em config/grades/usuarios.php; botões em 'topo' e por linha em 'acoes'. */
    public function index(Request $request): void
    {
        Response::ok(Listagem::consultar('usuarios', Usuario::query(), $request,
            opcoes: [
                'perfil_id' => fn () => DB::select('SELECT id AS valor, nome AS rotulo FROM perfis ORDER BY nome'),
            ],
            // formulario: tela de cadastro (frontend/src/cadastros.ts); 'modo' => 'modal' abre por cima da grade.
            topo: [
                ['acao' => 'novo', 'rotulo' => 'Novo usuário', 'formulario' => '/usuarios/novo'],
            ],
            acoes: [
                ['acao' => 'editar', 'rotulo' => 'Editar', 'formulario' => '/usuarios/{id}'],
                ['acao' => 'enviar-link', 'rotulo' => 'Enviar link', 'api' => 'POST /usuarios/{id}/enviar-link',
                 'confirmar' => 'Enviar para {nome} o link para definir a senha?', 'se' => ['ativo' => 1]],
                ['acao' => 'desativar', 'rotulo' => 'Desativar', 'api' => 'PUT /usuarios/{id}/desativar',
                 'confirmar' => 'Desativar {nome}? O acesso é bloqueado na hora.', 'se' => ['ativo' => 1]],
                ['acao' => 'ativar', 'rotulo' => 'Ativar', 'api' => 'PUT /usuarios/{id}/ativar',
                 'confirmar' => 'Ativar {nome}?', 'se' => ['ativo' => 0]],
            ],
        ));
    }

    public function perfis(): void
    {
        Response::ok(UsuarioService::perfis());
    }

    public function show(Request $request): void
    {
        Response::ok(UsuarioService::buscar($request->params['id']));
    }

    public function store(Request $request): void
    {
        [$usuario, $enviado] = UsuarioService::criar(self::validar($request, novo: true), Request::ip());

        Response::ok($usuario, $enviado
            ? 'Usuário criado. O link para definir a senha foi enviado por e-mail.'
            : 'Usuário criado, mas o e-mail não foi enviado. Use "Enviar link" na lista.', 201);
    }

    public function update(Request $request): void
    {
        $usuario = UsuarioService::atualizar($request->params['id'], self::validar($request, novo: false));

        Response::ok($usuario, 'Usuário salvo.');
    }

    public function ativar(Request $request): void
    {
        UsuarioService::alterarAtivo($request->params['id'], true);

        Response::ok(null, 'Usuário ativado.');
    }

    public function desativar(Request $request): void
    {
        UsuarioService::alterarAtivo($request->params['id'], false);

        Response::ok(null, 'Usuário desativado.');
    }

    public function enviarLink(Request $request): void
    {
        $usuario = UsuarioService::enviarLink($request->params['id'], Request::ip());

        Response::ok(null, "Link enviado para {$usuario['email']}.");
    }

    /** No cadastro o e-mail é obrigatório: é por ele que o usuário define a senha. */
    private static function validar(Request $request, bool $novo): array
    {
        return Validator::validate($request->input(), [
            'nome' => 'required|max:150',
            'login' => 'required|max:100',
            'email' => ($novo ? 'required|' : '') . 'email|max:150',
            'perfil_id' => 'required',
        ]);
    }
}
