<?php

/**
 * Grade da tela de usuários (GET /api/usuarios). Formato em docs/API.md#listagens.
 * Um cliente pode ter a própria em config/clients/<dominio>/grades/usuarios.php (substitui esta).
 *
 * Cada coluna: campo, titulo, tipo (texto, inteiro, decimal, data, datetime, booleano, lista) e, opcionais,
 * filtro (padrão true), ordenar (padrão true), busca (padrão false; só texto),
 * casas (decimal, padrão 2), rotulos (booleano, padrão ['Sim', 'Não']),
 * total (inteiro/decimal: soma das linhas da página no rodapé da grade).
 * 'ordem' (opcional): como a grade abre ordenada, ['campo' => <coluna>, 'sentido' => 'asc' ou 'desc'].
 *   asc = crescente (1, 2, 3... / A a Z / datas mais antigas primeiro); desc = decrescente.
 *   Sem 'ordem', vale ['campo' => 'id', 'sentido' => 'desc'] (mais novos primeiro).
 *   A coluna precisa estar em 'colunas' com ordenar true. Se o usuário clicar no título de uma
 *   coluna, a escolha dele vale no lugar desta.
 * Só as colunas daqui saem do banco. A primeira coluna é sempre o id (obrigatório; o título é livre).
 */
return [
    'ordem' => ['campo' => 'id', 'sentido' => 'desc'],
    'colunas' => [
        ['campo' => 'id', 'titulo' => 'ID', 'tipo' => 'inteiro'],
        ['campo' => 'nome', 'titulo' => 'Nome', 'tipo' => 'texto', 'busca' => true],
        ['campo' => 'login', 'titulo' => 'Login', 'tipo' => 'texto', 'busca' => true],
        ['campo' => 'email', 'titulo' => 'E-mail', 'tipo' => 'texto', 'busca' => true],
        ['campo' => 'perfil_id', 'titulo' => 'Perfil', 'tipo' => 'lista', 'ordenar' => false],
        ['campo' => 'ativo', 'titulo' => 'Situação', 'tipo' => 'booleano', 'rotulos' => ['Ativo', 'Inativo']],
        ['campo' => 'criado_em', 'titulo' => 'Criado em', 'tipo' => 'datetime'],
    ],
];
