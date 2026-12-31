<?php

declare(strict_types=1);

namespace App\Alerte;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Exécution budgétaire d'un trimestre, unité par unité, pour les alertes
 * planifiées (demande de l'UGP du 31/12/2026).
 *
 * L'unité est celle de tous les écrans d'exécution : la ligne du PTBA
 * (sous-activité), ou l'activité quand elle n'a pas de ligne, plus l'activité
 * elle-même quand des écritures y sont posées directement. Chaque unité est
 * rattachée au **sectoriel responsable** — la structure de la ligne si elle en
 * a une, sinon celle de l'activité, exactement la règle de PorteeActiviteSql.
 *
 * Ce lecteur ne dépend ni de la session ni du filtre de portée : il tourne
 * dans une tâche planifiée, sans utilisateur connecté. C'est voulu — une
 * alerte qui ne verrait que le périmètre de personne n'alerterait personne.
 * Les destinataires, eux, sont choisis par structure : chaque sectoriel ne
 * reçoit que ses propres lignes (cf. EnvoyerAlertesCommand).
 *
 * Montants : écritures validées et non supprimées, comme les vues
 * v_execution_*. Cumuls arrêtés à la fin du trimestre, et montants du
 * trimestre seul en regard — un engagement de T1 non payé pèse encore en T2,
 * et c'est précisément ce que l'alerte doit dire.
 *
 * La dotation du trimestre est la répartition trimestrielle quand elle est
 * saisie (q1..q4), sinon le quart du montant notifié. Le quart est une
 * convention, pas une donnée : elle est annoncée comme telle dans le courriel,
 * sans quoi un sectoriel qui n'a jamais réparti son budget lirait un retard
 * là où il n'y a qu'une absence de prévision.
 */
final class ExecutionTrimestrielleReader
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return list<array{
     *     cible: string,
     *     activiteCode: string,
     *     libelle: string,
     *     structureId: int|null,
     *     structureSigle: string|null,
     *     structureLibelle: string|null,
     *     dotationAnnuelle: int,
     *     dotationTrimestre: int,
     *     engageCumul: int,
     *     depenseCumul: int,
     *     engageTrimestre: int,
     *     depenseTrimestre: int
     * }>
     */
    public function lire(int $projetId, int $exerciceId, int $trimestre, \DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        $activites = $this->connection->fetchAllAssociative(
            'SELECT a.id, a.code, a.libelle, a.structure_responsable_id
             FROM activites a
             JOIN sous_composantes sc ON sc.id = a.sous_composante_id AND sc.supprime_le IS NULL
             JOIN composantes c ON c.id = sc.composante_id AND c.supprime_le IS NULL
             WHERE c.projet_id = ? AND a.supprime_le IS NULL
             ORDER BY c.ordre, c.code, sc.ordre, sc.code, a.ordre, a.code',
            [$projetId],
            [ParameterType::INTEGER],
        );
        if ([] === $activites) {
            return [];
        }

        $activiteIds = array_map(static fn (array $a) => (int) $a['id'], $activites);
        $lignesParActivite = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT id, activite_id, libelle, structure_responsable_id
             FROM sous_activites WHERE activite_id IN (?) AND supprime_le IS NULL ORDER BY ordre, id',
            [$activiteIds],
            [ArrayParameterType::INTEGER],
        ) as $ligne) {
            $lignesParActivite[(int) $ligne['activite_id']][] = $ligne;
        }

        $structures = $this->structures();
        $montants = $this->montants($activiteIds, $exerciceId, $trimestre, $debut->format('Y-m-d'), $fin->format('Y-m-d'));

        $unites = [];
        foreach ($activites as $a) {
            $id = (int) $a['id'];
            $structureActivite = null !== $a['structure_responsable_id'] ? (int) $a['structure_responsable_id'] : null;
            $lignes = $lignesParActivite[$id] ?? [];

            foreach ($lignes as $ligne) {
                $structureId = null !== $ligne['structure_responsable_id'] ? (int) $ligne['structure_responsable_id'] : $structureActivite;
                $unites[] = $this->unite(
                    'l:'.$ligne['id'],
                    (string) $a['code'],
                    (string) $ligne['libelle'],
                    $structureId,
                    $structures,
                    $montants,
                );
            }

            // Écritures posées sur l'activité elle-même. Sans ligne, c'est
            // l'unité de l'activité ; avec des lignes, une unité de plus, qui
            // n'existe que si elle porte des montants.
            $propres = $montants['a:'.$id] ?? null;
            if ([] === $lignes || (null !== $propres && array_sum($propres) > 0)) {
                $unites[] = $this->unite(
                    'a:'.$id,
                    (string) $a['code'],
                    [] === $lignes ? (string) $a['libelle'] : $a['libelle'].' (hors lignes)',
                    $structureActivite,
                    $structures,
                    $montants,
                );
            }
        }

        return $unites;
    }

    /**
     * @param array<int, array{sigle: string, libelle: string}> $structures
     * @param array<string, array<string, int>>                 $montants
     *
     * @return array{cible: string, activiteCode: string, libelle: string, structureId: int|null, structureSigle: string|null, structureLibelle: string|null, dotationAnnuelle: int, dotationTrimestre: int, engageCumul: int, depenseCumul: int, engageTrimestre: int, depenseTrimestre: int}
     */
    private function unite(string $cible, string $activiteCode, string $libelle, ?int $structureId, array $structures, array $montants): array
    {
        $m = $montants[$cible] ?? $this->montantsVides();

        return [
            'cible' => $cible,
            'activiteCode' => $activiteCode,
            'libelle' => $libelle,
            'structureId' => $structureId,
            'structureSigle' => null !== $structureId ? ($structures[$structureId]['sigle'] ?? null) : null,
            'structureLibelle' => null !== $structureId ? ($structures[$structureId]['libelle'] ?? null) : null,
            'dotationAnnuelle' => $m['dotationAnnuelle'],
            'dotationTrimestre' => $m['dotationTrimestre'],
            'engageCumul' => $m['engageCumul'],
            'depenseCumul' => $m['depenseCumul'],
            'engageTrimestre' => $m['engageTrimestre'],
            'depenseTrimestre' => $m['depenseTrimestre'],
        ];
    }

    /** @return array<int, array{sigle: string, libelle: string}> */
    private function structures(): array
    {
        $structures = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, sigle, denomination FROM structures') as $structure) {
            $structures[(int) $structure['id']] = ['sigle' => (string) $structure['sigle'], 'libelle' => (string) $structure['denomination']];
        }

        return $structures;
    }

    /** @return array<string, int> */
    private function montantsVides(): array
    {
        return [
            'dotationAnnuelle' => 0,
            'dotationTrimestre' => 0,
            'engageCumul' => 0,
            'depenseCumul' => 0,
            'engageTrimestre' => 0,
            'depenseTrimestre' => 0,
        ];
    }

    /**
     * Montants par cible : 'a:{id}' pour les écritures de l'activité
     * elle-même, 'l:{id}' pour celles d'une ligne.
     *
     * @param list<int> $activiteIds
     *
     * @return array<string, array<string, int>>
     */
    private function montants(array $activiteIds, int $exerciceId, int $trimestre, string $debut, string $fin): array
    {
        $types = [ParameterType::INTEGER, ArrayParameterType::INTEGER, ArrayParameterType::INTEGER];
        $resultat = [];
        $cible = static fn (array $l): string => null !== $l['sous_activite_id'] ? 'l:'.$l['sous_activite_id'] : 'a:'.$l['activite_id'];
        $ajouter = function (string $cle, string $champ, int $montant) use (&$resultat): void {
            $resultat[$cle] ??= $this->montantsVides();
            $resultat[$cle][$champ] += $montant;
        };

        $colonneTrimestre = 'q'.$trimestre;
        foreach ($this->connection->fetchAllAssociative(
            \sprintf(
                'SELECT d.activite_id, d.sous_activite_id, d.montant, d.%s AS part_trimestre
                 FROM dotations d
                 LEFT JOIN sous_activites sa ON sa.id = d.sous_activite_id
                 WHERE d.exercice_id = ? AND (d.activite_id IN (?) OR sa.activite_id IN (?))',
                $colonneTrimestre,
            ),
            [$exerciceId, $activiteIds, $activiteIds],
            $types,
        ) as $l) {
            $annuelle = (int) $l['montant'];
            // Répartition saisie, sinon le quart — convention annoncée au
            // destinataire, jamais présentée comme une prévision de sa part.
            $part = null !== $l['part_trimestre'] ? (int) $l['part_trimestre'] : intdiv($annuelle, 4);
            $ajouter($cible($l), 'dotationAnnuelle', $annuelle);
            $ajouter($cible($l), 'dotationTrimestre', $part);
        }

        foreach ($this->connection->fetchAllAssociative(
            'SELECT e.activite_id, e.sous_activite_id,
                    SUM(CASE WHEN e.date_engagement <= ? THEN e.montant ELSE 0 END) AS cumul,
                    SUM(CASE WHEN e.date_engagement BETWEEN ? AND ? THEN e.montant ELSE 0 END) AS periode
             FROM engagements e
             LEFT JOIN sous_activites sa ON sa.id = e.sous_activite_id
             WHERE e.exercice_id = ? AND e.statut = \'valide\' AND e.supprime_le IS NULL
               AND (e.activite_id IN (?) OR sa.activite_id IN (?))
             GROUP BY e.activite_id, e.sous_activite_id',
            [$fin, $debut, $fin, $exerciceId, $activiteIds, $activiteIds],
            [ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ...$types],
        ) as $l) {
            $ajouter($cible($l), 'engageCumul', (int) $l['cumul']);
            $ajouter($cible($l), 'engageTrimestre', (int) $l['periode']);
        }

        foreach ($this->connection->fetchAllAssociative(
            'SELECT e.activite_id, e.sous_activite_id,
                    SUM(CASE WHEN dp.date_depense <= ? THEN dp.montant ELSE 0 END) AS cumul,
                    SUM(CASE WHEN dp.date_depense BETWEEN ? AND ? THEN dp.montant ELSE 0 END) AS periode
             FROM depenses dp
             JOIN engagements e ON e.id = dp.engagement_id
             LEFT JOIN sous_activites sa ON sa.id = e.sous_activite_id
             WHERE e.exercice_id = ? AND dp.statut = \'valide\' AND dp.supprime_le IS NULL
               AND (e.activite_id IN (?) OR sa.activite_id IN (?))
             GROUP BY e.activite_id, e.sous_activite_id',
            [$fin, $debut, $fin, $exerciceId, $activiteIds, $activiteIds],
            [ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ...$types],
        ) as $l) {
            $ajouter($cible($l), 'depenseCumul', (int) $l['cumul']);
            $ajouter($cible($l), 'depenseTrimestre', (int) $l['periode']);
        }

        return $resultat;
    }
}
