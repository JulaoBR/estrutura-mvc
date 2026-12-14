<?php

namespace src\modules\menu\services;

use config\Config;
use RuntimeException;
use src\modules\auth\services\AuthService;

/**
 * Lê o menu de config/clients/<dominio>/menu.php ou, se não existir, de config/menu.php,
 * e valida a estrutura. Erro no arquivo vira exceção com a posição do item (vai para o log).
 * Remove os itens cuja 'permissao' o usuário não tem, e os grupos que ficarem vazios.
 * Esconder do menu não protege: a proteção é o middleware 'permissao:x' na rota da API.
 */
class MenuService
{
    private const MAX_NIVEIS = 3;

    public static function menu(): array
    {
        $raiz = dirname(__DIR__, 4) . '/config';
        $arquivo = "$raiz/clients/" . Config::host() . '/menu.php';
        if (!is_file($arquivo)) {
            $arquivo = "$raiz/menu.php";
        }

        $menu = require $arquivo;
        if (!is_array($menu) || !array_is_list($menu)) {
            throw new RuntimeException("Menu inválido em $arquivo: o arquivo precisa retornar uma lista de itens.");
        }

        return self::validar($menu, 1, 'menu', $arquivo);
    }

    /** Confere cada item (inclusive os que o usuário não vê) e devolve só os visíveis, com as chaves conhecidas. */
    private static function validar(array $itens, int $nivel, string $caminho, string $arquivo): array
    {
        $saida = [];

        foreach ($itens as $i => $item) {
            $onde = "{$caminho}[$i]";
            $erro = fn(string $msg) => new RuntimeException("Menu inválido em $arquivo, $onde: $msg");

            if (!is_array($item)) {
                throw $erro('cada item precisa ser um array.');
            }

            $desconhecidas = array_diff(array_keys($item), ['rotulo', 'rota', 'itens', 'icone', 'permissao']);
            if ($desconhecidas) {
                throw $erro('chave desconhecida: ' . implode(', ', $desconhecidas) . '.');
            }
            if (!is_string($item['rotulo'] ?? null) || trim($item['rotulo']) === '') {
                throw $erro("'rotulo' é obrigatório.");
            }
            if (isset($item['rota']) === isset($item['itens'])) {
                throw $erro("use 'rota' (link) ou 'itens' (submenu), um dos dois.");
            }
            if (isset($item['icone']) && $nivel > 1) {
                throw $erro("'icone' só pode ser usado no 1º nível.");
            }
            if (isset($item['permissao']) && (!is_string($item['permissao']) || trim($item['permissao']) === '')) {
                throw $erro("'permissao' precisa ser um texto, ex.: 'usuarios'.");
            }

            $limpo = ['rotulo' => $item['rotulo']];

            if (isset($item['icone'])) {
                $limpo['icone'] = (string) $item['icone'];
            }

            if (isset($item['rota'])) {
                if (!is_string($item['rota']) || !str_starts_with($item['rota'], '/')) {
                    throw $erro("'rota' precisa começar com /.");
                }
                $limpo['rota'] = $item['rota'];
            } else {
                if (!is_array($item['itens']) || !array_is_list($item['itens']) || !$item['itens']) {
                    throw $erro("'itens' precisa ser uma lista com pelo menos um item.");
                }
                if ($nivel === self::MAX_NIVEIS) {
                    throw $erro('o menu aceita no máximo ' . self::MAX_NIVEIS . ' níveis.');
                }
                $limpo['itens'] = self::validar($item['itens'], $nivel + 1, "$onde.itens", $arquivo);
            }

            $semPermissao = isset($item['permissao']) && !AuthService::pode($item['permissao']);
            $grupoVazio = isset($limpo['itens']) && !$limpo['itens'];
            if ($semPermissao || $grupoVazio) {
                continue;
            }

            $saida[] = $limpo;
        }

        return $saida;
    }
}
