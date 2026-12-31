<?php

declare(strict_types=1);

namespace App\Import;

use App\Entity\Activite;
use App\Entity\SousActivite;
use App\Enum\ActionAjustement;
use App\Repository\AjustementImportRepository;

/**
 * Rejoue sur un extrait les décisions prises ligne par ligne depuis la
 * fenêtre d'import, puis apparie les annulations avec ce qui reste.
 *
 * Partagé entre l'import et la commande qui reconstitue les dotations, pour la
 * même raison que l'appariement : les deux doivent voir les mêmes lignes
 * retenues.
 */
final class AjustementsImport
{
    public function __construct(
        private readonly AjustementImportRepository $repository,
        private readonly RattachementComptable $rattachement,
        private readonly ReferentielsImport $referentiels,
    ) {
    }

    /** @param array<int, array<string, string|float|int|null>> $lignes */
    public function preparer(array $lignes): LignesAjustees
    {
        $identites = IdentiteLigneImport::numeroter($lignes);
        $numeros = [];
        foreach ($identites as $numero => $identite) {
            $numeros[$identite->cle()] = $numero;
        }

        $deductions = $this->repository->deductions();
        $corrigees = $lignes;
        $ajustements = [];
        $imposees = [];
        $isolees = [];
        foreach ($this->repository->findBy([], ['id' => 'ASC']) as $ajustement) {
            $numero = $numeros[$ajustement->cle()] ?? null;
            if (null === $numero) {
                continue;
            }

            switch ($ajustement->getAction()) {
                case ActionAjustement::RETIRE:
                    continue 2;
                case ActionAjustement::ECARTER:
                    // Un paiement est arrivé depuis sur la ligne : elle n'est
                    // plus vide, la décision ne la concerne plus.
                    if (!self::estVide($lignes[$numero])) {
                        continue 2;
                    }
                    break;
                case ActionAjustement::SEPARER:
                    $isolees[] = $numero;
                    break;
                case ActionAjustement::DEDUIRE:
                    // Défaite, la déduction laisse la ligne isolée : elle ne
                    // se rapproche pas d'une autre sans qu'on l'ait demandé.
                    $isolees[] = $numero;
                    if (!$deductions->estEffective($ajustement)) {
                        continue 2;
                    }
                    break;
                case ActionAjustement::APPARIER:
                    $positif = $numeros[$ajustement->getValeurs()['cible'] ?? ''] ?? null;
                    if (null === $positif) {
                        continue 2;
                    }
                    $imposees[$numero] = $positif;
                    break;
                case ActionAjustement::MODIFIER:
                    $corrigees[$numero] = self::corriger($lignes[$numero], $ajustement->getValeurs());
                    break;
            }
            $ajustements[$numero] = $ajustement;
        }

        return new LignesAjustees(
            $corrigees,
            $identites,
            $ajustements,
            AnnulationsComptables::paires($lignes, $imposees, $isolees),
            AnnulationsComptables::candidates($lignes),
            $deductions,
        );
    }

    /**
     * La ligne budgétaire d'une ligne du fichier : celle choisie à l'import si
     * le RSE en a désigné une, celle de son code sinon.
     *
     * @param list<string> $erreurs
     */
    public function cible(LignesAjustees $extrait, int $numero, array &$erreurs): Activite|SousActivite|null
    {
        $choisie = ($extrait->ajustements[$numero] ?? null)?->getCible();
        if (null !== $choisie) {
            if ($this->referentiels->estLigneBudgetaire($choisie)) {
                return $choisie;
            }
            $erreurs[] = \sprintf('La ligne choisie à l\'import, « %s », n\'est plus une ligne budgétaire du PTBA : choisissez-en une autre.', $choisie->getLibelle());

            return null;
        }

        return $this->rattachement->cible(
            LecteurFichierImport::texte($extrait->lignes[$numero]['code'] ?? null),
            LecteurFichierImport::texte($extrait->lignes[$numero]['ligne'] ?? null),
            $erreurs,
        );
    }

    /**
     * Ni montant ni dépense : il n'y a rien à enregistrer.
     *
     * @param array<string, string|float|int|null> $valeurs
     */
    private static function estVide(array $valeurs): bool
    {
        return 1 === preg_match('/^0+([.,]0+)?$/', LecteurFichierImport::texte($valeurs['montant'] ?? null) ?? '')
            && null === LecteurFichierImport::texte($valeurs['depenseMontant'] ?? null)
            && null === LecteurFichierImport::texte($valeurs['depenseDate'] ?? null);
    }

    /**
     * @param array<string, string|float|int|null> $valeurs
     * @param array<string, mixed>                 $corrections
     *
     * @return array<string, string|float|int|null>
     */
    private static function corriger(array $valeurs, array $corrections): array
    {
        foreach (['nature', 'date', 'observations'] as $champ) {
            if (\is_string($corrections[$champ] ?? null)) {
                $valeurs[$champ] = $corrections[$champ];
            }
        }

        return $valeurs;
    }
}
