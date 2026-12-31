<?php

declare(strict_types=1);

namespace App\Query;

use App\Entity\Utilisateur;
use App\Security\PermissionsResolver;
use App\Security\PorteeActiviteSql;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Tableau de bord d'exécution physique et financière (retours des RSE,
 * octobre 2026), filtrable par période (année, trimestre, mois) et par
 * composante ou activité.
 *
 * Deux axes de regroupement depuis le 31/12/2026 : par **composante**, qui
 * suit la structure du PTBA, ou par **sectoriel** — la structure responsable,
 * celle de la ligne si elle en désigne une, celle de l'activité sinon, la
 * règle même de PorteeActiviteSql. C'est l'axe que demandait l'UGP pour un
 * rapport mensuel « par sectoriels/responsables », et c'est celui des alertes
 * trimestrielles : les deux doivent donner les mêmes chiffres.
 *
 * Exécution physique — « nombre d'activités réalisées sur le nombre total ».
 * L'unité comptée est la ligne du PTBA (sous-activité) ; une activité sans
 * ligne compte pour une unité. Une unité est réalisée quand toutes ses
 * étapes sont à 100 %, à la date de leur dernière mise à jour : c'est cette
 * date qui la fait entrer dans une période. Une unité sans étape compte dans
 * le total, jamais dans les réalisées.
 *
 * Exécution financière — budget = dotations de l'exercice ; engagé et
 * dépensé = écritures validées, cumulées depuis le début de l'exercice
 * jusqu'à la fin de la période (taux « à fin de période »), avec en regard
 * le montant de la période seule. Mêmes règles que les vues v_execution_*
 * (écritures validées, non supprimées ; activité = ses propres écritures
 * plus celles de ses lignes), recalculées ici parce que ces vues ignorent
 * les dates.
 *
 * Portée : comme l'arbre, seules les activités que l'utilisateur peut
 * consulter entrent dans le calcul. Grandeurs dérivées jamais stockées ;
 * division par zéro → null.
 */
final class ExecutionSyntheseReader
{
    public const GROUPEMENT_COMPOSANTE = 'composante';
    public const GROUPEMENT_STRUCTURE = 'structure';

    public function __construct(
        private readonly Connection $connection,
        private readonly Security $security,
        private readonly PermissionsResolver $permissionsResolver,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function lire(
        int $projetId,
        int $exerciceId,
        \DateTimeImmutable $debut,
        \DateTimeImmutable $fin,
        ?string $composanteUuid,
        ?string $activiteUuid,
        ?string $ligneUuid = null,
        ?string $structureUuid = null,
        string $groupement = self::GROUPEMENT_COMPOSANTE,
    ): array {
        $parSectoriel = self::GROUPEMENT_STRUCTURE === $groupement;
        $activites = $this->activites($projetId);
        $lignesConsultables = [] === $activites ? [] : $this->connection->fetchAllAssociative(
            'SELECT sa.uuid, sa.libelle, a.uuid AS activite_uuid, a.code AS activite_code
             FROM sous_activites sa JOIN activites a ON a.id = sa.activite_id
             WHERE sa.activite_id IN (?) AND sa.supprime_le IS NULL
             ORDER BY a.code, sa.ordre, sa.id',
            [array_map(static fn (array $a) => (int) $a['id'], $activites)],
            [ArrayParameterType::INTEGER],
        );
        $composantes = $this->connection->fetchAllAssociative(
            'SELECT id, uuid, code, libelle FROM composantes WHERE projet_id = ? AND supprime_le IS NULL ORDER BY ordre, code',
            [$projetId],
        );

        // Options des filtres : tout le périmètre consultable, avant filtrage.
        $options = [
            'composantes' => array_map(static fn (array $c) => ['uuid' => $c['uuid'], 'code' => $c['code'], 'libelle' => $c['libelle']], $composantes),
            'activites' => array_map(static fn (array $a) => [
                'uuid' => $a['uuid'],
                'code' => $a['code'],
                'libelle' => $a['libelle'],
                'composanteUuid' => $a['composante_uuid'],
                // Les sectoriels concernés, pour que l'écran ne propose pas,
                // sous un sectoriel donné, une activité où il n'a rien.
                'structuresUuid' => '' === $a['structures_uuid'] ? [] : explode(',', (string) $a['structures_uuid']),
            ], $activites),
            // Recherche directe d'une ligne par son nom (RNOCB, ENES, RGE…).
            'lignes' => array_map(static fn (array $l) => [
                'uuid' => $l['uuid'],
                'libelle' => $l['libelle'],
                'activiteUuid' => $l['activite_uuid'],
                'activiteCode' => $l['activite_code'],
            ], $lignesConsultables),
            // Sectoriels : seulement ceux qui portent une activité ou une ligne
            // du périmètre consultable — proposer les 40 structures du projet
            // quand 12 seulement ont des activités n'aide personne.
            'structures' => $this->structuresDuPerimetre($activites),
        ];

        $niveau = $parSectoriel ? 'structure' : 'composante';
        $ligneChoisie = null;
        if (null !== $ligneUuid) {
            foreach ($lignesConsultables as $ligne) {
                if ($ligne['uuid'] === $ligneUuid) {
                    $ligneChoisie = $ligne;
                }
            }
            // Ligne inconnue ou hors périmètre : aucun résultat, jamais tout le projet.
            $activites = null === $ligneChoisie ? [] : array_values(array_filter($activites, static fn (array $a) => $a['uuid'] === $ligneChoisie['activite_uuid']));
            $niveau = 'ligne';
        } elseif (null !== $activiteUuid) {
            $activites = array_values(array_filter($activites, static fn (array $a) => $a['uuid'] === $activiteUuid));
            $niveau = 'ligne';
        } elseif ($parSectoriel && null !== $structureUuid) {
            // Un sectoriel choisi : ses activités, puis ses seules lignes —
            // le PTBA confie souvent des lignes d'une même activité à
            // plusieurs directions, et un sectoriel ne répond que des siennes.
            $activites = array_values(array_filter($activites, static fn (array $a) => \in_array($structureUuid, explode(',', (string) $a['structures_uuid']), true)));
            $niveau = 'activite';
        } elseif (!$parSectoriel && null !== $composanteUuid) {
            $activites = array_values(array_filter($activites, static fn (array $a) => $a['composante_uuid'] === $composanteUuid));
            $niveau = 'activite';
        }

        $unites = $this->unites($activites, $exerciceId, $debut, $fin);
        if (null !== $ligneUuid) {
            $unites = array_values(array_filter($unites, static fn (array $u) => $u['uuid'] === $ligneUuid));
        }
        if ($parSectoriel && null !== $structureUuid) {
            $unites = array_values(array_filter($unites, static fn (array $u) => $u['structure_uuid'] === $structureUuid));
        }

        // Regroupement au niveau du dessous de la sélection.
        $groupes = [];
        foreach ($unites as $unite) {
            [$cle, $code, $libelle] = match ($niveau) {
                'composante' => [$unite['composante_uuid'], $unite['composante_code'], $unite['composante_libelle']],
                'structure' => [
                    $unite['structure_uuid'] ?? '',
                    $unite['structure_sigle'] ?? '—',
                    $unite['structure_libelle'] ?? 'Sans sectoriel responsable',
                ],
                'activite' => [$unite['activite_uuid'], $unite['activite_code'], $unite['activite_libelle']],
                default => [$unite['uuid'], $unite['code'], $unite['libelle']],
            };
            $groupes[$cle] ??= ['uuid' => $cle, 'code' => $code, 'libelle' => $libelle, 'unites' => []];
            $groupes[$cle]['unites'][] = $unite;
        }

        return [
            'periode' => ['debut' => $debut->format('Y-m-d'), 'fin' => $fin->format('Y-m-d')],
            'niveau' => $niveau,
            'totaux' => $this->agreger($unites),
            'lignes' => array_map(fn (array $g) => [
                'uuid' => $g['uuid'],
                'code' => $g['code'],
                'libelle' => $g['libelle'],
                ...$this->agreger($g['unites']),
            ], array_values($groupes)),
            'options' => $options,
        ];
    }

    /**
     * @param list<array<string, mixed>> $unites
     *
     * @return array<string, int|float|null>
     */
    private function agreger(array $unites): array
    {
        $total = 0;
        $realisees = 0;
        $progressions = [];
        $budget = $engage = $depense = $engagePeriode = $depensePeriode = 0;
        foreach ($unites as $u) {
            if ($u['physique']) {
                ++$total;
                $realisees += $u['realisee'] ? 1 : 0;
                if (null !== $u['progression']) {
                    $progressions[] = $u['progression'];
                }
            }
            $budget += $u['budget'];
            $engage += $u['engage'];
            $depense += $u['depense'];
            $engagePeriode += $u['engagePeriode'];
            $depensePeriode += $u['depensePeriode'];
        }

        return [
            'unites' => $total,
            'realisees' => $realisees,
            'tauxPhysique' => 0 === $total ? null : $realisees / $total,
            'avancementMoyen' => [] === $progressions ? null : array_sum($progressions) / \count($progressions),
            'budget' => $budget,
            'engage' => $engage,
            'depense' => $depense,
            'engagePeriode' => $engagePeriode,
            'depensePeriode' => $depensePeriode,
            'tauxEngagement' => 0 === $budget ? null : $engage / $budget,
            'tauxExecution' => 0 === $budget ? null : $depense / $budget,
            'tauxDecaissement' => 0 === $engage ? null : $depense / $engage,
        ];
    }

    /**
     * Unités physiques (lignes, ou activité sans ligne) avec leurs montants.
     * Les écritures portées directement par une activité qui a des lignes
     * forment une unité financière de plus, sans poids physique.
     *
     * @param list<array<string, mixed>> $activites
     *
     * @return list<array<string, mixed>>
     */
    private function unites(array $activites, int $exerciceId, \DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        if ([] === $activites) {
            return [];
        }
        $activiteIds = array_map(static fn (array $a) => (int) $a['id'], $activites);
        $types = [ArrayParameterType::INTEGER];

        $lignesParActivite = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT sa.id, sa.uuid, sa.activite_id, sa.libelle,
                    st.uuid AS structure_uuid, st.sigle AS structure_sigle, st.denomination AS structure_libelle
             FROM sous_activites sa
             LEFT JOIN structures st ON st.id = sa.structure_responsable_id
             WHERE sa.activite_id IN (?) AND sa.supprime_le IS NULL ORDER BY sa.ordre, sa.id',
            [$activiteIds],
            $types,
        ) as $ligne) {
            $lignesParActivite[(int) $ligne['activite_id']][] = $ligne;
        }

        // Étapes par bloc : (activité, ligne) — ligne nulle = étapes propres.
        $etapes = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT e.activite_id, e.sous_activite_id, COUNT(*) AS total, SUM(e.avancement = 100) AS achevees,
                    AVG(e.avancement) AS moyenne, MAX(e.date_mise_a_jour) AS derniere_mise_a_jour
             FROM etapes_activite e
             WHERE e.activite_id IN (?) AND e.supprime_le IS NULL
             GROUP BY e.activite_id, e.sous_activite_id',
            [$activiteIds],
            $types,
        ) as $bloc) {
            $etapes[(int) $bloc['activite_id'].':'.($bloc['sous_activite_id'] ?? '')] = $bloc;
        }

        $finTexte = $fin->format('Y-m-d');
        $debutTexte = $debut->format('Y-m-d');
        $montants = $this->montants($activiteIds, $exerciceId, $debutTexte, $finTexte);

        $unites = [];
        foreach ($activites as $a) {
            $id = (int) $a['id'];
            // Le sectoriel de l'activité ; une ligne qui en désigne un autre
            // l'emporte pour elle seule (règle de PorteeActiviteSql).
            $sectorielActivite = [
                'structure_uuid' => $a['structure_uuid'],
                'structure_sigle' => $a['structure_sigle'],
                'structure_libelle' => $a['structure_libelle'],
            ];
            $contexte = [
                'composante_uuid' => $a['composante_uuid'],
                'composante_code' => $a['composante_code'],
                'composante_libelle' => $a['composante_libelle'],
                'activite_uuid' => $a['uuid'],
                'activite_code' => $a['code'],
                'activite_libelle' => $a['libelle'],
            ];
            $lignes = $lignesParActivite[$id] ?? [];

            if ([] === $lignes) {
                $unites[] = [
                    ...$contexte,
                    ...$sectorielActivite,
                    'uuid' => $a['uuid'],
                    'code' => $a['code'],
                    'libelle' => $a['libelle'],
                    ...$this->physique($etapes[$id.':'] ?? null, $finTexte),
                    ...($montants['a:'.$id] ?? $this->montantsVides()),
                ];

                continue;
            }

            foreach ($lignes as $ligne) {
                $unites[] = [
                    ...$contexte,
                    ...(null !== $ligne['structure_uuid'] ? [
                        'structure_uuid' => $ligne['structure_uuid'],
                        'structure_sigle' => $ligne['structure_sigle'],
                        'structure_libelle' => $ligne['structure_libelle'],
                    ] : $sectorielActivite),
                    'uuid' => $ligne['uuid'],
                    'code' => $a['code'],
                    'libelle' => $ligne['libelle'],
                    ...$this->physique($etapes[$id.':'.$ligne['id']] ?? null, $finTexte),
                    ...($montants['l:'.$ligne['id']] ?? $this->montantsVides()),
                ];
            }

            // Écritures posées sur l'activité elle-même, hors lignes.
            $propres = $montants['a:'.$id] ?? null;
            if (null !== $propres && array_sum($propres) > 0) {
                $unites[] = [
                    ...$contexte,
                    ...$sectorielActivite,
                    'uuid' => $a['uuid'],
                    'code' => $a['code'],
                    'libelle' => $a['libelle'].' (hors lignes)',
                    'realisee' => false,
                    'progression' => null,
                    'physique' => false,
                    ...$propres,
                ];
            }
        }

        return $unites;
    }

    /**
     * @param array<string, mixed>|null $bloc
     *
     * @return array{realisee: bool, progression: float|null, physique: bool}
     */
    private function physique(?array $bloc, string $fin): array
    {
        if (null === $bloc || 0 === (int) $bloc['total']) {
            return ['realisee' => false, 'progression' => null, 'physique' => true];
        }

        $toutesAchevees = (int) $bloc['achevees'] === (int) $bloc['total'];
        $derniere = $bloc['derniere_mise_a_jour'];

        return [
            'realisee' => $toutesAchevees && (null === $derniere || $derniere <= $fin),
            'progression' => (float) $bloc['moyenne'] / 100,
            'physique' => true,
        ];
    }

    /** @return array{budget: int, engage: int, depense: int, engagePeriode: int, depensePeriode: int} */
    private function montantsVides(): array
    {
        return ['budget' => 0, 'engage' => 0, 'depense' => 0, 'engagePeriode' => 0, 'depensePeriode' => 0];
    }

    /**
     * Montants par cible : 'a:{id}' pour les écritures posées sur l'activité
     * elle-même, 'l:{id}' pour celles d'une ligne.
     *
     * @param list<int> $activiteIds
     *
     * @return array<string, array{budget: int, engage: int, depense: int, engagePeriode: int, depensePeriode: int}>
     */
    private function montants(array $activiteIds, int $exerciceId, string $debut, string $fin): array
    {
        $types = [\Doctrine\DBAL\ParameterType::INTEGER, ArrayParameterType::INTEGER, ArrayParameterType::INTEGER];
        $resultat = [];
        $cible = static fn (array $l): string => null !== $l['sous_activite_id'] ? 'l:'.$l['sous_activite_id'] : 'a:'.$l['activite_id'];
        $ajouter = function (string $cle, string $champ, int $montant) use (&$resultat): void {
            $resultat[$cle] ??= $this->montantsVides();
            $resultat[$cle][$champ] += $montant;
        };

        foreach ($this->connection->fetchAllAssociative(
            'SELECT d.activite_id, d.sous_activite_id, SUM(d.montant) AS montant
             FROM dotations d
             LEFT JOIN sous_activites sa ON sa.id = d.sous_activite_id
             WHERE d.exercice_id = ? AND (d.activite_id IN (?) OR sa.activite_id IN (?))
             GROUP BY d.activite_id, d.sous_activite_id',
            [$exerciceId, $activiteIds, $activiteIds],
            $types,
        ) as $l) {
            $ajouter($cible($l), 'budget', (int) $l['montant']);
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
            [\Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ParameterType::STRING, ...$types],
        ) as $l) {
            $ajouter($cible($l), 'engage', (int) $l['cumul']);
            $ajouter($cible($l), 'engagePeriode', (int) $l['periode']);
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
            [\Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ParameterType::STRING, ...$types],
        ) as $l) {
            $ajouter($cible($l), 'depense', (int) $l['cumul']);
            $ajouter($cible($l), 'depensePeriode', (int) $l['periode']);
        }

        return $resultat;
    }

    /**
     * Activités consultables du projet, avec leur composante.
     *
     * @return list<array<string, mixed>>
     */
    private function activites(int $projetId): array
    {
        $utilisateur = $this->security->getUser();
        $permissions = $utilisateur instanceof Utilisateur ? $this->permissionsResolver->pour($utilisateur) : null;

        $condition = '';
        $parametres = [$projetId];
        $types = [\Doctrine\DBAL\ParameterType::INTEGER];
        if (null !== $permissions && !$permissions->estGlobale('activites.consulter')) {
            $structureIds = $permissions->structuresAutorisees('activites.consulter');
            if ([] === $structureIds) {
                return [];
            }
            $condition = ' AND '.PorteeActiviteSql::condition('a', '?');
            array_push($parametres, $structureIds, $structureIds);
            array_push($types, ArrayParameterType::INTEGER, ArrayParameterType::INTEGER);
        }

        // `structures_uuid` liste les sectoriels concernés par l'activité : le
        // sien, plus ceux de ses lignes. Même règle que PorteeActiviteSql, qui
        // la pose pour la portée — ici elle sert à filtrer sur un sectoriel
        // sans perdre une activité dont il ne tient qu'une ligne.
        $activites = $this->connection->fetchAllAssociative(
            'SELECT a.id, a.uuid, a.code, a.libelle,
                    c.uuid AS composante_uuid, c.code AS composante_code, c.libelle AS composante_libelle,
                    st.uuid AS structure_uuid, st.sigle AS structure_sigle, st.denomination AS structure_libelle,
                    (SELECT GROUP_CONCAT(DISTINCT s2.uuid)
                       FROM sous_activites sa2
                       LEFT JOIN structures s2 ON s2.id = sa2.structure_responsable_id
                      WHERE sa2.activite_id = a.id AND sa2.supprime_le IS NULL) AS structures_lignes_uuid
             FROM activites a
             JOIN sous_composantes sc ON sc.id = a.sous_composante_id AND sc.supprime_le IS NULL
             JOIN composantes c ON c.id = sc.composante_id AND c.supprime_le IS NULL
             LEFT JOIN structures st ON st.id = a.structure_responsable_id
             WHERE c.projet_id = ? AND a.supprime_le IS NULL'.$condition.'
             ORDER BY c.ordre, c.code, sc.ordre, sc.code, a.ordre, a.code',
            $parametres,
            $types,
        );

        return array_map(static function (array $a): array {
            $uuids = array_filter(array_merge(
                [(string) ($a['structure_uuid'] ?? '')],
                explode(',', (string) ($a['structures_lignes_uuid'] ?? '')),
            ), static fn (string $uuid) => '' !== $uuid);
            $a['structures_uuid'] = implode(',', array_unique($uuids));

            return $a;
        }, $activites);
    }

    /**
     * Sectoriels du périmètre consultable, triés par sigle, avec en dernier la
     * mention des unités sans responsable — elles existent (une activité dont
     * la structure a été supprimée) et doivent rester atteignables.
     *
     * @param list<array<string, mixed>> $activites
     *
     * @return list<array{uuid: string, sigle: string, libelle: string}>
     */
    private function structuresDuPerimetre(array $activites): array
    {
        $structures = [];
        foreach ($activites as $a) {
            foreach (explode(',', (string) $a['structures_uuid']) as $uuid) {
                if ('' === $uuid) {
                    continue;
                }
                $structures[$uuid] ??= [
                    'uuid' => $uuid,
                    'sigle' => $uuid === $a['structure_uuid'] ? (string) $a['structure_sigle'] : '',
                    'libelle' => $uuid === $a['structure_uuid'] ? (string) $a['structure_libelle'] : '',
                ];
            }
        }

        // Les sigles des structures qui ne portent que des lignes ne sont pas
        // dans la ligne de l'activité : une lecture les complète.
        $manquants = array_keys(array_filter($structures, static fn (array $s) => '' === $s['sigle']));
        if ([] !== $manquants) {
            foreach ($this->connection->fetchAllAssociative(
                'SELECT uuid, sigle, denomination FROM structures WHERE uuid IN (?)',
                [$manquants],
                [ArrayParameterType::STRING],
            ) as $structure) {
                $structures[(string) $structure['uuid']] = [
                    'uuid' => (string) $structure['uuid'],
                    'sigle' => (string) $structure['sigle'],
                    'libelle' => (string) $structure['denomination'],
                ];
            }
        }

        uasort($structures, static fn (array $x, array $y) => strcmp($x['sigle'], $y['sigle']));

        return array_values($structures);
    }
}
