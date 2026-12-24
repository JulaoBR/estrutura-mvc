<?php

namespace core;

use config\Config;
use core\database\QueryBuilder;
use DateTime;
use RuntimeException;

/**
 * Padrão de toda listagem. As colunas vêm de config/grades/<nome>.php (ou do cliente, em
 * config/clients/<dominio>/grades/<nome>.php); o controller só informa a consulta base e as
 * opções das colunas do tipo 'lista'. Ver docs/API.md#listagens.
 *
 * Response::ok(Listagem::consultar('usuarios', Usuario::query(), $request,
 *     opcoes: ['perfil_id' => fn () => DB::select('SELECT id AS valor, nome AS rotulo FROM perfis ORDER BY nome')],
 *     topo: [['acao' => 'novo', 'rotulo' => 'Novo usuário', 'formulario' => '/usuarios/novo']],
 *     acoes: [
 *         ['acao' => 'editar', 'rotulo' => 'Editar', 'icone' => 'editar', 'formulario' => '/usuarios/{id}'],
 *         // grupo (dropdown): o gatilho é o ícone (no topo, o rótulo com ▾); os itens são botões comuns
 *         ['acao' => 'mais', 'rotulo' => 'Mais ações', 'icone' => 'mais', 'itens' => [
 *             ['acao' => 'desativar', 'rotulo' => 'Desativar', 'api' => 'PUT /usuarios/{id}/desativar', 'se' => ['ativo' => 1]],
 *         ]],
 *     ],
 * ));
 *
 * Query string: pagina, porPagina (até 2000), busca, ordem ('nome' ou '-nome'),
 * filtros (JSON: [{"campo":"nome","op":"contem","valor":"ana"}], combinados com E)
 * e definicao=1 (primeira carga da tela: devolve também a definição da grade e as opções).
 * A tabela precisa ter a coluna id, declarada como primeira coluna da grade (desempata a ordenação).
 */
class Listagem
{
    private const POR_PAGINA = 20;
    private const MAX_BUSCA = 100;
    private const MAX_FILTROS = 10;

    /** Operadores aceitos em cada tipo de coluna (os mesmos de FiltroAvancado.tsx). */
    private const OPERADORES = [
        'texto' => ['contem', 'nao_contem', 'igual', 'diferente', 'comeca'],
        'inteiro' => ['igual', 'diferente', 'maior', 'menor', 'entre'],
        'decimal' => ['igual', 'diferente', 'maior', 'menor', 'entre'],
        'data' => ['igual', 'apartir', 'ate', 'entre'],
        'datetime' => ['igual', 'apartir', 'ate', 'entre'],
        'booleano' => ['igual'],
        'lista' => ['igual', 'diferente'],
    ];

    /** Chaves de cada coluna no arquivo da grade, com o valor padrão das opcionais. */
    private const PADRAO_COLUNA = ['filtro' => true, 'ordenar' => true, 'busca' => false];

    /**
     * @param string $grade nome do arquivo em config/grades/ (sem .php)
     * @param array<string, callable> $opcoes campo => função que devolve [['valor' => .., 'rotulo' => ..]];
     *        obrigatória para cada coluna 'lista'; só roda quando a definição é pedida
     * @param array $acoes botões por linha (só o ícone, à esquerda): acao, rotulo, icone e api ('PUT /caminho/{id}', com confirmar opcional)
     *        ou formulario ('/usuarios/{id}', com modo 'pagina' ou 'modal'); se (['campo' => valor]) mostra
     *        o botão só nas linhas com esse valor. Ver docs/API.md#botões-acoes-e-topo
     * @param array $topo botões acima da grade (ex.: "Novo"), no mesmo formato, sem {campo} nem se
     *        Em acoes e topo, um item com 'itens' (acao, rotulo, icone, itens) é um grupo: vira um dropdown.
     */
    public static function consultar(string $grade, QueryBuilder $query, Request $request, array $opcoes = [], array $acoes = [], array $topo = []): array
    {
        $definicao = self::definicao($grade);
        $colunas = array_column($definicao['colunas'], null, 'campo');

        foreach ($colunas as $campo => $coluna) {
            if ($coluna['tipo'] === 'lista' && !isset($opcoes[$campo])) {
                throw new RuntimeException("Grade '$grade': a coluna '$campo' é do tipo lista e o controller não informou opcoes['$campo'].");
            }
        }

        // Campos que os botões usam ({nome}, 'se') saem do banco mesmo se a grade do cliente não tiver a coluna.
        [$acoes, $campos] = self::botoes($acoes, 'acoes', porLinha: true);
        [$topo] = self::botoes($topo, 'topo', porLinha: false);
        $query->select(...array_unique([...array_keys($colunas), ...$campos]));

        $pagina = self::inteiro($request, 'pagina', 1, PHP_INT_MAX, 1);
        $porPagina = self::inteiro($request, 'porPagina', 1, QueryBuilder::MAX_POR_PAGINA, self::POR_PAGINA);

        $texto = trim(self::texto($request, 'busca'));
        $busca = array_keys(array_filter($colunas, fn ($c) => $c['busca']));
        if (mb_strlen($texto) > self::MAX_BUSCA) {
            self::erro('busca', 'Máximo de ' . self::MAX_BUSCA . ' caracteres.');
        }
        if ($texto !== '' && !$busca) {
            self::erro('busca', 'Esta listagem não tem pesquisa simples.');
        }
        if ($texto !== '') {
            $query->whereAny($busca, 'LIKE', '%' . QueryBuilder::escaparLike($texto) . '%');
        }

        $filtraveis = array_column(array_filter($colunas, fn ($c) => $c['filtro']), 'tipo', 'campo');
        foreach (self::filtros(self::texto($request, 'filtros'), $filtraveis) as $filtro) {
            self::aplicar($query, $filtro, $filtraveis[$filtro['campo']]);
        }

        $ordem = self::texto($request, 'ordem') ?: $definicao['ordem'];
        $campo = ltrim($ordem, '-');
        if (!($colunas[$campo]['ordenar'] ?? false)) {
            self::erro('ordem', 'Ordenação inválida.');
        }
        $query->orderBy($campo, str_starts_with($ordem, '-') ? 'DESC' : 'ASC', nullsLast: true);
        if ($campo !== 'id') {
            $query->orderBy('id'); // desempate: a paginação não repete nem pula linhas
        }

        $resultado = $query->paginate($pagina, $porPagina);

        if (self::texto($request, 'definicao') !== '1') {
            return $resultado;
        }

        foreach ($definicao['colunas'] as &$coluna) {
            if ($coluna['tipo'] === 'lista') {
                $coluna['opcoes'] = array_map(
                    fn ($o) => ['valor' => (string) $o['valor'], 'rotulo' => (string) $o['rotulo']],
                    $opcoes[$coluna['campo']](),
                );
            }
        }

        $definicao['acoes'] = $acoes;
        $definicao['topo'] = $topo;

        return ['definicao' => $definicao] + $resultado;
    }

    /**
     * Valida os botões (erro de programação vira exceção), preenche 'modo' => 'pagina' nos que abrem
     * formulário e devolve [botões, campos que eles leem da linha]. Os do topo não leem linha.
     * $noGrupo: itens de um dropdown (mostram o rótulo, com ícone opcional; sem grupo dentro).
     */
    private static function botoes(array $botoes, string $onde, bool $porLinha, bool $noGrupo = false): array
    {
        $campos = [];
        foreach ($botoes as $i => &$b) {
            $erro = fn (string $msg) => new RuntimeException("Listagem: {$onde}[$i]: $msg");

            if (is_array($b) && array_key_exists('itens', $b)) {
                if ($noGrupo) {
                    throw $erro('grupo dentro de grupo não é permitido.');
                }
                if (array_diff(array_keys($b), ['acao', 'rotulo', 'icone', 'itens'])) {
                    throw $erro('grupo usa só as chaves acao, rotulo, icone e itens.');
                }
                if (!is_string($b['acao'] ?? null) || !is_string($b['rotulo'] ?? null) || $b['rotulo'] === '') {
                    throw $erro("'acao' e 'rotulo' são obrigatórios.");
                }
                if ($porLinha && !preg_match('/^[a-z_]+$/', (string) ($b['icone'] ?? ''))) {
                    throw $erro("'icone' é obrigatório no grupo da linha, ex.: 'mais' (frontend/src/components/icones.tsx).");
                }
                if (!$porLinha && isset($b['icone'])) {
                    throw $erro("grupo do topo mostra o rótulo, sem 'icone'.");
                }
                if (!is_array($b['itens']) || !$b['itens'] || !array_is_list($b['itens'])) {
                    throw $erro("'itens' precisa ser uma lista de botões.");
                }
                [$b['itens'], $lidos] = self::botoes($b['itens'], "{$onde}[$i].itens", $porLinha, noGrupo: true);
                $campos = [...$campos, ...$lidos];
                continue;
            }

            if (!is_array($b) || array_diff(array_keys($b), ['acao', 'rotulo', 'icone', 'api', 'confirmar', 'formulario', 'modo', 'se'])) {
                throw $erro('use só as chaves acao, rotulo, icone, api, confirmar, formulario, modo e se.');
            }
            if (!is_string($b['acao'] ?? null) || !is_string($b['rotulo'] ?? null) || $b['rotulo'] === '') {
                throw $erro("'acao' e 'rotulo' são obrigatórios.");
            }
            // Na linha o botão é só o ícone (o rótulo vira a dica ao passar o mouse); no topo, só o texto.
            // No dropdown, o rótulo com o ícone opcional.
            if ($porLinha && !$noGrupo && !isset($b['icone'])) {
                throw $erro("'icone' é obrigatório no botão da linha, ex.: 'editar' (frontend/src/components/icones.tsx).");
            }
            if (!$porLinha && !$noGrupo && isset($b['icone'])) {
                throw $erro("botão do topo mostra o rótulo, sem 'icone'.");
            }
            if (isset($b['icone']) && !preg_match('/^[a-z_]+$/', (string) $b['icone'])) {
                throw $erro("'icone' precisa ser o nome de um ícone de frontend/src/components/icones.tsx.");
            }
            if (isset($b['api']) === isset($b['formulario'])) {
                throw $erro("informe 'api' (chamada à API) ou 'formulario' (tela de cadastro), um dos dois.");
            }
            if (isset($b['api']) && !preg_match('#^(POST|PUT|DELETE) /\S+$#', (string) $b['api'])) {
                throw $erro("'api' precisa ser 'POST|PUT|DELETE /caminho', ex.: 'PUT /usuarios/{id}/desativar'.");
            }
            if (isset($b['formulario']) && !preg_match('#^/\S+$#', (string) $b['formulario'])) {
                throw $erro("'formulario' precisa ser o caminho da tela, ex.: '/usuarios/{id}' ou '/usuarios/novo'.");
            }
            if (isset($b['formulario'])) {
                $b['modo'] ??= 'pagina';
                if (!in_array($b['modo'], ['pagina', 'modal'], true)) {
                    throw $erro("'modo' precisa ser 'pagina' ou 'modal'.");
                }
            } elseif (isset($b['modo'])) {
                throw $erro("'modo' só vale com 'formulario'.");
            }
            if (isset($b['confirmar']) && !isset($b['api'])) {
                throw $erro("'confirmar' só vale com 'api'.");
            }
            if (isset($b['se']) && (!is_array($b['se']) || array_filter($b['se'], fn ($v) => !is_scalar($v)))) {
                throw $erro("'se' precisa ser ['campo' => valor].");
            }

            preg_match_all('/\{(\w+)\}/', ($b['api'] ?? '') . ' ' . ($b['formulario'] ?? '') . ' ' . ($b['confirmar'] ?? ''), $marcas);
            $lidos = [...$marcas[1], ...array_keys($b['se'] ?? [])];
            if ($lidos && !$porLinha) {
                throw $erro("botão do topo não tem linha: sem {campo} e sem 'se'.");
            }
            $campos = [...$campos, ...$lidos];
        }

        foreach ($campos as $campo) {
            if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', (string) $campo)) {
                throw new RuntimeException("Listagem: campo inválido nos botões: $campo");
            }
        }

        return [$botoes, $campos];
    }

    /** Lê e valida config/grades/<nome>.php. Erro no arquivo vira exceção com a posição (vai para o log). */
    private static function definicao(string $grade): array
    {
        if (!preg_match('/^[a-z0-9_-]+$/', $grade)) {
            throw new RuntimeException("Nome de grade inválido: $grade");
        }

        $arquivo = Config::arquivo("grades/$grade.php");
        if (!is_file($arquivo)) {
            throw new RuntimeException("Grade '$grade' não encontrada: crie config/grades/$grade.php.");
        }

        $definicao = require $arquivo;
        $erro = fn (string $onde, string $msg) => new RuntimeException("Grade inválida em $arquivo, $onde: $msg");

        if (!is_array($definicao) || array_diff(array_keys($definicao), ['ordem', 'colunas'])) {
            throw $erro('raiz', "o arquivo precisa retornar ['colunas' => [...]], com 'ordem' opcional.");
        }
        if (!is_array($definicao['colunas'] ?? null) || !array_is_list($definicao['colunas']) || !$definicao['colunas']) {
            throw $erro('colunas', 'precisa ser uma lista com pelo menos uma coluna.');
        }

        $colunas = [];
        foreach ($definicao['colunas'] as $i => $c) {
            $onde = "colunas[$i]";
            if (!is_array($c)) {
                throw $erro($onde, 'cada coluna precisa ser um array.');
            }

            $desconhecidas = array_diff(array_keys($c), ['campo', 'titulo', 'tipo', 'filtro', 'ordenar', 'busca', 'casas', 'rotulos', 'total']);
            if ($desconhecidas) {
                throw $erro($onde, 'chave desconhecida: ' . implode(', ', $desconhecidas) . '.');
            }
            if (!is_string($c['campo'] ?? null) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $c['campo'])) {
                throw $erro($onde, "'campo' é obrigatório e precisa ser o nome de uma coluna.");
            }
            if (isset($colunas[$c['campo']])) {
                throw $erro($onde, "campo '{$c['campo']}' repetido.");
            }
            if (!is_string($c['titulo'] ?? null) || trim($c['titulo']) === '') {
                throw $erro($onde, "'titulo' é obrigatório.");
            }
            if (!isset(self::OPERADORES[$c['tipo'] ?? ''])) {
                throw $erro($onde, "tipo desconhecido '" . ($c['tipo'] ?? '') . "'. Use: " . implode(', ', array_keys(self::OPERADORES)) . '.');
            }
            foreach (array_keys(self::PADRAO_COLUNA) as $chave) {
                if (isset($c[$chave]) && !is_bool($c[$chave])) {
                    throw $erro($onde, "'$chave' precisa ser true ou false.");
                }
            }
            if (!empty($c['busca']) && $c['tipo'] !== 'texto') {
                throw $erro($onde, "'busca' só vale para o tipo texto.");
            }
            if (isset($c['casas']) && ($c['tipo'] !== 'decimal' || !is_int($c['casas']) || $c['casas'] < 0 || $c['casas'] > 6)) {
                throw $erro($onde, "'casas' só vale para o tipo decimal, de 0 a 6.");
            }
            // Soma das linhas da página (na tela, respeitando a pesquisa e os filtros), no rodapé da grade.
            if (isset($c['total']) && (!in_array($c['tipo'], ['inteiro', 'decimal'], true) || $c['campo'] === 'id' || !is_bool($c['total']))) {
                throw $erro($onde, "'total' (true/false) só vale para o tipo inteiro ou decimal, e não para o id.");
            }
            $rotulosOk = is_array($c['rotulos'] ?? null) && array_is_list($c['rotulos']) && count($c['rotulos']) === 2
                && is_string($c['rotulos'][0]) && is_string($c['rotulos'][1]);
            if (isset($c['rotulos']) && ($c['tipo'] !== 'booleano' || !$rotulosOk)) {
                throw $erro($onde, "'rotulos' só vale para o tipo booleano: ['Sim', 'Não'].");
            }

            $c += self::PADRAO_COLUNA;
            if ($c['tipo'] === 'decimal') {
                $c += ['casas' => 2];
            }
            if ($c['tipo'] === 'booleano') {
                $c += ['rotulos' => ['Sim', 'Não']];
            }
            $colunas[$c['campo']] = $c;
        }

        // Toda grade começa pelo id da tabela, declarado no arquivo (o título e as marcas ficam a critério da grade).
        if (array_key_first($colunas) !== 'id') {
            throw $erro('colunas', "a primeira coluna precisa ser o id, ex.: ['campo' => 'id', 'titulo' => 'ID', 'tipo' => 'inteiro'].");
        }

        // Ordem ao abrir a grade: ['campo' => 'nome', 'sentido' => 'asc'|'desc'] ou, sem ela, o id decrescente.
        // Para o frontend (e a query string) vira 'nome' ou '-nome'.
        $ordem = $definicao['ordem'] ?? ['campo' => 'id', 'sentido' => 'desc'];
        $ordemOk = is_array($ordem) && !array_diff(array_keys($ordem), ['campo', 'sentido'])
            && ($colunas[$ordem['campo'] ?? '']['ordenar'] ?? false)
            && in_array($ordem['sentido'] ?? '', ['asc', 'desc'], true);
        if (!$ordemOk) {
            throw $erro('ordem', "use ['campo' => 'nome', 'sentido' => 'asc'] ou 'desc'; a coluna precisa estar em 'colunas' com ordenar true (sem 'ordem', vale o id decrescente).");
        }

        return ['ordem' => ($ordem['sentido'] === 'desc' ? '-' : '') . $ordem['campo'], 'colunas' => array_values($colunas)];
    }

    /** Lê e valida o JSON de condições. Cada uma sai como ['campo', 'op', 'valor', 'valor2']. */
    private static function filtros(string $json, array $tipos): array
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

            if (!is_string($campo) || !isset($tipos[$campo])) {
                self::erro('filtros', "Condição $n: campo inválido.");
            }
            if (!in_array($op, self::OPERADORES[$tipos[$campo]], true)) {
                self::erro('filtros', "Condição $n: operador inválido.");
            }
            if (!is_scalar($valor) || !is_scalar($valor2)) {
                self::erro('filtros', "Condição $n: valor inválido.");
            }

            $filtro = ['campo' => $campo, 'op' => $op, 'valor' => trim((string) $valor), 'valor2' => trim((string) $valor2)];
            if ($filtro['valor'] === '' || ($op === 'entre' && $filtro['valor2'] === '')) {
                self::erro('filtros', "Condição $n: informe o valor.");
            }
            if (mb_strlen($filtro['valor']) > self::MAX_BUSCA || mb_strlen($filtro['valor2']) > self::MAX_BUSCA) {
                self::erro('filtros', "Condição $n: máximo de " . self::MAX_BUSCA . ' caracteres.');
            }
        }

        return $filtros;
    }

    private static function aplicar(QueryBuilder $query, array $f, string $tipo): void
    {
        ['campo' => $c, 'op' => $op, 'valor' => $v, 'valor2' => $v2] = $f;

        switch ($tipo) {
            case 'texto':
                $like = QueryBuilder::escaparLike($v);
                match ($op) {
                    'contem' => $query->where($c, 'LIKE', "%$like%"),
                    'nao_contem' => $query->whereNullOr($c, 'NOT LIKE', "%$like%"),
                    'igual' => $query->where($c, 'LIKE', $like),           // LIKE sem curinga: igual sem diferenciar maiúsculas
                    'diferente' => $query->whereNullOr($c, 'NOT LIKE', $like),
                    'comeca' => $query->where($c, 'LIKE', "$like%"),
                };
                return;

            case 'inteiro':
            case 'decimal':
                foreach ($op === 'entre' ? [$v, $v2] : [$v] as $numero) {
                    if ($tipo === 'inteiro' && !preg_match('/^-?\d{1,18}$/', $numero)) {
                        self::erro('filtros', "Número inteiro inválido: $numero.");
                    }
                    if (!is_numeric($numero)) {
                        self::erro('filtros', "Número inválido: $numero. Use ponto como separador decimal.");
                    }
                }
                if ($op === 'entre' && (float) $v2 < (float) $v) {
                    self::erro('filtros', 'O valor final é menor que o inicial.');
                }
                match ($op) {
                    'igual' => $query->where($c, '=', $v),
                    'diferente' => $query->whereNullOr($c, '<>', $v),
                    'maior' => $query->where($c, '>', $v),
                    'menor' => $query->where($c, '<', $v),
                    'entre' => $query->where($c, '>=', $v)->where($c, '<=', $v2),
                };
                return;

            case 'data':
            case 'datetime':
                $de = self::data($v);
                $ate = $op === 'entre' ? self::data($v2) : $de;
                if ($ate < $de) {
                    self::erro('filtros', 'A data final é anterior à inicial.');
                }
                // datetime: o dia inteiro, de 00:00:00 a 23:59:59
                [$inicio, $fim] = $tipo === 'datetime' ? [' 00:00:00', ' 23:59:59'] : ['', ''];
                if ($op !== 'ate') {
                    $query->where($c, '>=', $de . $inicio);
                }
                if ($op !== 'apartir') {
                    $query->where($c, '<=', $ate . $fim);
                }
                return;

            case 'booleano':
                if (!in_array($v, ['1', '0'], true)) {
                    self::erro('filtros', 'Use 1 (sim) ou 0 (não).');
                }
                $query->where($c, $v);
                return;

            case 'lista':
                $op === 'diferente' ? $query->whereNullOr($c, '<>', $v) : $query->where($c, $v);
                return;
        }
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
