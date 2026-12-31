<?php

declare(strict_types=1);

namespace App\Import;

use App\Entity\Activite;
use App\Entity\CorrespondanceComptable;
use App\Entity\SousActivite;
use App\Repository\CorrespondanceComptableRepository;
use Symfony\Contracts\Service\ResetInterface;

/**
 * La ligne budgétaire que désigne une ligne d'extrait : par son code
 * comptable s'il est donné, sinon par la valeur « code — libellé » du modèle.
 *
 * Deux tables, dans cet ordre : celle livrée avec l'application
 * (`CodesComptables`), puis celle que le RSE complète depuis la fenêtre
 * d'import (`CorrespondanceComptable`). La première fait foi : un code qu'elle
 * connaît ne se réassocie pas à l'écran.
 *
 * Partagé entre l'import et la commande qui reconstitue les dotations : un
 * code associé à l'écran vaut pour les deux.
 */
final class RattachementComptable implements ResetInterface
{
    /** @var array<int|string, CorrespondanceComptable>|null */
    private ?array $correspondances = null;

    public function __construct(
        private readonly ReferentielsImport $referentiels,
        private readonly CorrespondanceComptableRepository $repository,
    ) {
    }

    public function reset(): void
    {
        $this->correspondances = null;
    }

    /** @param list<string> $erreurs */
    public function cible(?string $code, ?string $libelleLigne, array &$erreurs): Activite|SousActivite|null
    {
        if (null === $code) {
            if (null === $libelleLigne) {
                $erreurs[] = 'La ligne budgétaire est requise : indiquez le code comptable, ou choisissez la ligne dans la liste.';

                return null;
            }

            return $this->referentiels->cibleBudgetaire($libelleLigne, $erreurs);
        }

        $valeur = CodesComptables::ligneBudgetaire($code, $libelleLigne);
        if (null !== $valeur) {
            return $this->referentiels->cibleBudgetaire($valeur, $erreurs);
        }

        $correspondance = $this->correspondance($code);
        if (null === $correspondance) {
            $erreurs[] = \sprintf(
                'Code comptable « %s »%s sans ligne budgétaire connue dans SISEP : %s',
                $code,
                null !== $libelleLigne ? \sprintf(' (« %s »)', $libelleLigne) : '',
                null !== $this->codeAssociable($code)
                    ? 'le responsable suivi-évaluation l\'associe à une ligne du PTBA.'
                    : 'complétez la table de correspondance, ou créez la ligne au PTBA.',
            );

            return null;
        }

        // La ligne associée a pu quitter le PTBA, ou l'activité recevoir des
        // lignes depuis : on ne rattache pas à ce qui n'est plus une maille
        // budgétaire.
        $cible = $correspondance->getCible();
        if (!$this->referentiels->estLigneBudgetaire($cible)) {
            $erreurs[] = \sprintf('Code comptable « %s » associé à « %s », qui n\'est plus une ligne budgétaire du PTBA : associez-le de nouveau.', $code, $cible->getLibelle());

            return null;
        }

        return $cible;
    }

    /** Le code est-il rattaché à une ligne, par l'une ou l'autre table ? */
    public function connait(string $code, ?string $libelleLigne): bool
    {
        return null !== CodesComptables::ligneBudgetaire($code, $libelleLigne) || null !== $this->correspondance($code);
    }

    /**
     * Le code sous sa forme à cinq chiffres s'il peut s'associer à l'écran,
     * null sinon : hors nomenclature, ou déjà tenu par la table livrée.
     */
    public function codeAssociable(?string $code): ?string
    {
        if (null === $code) {
            return null;
        }
        $normalise = CodesComptables::normaliserCode($code);

        return 1 === preg_match('/^\d{5}$/', $normalise) && !CodesComptables::connait($normalise) ? $normalise : null;
    }

    private function correspondance(string $code): ?CorrespondanceComptable
    {
        $associable = $this->codeAssociable($code);
        if (null === $associable) {
            return null;
        }
        $this->correspondances ??= $this->repository->parCode();

        return $this->correspondances[$associable] ?? null;
    }
}
