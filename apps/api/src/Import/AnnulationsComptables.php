<?php

declare(strict_types=1);

namespace App\Import;

use App\Classeur\Normalisation;

/**
 * Appariement des montants négatifs d'un extrait de la comptabilité
 * (annulations de charge, régularisations, pénalités) avec la ligne
 * positive qu'ils effacent : même désignation de ligne, même exercice, même
 * montant — et, quand plusieurs lignes y répondent, celle dont l'objet est
 * le même ou le plus voisin.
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
    /** Proximité des objets (sur 100) à partir de laquelle deux lignes parlent de la même opération. */
    private const SEUIL_OBJET_VOISIN = 80.0;

    /**
     * @param array<int, array<string, string|float|int|null>> $lignes
     *
     * @return array<int, string> numéro de ligne => message, pour les deux lignes de chaque paire
     */
    public static function apparier(array $lignes): array
    {
        return self::decrire(self::paires($lignes));
    }

    /**
     * Les paires, celles que le RSE a choisies d'abord.
     *
     * @param array<int, array<string, string|float|int|null>> $lignes
     * @param array<int, int>                                  $imposees ligne négative => ligne positive choisie à l'import
     * @param list<int>                                        $isolees  lignes négatives à ne rapprocher d'aucune autre
     *
     * @return list<array{negatif: int, positif: int, sure: bool, choisie: bool}>
     */
    public static function paires(array $lignes, array $imposees = [], array $isolees = []): array
    {
        [$positives, $negatives] = self::grouper($lignes);

        $paires = [];
        foreach ($negatives as $cle => $numerosNegatifs) {
            $restants = $positives[$cle] ?? [];
            $libres = [];
            foreach ($numerosNegatifs as $negatif) {
                $position = isset($imposees[$negatif]) ? array_search($imposees[$negatif], $restants, true) : false;
                if (false !== $position) {
                    $paires[] = ['negatif' => $negatif, 'positif' => $imposees[$negatif], 'sure' => true, 'choisie' => true];
                    unset($restants[$position]);
                } elseif (!\in_array($negatif, $isolees, true)) {
                    $libres[] = $negatif;
                }
            }
            foreach (self::rapprocher($libres, $restants, $lignes) as [$negatif, $positif, $sure]) {
                $paires[] = ['negatif' => $negatif, 'positif' => $positif, 'sure' => $sure, 'choisie' => false];
            }
        }

        return $paires;
    }

    /**
     * Les lignes positives que chaque ligne négative pourrait effacer, prises ou non.
     *
     * @param array<int, array<string, string|float|int|null>> $lignes
     *
     * @return array<int, list<int>>
     */
    public static function candidates(array $lignes): array
    {
        [$positives, $negatives] = self::grouper($lignes);

        $candidates = [];
        foreach ($negatives as $cle => $numerosNegatifs) {
            foreach ($numerosNegatifs as $negatif) {
                $candidates[$negatif] = $positives[$cle] ?? [];
            }
        }

        return $candidates;
    }

    /**
     * @param list<array{negatif: int, positif: int, sure: bool, choisie: bool}> $paires
     *
     * @return array<int, string>
     */
    public static function decrire(array $paires): array
    {
        $neutralisees = [];
        foreach ($paires as ['negatif' => $negatif, 'positif' => $positif, 'sure' => $sure, 'choisie' => $choisie]) {
            $reserve = match (true) {
                $choisie => ' Rapprochement choisi à l\'import.',
                $sure => '',
                default => ' Attention : les deux objets diffèrent, vérifiez qu\'il s\'agit bien de la même opération.',
            };
            $neutralisees[$positif] = \sprintf('Effacée par le montant négatif de la ligne %d (annulation ou régularisation) : aucune des deux n\'est importée.', $negatif).$reserve;
            $neutralisees[$negatif] = \sprintf('Annule la ligne %d : aucune des deux n\'est importée.', $positif).$reserve;
        }

        return $neutralisees;
    }

    /**
     * Les lignes qui peuvent s'annuler, groupées par clé.
     *
     * @param array<int, array<string, string|float|int|null>> $lignes
     *
     * @return array{0: array<string, list<int>>, 1: array<string, list<int>>} positives, négatives
     */
    private static function grouper(array $lignes): array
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

        return [$positives, $negatives];
    }

    /**
     * Parmi des lignes de même montant, laquelle l'annulation vise-t-elle ?
     * Les loyers et les gardiennages reviennent chaque mois au même prix :
     * le montant seul ferait effacer janvier par l'annulation d'août. Trois
     * passes, de la plus sûre à la moins sûre, chacune sur tout le groupe
     * avant la suivante — sans quoi une annulation approximative prendrait
     * la ligne qu'une autre désigne mot pour mot :
     *
     *  1. même objet, « ANNULATION CHARGE » mis à part ;
     *  2. objet le plus voisin, au-dessus d'un seuil ;
     *  3. à défaut, la première du fichier, et le verdict le signale.
     *
     * À égalité, la première ligne du fichier l'emporte : l'écriture
     * ressaisie après l'annulation vient toujours plus bas.
     *
     * @param list<int>                                        $negatifs
     * @param array<int, int>                                  $positifs
     * @param array<int, array<string, string|float|int|null>> $lignes
     *
     * @return list<array{0: int, 1: int, 2: bool}> négatif, positif, rapprochement sûr
     */
    private static function rapprocher(array $negatifs, array $positifs, array $lignes): array
    {
        $paires = [];
        foreach ([100.0, self::SEUIL_OBJET_VOISIN, 0.0] as $seuil) {
            foreach ($negatifs as $n => $numeroNegatif) {
                $choisi = null;
                $meilleure = -1.0;
                foreach ($positifs as $p => $numeroPositif) {
                    // Sous le seuil, la ressemblance ne dit plus rien : on ne
                    // classe pas les candidates, on prend la première.
                    $proximite = 0.0 === $seuil ? 0.0 : self::proximite(
                        LecteurFichierImport::texte($lignes[$numeroNegatif]['observations'] ?? null),
                        LecteurFichierImport::texte($lignes[$numeroPositif]['observations'] ?? null),
                    );
                    if ($proximite >= $seuil && $proximite > $meilleure) {
                        $choisi = $p;
                        $meilleure = $proximite;
                    }
                }
                if (null === $choisi) {
                    continue;
                }
                $paires[] = [$numeroNegatif, $positifs[$choisi], $seuil > 0.0];
                unset($positifs[$choisi], $negatifs[$n]);
            }
        }

        return $paires;
    }

    /**
     * Proximité de deux objets, de 0 à 100 ; 100 seulement s'ils sont
     * identiques une fois la mention d'annulation et la ponctuation ôtées.
     */
    public static function proximite(?string $negatif, ?string $positif): float
    {
        $a = self::objet($negatif);
        $b = self::objet($positif);
        if ($a === $b) {
            return 100.0;
        }
        similar_text($a, $b, $pourcentage);

        return min($pourcentage, 99.9);
    }

    private static function objet(?string $texte): string
    {
        $objet = Normalisation::cle($texte ?? '');
        // « ANNULATIONN CHARGE » : la coquille est dans l'extrait.
        $objet = preg_replace('/^ANNULATION+\b[\s\/:.-]*(?:(?:DE\s+)?(?:LA\s+)?CHARGE\b)?/u', '', $objet) ?? $objet;

        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $objet) ?? $objet);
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
