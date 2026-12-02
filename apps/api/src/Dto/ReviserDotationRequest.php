<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * POST /dotations/{uuid}/reviser : le motif est obligatoire, c'est lui qui
 * rend la révision contrôlable.
 *
 * q1..q4 : nouvelle répartition trimestrielle (demande de l'UGP du
 * 01/12/2026). Une révision déplace le calendrier de décaissement aussi
 * souvent que le montant ; la notification la proposait, pas la révision,
 * et la seule façon de corriger un trimestre était de refaire la dotation.
 * Convention : tant qu'aucun des quatre n'est renseigné, la répartition en
 * place est conservée ; dès que l'un l'est, les quatre sont remplacés (un
 * trimestre laissé vide devient vide).
 */
final class ReviserDotationRequest
{
    #[Assert\NotNull(message: 'Le montant est requis.')]
    #[Assert\PositiveOrZero(message: 'Le montant ne peut pas être négatif.')]
    public ?int $montant = null;

    #[Assert\PositiveOrZero(message: 'Le montant du trimestre 1 ne peut pas être négatif.')]
    public ?int $q1 = null;

    #[Assert\PositiveOrZero(message: 'Le montant du trimestre 2 ne peut pas être négatif.')]
    public ?int $q2 = null;

    #[Assert\PositiveOrZero(message: 'Le montant du trimestre 3 ne peut pas être négatif.')]
    public ?int $q3 = null;

    #[Assert\PositiveOrZero(message: 'Le montant du trimestre 4 ne peut pas être négatif.')]
    public ?int $q4 = null;

    #[Assert\NotBlank(message: 'Le motif de la révision est requis.', normalizer: 'trim')]
    #[Assert\Length(max: 1000, maxMessage: 'Le motif tient en 1000 caractères au plus.')]
    public string $motif = '';

    #[Assert\PositiveOrZero(message: 'Le montant de référence du COPIL ne peut pas être négatif.')]
    public ?int $montantValideCopil = null;
}
