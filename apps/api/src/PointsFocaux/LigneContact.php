<?php

declare(strict_types=1);

namespace App\PointsFocaux;

/**
 * Une désignation lue dans le classeur des points focaux : une ligne du PTBA,
 * la structure qui en répond, et la personne désignée quand le classeur en
 * nomme une.
 *
 * Le classeur groupe parfois plusieurs personnes dans la même cellule — une
 * par ligne, ou séparées par « / », « & » ou une virgule — avec leurs
 * téléphones et courriels alignés dans le même ordre. Le lecteur les rend ici
 * déjà séparées : une LigneContact = une personne.
 *
 * `nomComplet` est nul quand la ligne désigne une direction responsable sans
 * nommer encore son point focal. C'est le cas d'un quart des lignes du
 * classeur de décembre 2026, et ces lignes comptent : la structure
 * responsable porte la portée par structure, les alertes d'exécution et les
 * deux axes de l'écran Exécution, point focal nommé ou non.
 */
final readonly class LigneContact
{
    public function __construct(
        /** Code PTBA de la ligne suivie, « 1.2.2.1 » — une sous-activité. */
        public string $code,
        public string $libelleActivite,
        /** Personne désignée, ou null quand le classeur ne nomme que la structure. */
        public ?string $nomComplet,
        /** Fonction quand le classeur la précise entre parenthèses après le nom. */
        public ?string $fonction,
        public ?string $telephone,
        public ?string $email,
        /** Intitulé brut de la colonne « Structure / Direction ». */
        public string $structure,
        public int $ligne,
    ) {
    }
}
