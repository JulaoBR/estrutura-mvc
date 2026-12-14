<?php

namespace src\modules\usuarios\controller;

use core\database\DB;
use core\Listagem;
use core\Request;
use core\Response;
use src\modules\auth\models\Usuario;

class UsuarioController
{
    public function index(Request $request): void
    {
        Response::ok(Listagem::consultar(Usuario::query(), $request,
            campos: [
                'nome' => 'texto',
                'login' => 'texto',
                'email' => 'texto',
                'perfil_id' => 'lista',
                'ativo' => 'booleano',
                'criado_em' => 'data',
            ],
            busca: ['nome', 'login', 'email'],
            ordem: 'nome',
        ));
    }

    /** Perfis para o filtro e a coluna "Perfil" da listagem. */
    public function perfis(): void
    {
        Response::ok(DB::table('perfis')->select('id', 'nome')->orderBy('nome')->get());
    }
}
