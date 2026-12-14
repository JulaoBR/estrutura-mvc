<?php

namespace src\modules\usuarios\controller;

use core\database\DB;
use core\Listagem;
use core\Request;
use core\Response;
use src\modules\auth\models\Usuario;

class UsuarioController
{
    /** Listagem: colunas em config/grades/usuarios.php. */
    public function index(Request $request): void
    {
        Response::ok(Listagem::consultar('usuarios', Usuario::query(), $request, opcoes: [
            'perfil_id' => fn () => DB::select('SELECT id AS valor, nome AS rotulo FROM perfis ORDER BY nome'),
        ]));
    }
}
