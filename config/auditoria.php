<?php

/**
 * Tabelas auditadas (docs/AUDITORIA.md). Só as listadas aqui geram registro, e só quando a gravação
 * passa por Model::create/update/delete ou DB::table()->insert/update/delete (SQL cru não é auditado).
 *
 * Cada tabela:
 *   'titulo'  => nome na tela de auditoria
 *   'campos'  => título de cada coluna no DE → PARA (sem título, aparece o nome da coluna)
 *   'ignorar' => colunas que não entram na auditoria; mudar só elas não gera registro
 *   'ocultar' => colunas sensíveis: grava "(oculto)" / "(alterado)", nunca o valor
 *   'valores' => opcional, como mostrar valores fixos: ['ativo' => ['1' => 'Sim', '0' => 'Não']]
 *   'exclusao_virtual' => opcional, o campo que "exclui" sem apagar a linha:
 *        ['campo' => 'excluido_em']                          preenchido = excluído
 *        ['campo' => 'situacao', 'valor' => 'excluido']      esse valor = excluído
 *      Uma alteração que marca o campo vira "Exclusão virtual"; uma que desmarca, "Restauração".
 *
 * A chave de cada registro é a coluna id.
 */
return [
    'usuarios' => [
        'titulo' => 'Usuários',
        'campos' => [
            'id' => 'ID',
            'nome' => 'Nome',
            'login' => 'Login',
            'email' => 'E-mail',
            'ativo' => 'Ativo',
            'perfil_id' => 'Perfil',
            'dois_fatores' => 'Verificação em 2 etapas',
            'senha_hash' => 'Senha',
            'dois_fatores_segredo' => 'Segredo do app autenticador',
        ],
        'ignorar' => ['sessao_hash', 'dois_fatores_passo', 'criado_em'],
        'ocultar' => ['senha_hash', 'dois_fatores_segredo'],
        'valores' => [
            'ativo' => ['1' => 'Sim', '0' => 'Não'],
            'dois_fatores' => ['email' => 'E-mail', 'app' => 'App autenticador'],
        ],
    ],
];
