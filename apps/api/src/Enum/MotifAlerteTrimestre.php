<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Les deux retards d'exécution que l'UGP a demandé de signaler par trimestre
 * (31/12/2026). Calculés à la demande, jamais stockés.
 */
enum MotifAlerteTrimestre: string
{
    /** La dépense du trimestre est très en retard sur sa dotation trimestrielle. */
    case DEPENSE_FAIBLE = 'depense_faible';

    /** Le trimestre se termine sur des engagements validés qui n'ont pas été payés. */
    case ENGAGE_NON_DECAISSE = 'engage_non_decaisse';

    public function libelle(): string
    {
        return match ($this) {
            self::DEPENSE_FAIBLE => 'Dépense faible',
            self::ENGAGE_NON_DECAISSE => 'Engagé non décaissé',
        };
    }
}
