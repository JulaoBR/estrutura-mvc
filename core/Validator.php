<?php

namespace core;

/**
 * Valida a entrada e devolve só os campos declarados.
 * Em caso de erro lança HttpException 422 com a mensagem de cada campo.
 *
 * $dados = Validator::validate($request->input(), [
 *     'nome'  => 'required|max:150',
 *     'email' => 'email',
 * ]);
 *
 * Regras: required, email, min:N, max:N (tamanho do texto).
 */
class Validator
{
    public static function validate(array $input, array $rules): array
    {
        $data = [];
        $errors = [];

        foreach ($rules as $field => $fieldRules) {
            $value = $input[$field] ?? null;
            $value = is_string($value) ? trim($value) : $value;

            if ($value !== null && !is_scalar($value)) {
                $errors[$field] = 'Valor inválido.';
                continue;
            }

            $error = self::check((string) $value, explode('|', $fieldRules));
            if ($error) {
                $errors[$field] = $error;
            }

            $data[$field] = $value;
        }

        if ($errors) {
            throw new HttpException('Verifique os campos informados.', 422, $errors);
        }

        return $data;
    }

    private static function check(string $value, array $rules): ?string
    {
        if ($value === '') {
            return in_array('required', $rules, true) ? 'Campo obrigatório.' : null;
        }

        foreach ($rules as $rule) {
            [$name, $param] = explode(':', $rule, 2) + [1 => null];

            $error = match ($name) {
                'email' => filter_var($value, FILTER_VALIDATE_EMAIL) ? null : 'E-mail inválido.',
                'min' => mb_strlen($value) >= (int) $param ? null : "Mínimo de $param caracteres.",
                'max' => mb_strlen($value) <= (int) $param ? null : "Máximo de $param caracteres.",
                default => null,
            };

            if ($error) {
                return $error;
            }
        }

        return null;
    }
}
