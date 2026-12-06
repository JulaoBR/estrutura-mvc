<?php

namespace core;

use RuntimeException;

/**
 * Erro esperado que vira resposta JSON com o status informado.
 * Lançada em qualquer camada; o ErrorHandling converte em resposta.
 *
 * throw new HttpException('Registro não encontrado.', 404);
 * throw new HttpException('Dados inválidos.', 422, ['email' => 'E-mail inválido.']);
 */
class HttpException extends RuntimeException
{
    public function __construct(string $message, int $status = 400, public readonly array $errors = [])
    {
        parent::__construct($message, $status);
    }
}
