<?php

declare(strict_types=1);

namespace App\PointsFocaux;

use App\Classeur\LecteurClasseur;
use App\Classeur\Normalisation;

/**
 * Lit le classeur des contacts des points focaux du PHASAOC.
 *
 * Deux formes coexistent, et les deux se lisent ici :
 *  - l'annuaire de septembre 2026 (« PHASAOC - Contacts des Points Focaux »),
 *    fait de sections par composante, chacune précédée de son titre et d'une
 *    ligne d'en-tête, avec la colonne « Prénoms & Nom » ;
 *  - l'extrait du PTBA de décembre 2026 (« Points focaux PHASAOC »), qui
 *    reprend l'arbre entier — composantes, sous-composantes, lignes — et
 *    porte la colonne « Responsable » en regard de chaque ligne.
 * Plusieurs en-têtes peuvent donc se succéder dans la même feuille : le
 * lecteur les reconnaît et les saute, au lieu de s'arrêter au premier.
 *
 * Les lignes de structure de l'arbre (une composante, une sous-composante)
 * ne désignent personne et ne portent pas de structure responsable : elles
 * sont ignorées sans bruit. Une ligne qui nomme une direction sans nommer de
 * personne est au contraire retenue, sans nom : c'est la structure
 * responsable qui compte.
 *
 * Une cellule peut porter plusieurs personnes, une par ligne ou séparées par
 * « / », « & » ou une virgule, avec les téléphones et les courriels alignés
 * dans le même ordre. C'est fragile par nature : si les colonnes n'ont pas le
 * même nombre d'entrées, le lecteur rattache ce qu'il peut et laisse le reste
 * à null plutôt que de décaler les coordonnées d'une personne à l'autre. Les
 * téléphones ne se découpent que par retour à la ligne : le classeur écrit
 * « 774817498 / 774448386 » pour les deux numéros d'une même personne.
 */
final class LecteurContacts
{
    /** Intitulés admis pour la colonne des personnes désignées. */
    private const ENTETES_NOM = ['PRENOMS & NOM', 'RESPONSABLE'];

    /** Intitulés admis pour la colonne des codes du PTBA. */
    private const ENTETES_CODE = ['ACTIVITES RETENUES DANS LE PTBA 2026', 'N°'];

    private const ENTETE_STRUCTURE = 'STRUCTURE / DIRECTION';
    private const ENTETE_TELEPHONE = 'TELEPHONE';
    private const ENTETE_EMAIL = 'E-MAIL';

    public function __construct(private readonly LecteurClasseur $classeur)
    {
    }

    /**
     * @return list<LigneContact>
     *
     * @throws \RuntimeException si aucune ligne d'en-tête n'est reconnue
     */
    public function lire(string $chemin, ?string $feuille = null): array
    {
        $lignes = $this->classeur->feuille($chemin, $feuille);

        $colonnes = null;
        $contacts = [];

        foreach ($lignes as $numero => $cellules) {
            $entete = $this->repererColonnes($cellules);
            if (null !== $entete) {
                $colonnes = $entete;

                continue;
            }
            if (null === $colonnes) {
                continue;
            }

            $code = $this->code($cellules[$colonnes['code']] ?? '');
            if (null === $code) {
                continue;
            }

            $structure = trim($cellules[$colonnes['structure']] ?? '');
            $libelle = trim($cellules[$colonnes['libelle']] ?? '');
            if ('' === $structure) {
                continue;
            }

            $noms = $this->decouperPersonnes($cellules[$colonnes['nom']] ?? '');
            $telephones = $this->decouperLignes($cellules[$colonnes['telephone']] ?? '');
            $emails = $this->decouperAdresses($cellules[$colonnes['email']] ?? '');

            $designation = false;
            foreach ($noms as $index => $nom) {
                [$nomComplet, $fonction] = $this->separerNomEtFonction($nom);
                if (!$this->ressembleAUnNom($nomComplet)) {
                    continue;
                }

                $designation = true;
                $contacts[] = new LigneContact(
                    code: $code,
                    libelleActivite: $libelle,
                    nomComplet: $nomComplet,
                    fonction: $fonction,
                    telephone: $telephones[$index] ?? null,
                    email: $emails[$index] ?? null,
                    structure: $structure,
                    ligne: $numero,
                );
            }

            if (!$designation) {
                $contacts[] = new LigneContact(
                    code: $code,
                    libelleActivite: $libelle,
                    nomComplet: null,
                    fonction: null,
                    telephone: null,
                    email: null,
                    structure: $structure,
                    ligne: $numero,
                );
            }
        }

        if (null === $colonnes) {
            throw new \RuntimeException('En-tête introuvable : aucune ligne ne porte « Prénoms & Nom » (ou « Responsable ») et « Structure / Direction ».');
        }

        return $contacts;
    }

    /**
     * @param array<string, string> $cellules
     *
     * @return array<string, string>|null champ => lettre de colonne
     */
    private function repererColonnes(array $cellules): ?array
    {
        $parIntitule = [];
        foreach ($cellules as $colonne => $valeur) {
            $parIntitule[Normalisation::cle($valeur)] = $colonne;
        }

        $nom = $this->premiereColonne($parIntitule, self::ENTETES_NOM);
        if (null === $nom || !isset($parIntitule[self::ENTETE_STRUCTURE])) {
            return null;
        }

        // La colonne des codes porte l'intitulé de la section dans l'annuaire,
        // « N° » dans l'extrait du PTBA, et à défaut c'est la première ; celle
        // des libellés n'a pas d'en-tête propre, elle suit immédiatement.
        $code = $this->premiereColonne($parIntitule, self::ENTETES_CODE) ?? 'A';

        return [
            'code' => $code,
            'libelle' => $this->colonneSuivante($code),
            'nom' => $nom,
            'structure' => $parIntitule[self::ENTETE_STRUCTURE],
            'telephone' => $parIntitule[self::ENTETE_TELEPHONE] ?? '',
            'email' => $parIntitule[self::ENTETE_EMAIL] ?? '',
        ];
    }

    /**
     * @param array<string, string> $parIntitule
     * @param list<string>          $candidats
     */
    private function premiereColonne(array $parIntitule, array $candidats): ?string
    {
        foreach ($candidats as $candidat) {
            if (isset($parIntitule[$candidat])) {
                return $parIntitule[$candidat];
            }
        }

        return null;
    }

    /** Colonne immédiatement à droite, limitée aux colonnes simples (A → B) : le classeur n'en compte qu'une dizaine. */
    private function colonneSuivante(string $colonne): string
    {
        return 1 === \strlen($colonne) && 'Z' !== $colonne ? \chr(\ord($colonne) + 1) : $colonne;
    }

    /** @return list<string> */
    private function decouperPersonnes(string $valeur): array
    {
        return $this->eclater($valeur, '/(?:\R|[\/&,])+/u');
    }

    /** @return list<string> */
    private function decouperAdresses(string $valeur): array
    {
        return $this->eclater($valeur, '/(?:\R|[;,])+/u');
    }

    /** @return list<string> */
    private function decouperLignes(string $valeur): array
    {
        return $this->eclater($valeur, '/\R+/u');
    }

    /** @return list<string> */
    private function eclater(string $valeur, string $motif): array
    {
        $morceaux = preg_split($motif, trim($valeur)) ?: [];

        return array_values(array_filter(array_map('trim', $morceaux), static fn (string $m) => '' !== $m));
    }

    /**
     * « Abdoulahi Sall (Chef de projet SIME) » → nom et fonction séparés.
     *
     * @return array{0: string, 1: ?string}
     */
    private function separerNomEtFonction(string $valeur): array
    {
        if (1 === preg_match('/^(.*?)\s*\((.+)\)\s*$/u', trim($valeur), $morceaux)) {
            return [trim($morceaux[1]), trim($morceaux[2])];
        }

        return [trim($valeur), null];
    }

    /**
     * Écarte les cellules qui ne nomment personne : le classeur y met parfois
     * le service lui-même (« UGP ») faute de personne désignée. Un nom tient
     * en au moins deux mots, ou un seul d'au moins quatre lettres.
     */
    private function ressembleAUnNom(string $valeur): bool
    {
        if ('' === $valeur) {
            return false;
        }

        return str_contains($valeur, ' ') || mb_strlen($valeur) >= 4;
    }

    private function code(string $valeur): ?string
    {
        $code = rtrim(trim($valeur), '.');

        return 1 === preg_match('/^\d+(\.\d+)*$/', $code) ? $code : null;
    }
}
