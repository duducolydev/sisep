<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\AssocierCodeComptableRequest;
use App\Entity\Activite;
use App\Entity\CorrespondanceComptable;
use App\Entity\SousActivite;
use App\Entity\Utilisateur;
use App\Http\ProblemResponseFactory;
use App\Import\RattachementComptable;
use App\Import\ReferentielsImport;
use App\Repository\ActiviteRepository;
use App\Repository\CorrespondanceComptableRepository;
use App\Repository\SousActiviteRepository;
use App\Security\PermissionsResolver;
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
 * Codes comptables associés à une ligne du PTBA depuis la fenêtre d'import
 * (décision du 31/12/2026). Qui importe des engagements les consulte ; seul le
 * RSE en décide (`budget.code_comptable.associer`), parce que ce choix impute
 * toutes les dépenses du code. Ces associations ne touchent aucune écriture.
 */
#[Route('/api/v1/codes-comptables')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class CodeComptableController
{
    use ApiControllerHelpersTrait;

    public function __construct(
        private readonly CorrespondanceComptableRepository $correspondances,
        private readonly RattachementComptable $rattachement,
        private readonly ReferentielsImport $referentiels,
        private readonly ActiviteRepository $activites,
        private readonly SousActiviteRepository $sousActivites,
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly PermissionsResolver $permissionsResolver,
        private readonly SerializerInterface $serializer,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /** Les associations en place, et les lignes du PTBA entre lesquelles choisir. */
    #[Route('', name: 'app_code_comptable_liste', methods: ['GET'])]
    public function liste(): JsonResponse
    {
        $this->exigerPermissionGlobale($this->security, $this->permissionsResolver, 'budget.engagement.saisir');

        return new JsonResponse([
            'donnees' => array_map($this->normaliser(...), array_values($this->correspondances->parCode())),
            'lignes' => array_map($this->normaliserCible(...), $this->referentiels->ciblesBudgetaires()),
        ]);
    }

    #[Route('/{code}', name: 'app_code_comptable_associer', methods: ['PUT'], requirements: ['code' => '\d{5}'])]
    public function associer(string $code, Request $request): JsonResponse
    {
        $this->exigerPermissionGlobale($this->security, $this->permissionsResolver, 'budget.code_comptable.associer');

        /** @var AssocierCodeComptableRequest $donnees */
        $donnees = $this->serializer->deserialize($request->getContent(), AssocierCodeComptableRequest::class, 'json');
        if (($erreur = $this->validerOuErreur($donnees, $this->validator)) !== null) {
            return $erreur;
        }

        if (null === $this->rattachement->codeAssociable($code)) {
            return ProblemResponseFactory::creer(422, 'Code déjà rattaché', \sprintf('Le code %s est rattaché par la table de correspondance de SISEP : il ne se modifie pas ici.', $code));
        }

        $cible = $this->resoudreCibleBudgetaire($donnees->activite, $donnees->sousActivite, $this->activites, $this->sousActivites);
        if ($cible instanceof JsonResponse) {
            return $cible;
        }
        if (!$this->referentiels->estLigneBudgetaire($cible)) {
            return ProblemResponseFactory::creer(422, 'Ligne non budgétaire', 'Choisissez une ligne du PTBA en vigueur : une activité qui a des lignes se rattache par l\'une d\'elles.');
        }

        $utilisateur = $this->security->getUser();
        if (!$utilisateur instanceof Utilisateur) {
            throw new AccessDeniedException();
        }

        $libelle = null !== $donnees->libelleComptable && '' !== trim($donnees->libelleComptable) ? trim($donnees->libelleComptable) : null;
        $correspondance = $this->correspondances->findOneBy(['code' => $code]);
        if (null === $correspondance) {
            $correspondance = new CorrespondanceComptable($code, $cible, $libelle, $utilisateur);
            $this->em->persist($correspondance);
        } else {
            $correspondance->associer($cible, $libelle, $utilisateur);
        }
        $this->em->flush();
        $this->rattachement->reset();

        return new JsonResponse($this->normaliser($correspondance));
    }

    /** @return array<string, mixed> */
    private function normaliser(CorrespondanceComptable $correspondance): array
    {
        return [
            'code' => $correspondance->getCode(),
            'libelleComptable' => $correspondance->getLibelleComptable(),
            'ligne' => $this->normaliserCible($correspondance->getCible()),
            'associePar' => $correspondance->getAssociePar()->getNomComplet(),
            'modifieLe' => $correspondance->getModifieLe()->format(\DateTimeInterface::ATOM),
        ];
    }

    /** @return array{type: string, uuid: string, libelle: string} */
    private function normaliserCible(Activite|SousActivite $cible): array
    {
        return [
            'type' => $cible instanceof Activite ? 'activite' : 'sous_activite',
            'uuid' => $cible->getUuid()->toRfc4122(),
            'libelle' => ReferentielsImport::libelleCible($cible),
        ];
    }
}
