<?php

declare(strict_types=1);

namespace App\Tests\Unit\Import;

use App\Import\AnnulationsComptables;
use PHPUnit\Framework\TestCase;

/**
 * Cas tirés de l'extrait de la comptabilité : plusieurs lignes d'un même code
 * ont le même montant, et l'annulation n'en vise qu'une.
 */
final class AnnulationsComptablesTest extends TestCase
{
    public function testLAnnulationDAoutNEffacePasJanvier(): void
    {
        $neutralisees = AnnulationsComptables::apparier([
            10 => $this->ligne(1_357_000, "SURVEILLANCE DU SITE DE CONSTRUCTION DE L'ENSAE MOIS DE JANVIER 2026"),
            11 => $this->ligne(1_357_000, "SURVEILLANCE SITE CONSTRUCTION DE L'ENSAE POUR LE MOIS D'AOUT 2026/ ATS"),
            12 => $this->ligne(-1_357_000, "ANNULATION CHARGE SURVEILLANCE SITE CONSTRUCTION DE L'ENSAE POUR LE MOIS D'AOUT 2026/ ATS"),
        ]);

        self::assertSame([11, 12], $this->numeros($neutralisees));
        self::assertStringNotContainsString('Attention', $neutralisees[11]);
    }

    /** L'annulation approximative ne prend pas la ligne qu'une autre désigne mot pour mot, même si elle la précède. */
    public function testLObjetIdentiquePasseAvantLObjetVoisin(): void
    {
        $neutralisees = AnnulationsComptables::apparier([
            10 => $this->ligne(3_316_500, 'REUNION DES SOUS COMITES CTPS TRIM 2 /HOTEL FLEUR DE LYS'),
            11 => $this->ligne(3_316_500, 'ATELIER DES SOUS-COMITES DU CTPS AU TITRE DU 3EME TRIMESTRE, TENUE LE 10 JUILLET 2026/ HOTEL FLEUR DE LYS'),
            12 => $this->ligne(3_316_500, 'REUNION DES SOUS COMITES CTPS TRIM 2 DU 05 MAI 2026 /HOTEL FLEUR DE LYS'),
            13 => $this->ligne(-3_316_500, 'REUNION DES SOUS COMITES CTPS TRIM 2 /HOTEL FLEUR DE LIS'),
            14 => $this->ligne(-3_316_500, 'ANNULATION CHARGE REUNION DES SOUS COMITES CTPS TRIM 2 /HOTEL FLEUR DE LYS'),
        ]);

        self::assertSame([10, 12, 13, 14], $this->numeros($neutralisees));
        self::assertStringContainsString('Annule la ligne 10', $neutralisees[14]);
        self::assertStringContainsString('Annule la ligne 12', $neutralisees[13]);
    }

    /** Charge annulée puis ressaisie à l'identique : c'est la première qui s'efface, la ressaisie reste. */
    public function testAObjetEgalLaPremiereLigneSEfface(): void
    {
        $neutralisees = AnnulationsComptables::apparier([
            10 => $this->ligne(990_000, 'INSERTION PUBLICITAIRE / LE SOLEIL'),
            11 => $this->ligne(-990_000, 'ANNULATIONN CHARGE INSERTION PUBLICITAIRE / LE SOLEIL'),
            12 => $this->ligne(990_000, 'INSERTION PUBLICITAIRE / LE SOLEIL'),
        ]);

        self::assertSame([10, 11], $this->numeros($neutralisees));
    }

    public function testDesObjetsSansRapportSontSignales(): void
    {
        $neutralisees = AnnulationsComptables::apparier([
            10 => $this->ligne(495_000, "RECRUTEMENT D'UN CABINET"),
            11 => $this->ligne(495_000, "AVIS DE RECRUTEMENT D'UN COMPTABLE"),
            12 => $this->ligne(-495_000, 'ANNULATION CHARGE ACQUISITION DE FOURNITURES MEDICALES'),
        ]);

        self::assertSame([10, 12], $this->numeros($neutralisees));
        self::assertStringContainsString('Attention : les deux objets diffèrent', $neutralisees[10]);
        self::assertStringContainsString('Attention : les deux objets diffèrent', $neutralisees[12]);
    }

    public function testUnNegatifSansMontantEgalResteOrphelin(): void
    {
        self::assertSame([], AnnulationsComptables::apparier([
            10 => $this->ligne(3_162_400, 'TRAVAUX CLOISONNEMENT'),
            11 => $this->ligne(-300_428, 'PENALITES TRAVAUX CLOISONNEMENT'),
        ]));
    }

    /** @return array<string, string|float|int|null> */
    private function ligne(int $montant, string $objet): array
    {
        return ['code' => '31111', 'ligne' => 'Projet de délocalisation ENSAE', 'exercice' => '2026', 'montant' => (string) $montant, 'observations' => $objet];
    }

    /**
     * @param array<int, string> $neutralisees
     *
     * @return list<int>
     */
    private function numeros(array $neutralisees): array
    {
        $numeros = array_keys($neutralisees);
        sort($numeros);

        return $numeros;
    }
}
