<?php

/**
 * Funções auxiliares globais (carregadas pelo composer, em "files").
 * Só entra aqui função pura, pequena e usada em mais de um lugar ou sem dono óbvio.
 */

/** '2026-12-06 14:30:00' -> '06/12/2026'. Sem argumento, usa a data atual. */
function data_br(?string $data = null): string
{
    return date('d/m/Y', $data === null ? time() : strtotime($data));
}

/** 'Bom dia', 'Boa tarde' ou 'Boa noite' conforme a hora atual. */
function saudacao(): string
{
    $hora = (int) date('G');

    return match (true) {
        $hora < 12 => 'Bom dia',
        $hora < 18 => 'Boa tarde',
        default => 'Boa noite',
    };
}
