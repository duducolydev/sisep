<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** PUT /codes-comptables/{code} : la ligne du PTBA choisie, activité ou sous-activité, jamais les deux. */
final class AssocierCodeComptableRequest
{
    public ?string $activite = null;

    public ?string $sousActivite = null;

    #[Assert\Length(max: 255, maxMessage: 'Le libellé comptable tient en 255 caractères au plus.')]
    public ?string $libelleComptable = null;
}
