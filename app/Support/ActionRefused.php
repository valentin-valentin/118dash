<?php

namespace App\Support;

/** Action refusée pour une raison de fond (nom déjà pris par une autre fiche…) : réponse 422 avec le message. */
class ActionRefused extends \RuntimeException
{
}
