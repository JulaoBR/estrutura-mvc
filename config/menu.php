<?php

/**
 * Menu lateral do sistema (padrão de todos os clientes).
 * Um cliente pode ter menu próprio em config/clients/<dominio>/menu.php, no mesmo formato:
 * se esse arquivo existir, ele substitui este.
 *
 * Cada item:
 *   'rotulo' => texto exibido (obrigatório)
 *   'rota'   => caminho da tela, ex.: '/clientes'  ─┐ um OU outro
 *   'itens'  => lista de subitens (submenu)        ─┘
 *   'icone'  => só no 1º nível. Nomes disponíveis: casa, pasta, usuarios, usuario, grafico,
 *               configuracoes, dinheiro, documento, calendario, caixa, carrinho, ajuda
 *   'permissao' => opcional, em qualquer nível, ex.: 'usuarios'. Quem não tem a permissão no perfil
 *               não vê o item (nem os subitens); um grupo que fica sem itens some junto.
 *               Só esconde: proteja também a rota da API com ['auth', 'permissao:usuarios'].
 *
 * Até 3 níveis. A rota só funciona se a tela existir no frontend (rota em App.tsx).
 *
 * Exemplo com 3 níveis:
 *   ['rotulo' => 'Cadastros', 'icone' => 'pasta', 'itens' => [
 *       ['rotulo' => 'Clientes', 'rota' => '/clientes'],
 *       ['rotulo' => 'Produtos', 'itens' => [
 *           ['rotulo' => 'Lista', 'rota' => '/produtos'],
 *           ['rotulo' => 'Categorias', 'rota' => '/produtos/categorias'],
 *       ]],
 *   ]],
 */
return [
    [
        'rotulo' => 'Início', 
        'rota' => '/', 
        'icone' => 'casa'
    ],
    [
        'rotulo' => 'Administração',
        'icone' => 'configuracoes',
        'itens' => [
            ['rotulo' => 'Usuários', 'rota' => '/usuarios', 'permissao' => 'usuarios'],
            ['rotulo' => 'Auditoria', 'rota' => '/auditoria', 'permissao' => 'auditoria'],
        ],
    ],
];
