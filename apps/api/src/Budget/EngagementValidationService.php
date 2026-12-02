<?php

declare(strict_types=1);

namespace App\Budget;

use App\Entity\Dotation;
use App\Entity\Engagement;
use App\Entity\Utilisateur;
use App\Enum\StatutEcriture;
use App\Exception\ContrainteBudgetaireException;
use App\Repository\DotationRepository;
use App\Repository\EngagementRepository;
use App\Security\PermissionsResolver;
use App\ValueObject\Montant;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * § 5.1 du brief : SOMME(engagements validés de l'activité pour l'exercice)
 * + montant ≤ dotation de l'activité pour l'exercice. Contrôle serveur, en
 * transaction avec verrou pessimiste sur la ligne de dotation — jamais
 * réalisé côté front (le front peut le rejouer pour le confort, jamais pour
 * la sécurité).
 *
 * La dotation se lit AVANT la transaction et le verrou est sa première
 * instruction : en REPEATABLE READ, une lecture simple avant le verrou fige
 * l'instantané de la transaction, et la somme calculée après l'attente ne
 * verrait pas ce qu'un autre valideur vient de valider. Deux validations
 * simultanées dépasseraient alors la dotation (ValidationConcurrenteTest).
 * Le refresh rapporte aussi le montant à jour, une révision ayant pu passer.
 */
final class EngagementValidationService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DotationRepository $dotations,
        private readonly EngagementRepository $engagements,
        private readonly PermissionsResolver $permissionsResolver,
    ) {
    }

    /**
     * Saisie validée d'emblée (budget.validation_directe — le RSE, depuis le
     * 28/10/2026) : création et validation dans la même transaction, sous
     * le même verrou sur la dotation. Au-delà du plafond, rien n'est créé.
     */
    public function enregistrerValide(Engagement $engagement, Utilisateur $auteur): void
    {
        if (!$this->valideDirectement($auteur)) {
            throw new ContrainteBudgetaireException('Votre saisie doit être validée par une autre personne.');
        }
        if (!$engagement->getExercice()->estOuvert()) {
            throw new ContrainteBudgetaireException("Cet exercice est clôturé : aucune écriture budgétaire n'est plus acceptée.");
        }

        $dotation = $this->dotation($engagement);

        $this->em->wrapInTransaction(function () use ($engagement, $dotation, $auteur): void {
            $this->em->refresh($dotation, LockMode::PESSIMISTIC_WRITE);
            $this->controlerPlafond($engagement, $dotation);

            $engagement->valider($auteur);
            $this->em->persist($engagement);
        });
    }

    public function valideDirectement(Utilisateur $utilisateur): bool
    {
        return $this->permissionsResolver->pour($utilisateur)->estGlobale('budget.validation_directe');
    }

    public function valider(Engagement $engagement, Utilisateur $validateur): void
    {
        $this->controlerAvantVerrou($engagement, $validateur);

        $dotation = $this->dotation($engagement);

        $this->em->wrapInTransaction(function () use ($engagement, $dotation, $validateur): void {
            $this->em->refresh($dotation, LockMode::PESSIMISTIC_WRITE);
            $this->controlerPlafond($engagement, $dotation);

            $engagement->valider($validateur);
        });
    }

    /**
     * Les mêmes contrôles, sans verrou ni écriture : de quoi écarter d'un lot
     * les engagements que la validation refuserait. Dans une transaction, un
     * refus ferme le gestionnaire d'entités et interromprait tout le lot. Le
     * contrôle qui fait foi reste celui de valider(), sous verrou.
     */
    public function motifDeRefus(Engagement $engagement, Utilisateur $validateur): ?string
    {
        try {
            $this->controlerAvantVerrou($engagement, $validateur);
            $this->controlerPlafond($engagement, $this->dotation($engagement));
        } catch (ContrainteBudgetaireException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /**
     * Ce que la validation dira de chaque écriture d'un lot, sans verrou ni
     * écriture — pour l'annoncer à l'écran plutôt que de le faire découvrir
     * après une tentative.
     *
     * Les contrôles sont rejoués **dans l'ordre du lot**, en tenant le
     * cumul par dotation. C'est tout l'intérêt : prises une à une, douze
     * écritures tiennent chacune sous la dotation ; ensemble, les dernières
     * la dépassent. motifDeRefus() appelé ligne à ligne ne le verrait pas,
     * et annoncerait un lot qui passe là où il sera refusé.
     *
     * Le contrôle qui fait foi reste celui de valider(), sous verrou : entre
     * cet aperçu et le clic, une autre validation peut passer.
     *
     * @param list<Engagement> $engagements dans l'ordre où le lot les traitera
     *
     * @return array<string, string> uuid => motif, pour les seules écritures refusées
     */
    public function motifsDeRefusEnLot(array $engagements, Utilisateur $validateur): array
    {
        $motifs = [];
        /** @var array<int, Montant> $consomme par dotation : validé en base, plus les écritures du lot déjà retenues */
        $consomme = [];

        foreach ($engagements as $engagement) {
            $uuid = $engagement->getUuid()->toRfc4122();
            try {
                $this->controlerAvantVerrou($engagement, $validateur);
                $dotation = $this->dotation($engagement);
            } catch (ContrainteBudgetaireException $e) {
                $motifs[$uuid] = $e->getMessage();

                continue;
            }

            $cle = (int) $dotation->getId();
            $consomme[$cle] ??= $this->engagements->sommeValidee($engagement->getCible(), $engagement->getExercice());
            $total = $consomme[$cle]->ajouter($engagement->getMontant());
            if ($total->estSuperieurA($dotation->getMontant())) {
                $motifs[$uuid] = $this->messagePlafond($total, $dotation->getMontant());

                continue;
            }

            $consomme[$cle] = $total;
        }

        return $motifs;
    }

    private function controlerAvantVerrou(Engagement $engagement, Utilisateur $validateur): void
    {
        if (StatutEcriture::BROUILLON !== $engagement->getStatut()) {
            throw new ContrainteBudgetaireException('Seul un engagement en brouillon peut être validé.');
        }

        // Séparation saisie/validation (§ 7.2) : exigence de contrôle interne
        // sur un projet financé par bailleur, vérifiée même si un rôle
        // détenait par erreur les deux permissions à la fois — sauf pour qui
        // détient budget.validation_directe (le RSE, décision du 28/10/2026).
        if ($engagement->getCreePar()->getId() === $validateur->getId() && !$this->valideDirectement($validateur)) {
            throw new ContrainteBudgetaireException("La personne qui a saisi l'engagement ne peut pas le valider.");
        }

        if (!$engagement->getExercice()->estOuvert()) {
            throw new ContrainteBudgetaireException("Cet exercice est clôturé : aucune écriture budgétaire n'est plus acceptée.");
        }
    }

    private function dotation(Engagement $engagement): Dotation
    {
        return $this->dotations->trouverPourCibleExercice($engagement->getCible(), $engagement->getExercice())
            ?? throw new ContrainteBudgetaireException("Aucune dotation n'a été notifiée pour cette cible sur cet exercice.");
    }

    private function controlerPlafond(Engagement $engagement, Dotation $dotation): void
    {
        $sommeValidee = $this->engagements->sommeValidee($engagement->getCible(), $engagement->getExercice());
        $nouveauTotal = $sommeValidee->ajouter($engagement->getMontant());

        if ($nouveauTotal->estSuperieurA($dotation->getMontant())) {
            throw new ContrainteBudgetaireException($this->messagePlafond($nouveauTotal, $dotation->getMontant()));
        }
    }

    /** Un seul endroit pour cette phrase : l'aperçu et le refus doivent dire la même chose. */
    private function messagePlafond(Montant $total, Montant $dotation): string
    {
        return \sprintf('Le montant engagé atteindrait %s, au-delà de la dotation notifiée de %s.', $total->formater(), $dotation->formater());
    }
}
