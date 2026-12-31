<?php

declare(strict_types=1);

namespace App\Alerte;

/**
 * Le trimestre civil en cours d'un exercice, vu depuis une date : ses bornes,
 * les jours qui restent, et la part écoulée.
 *
 * La part écoulée est le « rythme attendu » du § 5.3, ramené au trimestre :
 * c'est elle que la dépense du trimestre doit suivre. Le jour en cours compte,
 * de sorte que le dernier jour du trimestre vaut 1,0 — sans quoi la dernière
 * journée serait jugée sur 98 % au lieu de 100 %.
 */
final readonly class FenetreTrimestre
{
    public int $joursRestants;
    public float $partEcoulee;

    public function __construct(
        public int $numero,
        public \DateTimeImmutable $debut,
        public \DateTimeImmutable $fin,
        \DateTimeImmutable $maintenant,
    ) {
        $this->joursRestants = max(0, (int) $maintenant->diff($this->fin)->format('%r%a'));

        $joursTotal = max(1, (int) $this->debut->diff($this->fin)->days + 1);
        $joursEcoules = min($joursTotal, max(1, (int) $this->debut->diff($maintenant)->days + 1));
        $this->partEcoulee = $joursEcoules / $joursTotal;
    }

    /** « T3 2026 », tel qu'il apparaît dans les sujets de courriel et les bilans. */
    public function libelle(): string
    {
        return \sprintf('T%d %s', $this->numero, $this->debut->format('Y'));
    }
}
