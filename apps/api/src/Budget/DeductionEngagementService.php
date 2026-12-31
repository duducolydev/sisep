<?php

declare(strict_types=1);

namespace App\Budget;

use App\Entity\Depense;
use App\Entity\Engagement;
use App\Entity\Utilisateur;
use App\Enum\StatutEcriture;
use App\Exception\ContrainteBudgetaireException;
use App\Repository\DepenseRepository;
use App\Repository\DotationRepository;
use App\Repository\EngagementRepository;
use App\ValueObject\Montant;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Déduit d'un engagement un montant que la comptabilité a passé en négatif
 * (pénalité, désistement, annulation partielle — décision du 31/12/2026).
 *
 * Une écriture ne se réécrit pas : l'engagement et ses paiements sont annulés
 * avec le motif, puis ressaisis au montant réduit, dans la même transaction.
 * L'engagement ressaisi garde le statut de l'ancien, sauf pour qui ne valide
 * pas ses propres écritures : il repart alors en brouillon.
 *
 * Verrous dans l'ordre dotation, engagement ; le premier est la première
 * instruction de la transaction (cf. EngagementValidationService).
 */
final class DeductionEngagementService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DotationRepository $dotations,
        private readonly EngagementRepository $engagements,
        private readonly DepenseRepository $depenses,
        private readonly EngagementValidationService $validation,
    ) {
    }

    /**
     * @param Montant|null                                   $paye      montant payé une fois la déduction faite — requis si le paiement dépasse le montant réduit
     * @param \Closure(Engagement|null, list<Depense>): void $consigner reçoit l'engagement ressaisi (null s'il est annulé en totalité) et les paiements annulés, avant la fin de la transaction
     */
    public function deduire(Engagement $engagement, Montant $deduction, ?Montant $paye, string $motif, Utilisateur $auteur, \Closure $consigner): ?Engagement
    {
        // Une première fois hors transaction : un refus dans une transaction
        // ferme le gestionnaire d'entités. Celui qui compte est sous verrou.
        $this->montantPaye($engagement, $deduction, $paye);
        $dotation = $this->dotations->trouverPourCibleExercice($engagement->getCible(), $engagement->getExercice());

        return $this->em->wrapInTransaction(function () use ($engagement, $dotation, $deduction, $paye, $motif, $auteur, $consigner): ?Engagement {
            if (null !== $dotation) {
                $this->em->refresh($dotation, LockMode::PESSIMISTIC_WRITE);
            }
            $this->em->refresh($engagement, LockMode::PESSIMISTIC_WRITE);
            $payeApres = $this->montantPaye($engagement, $deduction, $paye);

            $etaitValide = StatutEcriture::VALIDE === $engagement->getStatut();
            $paiements = $this->depenses->vivantes($engagement);
            /** @var list<Depense> $valides */
            $valides = array_values(array_filter($paiements, static fn (Depense $d): bool => StatutEcriture::VALIDE === $d->getStatut()));
            foreach ($paiements as $paiement) {
                \in_array($paiement, $valides, true) ? $paiement->annulerValidee($motif) : $paiement->annuler();
            }
            $etaitValide ? $engagement->annulerValide($motif) : $engagement->annuler();
            $this->em->flush();

            $reduit = $engagement->getMontant()->soustraire($deduction);
            if ($reduit->equals(Montant::zero())) {
                $consigner(null, $paiements);

                return null;
            }

            $remplacant = new Engagement($engagement->getCible(), $engagement->getExercice(), $engagement->getNature(), $reduit, $engagement->getDateEngagement(), $auteur);
            $remplacant->setReferenceMarche($engagement->getReferenceMarche());
            $remplacant->setObservations($engagement->getObservations());
            $valider = $etaitValide && $this->validation->valideDirectement($auteur);
            if ($valider) {
                $total = $this->engagements->sommeValidee($engagement->getCible(), $engagement->getExercice())->ajouter($reduit);
                if (null === $dotation || $total->estSuperieurA($dotation->getMontant())) {
                    throw new ContrainteBudgetaireException('La dotation de cette ligne ne couvre pas ses engagements validés : révisez-la avant de déduire ce montant.');
                }
                $remplacant->valider($auteur);
            }
            $this->em->persist($remplacant);

            foreach ($paiements as $paiement) {
                $repris = new Depense($remplacant, $payeApres ?? $paiement->getMontant(), $paiement->getDateDepense(), $auteur);
                $repris->setReferencePaiement($paiement->getReferencePaiement());
                if ($valider && \in_array($paiement, $valides, true)) {
                    $repris->valider($auteur);
                }
                $this->em->persist($repris);
            }
            $this->em->flush();
            $consigner($remplacant, $paiements);

            return $remplacant;
        });
    }

    /** Contrôle la déduction ; renvoie le montant auquel ramener le paiement, null s'il ne change pas. */
    private function montantPaye(Engagement $engagement, Montant $deduction, ?Montant $paye): ?Montant
    {
        if (!$engagement->getExercice()->estOuvert()) {
            throw new ContrainteBudgetaireException("Cet exercice est clôturé : aucune écriture budgétaire n'est plus acceptée.");
        }
        if (StatutEcriture::ANNULE === $engagement->getStatut() || $engagement->estSupprime()) {
            throw new ContrainteBudgetaireException('Cet engagement est annulé : choisissez-en un autre.');
        }
        if ($deduction->estSuperieurA($engagement->getMontant())) {
            throw new ContrainteBudgetaireException(\sprintf('On ne peut pas déduire %s d\'un engagement de %s.', $deduction->formater(), $engagement->getMontant()->formater()));
        }

        $reduit = $engagement->getMontant()->soustraire($deduction);
        $paiements = $this->depenses->vivantes($engagement);
        $total = array_reduce($paiements, static fn (Montant $t, Depense $d): Montant => $t->ajouter($d->getMontant()), Montant::zero());
        // Annulé en totalité, l'engagement emporte ses paiements.
        if ($reduit->equals(Montant::zero()) || !$total->estSuperieurA($reduit)) {
            return null;
        }
        if (\count($paiements) > 1) {
            throw new ContrainteBudgetaireException(\sprintf('Les %d paiements de cet engagement (%s) dépasseraient son nouveau montant (%s) : corrigez-les d\'abord dans SISEP.', \count($paiements), $total->formater(), $reduit->formater()));
        }
        if (null === $paye || $paye->equals(Montant::zero()) || $paye->estSuperieurA($reduit)) {
            throw new ContrainteBudgetaireException(\sprintf('Le paiement de %s dépasse le nouveau montant de l\'engagement : indiquez le montant réellement payé, au plus %s.', $total->formater(), $reduit->formater()));
        }

        return $paye;
    }
}
