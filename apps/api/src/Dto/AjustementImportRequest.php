<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Corps des requêtes de /ajustements-import. `identite` et `rang` désignent la
 * ligne du fichier, tels que l'aperçu les a donnés ; les autres champs
 * dépendent de l'action.
 */
final class AjustementImportRequest
{
    /** @var array<string, mixed> */
    public array $identite = [];

    public int $rang = 0;

    public string $action = '';

    /**
     * Rapprocher : la ligne positive choisie.
     *
     * @var array<string, mixed>|null
     */
    public ?array $identiteCible = null;

    public ?int $rangCible = null;

    /** Modifier : la ligne du PTBA, activité ou sous-activité. */
    public ?string $activite = null;

    public ?string $sousActivite = null;

    public ?string $nature = null;

    #[Assert\Date(message: "La date d'engagement n'est pas une date valide.")]
    public ?string $date = null;

    #[Assert\Length(max: 2000, maxMessage: "L'objet tient en 2000 caractères au plus.")]
    public ?string $observations = null;

    /** Déduire : l'engagement visé, pourquoi, et le montant payé s'il change. */
    public ?string $engagement = null;

    #[Assert\Length(max: 1000, maxMessage: 'Le motif tient en 1000 caractères au plus.')]
    public ?string $motif = null;

    #[Assert\Positive(message: 'Le montant payé doit être positif.')]
    public ?int $montantPaye = null;
}
