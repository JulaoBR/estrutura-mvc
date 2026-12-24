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

    /** Por que a sessão caiu nesta requisição (mensagem do 401 no AuthMiddleware). */
    private static ?string $motivoSaida = null;

    /**
     * Confere login e senha. Devolve o usuário logado ou, com a verificação em 2 etapas ligada,
     * ['dois_fatores' => 'email'|'app']: o login só termina com o código (DoisFatoresService).
     */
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

        $usuario = Usuario::query()->select('id', 'nome', 'login', 'email', 'senha_hash', 'ativo', 'dois_fatores')->where('login', $login)->first();
        $senhaOk = password_verify($senha, $usuario['senha_hash'] ?? self::HASH_FALSO);

        if (!$usuario || !$senhaOk || !$usuario['ativo']) {
            DB::table('login_tentativas')->insert(['login' => $login, 'ip' => $ip, 'criado_em' => date('Y-m-d H:i:s')]);
            sys_security("Falha de login: $login");
            throw new HttpException('Login ou senha inválidos.', 401);
        }

        if (password_needs_rehash($usuario['senha_hash'], PASSWORD_DEFAULT)) {
            Usuario::update($usuario['id'], ['senha_hash' => password_hash($senha, PASSWORD_DEFAULT)]);
        }

        if ($usuario['dois_fatores']) {
            return DoisFatoresService::iniciarLogin($usuario);
        }

        DB::table('login_tentativas')->where('login', $login)->where('ip', $ip)->delete();

        return self::concluirLogin($usuario['id']);
    }

    /** Loga o usuário nesta sessão e derruba as sessões dele em outros dispositivos (sessão única). */
    public static function concluirLogin(int|string $id): array
    {
        $_SESSION['user_id'] = $id;
        self::renovarSessao();

        return self::usuarioLogado();
    }

    /**
     * Novo id de sessão e novo token. Só o hash do token fica no banco (usuarios.sessao_hash);
     * qualquer outra sessão do usuário, com o token antigo, cai na próxima requisição.
     */
    public static function renovarSessao(): void
    {
        Session::regenerate();
        $token = bin2hex(random_bytes(32));
        Usuario::update($_SESSION['user_id'], ['sessao_hash' => hash('sha256', $token)]);
        $_SESSION['sessao_token'] = $token;
    }

    public static function logout(): void
    {
        // Só limpa o hash se ele for desta sessão (outra sessão mais nova pode estar valendo).
        if (!empty($_SESSION['user_id']) && !empty($_SESSION['sessao_token'])) {
            DB::table('usuarios')
                ->where('id', $_SESSION['user_id'])
                ->where('sessao_hash', hash('sha256', $_SESSION['sessao_token']))
                ->update(['sessao_hash' => null]);
        }
        Session::destroy();
    }

    public static function motivoSaida(): ?string
    {
        return self::$motivoSaida;
    }

    /**
     * Usuário da sessão com a lista de permissões do seu perfil, ou null.
     * Lido do banco a cada requisição: um usuário desativado (ou removido) perde a sessão na hora,
     * e a sessão cujo token não é o último gravado (login em outro dispositivo) também.
     */
    public static function usuarioLogado(): ?array
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }

        $usuario = Usuario::query()->select(...[...Usuario::COLUNAS, 'sessao_hash'])->where('id', $_SESSION['user_id'])->first();
        if (!$usuario || !$usuario['ativo']) {
            sys_security("Sessão encerrada: usuário #{$_SESSION['user_id']} desativado ou removido");
            Session::destroy();
            return null;
        }

        if (!hash_equals((string) $usuario['sessao_hash'], hash('sha256', (string) ($_SESSION['sessao_token'] ?? '')))) {
            // Hash vazio: senha redefinida pelo link ou sessão de antes da sessão única; a mensagem padrão serve.
            if ($usuario['sessao_hash']) {
                sys_security("Sessão encerrada: login do usuário {$usuario['login']} em outro dispositivo");
                self::$motivoSaida = 'Sua conta foi acessada em outro dispositivo. Faça login novamente.';
            }
            Session::destroy();
            return null;
        }

        unset($usuario['sessao_hash']);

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
