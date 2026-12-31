<?php

declare(strict_types=1);

namespace App\Alerte;

use App\Enum\MotifAlerteTrimestre;

/**
 * Une unité d'exécution en retard sur son trimestre, prête à être affichée ou
 * mise en courriel. Immuable : elle ne décrit qu'un constat, à une date.
 *
 * Les taux sont calculés à la construction et jamais stockés ; une dotation
 * trimestrielle nulle donne un taux `null`, jamais `0` — on ne reproche pas
 * à un sectoriel de n'avoir rien dépensé sur un budget qu'il n'a pas.
 */
final readonly class AlerteExecution
{
    public ?float $consommation;
    public ?float $ecart;

    /** @param non-empty-list<MotifAlerteTrimestre> $motifs */
    public function __construct(
        public string $activiteCode,
        public string $libelle,
        public ?int $structureId,
        public ?string $structureSigle,
        public ?string $structureLibelle,
        public int $dotationTrimestre,
        public int $depenseTrimestre,
        public int $engageNonDecaisse,
        public float $partEcoulee,
        public array $motifs,
    ) {
        $this->consommation = 0 === $this->dotationTrimestre ? null : $this->depenseTrimestre / $this->dotationTrimestre;
        $this->ecart = null === $this->consommation ? null : $this->consommation - $this->partEcoulee;
    }

    public function porte(MotifAlerteTrimestre $motif): bool
    {
        return \in_array($motif, $this->motifs, true);
    }

    /** Sigle du sectoriel, ou la mention explicite de son absence — jamais une chaîne vide dans un courriel. */
    public function sectoriel(): string
    {
        return $this->structureSigle ?? 'Sans sectoriel responsable';
    }
}
