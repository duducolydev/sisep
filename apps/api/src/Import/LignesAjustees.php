<?php

declare(strict_types=1);

namespace App\Import;

use App\Entity\AjustementImport;

/** Les lignes d'un extrait une fois les décisions du RSE rejouées dessus (AjustementsImport::preparer). */
final class LignesAjustees
{
    /**
     * @param array<int, array<string, string|float|int|null>>                   $lignes      valeurs corrigées comprises
     * @param array<int, IdentiteLigneImport>                                    $identites   telles qu'elles sont dans le fichier
     * @param array<int, AjustementImport>                                       $ajustements en vigueur, par numéro de ligne
     * @param list<array{negatif: int, positif: int, sure: bool, choisie: bool}> $paires
     * @param array<int, list<int>>                                              $candidates  ligne négative => lignes positives qu'elle pourrait effacer
     */
    public function __construct(
        public readonly array $lignes,
        public readonly array $identites,
        public readonly array $ajustements,
        public readonly array $paires,
        public readonly array $candidates,
        public readonly ChaineDeductions $deductions,
    ) {
    }
}
