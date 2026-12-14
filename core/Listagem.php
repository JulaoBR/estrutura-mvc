<?php

namespace core;

use core\database\QueryBuilder;
use DateTime;

/**
 * Padrão de toda listagem: paginação, pesquisa simples, condições (pesquisa avançada) e ordenação,
 * lidos da query string e validados contra a lista de campos da tela. Ver docs/API.md#listagens.
 *
 * Response::ok(Listagem::consultar(Usuario::query(), $request,
 *     campos: ['nome' => 'texto', 'ativo' => 'booleano', 'criado_em' => 'data'],
 *     busca: ['nome', 'login'],
 *     ordem: 'nome',
 * ));
 *
 * Query string: pagina, porPagina (até 2000), busca, ordem ('nome' ou '-nome'),
 * filtros (JSON: [{"campo":"nome","op":"contem","valor":"ana"}], combinados com E).
 * A tabela precisa ter a coluna id (desempate da ordenação, para a paginação ser estável).
 */
class Listagem
{
    private const POR_PAGINA = 20;
    private const MAX_BUSCA = 100;
    private const MAX_FILTROS = 10;

    /** Operadores aceitos em cada tipo de campo. */
    private const OPERADORES = [
        'texto' => ['contem', 'nao_contem', 'igual', 'diferente', 'comeca'],
        'data' => ['igual', 'apartir', 'ate', 'entre'],
        'booleano' => ['igual'],
        'lista' => ['igual', 'diferente'],
    ];

    /**
     * @param array<string, string> $campos campo => tipo (texto, data, booleano, lista); só eles filtram e ordenam
     * @param string[] $busca colunas da pesquisa simples ("contém" em qualquer uma)
     * @param string $ordem ordem padrão, ex.: 'nome' ou '-criado_em'
     */
    public static function consultar(QueryBuilder $query, Request $request, array $campos, array $busca, string $ordem): array
    {
        $pagina = self::inteiro($request, 'pagina', 1, PHP_INT_MAX, 1);
        $porPagina = self::inteiro($request, 'porPagina', 1, QueryBuilder::MAX_POR_PAGINA, self::POR_PAGINA);

        $texto = trim(self::texto($request, 'busca'));
        if (mb_strlen($texto) > self::MAX_BUSCA) {
            self::erro('busca', 'Máximo de ' . self::MAX_BUSCA . ' caracteres.');
        }
        if ($texto !== '') {
            $query->whereAny($busca, 'LIKE', '%' . QueryBuilder::escaparLike($texto) . '%');
        }

        foreach (self::filtros(self::texto($request, 'filtros'), $campos) as $filtro) {
            self::aplicar($query, $filtro, $campos[$filtro['campo']]);
        }

        $ordem = self::texto($request, 'ordem') ?: $ordem;
        $campo = ltrim($ordem, '-');
        if (!isset($campos[$campo])) {
            self::erro('ordem', 'Ordenação inválida.');
        }
        $query->orderBy($campo, str_starts_with($ordem, '-') ? 'DESC' : 'ASC')->orderBy('id');

        return $query->paginate($pagina, $porPagina);
    }

    /** Lê e valida o JSON de condições. Cada uma sai como ['campo', 'op', 'valor', 'valor2']. */
    private static function filtros(string $json, array $campos): array
    {
        if ($json === '') {
            return [];
        }

        $filtros = json_decode($json, true, 4);
        if (!is_array($filtros) || !array_is_list($filtros)) {
            self::erro('filtros', 'Filtros inválidos.');
        }
        if (count($filtros) > self::MAX_FILTROS) {
            self::erro('filtros', 'Use no máximo ' . self::MAX_FILTROS . ' condições.');
        }

        foreach ($filtros as $i => &$filtro) {
            $n = $i + 1;
            $campo = $filtro['campo'] ?? null;
            $op = $filtro['op'] ?? null;
            $valor = $filtro['valor'] ?? '';
            $valor2 = $filtro['valor2'] ?? '';

            if (!is_string($campo) || !isset($campos[$campo])) {
                self::erro('filtros', "Condição $n: campo inválido.");
            }
            if (!in_array($op, self::OPERADORES[$campos[$campo]], true)) {
                self::erro('filtros', "Condição $n: operador inválido.");
            }
            if (!is_scalar($valor) || !is_scalar($valor2)) {
                self::erro('filtros', "Condição $n: valor inválido.");
            }

            $filtro = ['campo' => $campo, 'op' => $op, 'valor' => trim((string) $valor), 'valor2' => trim((string) $valor2)];
            if ($filtro['valor'] === '' || ($op === 'entre' && $filtro['valor2'] === '')) {
                self::erro('filtros', "Condição $n: informe o valor.");
            }
            if (mb_strlen($filtro['valor']) > self::MAX_BUSCA) {
                self::erro('filtros', "Condição $n: máximo de " . self::MAX_BUSCA . ' caracteres.');
            }
        }

        return $filtros;
    }

    private static function aplicar(QueryBuilder $query, array $f, string $tipo): void
    {
        ['campo' => $c, 'op' => $op, 'valor' => $v] = $f;

        if ($tipo === 'texto') {
            $like = QueryBuilder::escaparLike($v);
            match ($op) {
                'contem' => $query->where($c, 'LIKE', "%$like%"),
                'nao_contem' => $query->whereNullOr($c, 'NOT LIKE', "%$like%"),
                'igual' => $query->where($c, 'LIKE', $like),           // LIKE sem curinga: igual sem diferenciar maiúsculas
                'diferente' => $query->whereNullOr($c, 'NOT LIKE', $like),
                'comeca' => $query->where($c, 'LIKE', "$like%"),
            };
            return;
        }

        if ($tipo === 'data') {
            $de = self::data($v);
            $ate = $op === 'entre' ? self::data($f['valor2']) : $de;
            if ($ate < $de) {
                self::erro('filtros', 'A data final é anterior à inicial.');
            }
            if ($op !== 'ate') {
                $query->where($c, '>=', "$de 00:00:00");
            }
            if ($op !== 'apartir') {
                $query->where($c, '<=', "$ate 23:59:59");
            }
            return;
        }

        if ($tipo === 'booleano' && !in_array($v, ['1', '0'], true)) {
            self::erro('filtros', 'Use 1 (sim) ou 0 (não).');
        }

        // booleano e lista
        $op === 'diferente' ? $query->whereNullOr($c, '<>', $v) : $query->where($c, $v);
    }

    /** Valida AAAA-MM-DD e devolve a mesma data. */
    private static function data(string $valor): string
    {
        $data = DateTime::createFromFormat('!Y-m-d', $valor);
        if (!$data || $data->format('Y-m-d') !== $valor) {
            self::erro('filtros', "Data inválida: $valor.");
        }

        return $valor;
    }

    private static function texto(Request $request, string $chave): string
    {
        $valor = $request->query($chave, '');
        if (!is_string($valor)) {
            self::erro($chave, 'Valor inválido.');
        }

        return $valor;
    }

    private static function inteiro(Request $request, string $chave, int $min, int $max, int $padrao): int
    {
        $valor = self::texto($request, $chave);
        if ($valor === '') {
            return $padrao;
        }
        if (!ctype_digit($valor) || (int) $valor < $min || (int) $valor > $max) {
            self::erro($chave, $max === PHP_INT_MAX ? "Use um número a partir de $min." : "Use um número de $min a $max.");
        }

        return (int) $valor;
    }

    private static function erro(string $campo, string $mensagem): never
    {
        throw new HttpException('Verifique a consulta: ' . lcfirst($mensagem), 422, [$campo => $mensagem]);
    }
}
