<?php

declare(strict_types=1);

namespace App\Budget;

use App\Entity\Depense;
use App\Entity\Utilisateur;
use App\Enum\StatutEcriture;
use App\Exception\ContrainteBudgetaireException;
use App\Repository\DepenseRepository;
use App\Security\PermissionsResolver;
use App\ValueObject\Montant;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * § 5.1 du brief : SOMME(dépenses validées de l'engagement) + montant ≤
 * montant de l'engagement. Verrou pessimiste sur la ligne d'engagement.
 */
final class DepenseValidationService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DepenseRepository $depenses,
        private readonly PermissionsResolver $permissionsResolver,
    ) {
    }

    /**
     * Saisie validée d'emblée (budget.validation_directe), sous le verrou de
     * l'engagement. L'engagement doit lui-même être validé ; au-delà de son
     * montant, rien n'est créé.
     */
    public function enregistrerValide(Depense $depense, Utilisateur $auteur): void
    {
        if (!$this->valideDirectement($auteur)) {
            throw new ContrainteBudgetaireException('Votre saisie doit être validée par une autre personne.');
        }
        $engagement = $depense->getEngagement();
        if (StatutEcriture::VALIDE !== $engagement->getStatut()) {
            throw new ContrainteBudgetaireException("L'engagement rattaché doit être validé avant de pouvoir valider une dépense.");
        }
        if (!$engagement->getExercice()->estOuvert()) {
            throw new ContrainteBudgetaireException("Cet exercice est clôturé : aucune écriture budgétaire n'est plus acceptée.");
        }

        $this->em->wrapInTransaction(function () use ($depense, $engagement, $auteur): void {
            $this->em->lock($engagement, LockMode::PESSIMISTIC_WRITE);
            $this->controlerPlafond($depense);

            $depense->valider($auteur);
            $this->em->persist($depense);
        });
    }

    public function valideDirectement(Utilisateur $utilisateur): bool
    {
        return $this->permissionsResolver->pour($utilisateur)->estGlobale('budget.validation_directe');
    }

    public function valider(Depense $depense, Utilisateur $validateur): void
    {
        $this->controlerAvantVerrou($depense, $validateur);
        $engagement = $depense->getEngagement();

        $this->em->wrapInTransaction(function () use ($depense, $engagement, $validateur): void {
            $this->em->lock($engagement, LockMode::PESSIMISTIC_WRITE);
            $this->controlerPlafond($depense);

            $depense->valider($validateur);
        });
    }

    /**
     * Les mêmes contrôles, sans verrou ni écriture — pour écarter d'un lot
     * les dépenses que la validation refuserait (cf.
     * EngagementValidationService::motifDeRefus()).
     */
    public function motifDeRefus(Depense $depense, Utilisateur $validateur): ?string
    {
        try {
            $this->controlerAvantVerrou($depense, $validateur);
            $this->controlerPlafond($depense);
        } catch (ContrainteBudgetaireException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /**
     * Ce que la validation dira de chaque dépense d'un lot, dans l'ordre où
     * il les traitera et en tenant le cumul par engagement — cf.
     * EngagementValidationService::motifsDeRefusEnLot() pour le pourquoi du
     * cumul.
     *
     * @param list<Depense> $depenses dans l'ordre où le lot les traitera
     *
     * @return array<string, string> uuid => motif, pour les seules dépenses refusées
     */
    public function motifsDeRefusEnLot(array $depenses, Utilisateur $validateur): array
    {
        $motifs = [];
        /** @var array<int, Montant> $consomme par engagement : décaissé validé, plus les dépenses du lot déjà retenues */
        $consomme = [];

        foreach ($depenses as $depense) {
            $uuid = $depense->getUuid()->toRfc4122();
            try {
                $this->controlerAvantVerrou($depense, $validateur);
            } catch (ContrainteBudgetaireException $e) {
                $motifs[$uuid] = $e->getMessage();

                continue;
            }

            $engagement = $depense->getEngagement();
            $cle = (int) $engagement->getId();
            $consomme[$cle] ??= $this->depenses->sommeValidee($engagement);
            $total = $consomme[$cle]->ajouter($depense->getMontant());
            if ($total->estSuperieurA($engagement->getMontant())) {
                $motifs[$uuid] = $this->messagePlafond($total, $engagement->getMontant());

                continue;
            }

            $consomme[$cle] = $total;
        }

        return $motifs;
    }

    private function controlerAvantVerrou(Depense $depense, Utilisateur $validateur): void
    {
        if (StatutEcriture::BROUILLON !== $depense->getStatut()) {
            throw new ContrainteBudgetaireException('Seule une dépense en brouillon peut être validée.');
        }

        if ($depense->getCreePar()->getId() === $validateur->getId() && !$this->valideDirectement($validateur)) {
            throw new ContrainteBudgetaireException('La personne qui a saisi la dépense ne peut pas la valider.');
        }

        $engagement = $depense->getEngagement();
        if (StatutEcriture::VALIDE !== $engagement->getStatut()) {
            throw new ContrainteBudgetaireException("L'engagement rattaché doit être validé avant de pouvoir valider une dépense.");
        }
        if (!$engagement->getExercice()->estOuvert()) {
            throw new ContrainteBudgetaireException("Cet exercice est clôturé : aucune écriture budgétaire n'est plus acceptée.");
        }
    }

    private function controlerPlafond(Depense $depense): void
    {
        $engagement = $depense->getEngagement();
        $sommeValidee = $this->depenses->sommeValidee($engagement);
        $nouveauTotal = $sommeValidee->ajouter($depense->getMontant());

        if ($nouveauTotal->estSuperieurA($engagement->getMontant())) {
            throw new ContrainteBudgetaireException($this->messagePlafond($nouveauTotal, $engagement->getMontant()));
        }
    }

    /** Un seul endroit pour cette phrase : l'aperçu et le refus doivent dire la même chose. */
    private function messagePlafond(Montant $total, Montant $engage): string
    {
        return \sprintf('Le montant décaissé atteindrait %s, au-delà du montant engagé de %s.', $total->formater(), $engage->formater());
    }
}
