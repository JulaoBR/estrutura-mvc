<?php

namespace src\modules\auth\services;

use config\Config;
use core\database\DB;
use core\HttpException;
use core\Mail;
use core\Session;
use src\modules\auth\models\Usuario;
use Throwable;

/**
 * Verificação em 2 etapas: código por e-mail ou por app autenticador (TOTP, RFC 6238: Google e
 * Microsoft Authenticator). Ver docs/SEGURANCA.md.
 *
 * O estado de cada verificação em andamento fica na sessão (no servidor), com o hash do código
 * de e-mail, a validade e os erros: $_SESSION['login_pendente'] no login e
 * $_SESSION['dois_fatores_config'] ao ligar a verificação em Meu perfil.
 */
class DoisFatoresService
{
    private const VALIDADE_MINUTOS = 10; // código de e-mail e verificação em andamento
    private const MAX_ERROS = 5;         // códigos errados antes de recomeçar
    private const MAX_REENVIOS = 3;      // códigos de e-mail a mais no mesmo login
    private const PASSO_SEGUNDOS = 30;   // TOTP
    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    // ===== Login =====

    /** Senha certa, verificação ligada: guarda o login pendente (sem logar) e, se for por e-mail, envia o código. */
    public static function iniciarLogin(array $usuario): array
    {
        Session::regenerate();
        $_SESSION['login_pendente'] = [
            'id' => $usuario['id'],
            'metodo' => $usuario['dois_fatores'],
            'expira' => time() + self::VALIDADE_MINUTOS * 60,
            'erros' => 0,
            'reenvios' => 0,
        ];
        sys_security("Login aguardando o código ({$usuario['dois_fatores']}): {$usuario['login']}");

        if ($usuario['dois_fatores'] === 'email') {
            self::enviarCodigo($usuario, $_SESSION['login_pendente']);
        }

        return ['dois_fatores' => $usuario['dois_fatores']];
    }

    /** Código certo: conclui o login (AuthService::concluirLogin) e devolve o usuário. */
    public static function confirmarLogin(string $codigo): array
    {
        $pendente = $_SESSION['login_pendente'] ?? null;
        $usuario = $pendente && time() <= $pendente['expira'] ? self::usuario($pendente['id']) : null;

        if (!$usuario || !$usuario['ativo'] || $usuario['dois_fatores'] !== $pendente['metodo']) {
            unset($_SESSION['login_pendente']);
            throw new HttpException('A verificação expirou. Entre com login e senha novamente.', 400);
        }

        $passo = self::conferir($pendente, $usuario['dois_fatores_segredo'], $usuario['dois_fatores_passo'], $codigo);
        if ($passo === null) {
            self::errou('login_pendente', "Código errado no login: {$usuario['login']}", 'Entre com login e senha novamente.');
        }

        if ($pendente['metodo'] === 'app') {
            Usuario::update($usuario['id'], ['dois_fatores_passo' => $passo]);
        }
        unset($_SESSION['login_pendente']);
        DB::table('login_tentativas')->where('login', $usuario['login'])->delete();
        sys_security("Login com verificação em 2 etapas: {$usuario['login']}");

        return AuthService::concluirLogin($usuario['id']);
    }

    /** Novo código por e-mail para o login pendente. */
    public static function reenviarCodigo(): void
    {
        $pendente = $_SESSION['login_pendente'] ?? null;
        if (!$pendente || time() > $pendente['expira'] || $pendente['metodo'] !== 'email') {
            throw new HttpException('A verificação expirou. Entre com login e senha novamente.', 400);
        }
        if ($pendente['reenvios'] >= self::MAX_REENVIOS) {
            throw new HttpException('Limite de reenvios atingido. Entre com login e senha novamente.', 429);
        }

        $_SESSION['login_pendente']['reenvios']++;
        self::enviarCodigo(self::usuario($pendente['id']), $_SESSION['login_pendente']);
    }

    // ===== Ligar e desligar (Meu perfil e tela de usuários) =====

    /** App: devolve o segredo e a URI do QR code. E-mail: envia o código. Ainda não liga: falta confirmar. */
    public static function iniciarConfiguracao(array $usuario, string $metodo): array
    {
        if ($metodo === 'email' && !$usuario['email']) {
            throw new HttpException('Verifique os campos informados.', 422, ['metodo' => 'Cadastre um e-mail na aba Informações antes.']);
        }

        $_SESSION['dois_fatores_config'] = ['metodo' => $metodo, 'expira' => time() + self::VALIDADE_MINUTOS * 60, 'erros' => 0];

        if ($metodo === 'email') {
            self::enviarCodigo($usuario, $_SESSION['dois_fatores_config']);
            return ['email' => $usuario['email']];
        }

        $segredo = self::novoSegredo();
        $_SESSION['dois_fatores_config']['segredo'] = $segredo;

        return ['segredo' => $segredo, 'uri' => self::uri($usuario['login'], $segredo)];
    }

    /** Código certo: liga a verificação no método escolhido. */
    public static function confirmarConfiguracao(int|string $id, string $codigo): void
    {
        $config = $_SESSION['dois_fatores_config'] ?? null;
        if (!$config || time() > $config['expira']) {
            unset($_SESSION['dois_fatores_config']);
            throw new HttpException('O tempo para confirmar acabou. Comece de novo.', 400);
        }

        $passo = self::conferir($config, $config['segredo'] ?? null, null, $codigo);
        if ($passo === null) {
            self::errou('dois_fatores_config', "Código errado ao ligar a verificação em 2 etapas: usuário #$id", 'Comece de novo.');
        }

        $app = $config['metodo'] === 'app';
        Usuario::update($id, [
            'dois_fatores' => $config['metodo'],
            'dois_fatores_segredo' => $app ? $config['segredo'] : null,
            'dois_fatores_passo' => $app ? $passo : null,
        ]);
        unset($_SESSION['dois_fatores_config']);
        sys_security("Verificação em 2 etapas ligada ({$config['metodo']}): usuário #$id");
    }

    /** $por: quem desligou, para o log (o próprio usuário ou o administrador). */
    public static function desligar(int|string $id, string $por): void
    {
        Usuario::update($id, ['dois_fatores' => null, 'dois_fatores_segredo' => null, 'dois_fatores_passo' => null]);
        sys_security("Verificação em 2 etapas desligada: usuário #$id ($por)");
    }

    // ===== TOTP =====

    public static function novoSegredo(): string
    {
        $bits = '';
        foreach (str_split(random_bytes(20)) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($grupo) => self::BASE32[bindec($grupo)], str_split($bits, 5)));
    }

    /** Código de 6 dígitos de um passo (public para testar com os vetores da RFC). */
    public static function codigoTotp(string $segredo, int $passo): string
    {
        $bits = '';
        foreach (str_split(strtoupper($segredo)) as $letra) {
            $bits .= str_pad(decbin((int) strpos(self::BASE32, $letra)), 5, '0', STR_PAD_LEFT);
        }
        $chave = implode('', array_map(fn ($b) => chr(bindec($b)), array_filter(str_split($bits, 8), fn ($b) => strlen($b) === 8)));

        $hmac = hash_hmac('sha1', pack('J', $passo), $chave, true);
        $inicio = ord($hmac[19]) & 0x0f;
        $numero = (unpack('N', substr($hmac, $inicio, 4))[1] & 0x7fffffff) % 1000000;

        return str_pad((string) $numero, 6, '0', STR_PAD_LEFT);
    }

    private static function uri(string $login, string $segredo): string
    {
        $sistema = (string) Config::get('APP_NAME', 'Sistema');

        return 'otpauth://totp/' . rawurlencode("$sistema:$login") . "?secret=$segredo&issuer=" . rawurlencode($sistema);
    }

    // ===== Comum =====

    /**
     * Confere o código do estado ($_SESSION[...]). Devolve o passo TOTP aceito (0 no e-mail) ou null.
     * App: aceita o passo anterior e o seguinte (relógio do celular adiantado ou atrasado), mas nunca
     * um passo já usado ($ultimoPasso).
     */
    private static function conferir(array $estado, ?string $segredo, int|string|null $ultimoPasso, string $codigo): ?int
    {
        if (!preg_match('/^\d{6}$/', $codigo)) {
            return null;
        }

        if ($estado['metodo'] === 'email') {
            return time() <= $estado['codigo_expira'] && hash_equals($estado['codigo_hash'], hash('sha256', $codigo)) ? 0 : null;
        }

        $agora = intdiv(time(), self::PASSO_SEGUNDOS);
        foreach ([$agora - 1, $agora, $agora + 1] as $passo) {
            if ($passo > (int) $ultimoPasso && hash_equals(self::codigoTotp((string) $segredo, $passo), $codigo)) {
                return $passo;
            }
        }

        return null;
    }

    /** Conta o erro; no limite, apaga o estado (precisa recomeçar). */
    private static function errou(string $chave, string $log, string $recomecar): never
    {
        sys_security($log);
        if (++$_SESSION[$chave]['erros'] >= self::MAX_ERROS) {
            unset($_SESSION[$chave]);
            throw new HttpException("Muitos códigos errados. $recomecar", 429);
        }

        throw new HttpException('Código inválido.', 422, ['codigo' => 'Código inválido ou expirado.']);
    }

    /** Gera o código, guarda só o hash em $estado (parte da sessão) e envia por e-mail. */
    private static function enviarCodigo(array $usuario, array &$estado): void
    {
        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $estado['codigo_hash'] = hash('sha256', $codigo);
        $estado['codigo_expira'] = time() + self::VALIDADE_MINUTOS * 60;

        $sistema = htmlspecialchars((string) Config::get('APP_NAME', 'Sistema'));
        try {
            Mail::send($usuario['email'], "Código de verificação: $codigo", "<p>Olá, " . htmlspecialchars($usuario['nome']) . '.</p>'
                . "<p>Seu código de verificação no $sistema é:</p><p style=\"font-size:24px;letter-spacing:4px\"><strong>$codigo</strong></p>"
                . '<p>Ele vale por ' . self::VALIDADE_MINUTOS . ' minutos. Se não foi você, troque sua senha.</p>');
        } catch (Throwable $e) {
            log_exception($e);
            throw new HttpException('Não foi possível enviar o código por e-mail. Tente de novo mais tarde.', 503);
        }
    }

    private static function usuario(int|string $id): ?array
    {
        return Usuario::query()
            ->select('id', 'nome', 'login', 'email', 'ativo', 'dois_fatores', 'dois_fatores_segredo', 'dois_fatores_passo')
            ->where('id', $id)
            ->first();
    }
}
