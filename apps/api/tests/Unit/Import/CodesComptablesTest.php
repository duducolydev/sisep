<?php

declare(strict_types=1);

namespace App\Tests\Unit\Import;

use App\Import\CodesComptables;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * La table qui rattache un code comptable de l'ANSD à une ligne du PTBA.
 * Ce qu'elle doit garantir : rien n'est deviné. Un code absent renvoie null
 * et la ligne est refusée, plutôt que de tomber sur la ligne la plus
 * ressemblante.
 */
final class CodesComptablesTest extends TestCase
{
    /** @return iterable<string, array{string, ?string, ?string}> */
    public static function codes(): iterable
    {
        yield 'activité sans ligne' => ['41111', 'Gestion programme', '4.1.1'];
        yield 'douze rubriques comptables, une seule activité dotée' => ['41121', 'Gestion de programme', '4.1.1'];
        yield 'quatre codes pour une ligne du PTBA' => ['13613', 'Rénovation des comptes nationaux du Sénégal - Rebasage 2021', '1.3.6 — Rénovation des Comptes nationaux'];
        yield 'la compta range ailleurs que le PTBA' => ['12231', 'Bulletin semestriel sur les statistiq de la migration', '2.4.1 — Elaboration bulletins semestriels'];
        yield 'libellés sans rapport de part et d\'autre' => ['26311', 'Appui technique du personnel', "2.6.3 — Experts chargés d'études"];
        // 15311 et 24111 couvrent chacun deux lignes : c'est le libellé du
        // fichier qui départage.
        yield 'code à deux lignes, première' => ['15311', 'Enquête sur le crédit et le financement de l\'économie', '1.5.3 — Enquête sur le crédit et le financement'];
        yield 'code à deux lignes, seconde' => ['15311', 'Établissement du Référentiel national de la Base de Données', '1.5.3 — Etablissement du Référentiel national'];
        yield 'code à deux lignes, libellé inconnu' => ['15311', 'Autre chose', null];
        yield 'code à deux lignes, sans libellé' => ['15311', null, null];
        yield 'code inconnu de la table' => ['12211', 'Enquête de Suivi de la situation alimentaire (ESA)', null];
        yield 'code hors nomenclature' => ['99999', 'Peu importe', null];
        // Excel rend le code comme un nombre : le lecteur peut le ramener
        // avec un séparateur ou une décimale perdue.
        yield 'code bruité par Excel' => [' 41 111 ', 'Gestion programme', '4.1.1'];
    }

    #[DataProvider('codes')]
    public function testLaLigneBudgetaireDUnCodeComptable(string $code, ?string $libelle, ?string $attendu): void
    {
        self::assertSame($attendu, CodesComptables::ligneBudgetaire($code, $libelle));
    }

    public function testUnCodeAbsentEstSignaleCommeTel(): void
    {
        self::assertTrue(CodesComptables::connait('31241'));
        self::assertFalse(CodesComptables::connait('12221'), 'Sans ligne au PTBA, le code reste hors table.');
    }
}
