<?php

namespace App\Modules\ArtificialIntelligence\Exceptions;

/**
 * O provedor respondeu, mas o conteúdo não segue o contrato esperado.
 * Repetir a chamada não costuma resolver; o atendimento vai para a triagem.
 */
class InvalidOutputException extends ClassificationException
{
    public function __construct(string $message, public readonly ?string $rawResponse = null)
    {
        parent::__construct($message);
    }
}
