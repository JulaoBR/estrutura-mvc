<?php

namespace src\modules\auth\models;

use core\database\Model;

class Usuario extends Model
{
    protected static string $table = 'usuarios';

    // senha_hash fica fora: só é lida quando pedida explicitamente (AuthService).
    protected static array $columns = ['id', 'nome', 'login', 'email', 'ativo', 'perfil_id', 'criado_em'];

    protected static array $fillable = ['nome', 'login', 'email', 'senha_hash', 'ativo', 'perfil_id'];
}
