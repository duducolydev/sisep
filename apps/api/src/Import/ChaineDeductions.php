<?php

declare(strict_types=1);

namespace App\Import;

use App\Entity\AjustementImport;
use App\Entity\Engagement;
use App\Enum\StatutEcriture;

/**
 * Ce que sont devenus les engagements dont on a déduit un montant négatif.
 *
 * Une écriture ne se réécrit pas : la déduction l'annule et en ressaisit une
 * autre, au montant réduit. Or la ligne du fichier porte toujours l'ancien
 * montant. Sans ce suivi, l'import suivant ne la reconnaîtrait plus et la
 * recréerait. Plusieurs déductions peuvent se succéder sur la même ligne.
 */
final class ChaineDeductions
{
    /** @var array<int, AjustementImport> par engagement annulé */
    private array $parOrigine = [];

    /** @var array<int, true> engagements nés d'une déduction */
    private array $remplacants = [];

    /** @param list<AjustementImport> $deductions */
    public function __construct(array $deductions)
    {
        foreach ($deductions as $deduction) {
            $this->parOrigine[(int) $deduction->getEngagementOrigine()?->getId()] = $deduction;
            if (null !== $deduction->getEngagementRemplacant()) {
                $this->remplacants[(int) $deduction->getEngagementRemplacant()->getId()] = true;
            }
        }
    }

    public function estRemplacant(Engagement $engagement): bool
    {
        return isset($this->remplacants[(int) $engagement->getId()]);
    }

    /** L'engagement en vigueur au bout de la chaîne ; null s'il n'y en a plus. */
    public function enVigueur(Engagement $engagement): ?Engagement
    {
        $dernier = $this->dernier($engagement);

        return null !== $dernier && StatutEcriture::ANNULE !== $dernier->getStatut() && !$dernier->estSupprime() ? $dernier : null;
    }

    /** L'engagement a-t-il été annulé en totalité par une déduction ? Sa ligne ne se réimporte pas. */
    public function estSolde(Engagement $engagement): bool
    {
        return null === $this->dernier($engagement);
    }

    /**
     * Une déduction compte tant que son résultat tient. L'engagement réduit
     * annulé ensuite à la main, elle est défaite : la ligne négative
     * redevient à traiter, et la ligne d'origine s'importe de nouveau.
     */
    public function estEffective(AjustementImport $deduction): bool
    {
        $origine = $deduction->getEngagementOrigine();

        return null !== $origine && ($this->estSolde($origine) || null !== $this->enVigueur($origine));
    }

    /**
     * Les paiements tels que le fichier les porte, et l'engagement où ils
     * sont désormais : leur montant a pu être ramené par la déduction.
     *
     * @return list<array{engagement: Engagement, date: \DateTimeImmutable, montant: int, reference: ?string}>
     */
    public function paiementsRepris(): array
    {
        $repris = [];
        foreach ($this->parOrigine as $deduction) {
            $origine = $deduction->getEngagementOrigine();
            $enVigueur = null !== $origine ? $this->enVigueur($origine) : null;
            if (null === $enVigueur) {
                continue;
            }
            /** @var list<array{date: string, montant: int, reference: ?string}> $paiements */
            $paiements = $deduction->getValeurs()['paiements'] ?? [];
            foreach ($paiements as $paiement) {
                $repris[] = [
                    'engagement' => $enVigueur,
                    'date' => new \DateTimeImmutable($paiement['date']),
                    'montant' => $paiement['montant'],
                    'reference' => $paiement['reference'],
                ];
            }
        }

        return $repris;
    }

    /** Null seulement quand la chaîne s'achève par une annulation totale. */
    private function dernier(Engagement $engagement): ?Engagement
    {
        // Un engagement ne se déduit qu'une fois (il est annulé ensuite) : la chaîne ne boucle pas.
        while (isset($this->parOrigine[(int) $engagement->getId()])) {
            $suivant = $this->parOrigine[(int) $engagement->getId()]->getEngagementRemplacant();
            if (null === $suivant) {
                return null;
            }
            $engagement = $suivant;
        }

        return $engagement;
    }
}
