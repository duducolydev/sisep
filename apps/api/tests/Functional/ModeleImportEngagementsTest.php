<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Import\ImportEngagements;
use App\Import\ModeleImportXlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Le modèle téléchargeable de l'import « Engagements » reproduit l'extrait
 * de la comptabilité de l'ANSD au caractère près : un export de la
 * comptabilité se colle sous la ligne de titres sans rien réaligner.
 *
 * D'où ce test, qui fige la ligne d'en-tête telle que le classeur source la
 * porte — coquilles comprises. Toute retouche d'intitulé, même pour
 * corriger « Oppération », casse cette concordance et doit donc être un
 * choix explicite, pas un effet de bord.
 */
final class ModeleImportEngagementsTest extends KernelTestCase
{
    /**
     * Ligne 2 de l'onglet « Engagement jan.2024 - oct.2026 » du classeur
     * « SISEP - Engagements et dépenses de jan. 2024 à oct. 2026 ».
     */
    private const ENTETES_SOURCE = [
        'Composante',
        'Sous-composante',
        'Activité',
        'Code',
        'Ligne',
        'Oppération',
        "Date de l'oppération",
        'Exercice',
        'Nature',
        'Montant (FCFA)',
        "Date d'engagement",
        'Dépense : Montant (FCFA)',
        'Date de dépense',
        'Référence de paiement (optionnel)',
    ];

    /**
     * La référence de marché n'existe pas dans l'extrait de la comptabilité.
     * Elle est conservée **en dernier** pour que les fichiers qui en portent
     * une continuent de l'importer, sans décaler les colonnes de l'extrait
     * collé sous la ligne de titres.
     */
    private const ENTETES_SUPPLEMENTAIRES = ['Engagement : Référence marché (optionnel)'];

    public function testLesEntetesDuModeleSontCellesDuClasseurSource(): void
    {
        self::bootKernel();
        $container = static::getContainer();

        $classeur = $container->get(ModeleImportXlsx::class)->construire($container->get(ImportEngagements::class));

        self::assertSame([...self::ENTETES_SOURCE, ...self::ENTETES_SUPPLEMENTAIRES], $this->entetes($classeur));
    }

    /**
     * Les autres imports gardent l'astérisque : la fidélité au source est
     * une exception demandée pour un classeur précis, pas une règle qui
     * s'étend sans qu'on le veuille.
     */
    public function testLesAutresModelesMarquentToujoursLesColonnesObligatoires(): void
    {
        self::bootKernel();
        $container = static::getContainer();

        $classeur = $container->get(ModeleImportXlsx::class)->construire($container->get(\App\Import\ImportDepenses::class));

        $obligatoires = array_filter($this->entetes($classeur), static fn (string $e) => str_ends_with($e, ' *'));
        self::assertNotSame([], $obligatoires);
    }

    /** @return list<string> */
    private function entetes(Spreadsheet $classeur): array
    {
        $feuille = $classeur->getSheetByName('Données');
        self::assertNotNull($feuille);

        $entetes = [];
        foreach ($feuille->getRowIterator(1, 1) as $ligne) {
            foreach ($ligne->getCellIterator() as $cellule) {
                $valeur = (string) $cellule->getValue();
                if ('' !== $valeur) {
                    $entetes[] = $valeur;
                }
            }
        }

        return $entetes;
    }
}
