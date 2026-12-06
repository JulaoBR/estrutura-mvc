<?php

namespace src\modules\home\controller;

use core\Response;
use src\modules\auth\models\Usuario;
use src\modules\auth\services\AuthService;

class HomeController
{
    public function index(): void
    {
        $usuario = AuthService::usuarioLogado();

        Response::ok([
            'saudacao' => saudacao() . ', ' . $usuario['nome'],
            'data' => data_br(),
            'totalUsuarios' => Usuario::query()->count(),
        ]);
    }
}
