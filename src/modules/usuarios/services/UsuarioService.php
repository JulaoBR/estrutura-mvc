<?php

namespace src\modules\usuarios\services;

use core\database\DB;
use core\HttpException;
use src\modules\auth\models\Usuario;
use src\modules\auth\services\DoisFatoresService;
use src\modules\auth\services\SenhaService;

/** Cadastro de usuários pela tela de administração (permissão 'usuarios'). */
class UsuarioService
{
    public static function buscar(string $id): array
    {
        $usuario = ctype_digit($id) ? Usuario::find($id) : null;
        if (!$usuario) {
            throw new HttpException('Usuário não encontrado.', 404);
        }

        return $usuario;
    }

    /**
     * Cria o usuário sem senha e envia o link para ele mesmo definir a senha.
     * Devolve o usuário e se o e-mail saiu.
     *
     * @return array{0: array, 1: bool}
     */
    public static function criar(array $dados, string $ip): array
    {
        $dados['email'] = mb_strtolower((string) $dados['email']);
        self::validar($dados);

        $id = Usuario::create([
            'nome' => $dados['nome'],
            'login' => $dados['login'],
            'email' => $dados['email'],
            'perfil_id' => $dados['perfil_id'],
            'ativo' => 1,
            // Senha aleatória que ninguém conhece: o acesso começa pelo link de "definir senha".
            'senha_hash' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
        ]);
        $usuario = Usuario::find($id);

        sys_security("Usuário criado: {$usuario['login']} (por #{$_SESSION['user_id']})");

        return [$usuario, SenhaService::enviarLink($usuario, $ip)];
    }

    public static function atualizar(string $id, array $dados): array
    {
        $usuario = self::buscar($id);
        $dados['email'] = mb_strtolower((string) $dados['email']);
        self::validar($dados, $usuario['id']);

        if ($dados['email'] === '' && $usuario['dois_fatores'] === 'email') {
            throw new HttpException('Verifique os campos informados.', 422, ['email' => 'A verificação em 2 etapas deste usuário usa o e-mail: desligue-a antes.']);
        }

        // Evita que o administrador tire o próprio acesso à tela por engano.
        if (self::ehOProprio($usuario) && (string) $dados['perfil_id'] !== (string) $usuario['perfil_id']) {
            throw new HttpException('Você não pode mudar o seu próprio perfil.', 422, ['perfil_id' => 'Peça a outro administrador.']);
        }

        Usuario::update($usuario['id'], [
            'nome' => $dados['nome'],
            'login' => $dados['login'],
            'email' => $dados['email'] === '' ? null : $dados['email'],
            'perfil_id' => $dados['perfil_id'],
        ]);

        sys_security("Usuário alterado: {$usuario['login']} (por #{$_SESSION['user_id']})");

        return Usuario::find($usuario['id']);
    }

    /** Desativado, o usuário não entra mais e perde a sessão aberta na próxima requisição. */
    public static function alterarAtivo(string $id, bool $ativo): void
    {
        $usuario = self::buscar($id);

        if (!$ativo && self::ehOProprio($usuario)) {
            throw new HttpException('Você não pode desativar o seu próprio usuário.', 422);
        }

        Usuario::update($usuario['id'], ['ativo' => $ativo ? 1 : 0]);

        sys_security('Usuário ' . ($ativo ? 'ativado' : 'desativado') . ": {$usuario['login']} (por #{$_SESSION['user_id']})");
    }

    public static function enviarLink(string $id, string $ip): array
    {
        $usuario = self::buscar($id);

        if (!$usuario['ativo']) {
            throw new HttpException('Ative o usuário antes de enviar o link.', 422);
        }
        if (!$usuario['email']) {
            throw new HttpException('Este usuário não tem e-mail. Cadastre um e-mail e tente novamente.', 422);
        }
        if (!SenhaService::enviarLink($usuario, $ip)) {
            throw new HttpException('Não foi possível enviar o e-mail. Tente novamente mais tarde.', 503);
        }

        return $usuario;
    }

    /** Perfis para o campo do formulário. */
    public static function perfis(): array
    {
        return DB::select('SELECT id, nome FROM perfis ORDER BY nome');
    }

    /** Regras que o Validator não cobre. */
    /** Para quem perdeu o celular ou o acesso ao e-mail: volta a entrar só com a senha. */
    public static function desligarDoisFatores(string $id): void
    {
        $usuario = self::buscar($id);
        DoisFatoresService::desligar($usuario['id'], "pelo administrador #{$_SESSION['user_id']}");
    }

    private static function validar(array $dados, int|string|null $id = null): void
    {
        $erros = [];

        if (!preg_match('/^[A-Za-z0-9._@-]+$/', $dados['login'])) {
            $erros['login'] = 'Use só letras sem acento, números e . _ - @';
        } elseif (DB::first('SELECT id FROM usuarios WHERE LOWER(login) = LOWER(?) AND id <> ?', [$dados['login'], $id ?? 0])) {
            $erros['login'] = 'Já existe um usuário com este login.';
        }

        if ($dados['email'] !== '' && Usuario::emailEmUso($dados['email'], $id)) {
            $erros['email'] = 'Já existe um usuário com este e-mail.';
        }

        $perfil = (string) $dados['perfil_id'];
        if (!ctype_digit($perfil) || !DB::first('SELECT id FROM perfis WHERE id = ?', [$perfil])) {
            $erros['perfil_id'] = 'Perfil inválido.';
        }

        if ($erros) {
            throw new HttpException('Verifique os campos informados.', 422, $erros);
        }
    }

    private static function ehOProprio(array $usuario): bool
    {
        return (string) $usuario['id'] === (string) $_SESSION['user_id'];
    }
}
