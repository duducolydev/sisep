<?php

declare(strict_types=1);

namespace App\Import;

use App\Classeur\Normalisation;

/**
 * Ce qui désigne une ligne d'un extrait de la comptabilité d'un import à
 * l'autre : son contenu, et son rang parmi les lignes de même contenu. Le
 * numéro de ligne n'y entre pas — l'extrait suivant en aura inséré d'autres.
 *
 * La dépense n'y entre pas non plus : la comptabilité la complète après coup,
 * et la ligne reste la même. Les valeurs sont celles du fichier, avant toute
 * correction, ramenées à une forme stable (une date Excel et « 07/09/2024 »
 * sont la même date).
 */
final class IdentiteLigneImport
{
    private const CHAMPS = ['code', 'ligne', 'exercice', 'date', 'nature', 'montant', 'objet', 'reference'];

    /** @param array<string, string> $champs une valeur par CHAMPS, vide si la cellule l'est */
    private function __construct(public readonly array $champs, public readonly int $rang)
    {
    }

    /**
     * @param array<int, array<string, string|float|int|null>> $lignes
     *
     * @return array<int, self> numéro de ligne => identité
     */
    public static function numeroter(array $lignes): array
    {
        $rangs = [];
        $identites = [];
        foreach ($lignes as $numero => $valeurs) {
            $identite = new self(self::lire($valeurs), 1);
            $empreinte = $identite->empreinte();
            $rangs[$empreinte] = ($rangs[$empreinte] ?? 0) + 1;
            $identites[$numero] = new self($identite->champs, $rangs[$empreinte]);
        }

        return $identites;
    }

    /** L'identité renvoyée par l'écran, telle que l'aperçu la lui a donnée ; null si elle n'en est pas une. */
    public static function depuisTableau(mixed $champs, mixed $rang): ?self
    {
        if (!\is_array($champs) || !\is_int($rang) || $rang < 1) {
            return null;
        }
        $lus = [];
        foreach (self::CHAMPS as $champ) {
            $valeur = $champs[$champ] ?? null;
            if (!\is_string($valeur) || mb_strlen($valeur) > 2000) {
                return null;
            }
            $lus[$champ] = $valeur;
        }

        return new self($lus, $rang);
    }

    public function empreinte(): string
    {
        return sha1(implode("\x1f", $this->champs));
    }

    public function cle(): string
    {
        return $this->empreinte().'|'.$this->rang;
    }

    /** Montant signé en FCFA ; null s'il est vide, nul ou illisible. */
    public function montant(): ?int
    {
        return AnnulationsComptables::montantSigne($this->champs['montant']);
    }

    public function annee(): ?int
    {
        $ignorees = [];

        return ReferentielsImport::entier($this->champs['exercice'], 'Exercice', $ignorees, 2000, 2100)
            ?? (($date = ReferentielsImport::date($this->champs['date'], 'Date', $ignorees)) ? (int) $date->format('Y') : null);
    }

    public function code(): ?string
    {
        return LecteurFichierImport::texte($this->champs['code']);
    }

    public function ligne(): ?string
    {
        return LecteurFichierImport::texte($this->champs['ligne']);
    }

    public function objet(): string
    {
        return $this->champs['objet'];
    }

    /** Les deux lignes peuvent-elles s'annuler ? Même code, même ligne, même exercice, montants opposés. */
    public function sOpposeA(self $autre): bool
    {
        $montant = $this->montant();

        return null !== $montant
            && $autre->montant() === -$montant
            && $this->champs['code'] === $autre->champs['code']
            && $this->champs['ligne'] === $autre->champs['ligne']
            && $this->champs['exercice'] === $autre->champs['exercice'];
    }

    /**
     * @param array<string, string|float|int|null> $valeurs
     *
     * @return array<string, string>
     */
    private static function lire(array $valeurs): array
    {
        $texte = static fn (string $cle): string => LecteurFichierImport::texte($valeurs[$cle] ?? null) ?? '';
        $code = $texte('code');
        $montant = AnnulationsComptables::montantSigne($valeurs['montant'] ?? null);

        return [
            'code' => CodesComptables::normaliserCode($code) ?: $code,
            'ligne' => Normalisation::cle($texte('ligne')),
            'exercice' => $texte('exercice'),
            'date' => self::date($texte('date') ?: $texte('dateOperation')),
            'nature' => Normalisation::cle($texte('nature')),
            'montant' => null !== $montant ? (string) $montant : $texte('montant'),
            'objet' => Normalisation::cle($texte('observations')),
            'reference' => Normalisation::cle($texte('reference')),
        ];
    }

    private static function date(string $texte): string
    {
        try {
            return LecteurFichierImport::date($texte)?->format('Y-m-d') ?? '';
        } catch (\InvalidArgumentException) {
            return $texte;
        }
    }
}
