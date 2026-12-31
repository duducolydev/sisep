<?php

declare(strict_types=1);

namespace App\Tests\Unit\Alerte;

use App\Alerte\FenetreTrimestre;
use App\Alerte\RetardsTrimestriels;
use App\Enum\MotifAlerteTrimestre;
use App\Repository\ParametreRepository;
use PHPUnit\Framework\TestCase;

/**
 * Détection des retards d'exécution du trimestre (demande de l'UGP du
 * 31/12/2026) : seuils par défaut −0,20 d'écart et 1 000 000 FCFA de
 * reliquat, paliers 30 / 7 / 0 jours avant la fin du trimestre.
 *
 * Les dates sont fixées : les seuils doivent se comporter de la même façon à
 * J-30 et au dernier jour, et c'est la part écoulée du trimestre qui fait la
 * différence, pas un seuil absolu.
 */
final class RetardsTrimestrielsTest extends TestCase
{
    private RetardsTrimestriels $retards;

    protected function setUp(): void
    {
        $parametres = $this->createMock(ParametreRepository::class);
        $parametres->method('valeurTexte')->willReturnMap([
            [RetardsTrimestriels::CODE_PALIERS, RetardsTrimestriels::DEFAUT_PALIERS, RetardsTrimestriels::DEFAUT_PALIERS],
        ]);
        $parametres->method('valeurFlottante')->willReturnMap([
            [RetardsTrimestriels::CODE_SEUIL_DEPENSE, RetardsTrimestriels::DEFAUT_SEUIL_DEPENSE, RetardsTrimestriels::DEFAUT_SEUIL_DEPENSE],
        ]);
        $parametres->method('valeurEntiere')->willReturnMap([
            [RetardsTrimestriels::CODE_RESTE_MINIMUM, RetardsTrimestriels::DEFAUT_RESTE_MINIMUM, RetardsTrimestriels::DEFAUT_RESTE_MINIMUM],
        ]);

        $this->retards = new RetardsTrimestriels($parametres);
    }

    public function testLeTrimestreCourantSuitLeMois(): void
    {
        $fenetre = $this->retards->trimestreCourant(new \DateTimeImmutable('2026-08-15'), 2026);

        self::assertNotNull($fenetre);
        self::assertSame(3, $fenetre->numero);
        self::assertSame('2026-07-01', $fenetre->debut->format('Y-m-d'));
        self::assertSame('2026-09-30', $fenetre->fin->format('Y-m-d'));
        self::assertSame('T3 2026', $fenetre->libelle());
        self::assertSame(46, $fenetre->joursRestants);
    }

    /** Un exercice qui n'est pas celui de la date : rien à mesurer. */
    public function testHorsExerciceAucuneFenetre(): void
    {
        self::assertNull($this->retards->trimestreCourant(new \DateTimeImmutable('2026-08-15'), 2027));
    }

    public function testLeDernierJourDuTrimestreVautCentPourCentDeLaPartEcoulee(): void
    {
        $fenetre = $this->retards->trimestreCourant(new \DateTimeImmutable('2026-09-30'), 2026);

        self::assertNotNull($fenetre);
        self::assertSame(0, $fenetre->joursRestants);
        self::assertSame(1.0, $fenetre->partEcoulee);
    }

    public function testSeulsLesPaliersConfiguresDeclenchent(): void
    {
        // T3 2026 finit le 30 septembre : J-30 le 31 août, J-7 le 23
        // septembre, J-0 le 30. Le 1er septembre, rien ne part.
        self::assertTrue($this->retards->estPalier($this->fenetre('2026-08-31')));
        self::assertTrue($this->retards->estPalier($this->fenetre('2026-09-23')));
        self::assertTrue($this->retards->estPalier($this->fenetre('2026-09-30')));
        self::assertFalse($this->retards->estPalier($this->fenetre('2026-09-01')));
    }

    /**
     * À J-30, 67 % du trimestre est écoulé : avec le seuil de −0,20, l'alerte
     * part sous 47 % de consommation, pas sous 80 % comme au dernier jour.
     * C'est tout l'intérêt d'un seuil d'écart.
     */
    public function testLaDepenseFaibleSeMesureSurLaPartEcoulee(): void
    {
        $aTrenteJours = $this->fenetre('2026-08-31');
        self::assertEqualsWithDelta(0.6739, $aTrenteJours->partEcoulee, 0.0001);

        // 40 % consommés : écart −0,27, en dessous du seuil.
        $alertes = $this->retards->detecter([$this->unite(depenseTrimestre: 4_000_000)], $aTrenteJours);
        self::assertCount(1, $alertes);
        self::assertTrue($alertes[0]->porte(MotifAlerteTrimestre::DEPENSE_FAIBLE));
        self::assertEqualsWithDelta(0.40, $alertes[0]->consommation, 0.0001);

        // 55 % consommés : écart −0,12, au-dessus du seuil — rien ne part.
        self::assertSame([], $this->retards->detecter([$this->unite(depenseTrimestre: 5_500_000)], $aTrenteJours));
    }

    /** Sans dotation trimestrielle, une ligne n'est pas en retard : elle n'est pas budgétée. */
    public function testSansDotationAucuneAlerteDeDepense(): void
    {
        $alertes = $this->retards->detecter(
            [$this->unite(dotationTrimestre: 0, depenseTrimestre: 0, engageCumul: 0, depenseCumul: 0)],
            $this->fenetre('2026-08-31'),
        );

        self::assertSame([], $alertes);
    }

    /**
     * « Atteindre la fin du trimestre sans dépenser le montant engagé » ne se
     * constate qu'au dernier palier : à J-30, un engagement non encore payé
     * est l'ordinaire de la dépense publique.
     */
    public function testLEngageNonDecaisseNAlerteQuEnFinDeTrimestre(): void
    {
        $unite = $this->unite(depenseTrimestre: 9_000_000, engageCumul: 8_000_000, depenseCumul: 4_000_000);

        // J-7 : la consommation est bonne (90 % pour 92 % écoulés), et le
        // reliquat ne compte pas encore.
        self::assertSame([], $this->retards->detecter([$unite], $this->fenetre('2026-09-23')));

        // J-0 : 4 000 000 engagés et non payés, au-dessus du plancher.
        $alertes = $this->retards->detecter([$unite], $this->fenetre('2026-09-30'));
        self::assertCount(1, $alertes);
        self::assertSame([MotifAlerteTrimestre::ENGAGE_NON_DECAISSE], $alertes[0]->motifs);
        self::assertSame(4_000_000, $alertes[0]->engageNonDecaisse);
    }

    /** Un reliquat sous le plancher ne vaut pas un courriel à une direction. */
    public function testUnReliquatSousLePlancherNAlertePas(): void
    {
        $alertes = $this->retards->detecter(
            [$this->unite(depenseTrimestre: 9_500_000, engageCumul: 5_000_000, depenseCumul: 4_200_000)],
            $this->fenetre('2026-09-30'),
        );

        self::assertSame([], $alertes, '800 000 FCFA de reste, sous le plancher de 1 000 000.');
    }

    public function testLeRegroupementParSectorielSepareLesResponsables(): void
    {
        $alertes = $this->retards->detecter(
            [
                $this->unite(structureId: 7, depenseTrimestre: 0),
                $this->unite(structureId: 9, depenseTrimestre: 0),
                $this->unite(structureId: 7, depenseTrimestre: 0),
                $this->unite(structureId: null, depenseTrimestre: 0),
            ],
            $this->fenetre('2026-08-31'),
        );

        $groupes = $this->retards->parSectoriel($alertes);
        self::assertSame([7, 9, 0], array_keys($groupes));
        self::assertCount(2, $groupes[7]);
        // Sans responsable : rassemblées sous 0, pour le seul pilotage.
        self::assertCount(1, $groupes[0]);
        self::assertSame('Sans sectoriel responsable', $groupes[0][0]->sectoriel());
    }

    private function fenetre(string $jour): FenetreTrimestre
    {
        $maintenant = new \DateTimeImmutable($jour);
        $fenetre = $this->retards->trimestreCourant($maintenant, (int) $maintenant->format('Y'));
        self::assertNotNull($fenetre);

        return $fenetre;
    }

    /** @return array<string, mixed> */
    private function unite(
        ?int $structureId = 1,
        int $dotationTrimestre = 10_000_000,
        int $depenseTrimestre = 0,
        int $engageCumul = 0,
        int $depenseCumul = 0,
    ): array {
        return [
            'cible' => 'l:1',
            'activiteCode' => '1.1.1',
            'libelle' => 'RNOCB',
            'structureId' => $structureId,
            'structureSigle' => null === $structureId ? null : 'DIR'.$structureId,
            'structureLibelle' => null === $structureId ? null : 'Direction '.$structureId,
            'dotationAnnuelle' => 4 * $dotationTrimestre,
            'dotationTrimestre' => $dotationTrimestre,
            'engageCumul' => $engageCumul,
            'depenseCumul' => $depenseCumul,
            'engageTrimestre' => $engageCumul,
            'depenseTrimestre' => $depenseTrimestre,
        ];
    }
}
