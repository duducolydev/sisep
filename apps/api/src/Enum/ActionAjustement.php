<?php

declare(strict_types=1);

namespace App\Enum;

/** Ce que le RSE a décidé pour une ligne d'un extrait, depuis la fenêtre d'import. */
enum ActionAjustement: string
{
    /** Ligne à 0 FCFA sans dépense : écartée, elle n'est plus une erreur. */
    case ECARTER = 'ecarter';
    /** Montant négatif à ne rapprocher d'aucune ligne du fichier. */
    case SEPARER = 'separer';
    /** Montant négatif rapproché d'une ligne désignée du fichier. */
    case APPARIER = 'apparier';
    /** Ligne du PTBA, nature, date ou objet corrigés à l'import. */
    case MODIFIER = 'modifier';
    /** Montant négatif déduit d'un engagement déjà enregistré. */
    case DEDUIRE = 'deduire';
    /** Ajustement retiré : la ligne est relue telle qu'elle est dans le fichier. */
    case RETIRE = 'retire';
}
