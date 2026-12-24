<?php

namespace src\modules\auditoria\controller;

use core\database\DB;
use core\Listagem;
use core\Request;
use core\Response;
use src\modules\auditoria\services\AuditoriaService;

/** Tela de auditoria: grade (config/grades/auditoria.php) e detalhes. Somente leitura. */
class AuditoriaController
{
    public function index(Request $request): void
    {
        Response::ok(DB::em('auditoria', fn () => Listagem::consultar('auditoria', DB::table('auditoria'), $request,
            opcoes: AuditoriaService::opcoes(),
            // Detalhes: DE → PARA, vida do registro e mesma operação (frontend: modules/auditoria/DetalheAuditoria.tsx).
            acoes: [
                ['acao' => 'detalhes', 'rotulo' => 'Detalhes', 'icone' => 'ver', 'formulario' => '/auditoria/{id}', 'modo' => 'modal'],
            ],
        )));
    }

    public function show(Request $request): void
    {
        Response::ok(AuditoriaService::detalhes($request->params['id']));
    }
}
