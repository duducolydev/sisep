<?php

declare(strict_types=1);

namespace App\Tests\Unit\Import;

use App\Import\IdentiteLigneImport;
use PHPUnit\Framework\TestCase;

/** Une décision se retient sur la ligne : la reconnaître d'un fichier à l'autre, sans la confondre avec sa voisine. */
final class IdentiteLigneImportTest extends TestCase
{
    private const LIGNE = ['code' => '41116', 'ligne' => 'Gestion programme', 'exercice' => '2024', 'date' => '07/09/2024', 'nature' => 'Travaux', 'montant' => '-300428', 'observations' => 'Pénalités'];

    public function testLaMemeLigneSousUneAutreFormeEstReconnue(): void
    {
        [$texte, $excel] = array_values(IdentiteLigneImport::numeroter([
            7 => self::LIGNE,
            // Lue dans un .xlsx : code et montant numériques, date en numéro de série. Et payée depuis.
            9 => [...self::LIGNE, 'code' => 41116.0, 'date' => 45542.0, 'montant' => -300428.0, 'observations' => ' PENALITES ', 'depenseMontant' => '10'],
        ]));

        self::assertSame($texte->empreinte(), $excel->empreinte());
        self::assertSame([1, 2], [$texte->rang, $excel->rang], 'Deux lignes identiques se distinguent par leur rang.');
        self::assertSame(-300428, $texte->montant());
        self::assertSame(2024, $texte->annee());
    }

    public function testLAllerRetourParLEcranConserveLIdentite(): void
    {
        $ligne = IdentiteLigneImport::numeroter([7 => self::LIGNE])[7];
        $recue = IdentiteLigneImport::depuisTableau(json_decode((string) json_encode($ligne->champs), true), 1);

        self::assertSame($ligne->cle(), $recue?->cle());
        self::assertNull(IdentiteLigneImport::depuisTableau(['code' => '41116'], 1));
        self::assertNull(IdentiteLigneImport::depuisTableau($ligne->champs, 0));
    }

    public function testSeuleUneLigneDeMontantOpposeSAnnule(): void
    {
        [$negative, $positive, $autreCode, $autreMontant] = array_values(IdentiteLigneImport::numeroter([
            self::LIGNE,
            [...self::LIGNE, 'montant' => '300428', 'observations' => 'Autre objet'],
            [...self::LIGNE, 'montant' => '300428', 'code' => '41117'],
            [...self::LIGNE, 'montant' => '300000'],
        ]));

        self::assertTrue($negative->sOpposeA($positive));
        self::assertFalse($negative->sOpposeA($autreCode));
        self::assertFalse($negative->sOpposeA($autreMontant));
    }
}
