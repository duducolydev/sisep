<?php

declare(strict_types=1);

namespace App\Import;

/**
 * Un import dont le modèle téléchargeable reproduit un fichier source
 * existant, au caractère près : ses en-têtes sont écrits tels quels, sans
 * l'astérisque dont le modèle marque ailleurs les colonnes obligatoires.
 *
 * Pourquoi : l'extrait d'engagements de la comptabilité de l'ANSD n'est pas
 * ressaisi à la main dans le modèle, il y est collé. Un en-tête qui diffère
 * d'une espace ou d'un astérisque oblige à comparer deux fichiers colonne
 * par colonne pour s'assurer qu'ils concordent, là où deux lignes
 * identiques se voient d'un coup d'œil. Les coquilles de la source
 * (« Oppération ») sont donc reproduites, et les deux orthographes
 * reconnues à la lecture.
 *
 * Ce que cela ne retire pas : la feuille « Instructions » porte toujours la
 * colonne « Obligatoire », qui dit lesquelles le sont.
 */
interface ModeleFideleAuSource
{
    /** Le fichier dont le modèle reprend la forme, pour le dire dans les instructions. */
    public function fichierSource(): string;
}
