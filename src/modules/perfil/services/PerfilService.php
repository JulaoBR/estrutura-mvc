<?php

namespace src\modules\perfil\services;

use core\database\DB;
use core\HttpException;
use src\modules\auth\models\Usuario;
use src\modules\auth\services\AuthService;
use src\modules\auth\services\DoisFatoresService;

/** O próprio usuário logado altera os seus dados, a sua senha e a verificação em 2 etapas (tela "Meu perfil"). */
class PerfilService
{
    private const MAX_TENTATIVAS = 5;    // senha atual errada...
    private const JANELA_MINUTOS = 15;   // ...dentro desta janela

    /** Nome e e-mail. Login e perfil só mudam pela tela de usuários. */
    public static function atualizar(array $dados): array
    {
        $usuario = AuthService::usuarioLogado();
        $email = mb_strtolower((string) ($dados['email'] ?? ''));

        if ($email !== '' && Usuario::emailEmUso($email, $usuario['id'])) {
            throw new HttpException('Verifique os campos informados.', 422, ['email' => 'Já existe um usuário com este e-mail.']);
        }
        if ($email === '' && $usuario['dois_fatores'] === 'email') {
            throw new HttpException('Verifique os campos informados.', 422, ['email' => 'A verificação em 2 etapas usa este e-mail: desligue-a antes (aba Segurança).']);
        }

        Usuario::update($usuario['id'], ['nome' => $dados['nome'], 'email' => $email === '' ? null : $email]);
        sys_security("Perfil alterado pelo próprio usuário #{$usuario['id']}");

        return AuthService::usuarioLogado();
    }

    /** As outras sessões do usuário (outros dispositivos) caem; esta continua. */
    public static function trocarSenha(string $atual, string $nova, string $ip): void
    {
        $usuario = self::conferirSenha($atual, $ip);

        if (password_verify($nova, (string) $usuario['senha_hash'])) {
            throw new HttpException('Verifique os campos informados.', 422, ['senha' => 'A nova senha precisa ser diferente da atual.']);
        }

        DB::transaction(function () use ($usuario, $nova) {
            Usuario::update($usuario['id'], ['senha_hash' => password_hash($nova, PASSWORD_DEFAULT)]);
            // Um link de "definir senha" pendente deixaria trocar a senha de novo sem saber esta.
            DB::table('senha_recuperacoes')
                ->where('usuario_id', $usuario['id'])
                ->whereNull('usado_em')
                ->update(['usado_em' => date('Y-m-d H:i:s')]);
        });

        AuthService::renovarSessao();
        sys_security("Senha trocada pelo próprio usuário: {$usuario['login']}");
    }

    /** Passo 1 de ligar: pede a senha. App: devolve { segredo, uri } do QR code; e-mail: envia o código. */
    public static function iniciarDoisFatores(string $metodo, string $senha, string $ip): array
    {
        self::conferirSenha($senha, $ip);

        return DoisFatoresService::iniciarConfiguracao(AuthService::usuarioLogado(), $metodo);
    }

    /** Passo 2 de ligar: o código do app ou do e-mail. */
    public static function confirmarDoisFatores(string $codigo): array
    {
        DoisFatoresService::confirmarConfiguracao($_SESSION['user_id'], $codigo);

        return AuthService::usuarioLogado();
    }

    public static function desligarDoisFatores(string $senha, string $ip): array
    {
        $usuario = self::conferirSenha($senha, $ip);
        DoisFatoresService::desligar($usuario['id'], 'pelo próprio usuário');

        return AuthService::usuarioLogado();
    }

    /**
     * Confere a senha do usuário logado antes de uma mudança de segurança. Erros contam num limite
     * por usuário (uma sessão roubada não testa senhas à vontade); as tentativas ficam em
     * login_tentativas, com o "login" troca-senha:<id>. Devolve o usuário com o senha_hash.
     */
    private static function conferirSenha(string $senha, string $ip): array
    {
        $id = $_SESSION['user_id'];
        $chave = "troca-senha:$id";
        $desde = date('Y-m-d H:i:s', time() - self::JANELA_MINUTOS * 60);

        if (DB::table('login_tentativas')->where('login', $chave)->where('criado_em', '>=', $desde)->count() >= self::MAX_TENTATIVAS) {
            sys_security("Senha atual bloqueada por excesso de tentativas: usuário #$id");
            throw new HttpException('Muitas tentativas. Aguarde ' . self::JANELA_MINUTOS . ' minutos e tente novamente.', 429);
        }

        $usuario = Usuario::query()->select('id', 'login', 'senha_hash')->where('id', $id)->first();

        if (!password_verify($senha, (string) $usuario['senha_hash'])) {
            DB::table('login_tentativas')->insert(['login' => $chave, 'ip' => $ip, 'criado_em' => date('Y-m-d H:i:s')]);
            sys_security("Senha atual incorreta em Meu perfil: {$usuario['login']}");
            throw new HttpException('A senha atual não confere.', 422, ['senha_atual' => 'Senha atual incorreta.']);
        }

        DB::table('login_tentativas')->where('login', $chave)->delete();

        return $usuario;
    }
}
