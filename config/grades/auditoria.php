<?php

/**
 * Grade da tela de auditoria (GET /api/auditoria). Formato em docs/API.md#listagens.
 * Uma linha por registro alterado. Para pesquisar valores, use "contém" em Campos alterados ou
 * Alterações (ex.: Alterações contém "Ana Maria", Campos alterados contém "E-mail").
 */
return [
    'ordem' => ['campo' => 'id', 'sentido' => 'desc'],
    'colunas' => [
        ['campo' => 'id', 'titulo' => 'ID', 'tipo' => 'inteiro'],
        ['campo' => 'criado_em', 'titulo' => 'Data', 'tipo' => 'datetime'],
        ['campo' => 'usuario_nome', 'titulo' => 'Usuário', 'tipo' => 'texto', 'busca' => true],
        ['campo' => 'acao', 'titulo' => 'Ação', 'tipo' => 'lista'],
        ['campo' => 'tabela', 'titulo' => 'Tabela', 'tipo' => 'lista'],
        ['campo' => 'registro_id', 'titulo' => 'Registro', 'tipo' => 'texto', 'busca' => true],
        ['campo' => 'campos', 'titulo' => 'Campos alterados', 'tipo' => 'texto', 'busca' => true],
        ['campo' => 'resumo', 'titulo' => 'Alterações', 'tipo' => 'texto', 'busca' => true],
        ['campo' => 'origem', 'titulo' => 'Origem', 'tipo' => 'texto'],
        ['campo' => 'ip', 'titulo' => 'IP', 'tipo' => 'texto'],
    ],
];
