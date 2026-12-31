<?php

declare(strict_types=1);

namespace App\Controller;

use App\Budget\DeductionEngagementService;
use App\Dto\AjustementImportRequest;
use App\Entity\Activite;
use App\Entity\AjustementImport;
use App\Entity\Depense;
use App\Entity\Engagement;
use App\Entity\SousActivite;
use App\Entity\Utilisateur;
use App\Enum\ActionAjustement;
use App\Enum\NatureEngagement;
use App\Enum\StatutEcriture;
use App\Exception\ContrainteBudgetaireException;
use App\Export\LibellesExport;
use App\Http\ProblemResponseFactory;
use App\Import\AnnulationsComptables;
use App\Import\IdentiteLigneImport;
use App\Import\RattachementComptable;
use App\Import\ReferentielsImport;
use App\Repository\ActiviteRepository;
use App\Repository\AjustementImportRepository;
use App\Repository\DepenseRepository;
use App\Repository\EngagementRepository;
use App\Repository\SousActiviteRepository;
use App\Security\PermissionsResolver;
use App\ValueObject\Montant;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Décisions prises ligne par ligne depuis la fenêtre d'import des engagements
 * (31/12/2026). La ligne est désignée par son contenu, que l'aperçu a donné à
 * l'écran : le fichier n'est pas conservé, et son empreinte est recalculée ici.
 *
 * Il faut pouvoir importer (`budget.engagement.saisir`) et corriger une
 * écriture validée (`budget.ecriture.corriger`) — en pratique, le seul RSE.
 */
#[Route('/api/v1/ajustements-import')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class AjustementImportController
{
    use ApiControllerHelpersTrait;

    public function __construct(
        private readonly AjustementImportRepository $ajustements,
        private readonly RattachementComptable $rattachement,
        private readonly ReferentielsImport $referentiels,
        private readonly EngagementRepository $engagements,
        private readonly DepenseRepository $depenses,
        private readonly DeductionEngagementService $deduction,
        private readonly ActiviteRepository $activites,
        private readonly SousActiviteRepository $sousActivites,
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly PermissionsResolver $permissionsResolver,
        private readonly SerializerInterface $serializer,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /** Écarter, séparer, rapprocher, modifier, ou revenir au fichier. N'écrit sur aucune écriture budgétaire. */
    #[Route('', name: 'app_ajustement_import_decider', methods: ['PUT'])]
    public function decider(Request $request): JsonResponse
    {
        $lu = $this->lire($request);
        if ($lu instanceof JsonResponse) {
            return $lu;
        }
        [$donnees, $ligne, $auteur] = $lu;

        $action = ActionAjustement::tryFrom($donnees->action);
        $cible = null;
        $valeurs = [];
        switch ($action) {
            case ActionAjustement::ECARTER:
                if (null !== $ligne->montant()) {
                    return $this->refus('Seule une ligne à 0 FCFA s\'écarte : les autres portent un montant.');
                }
                $resume = 'Ligne écartée : rien à enregistrer.';
                break;
            case ActionAjustement::SEPARER:
                if (($ligne->montant() ?? 0) >= 0) {
                    return $this->refus('Seul un montant négatif se sépare de la ligne qu\'il efface.');
                }
                $resume = 'Montant négatif séparé : il n\'efface aucune ligne du fichier.';
                break;
            case ActionAjustement::APPARIER:
                $positive = IdentiteLigneImport::depuisTableau($donnees->identiteCible, $donnees->rangCible);
                if (null === $positive || ($ligne->montant() ?? 0) >= 0 || !$ligne->sOpposeA($positive)) {
                    return $this->refus('Une annulation se rapproche d\'une ligne de même code, de même exercice et de même montant.');
                }
                $valeurs = ['cible' => $positive->cle(), 'objet' => $positive->objet()];
                $resume = \sprintf('Rapprochée de « %s ».', $positive->objet());
                break;
            case ActionAjustement::MODIFIER:
                $lues = $this->corrections($donnees);
                if ($lues instanceof JsonResponse) {
                    return $lues;
                }
                [$valeurs, $cible, $resume] = $lues;
                break;
            case ActionAjustement::RETIRE:
                $resume = 'Ajustement retiré : la ligne est relue telle qu\'elle est dans le fichier.';
                break;
            default:
                return $this->refus('Ajustement inconnu.');
        }

        $ajustement = $this->ajustements->pour($ligne);
        if (null !== $ajustement && $this->deductionEffective($ajustement)) {
            return $this->refus('Ce montant est déjà déduit d\'un engagement : annulez d\'abord cet engagement dans SISEP.');
        }
        $ajustement = $this->consigner($ajustement, $ligne, $action, $resume, $auteur, $valeurs);
        if (null !== $cible) {
            $ajustement->rattacherA($cible);
        }
        $this->em->flush();

        return new JsonResponse(['action' => $action->value, 'resume' => $resume]);
    }

    /**
     * Les engagements en vigueur dont un montant négatif peut se déduire :
     * même ligne budgétaire, même exercice, montant suffisant. Le plus voisin
     * par l'objet d'abord ; aucun n'est choisi d'office.
     */
    #[Route('/engagements', name: 'app_ajustement_import_engagements', methods: ['POST'])]
    public function engagementsPossibles(Request $request): JsonResponse
    {
        $lu = $this->lire($request);
        if ($lu instanceof JsonResponse) {
            return $lu;
        }
        [, $ligne] = $lu;
        $lue = $this->ligneADeduire($ligne);
        if ($lue instanceof JsonResponse) {
            return $lue;
        }
        [$cible, $annee, $montant] = $lue;

        $possibles = [];
        foreach ($this->engagements->findBy([$cible instanceof Activite ? 'activite' : 'sousActivite' => $cible, 'supprimeLe' => null]) as $engagement) {
            if ($engagement->getExercice()->getAnnee() !== $annee || StatutEcriture::ANNULE === $engagement->getStatut() || $montant->estSuperieurA($engagement->getMontant())) {
                continue;
            }
            $possibles[] = [AnnulationsComptables::proximite($ligne->objet(), $engagement->getObservations()), $engagement];
        }
        usort($possibles, static fn (array $a, array $b): int => [$b[0], $a[1]->getId()] <=> [$a[0], $b[1]->getId()]);

        return new JsonResponse([
            'ligne' => ReferentielsImport::libelleCible($cible),
            'exercice' => $annee,
            'deduction' => $montant->versFcfa(),
            'donnees' => array_map(function (array $possible): array {
                $engagement = $possible[1];
                $paiements = $this->depenses->vivantes($engagement);

                return [
                    'uuid' => $engagement->getUuid()->toRfc4122(),
                    'objet' => $engagement->getObservations(),
                    'reference' => $engagement->getReferenceMarche(),
                    'date' => $engagement->getDateEngagement()->format('Y-m-d'),
                    'montant' => $engagement->getMontant()->versFcfa(),
                    'statut' => $engagement->getStatut()->value,
                    'paiements' => \count($paiements),
                    'paye' => array_sum(array_map(static fn (Depense $d): int => $d->getMontant()->versFcfa(), $paiements)),
                ];
            }, $possibles),
        ]);
    }

    /** Déduit le montant négatif d'un engagement : annulation motivée, puis ressaisie au montant réduit. */
    #[Route('/deduction', name: 'app_ajustement_import_deduire', methods: ['POST'])]
    public function deduire(Request $request): JsonResponse
    {
        $lu = $this->lire($request);
        if ($lu instanceof JsonResponse) {
            return $lu;
        }
        [$donnees, $ligne, $auteur] = $lu;
        $lue = $this->ligneADeduire($ligne);
        if ($lue instanceof JsonResponse) {
            return $lue;
        }
        [$cible, $annee, $montant] = $lue;

        $motif = trim($donnees->motif ?? '');
        if ('' === $motif) {
            return $this->refus('Le motif de la déduction est requis.');
        }
        $uuid = $this->uuidOuNull($donnees->engagement ?? '');
        $engagement = null !== $uuid ? $this->engagements->findOneBy(['uuid' => $uuid]) : null;
        if (null === $engagement || $engagement->getCible() !== $cible || $engagement->getExercice()->getAnnee() !== $annee) {
            return $this->refus('Choisissez un engagement de la même ligne budgétaire et du même exercice.');
        }

        $existant = $this->ajustements->pour($ligne);
        if (null !== $existant && $this->deductionEffective($existant)) {
            return $this->refus('Ce montant est déjà déduit d\'un engagement.');
        }

        $remplacant = $this->deduction->deduire(
            $engagement,
            $montant,
            null !== $donnees->montantPaye ? Montant::fromFcfa($donnees->montantPaye) : null,
            $motif,
            $auteur,
            function (?Engagement $remplacant, array $paiements) use ($existant, $ligne, $engagement, $motif, $auteur): void {
                if (null !== $existant) {
                    // Une autre personne a pu déduire la même ligne d'un autre engagement entre-temps.
                    $this->em->refresh($existant, LockMode::PESSIMISTIC_WRITE);
                    if ($this->deductionEffective($existant)) {
                        throw new ContrainteBudgetaireException('Ce montant est déjà déduit d\'un engagement.');
                    }
                }
                $objet = $engagement->getObservations() ?? $engagement->getReferenceMarche() ?? 'sans objet';
                $ajustement = $this->consigner($existant, $ligne, ActionAjustement::DEDUIRE, null === $remplacant
                    ? \sprintf('Déduite de « %s » : engagement de %s annulé en totalité.', $objet, $engagement->getMontant()->formater())
                    : \sprintf('Déduite de « %s » : engagement ramené de %s à %s.', $objet, $engagement->getMontant()->formater(), $remplacant->getMontant()->formater()), $auteur, [
                        'paiements' => array_map(static fn (Depense $d): array => [
                            'date' => $d->getDateDepense()->format('Y-m-d'),
                            'montant' => $d->getMontant()->versFcfa(),
                            'reference' => $d->getReferencePaiement(),
                        ], $paiements),
                    ]);
                $ajustement->deduire($engagement, $remplacant, $motif);
            },
        );

        return new JsonResponse([
            'action' => ActionAjustement::DEDUIRE->value,
            'montant' => $remplacant?->getMontant()->versFcfa() ?? 0,
            'statut' => $remplacant?->getStatut()->value,
        ], 201);
    }

    /** @return array{0: AjustementImportRequest, 1: IdentiteLigneImport, 2: Utilisateur}|JsonResponse */
    private function lire(Request $request): array|JsonResponse
    {
        foreach (['budget.engagement.saisir', 'budget.ecriture.corriger'] as $permission) {
            $this->exigerPermissionGlobale($this->security, $this->permissionsResolver, $permission);
        }
        $auteur = $this->security->getUser();
        if (!$auteur instanceof Utilisateur) {
            throw new AccessDeniedException();
        }

        /** @var AjustementImportRequest $donnees */
        $donnees = $this->serializer->deserialize($request->getContent(), AjustementImportRequest::class, 'json');
        if (($erreur = $this->validerOuErreur($donnees, $this->validator)) !== null) {
            return $erreur;
        }
        $ligne = IdentiteLigneImport::depuisTableau($donnees->identite, $donnees->rang);

        return null === $ligne ? $this->refus('Ligne du fichier non reconnue : relancez l\'analyse.') : [$donnees, $ligne, $auteur];
    }

    /** @return array{0: Activite|SousActivite, 1: int, 2: Montant}|JsonResponse */
    private function ligneADeduire(IdentiteLigneImport $ligne): array|JsonResponse
    {
        $montant = $ligne->montant();
        $annee = $ligne->annee();
        if (null === $montant || $montant >= 0 || null === $annee) {
            return $this->refus('Seul un montant négatif, sur un exercice connu, se déduit d\'un engagement.');
        }
        $erreurs = [];
        $cible = $this->rattachement->cible($ligne->code(), $ligne->ligne(), $erreurs);

        return null === $cible ? $this->refus(implode(' ', $erreurs)) : [$cible, $annee, Montant::fromFcfa(-$montant)];
    }

    /** @return array{0: array<string, string>, 1: Activite|SousActivite|null, 2: string}|JsonResponse */
    private function corrections(AjustementImportRequest $donnees): array|JsonResponse
    {
        $valeurs = [];
        $corrigees = [];
        $cible = null;
        if (($donnees->activite ?? '') !== '' || ($donnees->sousActivite ?? '') !== '') {
            $cible = $this->resoudreCibleBudgetaire($donnees->activite, $donnees->sousActivite, $this->activites, $this->sousActivites);
            if ($cible instanceof JsonResponse) {
                return $cible;
            }
            if (!$this->referentiels->estLigneBudgetaire($cible)) {
                return $this->refus('Choisissez une ligne du PTBA en vigueur : une activité qui a des lignes se rattache par l\'une d\'elles.');
            }
            $corrigees[] = \sprintf('ligne « %s »', ReferentielsImport::libelleCible($cible));
        }
        if (($donnees->nature ?? '') !== '') {
            $nature = NatureEngagement::tryFrom($donnees->nature);
            if (null === $nature) {
                return $this->refus('Nature inconnue.');
            }
            $valeurs['nature'] = $nature->value;
            $corrigees[] = \sprintf('nature « %s »', LibellesExport::nature($nature->value));
        }
        if (($donnees->date ?? '') !== '') {
            $valeurs['date'] = $donnees->date;
            $corrigees[] = 'date du '.(new \DateTimeImmutable($donnees->date))->format('d/m/Y');
        }
        $objet = trim($donnees->observations ?? '');
        if ('' !== $objet) {
            $valeurs['observations'] = $objet;
            $corrigees[] = \sprintf('objet « %s »', $objet);
        }

        return [] === $corrigees
            ? $this->refus('Aucune correction indiquée.')
            : [$valeurs, $cible, 'Corrigée à l\'import : '.implode(', ', $corrigees).'.'];
    }

    /** @param array<string, mixed> $valeurs */
    private function consigner(?AjustementImport $existant, IdentiteLigneImport $ligne, ActionAjustement $action, string $resume, Utilisateur $auteur, array $valeurs): AjustementImport
    {
        if (null !== $existant) {
            $existant->decider($action, $resume, $auteur, $valeurs);

            return $existant;
        }
        $ajustement = new AjustementImport($ligne, $action, $resume, $auteur, $valeurs);
        $this->em->persist($ajustement);

        return $ajustement;
    }

    private function deductionEffective(AjustementImport $ajustement): bool
    {
        return ActionAjustement::DEDUIRE === $ajustement->getAction() && $this->ajustements->deductions()->estEffective($ajustement);
    }

    private function refus(string $motif): JsonResponse
    {
        return ProblemResponseFactory::creer(422, 'Ajustement refusé', $motif);
    }
}
