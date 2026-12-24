<?php

namespace src\modules\auth\models;

use core\database\DB;
use core\database\Model;

class Usuario extends Model
{
    /** Colunas devolvidas por padrão. senha_hash, sessao_hash e os segredos da verificação em 2 etapas
     *  ficam fora: só são lidos quando pedidos explicitamente (AuthService, DoisFatoresService). */
    public const COLUNAS = ['id', 'nome', 'login', 'email', 'ativo', 'perfil_id', 'criado_em', 'dois_fatores'];

    protected static string $table = 'usuarios';

    protected static array $columns = self::COLUNAS;

    protected static array $fillable = [
        'nome', 'login', 'email', 'senha_hash', 'ativo', 'perfil_id',
        'sessao_hash', 'dois_fatores', 'dois_fatores_segredo', 'dois_fatores_passo',
    ];

    /** E-mail já usado por outro usuário (o banco também tem índice único; o e-mail é gravado em minúsculas). */
    public static function emailEmUso(string $email, int|string|null $ignorarId = null): bool
    {
        return (bool) DB::first('SELECT id FROM usuarios WHERE LOWER(email) = LOWER(?) AND id <> ?', [$email, $ignorarId ?? 0]);
    }
}
