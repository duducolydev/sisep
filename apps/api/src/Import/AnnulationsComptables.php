<?php

declare(strict_types=1);

namespace App\Import;

use App\Classeur\Normalisation;

/**
 * Appariement des montants négatifs d'un extrait de la comptabilité
 * (annulations de charge, régularisations, pénalités) avec la ligne
 * positive qu'ils effacent : même désignation de ligne, même exercice, même
 * montant.
 *
 * Un montant FCFA n'est pas signé : une annulation ne peut pas devenir un
 * engagement. Appariée, la paire s'efface — c'est la lecture comptable du
 * fichier, et SISEP n'a pas à porter une écriture puis son contraire.
 * Orpheline, elle est refusée : deviner l'écriture à réduire, parfois
 * passée avant la période du fichier, serait pire que de le dire.
 *
 * Partagé entre l'import lui-même et la commande qui reconstitue les
 * dotations d'un exercice sans PTBA : les deux doivent voir exactement les
 * mêmes lignes retenues, sans quoi la dotation posée ne couvrirait pas ce
 * qui est importé.
 */
final class AnnulationsComptables
{
    /**
     * @param array<int, array<string, string|float|int|null>> $lignes
     *
     * @return array<int, string> numéro de ligne => message, pour les deux lignes de chaque paire
     */
    public static function apparier(array $lignes): array
    {
        $positives = [];
        $negatives = [];
        foreach ($lignes as $numero => $valeurs) {
            $montant = self::montantSigne($valeurs['montant'] ?? null);
            if (null === $montant || 0 === $montant) {
                continue;
            }
            $cle = self::cle($valeurs, abs($montant));
            if ($montant > 0) {
                $positives[$cle][] = $numero;
            } else {
                $negatives[$cle][] = $numero;
            }
        }

        $neutralisees = [];
        foreach ($negatives as $cle => $numeros) {
            foreach ($numeros as $numeroNegatif) {
                if ([] === ($positives[$cle] ?? [])) {
                    continue;
                }
                $numeroPositif = array_shift($positives[$cle]);
                $neutralisees[$numeroPositif] = \sprintf('Effacée par le montant négatif de la ligne %d (annulation ou régularisation) : aucune des deux n\'est importée.', $numeroNegatif);
                $neutralisees[$numeroNegatif] = \sprintf('Annule la ligne %d : aucune des deux n\'est importée.', $numeroPositif);
            }
        }

        return $neutralisees;
    }

    /** Montant tel qu'il est écrit, signe compris — le négatif a un sens ici, avant d'être refusé plus loin. */
    public static function montantSigne(string|float|int|null $valeur): ?int
    {
        $texte = LecteurFichierImport::texte($valeur);
        if (null === $texte) {
            return null;
        }
        $negatif = str_starts_with($texte, '-');
        $sansErreur = [];
        $montant = ReferentielsImport::montant(ltrim($texte, '-'), 'Montant', $sansErreur);

        return null === $montant ? null : ($negatif ? -$montant : $montant);
    }

    /** @param array<string, string|float|int|null> $valeurs */
    private static function cle(array $valeurs, int $montant): string
    {
        return implode('|', [
            Normalisation::cle((string) LecteurFichierImport::texte($valeurs['code'] ?? null).' '.LecteurFichierImport::texte($valeurs['ligne'] ?? null)),
            LecteurFichierImport::texte($valeurs['exercice'] ?? null) ?? '',
            $montant,
        ]);
    }
}
