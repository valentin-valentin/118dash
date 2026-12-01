<?php

namespace App\Support;

/** Une action ne trouve plus la demande dans l'état attendu (traitée ou rouverte ailleurs) : réponse 409 avec l'état actuel. */
class ActionConflict extends \RuntimeException
{
    public function __construct(public ?array $payload, string $message = '')
    {
        parent::__construct($message);
    }
}
