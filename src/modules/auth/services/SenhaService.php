<?php

namespace src\modules\auth\services;

use config\Config;
use core\database\DB;
use core\HttpException;
use core\Mail;
use core\Request;
use src\modules\auth\models\Usuario;
use Throwable;

/**
 * Link com token por e-mail para criar a senha: pedido pelo próprio usuário ("Esqueci minha senha")
 * ou enviado pela tela de usuários (enviarLink). O banco guarda só o hash do token;
 * o link vale por VALIDADE_MINUTOS e uma única vez.
 */
class SenhaService
{
    private const VALIDADE_MINUTOS = 60;
    private const MAX_PEDIDOS = 3;       // por usuário ou por IP...
    private const JANELA_MINUTOS = 15;   // ...dentro desta janela
    private const CHAVE_TENTATIVA = 'recuperacao-senha'; // pedidos por IP ficam em login_tentativas com este "login"

    /** Sempre termina sem erro, exista ou não o e-mail: a resposta não revela quem tem cadastro. */
    public static function solicitar(string $email, string $ip): void
    {
        // Todo pedido conta no limite do IP, exista ou não o e-mail (o 429 não pode revelar cadastros).
        $desde = date('Y-m-d H:i:s', time() - self::JANELA_MINUTOS * 60);
        $pedidosIp = DB::table('login_tentativas')
            ->where('login', self::CHAVE_TENTATIVA)
            ->where('ip', $ip)
            ->where('criado_em', '>=', $desde)
            ->count();

        if ($pedidosIp >= self::MAX_PEDIDOS) {
            sys_security('Recuperação de senha bloqueada por excesso de pedidos do IP');
            throw new HttpException('Muitos pedidos. Aguarde ' . self::JANELA_MINUTOS . ' minutos e tente novamente.', 429);
        }

        DB::table('login_tentativas')->insert(['login' => self::CHAVE_TENTATIVA, 'ip' => $ip, 'criado_em' => date('Y-m-d H:i:s')]);

        $usuarios = Usuario::query()->where('email', mb_strtolower($email))->where('ativo', true)->get(); // e-mail é único

        foreach ($usuarios as $usuario) {
            if (self::pedidosRecentes($usuario['id']) >= self::MAX_PEDIDOS) {
                sys_security("Recuperação de senha ignorada (excesso de pedidos): {$usuario['login']}");
                continue;
            }

            // Falha no SMTP vai para o log; a resposta continua igual para não revelar o cadastro.
            self::enviar($usuario, $ip, convite: false);
        }
    }

    /**
     * Link de "definir senha" enviado pela tela de usuários (usuário ativo e com e-mail).
     * Devolve false se o e-mail não saiu (o erro fica no log).
     */
    public static function enviarLink(array $usuario, string $ip): bool
    {
        if (self::pedidosRecentes($usuario['id']) >= self::MAX_PEDIDOS) {
            throw new HttpException('Já foram enviados ' . self::MAX_PEDIDOS . ' links para este usuário nos últimos '
                . self::JANELA_MINUTOS . ' minutos. Aguarde e tente novamente.', 429);
        }

        return self::enviar($usuario, $ip, convite: true);
    }

    public static function redefinir(string $token, string $senha): void
    {
        $pedido = DB::table('senha_recuperacoes')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('usado_em')
            ->where('expira_em', '>=', date('Y-m-d H:i:s'))
            ->first();

        $usuario = $pedido ? Usuario::query()->select('id', 'login', 'ativo')->where('id', $pedido['usuario_id'])->first() : null;

        if (!$usuario || !$usuario['ativo']) {
            sys_security('Tentativa de redefinição de senha com link inválido ou expirado');
            throw new HttpException('Link inválido ou expirado. Peça um novo em "Esqueci minha senha".', 400);
        }

        DB::transaction(function () use ($usuario, $senha) {
            // sessao_hash vazio: as sessões abertas do usuário (em qualquer dispositivo) caem.
            Usuario::update($usuario['id'], ['senha_hash' => password_hash($senha, PASSWORD_DEFAULT), 'sessao_hash' => null]);
            // Invalida este e qualquer outro link pendente do usuário.
            DB::table('senha_recuperacoes')
                ->where('usuario_id', $usuario['id'])
                ->whereNull('usado_em')
                ->update(['usado_em' => date('Y-m-d H:i:s')]);
            DB::table('login_tentativas')->where('login', $usuario['login'])->delete();
        });

        sys_security("Senha redefinida pelo link de recuperação: {$usuario['login']}");
    }

    private static function pedidosRecentes(int|string $usuarioId): int
    {
        return DB::table('senha_recuperacoes')
            ->where('usuario_id', $usuarioId)
            ->where('criado_em', '>=', date('Y-m-d H:i:s', time() - self::JANELA_MINUTOS * 60))
            ->count();
    }

    /** Grava o token e envia o e-mail. $convite: enviado pelo administrador, e não pedido pelo usuário. */
    private static function enviar(array $usuario, string $ip, bool $convite): bool
    {
        $token = bin2hex(random_bytes(32));
        DB::table('senha_recuperacoes')->insert([
            'usuario_id' => $usuario['id'],
            'token_hash' => hash('sha256', $token),
            'ip' => $ip,
            'expira_em' => date('Y-m-d H:i:s', time() + self::VALIDADE_MINUTOS * 60),
            'criado_em' => date('Y-m-d H:i:s'),
        ]);

        try {
            Mail::send($usuario['email'], $convite ? 'Defina sua senha' : 'Redefinição de senha', self::corpoEmail($usuario, $token, $convite));
        } catch (Throwable $e) {
            log_exception($e);
            return false;
        }

        sys_security(($convite ? 'Link para definir senha enviado' : 'Link de redefinição de senha enviado') . ": {$usuario['login']}");

        return true;
    }

    private static function corpoEmail(array $usuario, string $token, bool $convite): string
    {
        $link = self::urlSistema() . '/redefinir-senha?token=' . $token;
        $nome = htmlspecialchars($usuario['nome']);
        $login = htmlspecialchars($usuario['login']);
        $sistema = htmlspecialchars((string) Config::get('APP_NAME', 'Sistema'));

        $pedido = $convite
            ? "<p>Você tem acesso ao $sistema com o login <strong>$login</strong>.</p>"
            : "<p>Recebemos um pedido para redefinir a senha do login <strong>$login</strong> no $sistema.</p>";
        $rodape = $convite
            ? '<p>Se o link expirar, peça um novo ao administrador ou use "Esqueci minha senha" na tela de login.</p>'
            : '<p>Se não foi você, ignore este e-mail: sua senha continua a mesma.</p>';

        return "<p>Olá, $nome.</p>"
            . $pedido
            . "<p><a href=\"$link\">Clique aqui para criar " . ($convite ? 'sua senha' : 'uma nova senha') . '</a></p>'
            . '<p>O link vale por ' . self::VALIDADE_MINUTOS . ' minutos e só pode ser usado uma vez.</p>'
            . $rodape;
    }

    /** Endereço do sistema para o link: APP_URL do .env ou, sem ele, o da própria requisição. */
    private static function urlSistema(): string
    {
        $url = (string) Config::get('APP_URL', '');
        if ($url !== '') {
            return rtrim($url, '/');
        }

        Config::host(); // valida o Host antes de usá-lo no link
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

        return ($https ? 'https' : 'http') . '://' . strtolower($_SERVER['HTTP_HOST']) . Request::basePath();
    }
}
