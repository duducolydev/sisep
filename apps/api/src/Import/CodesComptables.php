<?php

declare(strict_types=1);

namespace App\Import;

use App\Classeur\Normalisation;

/**
 * Correspondance entre le code à cinq chiffres de la comptabilité de l'ANSD
 * (colonne « Code » des extraits d'engagements) et la ligne budgétaire du
 * PTBA telle que SISEP la connaît.
 *
 * Pourquoi une table et non un rapprochement par libellé : les deux sources
 * ne nomment pas les mêmes choses pareil (« Formation académique formelle »
 * d'un côté, « Allocation bourses aux étudiants sénégalais » de l'autre), et
 * la comptabilité range parfois une opération sous une autre activité que le
 * PTBA (le bulletin migratoire est en 1.2.2 côté compta, en 2.4.1 au PTBA).
 * Un rapprochement approximatif ferait tomber de l'argent sur la mauvaise
 * ligne sans rien dire : ici, ce qui n'est pas dans la table est refusé et
 * listé à l'aperçu, à l'UGP de trancher.
 *
 * Les valeurs sont celles qu'attend `ReferentielsImport::cibleBudgetaire()` :
 * « code de l'activité — début du libellé de la ligne », ou le code seul pour
 * une activité sans ligne (4.1.1, Gestion programme). Le libellé n'est qu'un
 * préfixe : il doit suffire à désigner une seule ligne de l'activité, pas
 * recopier le PTBA mot à mot.
 *
 * Deux codes couvrent deux lignes distinctes (15311 et 24111) : pour ceux-là
 * la valeur est une sous-table, départagée par le libellé de la colonne
 * « Ligne » du fichier.
 *
 * Table établie sur l'extrait « Engagements de jan. 2024 à oct. 2026 »
 * (2 004 lignes, 66 codes) rapproché du PTBA 2026 chargé en base. Deux codes
 * restent sans ligne au PTBA, volontairement absents de la table :
 *  - 12211 « Enquête de Suivi de la situation alimentaire (ESA) » ;
 *  - 12221 « Analyse approfondie de l'enquête harmonisée sur les conditions
 *    de vie ».
 * Leurs lignes sont refusées tant que l'UGP n'a pas dit à quelle ligne du
 * PTBA elles se rattachent (ou créé la ligne d'activité correspondante).
 *
 * Un code absent d'ici s'associe depuis la fenêtre d'import, par le RSE
 * (`App\Entity\CorrespondanceComptable`) : ne pas y ajouter un code déjà
 * associé à l'écran, cette table l'emporterait sur le choix du RSE.
 */
final class CodesComptables
{
    /**
     * Les clés sont des codes à cinq chiffres : PHP les range en entiers,
     * et les retrouve aussi bien depuis la chaîne « 41116 ».
     *
     * @var array<int|string, string|array<string, string>>
     */
    private const CORRESPONDANCES = [
        // 1.2 — Statistiques démographiques et socio-économiques
        '12111' => '1.2.1 — RGPH-5_2023 (Recrutement personnel',
        '12131' => '1.2.1 — RGPH-5_2023 (Remboursement préfinancement',
        '12231' => '2.4.1 — Elaboration bulletins semestriels',
        '12241' => "1.2.2 — Troisième édition de l'EHCVM",
        '12251' => '1.2.2 — Enquête sur les conditions socio-économiques',
        '12311' => '1.2.3 — ENES',
        '12321' => '1.2.3 — Rénovation Enquête trimestrielle',
        '12331' => '1.2.3 — Enquête démographiques et de santé',
        '12411' => "1.2.4 — Mise en place d'un Data Innovation Lab",

        // 1.3 — Statistiques économiques de base
        '13111' => '1.3.1 — Modernisation des répertoires',
        '13121' => '1.3.1 — Elaboration des modèles économique',
        '13131' => '1.3.1 — Rénovation de la Banque des Données',
        '13141' => '1.3.1 — Recensement général des entreprises',
        '13211' => '1.3.2 — Etude sur la démographie des entreprises',
        // Rebasage des comptes nationaux : quatre codes comptables, une
        // seule ligne au PTBA.
        '13610' => '1.3.6 — Rénovation des Comptes nationaux',
        '13611' => '1.3.6 — Rénovation des Comptes nationaux',
        '13612' => '1.3.6 — Rénovation des Comptes nationaux',
        '13613' => '1.3.6 — Rénovation des Comptes nationaux',
        '13621' => '1.3.7 — Comptes économiques locaux',
        '13624' => '1.3.7 — Comptes économiques locaux',
        '13751' => "1.3.7 — Compte satellite de l'économie solidaire",

        // 1.4 — Statistiques agricoles
        '14111' => "1.4.1 — Recensement national de l'agriculture",
        '14211' => '1.4.2 — Enquêtes nationales de structure',
        '14221' => '1.4.2 — Enquêtes annuelles agricoles',
        '14311' => '1.4.3 — Améliorer des statistiques',

        // 1.5 — Statistiques sectorielles et de source administrative
        '15121' => "1.5.1 — Mise en place d'un système de numérisation",
        '15311' => [
            'ENQUETE SUR LE CREDIT' => '1.5.3 — Enquête sur le crédit et le financement',
            'ETABLISSEMENT DU REFERENTIEL' => '1.5.3 — Etablissement du Référentiel national',
        ],
        '15321' => '1.5.3 — Amélioration de la production des statistiques',
        '15361' => "1.5.3 — Amélioration du système d'information sur le Marché",
        '15381' => '1.5.3 — Automatisation et dématérialisation des procédures',
        '15410' => '1.5.4 — Validation & partage',

        // 2 — Réformes institutionnelles et accès aux données
        '21311' => "2.1.3 — Mise en place de système d'informations statistiques",
        '22111' => '2.2.1 — Réforme institutionnelle du SSN',
        '22121' => '2.2.1 — Etude pour une réforme institutionnelle',
        '24111' => [
            'ALIGNEMENT DE LA STRATEGIE' => '2.4.1 — Alignement de la Stratégie nationale',
            'ENQUETE NATIONALE SUR LE COMMERCE' => '2.4.1 — Enquête nationale sur le Commerce International',
        ],
        '24121' => "2.4.1 — Elaboration d'une Mercuriale",
        '24131' => "2.4.1 — Etude sur l'estimation des besoins",
        '24132' => "2.4.1 — Etude sur l'estimation des besoins",
        '24151' => '2.4.1 — Elaboration du rapport national de suivi',
        '24181' => "2.4.1 — Elaboration d'une Mercuriale",
        '25111' => "2.5.1 — Projet de mise en place d'un cadre national",
        '25120' => '2.5.1 — Enquête de satisfaction annuelle',
        '26111' => '2.6.1 — Allocation bourses aux étudiants',
        '26211' => '2.6.2 — Renforcement des capacités des acteurs',
        '26311' => "2.6.3 — Experts chargés d'études",

        // 3 — Modernisation physique et statistique
        '31111' => '3.1.1 — Projet de délocalisation ENSAE',
        '31121' => '3.1.1 — Entretien du bâtiment du siège',
        '31122' => '3.1.1 — Entretien du bâtiment du siège',
        '31211' => '3.1.2 — Ressources Numériques pour le SSN',
        '31221' => '3.1.2 — Mise en œuvre du Schéma Directeur',
        '31241' => "3.1.2 — Projet de digitalisation et d'archivage",
        '31261' => "3.1.2 — Projet d'appui à la Transformation digitale",

        // 4.1.1 — Gestion programme : l'activité ne porte aucune ligne au
        // PTBA, la comptabilité y range douze rubriques (salaires, loyers,
        // fluides, honoraires…). Toutes retombent sur l'activité elle-même,
        // qui est la maille dotée.
        '41110' => '4.1.1',
        '41111' => '4.1.1',
        '41112' => '4.1.1',
        '41113' => '4.1.1',
        '41114' => '4.1.1',
        '41115' => '4.1.1',
        '41116' => '4.1.1',
        '41117' => '4.1.1',
        '41118' => '4.1.1',
        '41119' => '4.1.1',
        '41120' => '4.1.1',
        '41121' => '4.1.1',
    ];

    /**
     * La ligne budgétaire désignée par un code comptable, sous la forme
     * attendue par `ReferentielsImport::cibleBudgetaire()` — ou null si le
     * code est inconnu de la table.
     *
     * @param string|null $libelleLigne colonne « Ligne » du fichier, qui
     *                                  départage les deux codes couvrant
     *                                  deux lignes du PTBA
     */
    public static function ligneBudgetaire(string $code, ?string $libelleLigne): ?string
    {
        $cible = self::CORRESPONDANCES[self::normaliserCode($code)] ?? null;
        if (!\is_array($cible)) {
            return $cible;
        }

        $libelle = Normalisation::cle($libelleLigne ?? '');
        foreach ($cible as $debut => $valeur) {
            if (str_starts_with($libelle, $debut)) {
                return $valeur;
            }
        }

        return null;
    }

    public static function connait(string $code): bool
    {
        return isset(self::CORRESPONDANCES[self::normaliserCode($code)]);
    }

    /**
     * Excel rend « 41116 » comme un nombre : le lecteur le ramène en texte,
     * parfois avec un « .0 » ou des espaces. Le code reste cinq chiffres.
     */
    public static function normaliserCode(string $code): string
    {
        return (string) preg_replace('/\D/', '', $code);
    }
}
