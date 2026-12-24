<?php

namespace core;

use config\Config;
use core\database\DB;
use DateTime;
use DateTimeZone;
use RuntimeException;
use SystemLog;
use Throwable;

/**
 * Auditoria: quem incluiu, alterou ou excluiu cada registro, com o DE → PARA. Ver docs/AUDITORIA.md.
 *
 * - Quem chama é o QueryBuilder (insert/update/delete), só nas tabelas de config/auditoria.php.
 * - Os registros ficam na memória e são gravados no fim da requisição, todos com a mesma `operacao`.
 *   Um rollback do DB::transaction descarta os que foram feitos dentro dele.
 * - Grava na conexão 'auditoria' (AUDITORIA_DB_*; sem ela, o banco do cliente). Se o banco falhar, vai para
 *   um arquivo na pasta de logs e é reenviado na próxima gravação que der certo (ou por
 *   scripts/auditoria-pendentes.php). Nenhum erro daqui chega ao usuário.
 */
class Auditoria
{
    public const ACOES = [
        'inclusao' => 'Inclusão',
        'alteracao' => 'Alteração',
        'exclusao' => 'Exclusão',
        'exclusao_virtual' => 'Exclusão virtual',
        'restauracao' => 'Restauração',
    ];

    /** Bytes inválidos viram '?' em vez de o json_encode falhar e perder o antes/depois. */
    private const JSON = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    /** Depois de uma falha do banco, por quanto tempo (s) gravar direto no arquivo, sem tentar o banco. */
    private const ESPERA_APOS_FALHA = 60;

    private static array $registros = [];
    private static ?string $operacao = null;
    private static int $sequencia = 0;
    private static ?array $config = null;
    private static array $nomes = [];

    /** Configuração da tabela em config/auditoria.php, ou null se ela não é auditada. */
    public static function tabela(string $tabela): ?array
    {
        self::$config ??= require Config::arquivo('auditoria.php');

        return self::$config[$tabela] ?? null;
    }

    /** Título de cada tabela auditada: ['usuarios' => 'Usuários', ...]. */
    public static function titulos(): array
    {
        self::tabela('');

        return array_map(fn ($config) => $config['titulo'] ?? '', self::$config);
    }

    /** Um update nessas colunas precisa ser auditado? (Não, se a tabela não é auditada ou se só muda colunas ignoradas.) */
    public static function auditaColunas(string $tabela, array $colunas): bool
    {
        $config = self::tabela($tabela);

        return $config !== null && array_diff($colunas, $config['ignorar'] ?? []) !== [];
    }

    public static function inclusao(string $tabela, int|string $id, array $dados): void
    {
        self::registrar('inclusao', $tabela, $id, null, ['id' => $id] + $dados);
    }

    /** $antes: a linha antes do update; $depois: a mesma linha com os valores novos. */
    public static function alteracao(string $tabela, array $antes, array $depois): void
    {
        $config = self::tabela($tabela);
        $acao = 'alteracao';

        if ($virtual = $config['exclusao_virtual'] ?? null) {
            $excluido = fn ($valor) => array_key_exists('valor', $virtual)
                ? self::texto($valor) === self::texto($virtual['valor'])
                : self::texto($valor) !== null && self::texto($valor) !== '';
            $estava = $excluido($antes[$virtual['campo']] ?? null);
            $ficou = $excluido($depois[$virtual['campo']] ?? null);
            $acao = !$estava && $ficou ? 'exclusao_virtual' : ($estava && !$ficou ? 'restauracao' : 'alteracao');
        }

        self::registrar($acao, $tabela, $antes['id'] ?? '', $antes, $depois);
    }

    public static function exclusao(string $tabela, array $antes): void
    {
        self::registrar('exclusao', $tabela, $antes['id'] ?? '', $antes, null);
    }

    /** Ponto atual, para o DB::transaction descartar o que vier depois se houver rollback. */
    public static function marca(): int
    {
        return count(self::$registros);
    }

    public static function descartar(int $marca): void
    {
        array_splice(self::$registros, $marca);
    }

    /** Fim da requisição (register_shutdown_function): grava no banco ou, se ele falhar, no arquivo. */
    public static function gravar(): void
    {
        if (!self::$registros) {
            return;
        }
        $registros = self::$registros;
        self::$registros = [];

        try {
            if (self::emFalha()) {
                throw new RuntimeException('banco de auditoria falhou há menos de ' . self::ESPERA_APOS_FALHA . ' s');
            }
            DB::em('auditoria', fn () => self::inserir($registros, conferir: false));
        } catch (Throwable $e) {
            self::paraArquivo($registros, $e);
            return;
        }

        // O banco voltou: aproveita para mandar o que ficou no arquivo. Uma falha aqui não perde nada,
        // porque o arquivo só é esvaziado depois de tudo inserido.
        try {
            self::reenviarPendentes();
        } catch (Throwable $e) {
            sys_log(L_ERROR, 'Auditoria: falha ao reenviar o arquivo pendente: ' . $e->getMessage());
        }
    }

    /**
     * Manda para o banco o que está no arquivo pendente e esvazia o arquivo. Devolve quantos registros leu.
     * Registros que já estão no banco (mesma operacao + sequencia) são pulados.
     */
    public static function reenviarPendentes(): int
    {
        $arquivo = self::arquivo('pendente') . '.jsonl';
        if (!is_file($arquivo) || filesize($arquivo) === 0) {
            return 0;
        }

        $fp = fopen($arquivo, 'c+');
        // Outro processo já está reenviando: deixa com ele.
        if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
            return 0;
        }

        try {
            $registros = [];
            while (($linha = fgets($fp)) !== false) {
                if (trim($linha) !== '' && is_array($registro = json_decode($linha, true))) {
                    $registros[] = $registro;
                }
            }

            DB::em('auditoria', fn () => self::inserir($registros, conferir: true));
            ftruncate($fp, 0); // não apaga o arquivo: quem estiver esperando o lock para acrescentar continua no mesmo arquivo
            @unlink(self::arquivo('falha'));

            return count($registros);
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    private static function registrar(string $acao, string $tabela, int|string $id, ?array $antes, ?array $depois): void
    {
        $config = self::tabela($tabela);
        $ignorar = array_flip($config['ignorar'] ?? []);
        $antes = $antes === null ? null : array_diff_key($antes, $ignorar);
        $depois = $depois === null ? null : array_diff_key($depois, $ignorar);

        // Campos que entram no resumo: na alteração, os que mudaram; na inclusão e na exclusão, os preenchidos.
        $mudaram = [];
        foreach (array_keys($depois ?? $antes) as $campo) {
            $de = self::texto($antes[$campo] ?? null);
            $para = self::texto($depois[$campo] ?? null);
            if ($de !== $para && $campo !== 'id') {
                $mudaram[] = $campo;
            }
        }
        if (!$mudaram) {
            return; // salvou sem mudar nada
        }

        // Colunas sensíveis: nunca o valor.
        foreach ($config['ocultar'] ?? [] as $campo) {
            $mudou = in_array($campo, $mudaram, true);
            if ($antes !== null && array_key_exists($campo, $antes)) {
                $antes[$campo] = $antes[$campo] === null ? null : '(oculto)';
            }
            if ($depois !== null && array_key_exists($campo, $depois)) {
                $depois[$campo] = $depois[$campo] === null ? null : ($mudou && $antes !== null ? '(alterado)' : '(oculto)');
            }
        }

        $titulo = fn ($campo) => $config['campos'][$campo] ?? $campo;
        $valor = function ($campo, $v) use ($config) {
            $t = self::valor($config, $campo, $v);
            return $t === null || $t === '' ? '(vazio)' : mb_strimwidth($t, 0, 100, '…');
        };
        $resumo = array_map(fn ($campo) => $titulo($campo) . ': ' . match (true) {
            $antes === null => $valor($campo, $depois[$campo]),
            $depois === null => $valor($campo, $antes[$campo]),
            default => $valor($campo, $antes[$campo] ?? null) . ' → ' . $valor($campo, $depois[$campo] ?? null),
        }, $mudaram);

        if (!self::$registros) {
            register_shutdown_function([self::class, 'gravar']);
        }
        $usuarioId = $_SESSION['user_id'] ?? null;
        $requisicao = new Request();

        self::$registros[] = [
            'operacao' => self::$operacao ??= bin2hex(random_bytes(16)),
            'sequencia' => ++self::$sequencia,
            // No terminal o fuso padrão é UTC (só o index.php aplica o APP_TIMEZONE).
            'criado_em' => (new DateTime('now', new DateTimeZone(Config::get('APP_TIMEZONE', 'America/Sao_Paulo'))))->format('Y-m-d H:i:s'),
            'usuario_id' => $usuarioId,
            'usuario_nome' => $usuarioId ? self::nome($usuarioId) : null,
            'ip' => PHP_SAPI === 'cli' ? null : Request::ip(),
            'origem' => PHP_SAPI === 'cli'
                ? 'terminal: ' . ($_SERVER['argv'][0] ?? '-')
                : $requisicao->method() . ' ' . $requisicao->path(),
            'acao' => $acao,
            'tabela' => $tabela,
            'registro_id' => (string) $id,
            'campos' => implode(', ', array_map($titulo, $mudaram)),
            'resumo' => implode(' · ', $resumo),
            'antes' => $antes === null ? null : json_encode($antes, self::JSON),
            'depois' => $depois === null ? null : json_encode($depois, self::JSON),
        ];
    }

    /** Valor para mostrar: com o rótulo de 'valores' da config (1 → Sim), se houver. */
    public static function valor(?array $config, string $campo, mixed $valor): ?string
    {
        $texto = self::texto($valor);

        return $texto === null ? null : ($config['valores'][$campo][$texto] ?? $texto);
    }

    /** Nome do usuário logado, como era na hora (fica gravado mesmo que ele mude depois). */
    private static function nome(int|string $id): ?string
    {
        return self::$nomes[$id] ??= DB::first('SELECT nome FROM usuarios WHERE id = ?', [$id])['nome'] ?? null;
    }

    /** Valor como texto para comparar e mostrar (1 e '1' são iguais; null continua null). */
    private static function texto(mixed $valor): ?string
    {
        return match (true) {
            $valor === null => null,
            is_bool($valor) => $valor ? '1' : '0',
            default => (string) $valor,
        };
    }

    /** Na conexão de auditoria. conferir: pula os que já existem (reenvio do arquivo). */
    private static function inserir(array $registros, bool $conferir): void
    {
        DB::transaction(function () use ($registros, $conferir) {
            foreach ($registros as $registro) {
                if ($conferir && DB::first(
                    'SELECT 1 AS existe FROM auditoria WHERE operacao = ? AND sequencia = ?',
                    [$registro['operacao'], $registro['sequencia']],
                )) {
                    continue;
                }
                DB::table('auditoria')->insert($registro);
            }
        });
    }

    private static function paraArquivo(array $registros, Throwable $erro): void
    {
        try {
            $linhas = implode('', array_map(fn ($r) => json_encode($r, self::JSON) . "\n", $registros));
            if (file_put_contents(self::arquivo('pendente') . '.jsonl', $linhas, FILE_APPEND | LOCK_EX) === false) {
                throw new RuntimeException('não foi possível gravar o arquivo pendente');
            }
            if (!self::emFalha()) {
                touch(self::arquivo('falha'));
                sys_log(L_ERROR, 'Auditoria: banco indisponível, gravando no arquivo pendente: ' . $erro->getMessage());
            }
        } catch (Throwable $e) {
            // Última saída: o log. Os registros vão sem antes/depois (podem ser grandes).
            sys_log(L_ERROR, ['Auditoria perdida' => $e->getMessage(), 'banco' => $erro->getMessage(),
                'registros' => array_map(fn ($r) => array_diff_key($r, ['antes' => 1, 'depois' => 1]), $registros)]);
        }
    }

    private static function emFalha(): bool
    {
        $marca = self::arquivo('falha');

        clearstatcache(true, $marca);

        return is_file($marca) && time() - filemtime($marca) < self::ESPERA_APOS_FALHA;
    }

    /** Arquivos de controle, na pasta de logs: auditoria-pendente-<dominio>(.jsonl), auditoria-falha-<dominio>. */
    private static function arquivo(string $tipo): string
    {
        return SystemLog::pasta() . "/auditoria-$tipo-" . Config::host();
    }
}
