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

    // ===== MODELO DE DEMONSTRAÇÃO (3 grupos com 3 níveis): as telas ainda não existem =====
    [
        'rotulo' => 'Cadastros',
        'icone' => 'pasta',
        'itens' => [
            ['rotulo' => 'Clientes', 'rota' => '/clientes'],
            [
                'rotulo' => 'Produtos',
                'itens' => [
                    ['rotulo' => 'Lista de produtos', 'rota' => '/produtos'],
                    ['rotulo' => 'Categorias', 'rota' => '/produtos/categorias'],
                    ['rotulo' => 'Unidades de medida', 'rota' => '/produtos/unidades'],
                ],
            ],
            [
                'rotulo' => 'Fornecedores',
                'itens' => [
                    ['rotulo' => 'Lista de fornecedores', 'rota' => '/fornecedores'],
                    ['rotulo' => 'Contatos', 'rota' => '/fornecedores/contatos'],
                ],
            ],
        ],
    ],
    [
        'rotulo' => 'Financeiro',
        'icone' => 'dinheiro',
        'itens' => [
            [
                'rotulo' => 'Contas a pagar',
                'itens' => [
                    ['rotulo' => 'Lançamentos', 'rota' => '/financeiro/pagar'],
                    ['rotulo' => 'Vencidas', 'rota' => '/financeiro/pagar/vencidas'],
                ],
            ],
            [
                'rotulo' => 'Contas a receber',
                'itens' => [
                    ['rotulo' => 'Lançamentos', 'rota' => '/financeiro/receber'],
                    ['rotulo' => 'Inadimplentes', 'rota' => '/financeiro/receber/inadimplentes'],
                ],
            ],
            ['rotulo' => 'Fluxo de caixa', 'rota' => '/financeiro/fluxo-caixa'],
        ],
    ],
    [
        'rotulo' => 'Relatórios',
        'icone' => 'grafico',
        'itens' => [
            [
                'rotulo' => 'Vendas',
                'itens' => [
                    ['rotulo' => 'Por período', 'rota' => '/relatorios/vendas/periodo'],
                    ['rotulo' => 'Por cliente', 'rota' => '/relatorios/vendas/cliente'],
                    ['rotulo' => 'Por produto', 'rota' => '/relatorios/vendas/produto'],
                ],
            ],
            [
                'rotulo' => 'Estoque',
                'itens' => [
                    ['rotulo' => 'Posição atual', 'rota' => '/relatorios/estoque'],
                    ['rotulo' => 'Movimentações', 'rota' => '/relatorios/estoque/movimentacoes'],
                ],
            ],
            ['rotulo' => 'Gerencial', 'rota' => '/relatorios/gerencial'],
        ],
    ],
    // ===== FIM DO MODELO =====

    [
        'rotulo' => 'Administração',
        'icone' => 'configuracoes',
        'itens' => [
            ['rotulo' => 'Usuários', 'rota' => '/usuarios', 'permissao' => 'usuarios'],
        ],
    ],
];
