<?php

/**
 * Grade da tela de usuários (GET /api/usuarios). Formato em docs/API.md#listagens.
 * Um cliente pode ter a própria em config/clients/<dominio>/grades/usuarios.php (substitui esta).
 *
 * Cada coluna: campo, titulo, tipo (texto, decimal, data, datetime, booleano, lista) e, opcionais,
 * filtro (padrão true), ordenar (padrão true), busca (padrão false; só texto),
 * casas (decimal, padrão 2), rotulos (booleano, padrão ['Sim', 'Não']).
 * Só as colunas daqui (e o id) saem do banco.
 */
return [
    'ordem' => 'nome',
    'colunas' => [
        ['campo' => 'nome', 'titulo' => 'Nome', 'tipo' => 'texto', 'busca' => true],
        ['campo' => 'login', 'titulo' => 'Login', 'tipo' => 'texto', 'busca' => true],
        ['campo' => 'email', 'titulo' => 'E-mail', 'tipo' => 'texto', 'busca' => true],
        ['campo' => 'perfil_id', 'titulo' => 'Perfil', 'tipo' => 'lista', 'ordenar' => false],
        ['campo' => 'ativo', 'titulo' => 'Situação', 'tipo' => 'booleano', 'rotulos' => ['Ativo', 'Inativo']],
        ['campo' => 'criado_em', 'titulo' => 'Criado em', 'tipo' => 'datetime'],
    ],
];
