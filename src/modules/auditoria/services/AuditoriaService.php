<?php

namespace src\modules\auditoria\services;

use core\Auditoria;
use core\database\DB;
use core\HttpException;

/** Consulta da auditoria (permissão 'auditoria'). Tudo na conexão 'auditoria'. Ver docs/AUDITORIA.md. */
class AuditoriaService
{
    /** Opções das colunas de lista da grade. */
    public static function opcoes(): array
    {
        $lista = fn (array $itens) => fn () => array_map(
            fn ($valor, $rotulo) => ['valor' => $valor, 'rotulo' => $rotulo],
            array_keys($itens),
            $itens,
        );

        return ['acao' => $lista(Auditoria::ACOES), 'tabela' => $lista(Auditoria::titulos())];
    }

    /**
     * Um registro com o DE → PARA campo a campo, a vida do registro (todos os eventos da mesma
     * tabela e id) e o que foi gravado na mesma operação (ex.: os itens de um pedido).
     */
    public static function detalhes(string $id): array
    {
        return DB::em('auditoria', function () use ($id) {
            $registro = ctype_digit($id) ? DB::first('SELECT * FROM auditoria WHERE id = ?', [$id]) : null;
            if (!$registro) {
                throw new HttpException('Registro de auditoria não encontrado.', 404);
            }

            $config = Auditoria::tabela($registro['tabela']);
            $antes = json_decode($registro['antes'] ?? 'null', true) ?? [];
            $depois = json_decode($registro['depois'] ?? 'null', true) ?? [];
            $valores = [];
            foreach (array_keys($antes + $depois) as $campo) {
                $de = Auditoria::valor($config, $campo, $antes[$campo] ?? null);
                $para = Auditoria::valor($config, $campo, $depois[$campo] ?? null);
                $valores[] = ['campo' => $campo, 'titulo' => $config['campos'][$campo] ?? $campo, 'de' => $de, 'para' => $para, 'mudou' => $de !== $para];
            }

            $historico = DB::table('auditoria')
                ->select('id', 'criado_em', 'usuario_nome', 'acao', 'campos')
                ->where('tabela', $registro['tabela'])
                ->where('registro_id', $registro['registro_id'])
                ->orderBy('id')
                ->limit(500)
                ->get();

            $operacao = DB::table('auditoria')
                ->select('id', 'tabela', 'registro_id', 'acao', 'resumo')
                ->where('operacao', $registro['operacao'])
                ->where('id', '<>', $registro['id'])
                ->orderBy('sequencia')
                ->get();

            unset($registro['antes'], $registro['depois']);

            return self::rotulos($registro) + [
                'valores' => $valores, // DE → PARA campo a campo
                'historico' => array_map([self::class, 'rotulos'], $historico),
                'mesma_operacao' => array_map([self::class, 'rotulos'], $operacao), // gravados na mesma requisição
            ];
        });
    }

    /** Acrescenta o rótulo da ação e o título da tabela, quando a linha tem esses campos. */
    private static function rotulos(array $linha): array
    {
        if (isset($linha['acao'])) {
            $linha['acao_rotulo'] = Auditoria::ACOES[$linha['acao']] ?? $linha['acao'];
        }
        if (isset($linha['tabela'])) {
            $linha['tabela_titulo'] = Auditoria::tabela($linha['tabela'])['titulo'] ?? $linha['tabela'];
        }

        return $linha;
    }
}
