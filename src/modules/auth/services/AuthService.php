<?php

namespace src\modules\auth\services;

use core\database\DB;
use core\HttpException;
use core\Session;
use src\modules\auth\models\Usuario;

class AuthService
{
    private const MAX_TENTATIVAS = 5;
    private const JANELA_MINUTOS = 15;

    // Hash qualquer, usado quando o login não existe, para o tempo de resposta
    // ser igual ao de senha errada (não revela quais logins existem).
    private const HASH_FALSO = '$2y$10$BdKzN2FqlogdjWhOb6YAieaRauqtSQET1WRyV1.gSMWVflrnGwu5m';

    public static function login(string $login, string $senha, string $ip): array
    {
        $desde = date('Y-m-d H:i:s', time() - self::JANELA_MINUTOS * 60);
        $tentativas = DB::table('login_tentativas')
            ->where('login', $login)
            ->where('ip', $ip)
            ->where('criado_em', '>=', $desde)
            ->count();

        if ($tentativas >= self::MAX_TENTATIVAS) {
            sys_security("Login bloqueado por excesso de tentativas: $login");
            throw new HttpException('Muitas tentativas. Aguarde ' . self::JANELA_MINUTOS . ' minutos e tente novamente.', 429);
        }

        $usuario = Usuario::query()->select('id', 'senha_hash', 'ativo')->where('login', $login)->first();
        $senhaOk = password_verify($senha, $usuario['senha_hash'] ?? self::HASH_FALSO);

        if (!$usuario || !$senhaOk || !$usuario['ativo']) {
            DB::table('login_tentativas')->insert(['login' => $login, 'ip' => $ip, 'criado_em' => date('Y-m-d H:i:s')]);
            sys_security("Falha de login: $login");
            throw new HttpException('Login ou senha inválidos.', 401);
        }

        if (password_needs_rehash($usuario['senha_hash'], PASSWORD_DEFAULT)) {
            Usuario::update($usuario['id'], ['senha_hash' => password_hash($senha, PASSWORD_DEFAULT)]);
        }

        DB::table('login_tentativas')->where('login', $login)->where('ip', $ip)->delete();

        Session::regenerate();
        $_SESSION['user_id'] = $usuario['id'];

        return self::usuarioLogado();
    }

    public static function logout(): void
    {
        Session::destroy();
    }

    /**
     * Usuário da sessão com a lista de permissões do seu perfil, ou null.
     * Lido do banco a cada requisição: um usuário desativado (ou removido) perde a sessão na hora.
     */
    public static function usuarioLogado(): ?array
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }

        $usuario = Usuario::find($_SESSION['user_id']);
        if (!$usuario || !$usuario['ativo']) {
            sys_security("Sessão encerrada: usuário #{$_SESSION['user_id']} desativado ou removido");
            Session::destroy();
            return null;
        }

        return $usuario + ['permissoes' => self::permissoes()];
    }

    /**
     * Permissões do perfil do usuário logado. Lidas do banco a cada requisição (não da sessão),
     * para que uma mudança de perfil valha na hora; guardadas só durante a requisição.
     */
    public static function permissoes(): array
    {
        static $cache = [];
        $id = $_SESSION['user_id'] ?? null;

        if (!$id) {
            return [];
        }

        return $cache[$id] ??= array_column(DB::select(
            'SELECT pp.permissao FROM usuarios u
             JOIN perfil_permissoes pp ON pp.perfil_id = u.perfil_id
             WHERE u.id = ? ORDER BY pp.permissao',
            [$id]
        ), 'permissao');
    }

    /** '*' libera tudo. */
    public static function pode(string $permissao): bool
    {
        $permissoes = self::permissoes();

        return in_array('*', $permissoes, true) || in_array($permissao, $permissoes, true);
    }
}
