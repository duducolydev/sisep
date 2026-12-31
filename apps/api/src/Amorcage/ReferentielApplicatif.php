<?php

declare(strict_types=1);

namespace App\Amorcage;

use App\Entity\EtapeGabarit;
use App\Entity\GabaritEtapes;
use App\Entity\Parametre;
use App\Entity\Permission;
use App\Entity\Role;
use App\Entity\Utilisateur;
use App\Entity\UtilisateurRole;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Référentiel applicatif : permissions, rôles, paramètres et premier compte
 * d'administration.
 *
 * C'est ce qu'une base doit contenir pour que l'application fonctionne, par
 * opposition aux données du projet (PTBA, structures, personnel) et au jeu
 * de démonstration. Les trois sont distincts, et seul celui-ci est
 * indispensable partout.
 *
 * Extrait de la commande de démonstration pour que la mise en production
 * n'ait pas à la lancer : le catalogue des droits est le même des deux
 * côtés, et deux copies auraient fini par diverger — une permission ajoutée
 * d'un côté, absente de l'autre, donne un rôle qui ne peut rien faire.
 */
final class ReferentielApplicatif
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hacheur,
    ) {
    }

    /** @return array<string, Permission> code => Permission */
    public function semerPermissions(): array
    {
        $definitions = [
            ['activites.consulter', 'activites', 'Consulter les activités'],
            ['activites.creer', 'activites', 'Créer une activité'],
            ['activites.modifier', 'activites', 'Modifier une activité'],
            ['activites.supprimer', 'activites', 'Supprimer une activité'],
            ['activites.valider', 'activites', "Valider la clôture d'une activité"],
            ['budget.engagement.saisir', 'budget', 'Saisir un engagement'],
            ['budget.engagement.valider', 'budget', 'Valider un engagement'],
            ['budget.depense.saisir', 'budget', 'Saisir une dépense'],
            ['budget.depense.valider', 'budget', 'Valider une dépense'],
            ['budget.validation_directe', 'budget', 'Engagements et dépenses validés dès leur saisie, sans second contrôle'],
            ['budget.dotation.reviser', 'budget', 'Réviser le montant notifié d\'une dotation'],
            ['budget.ecriture.corriger', 'budget', 'Annuler une écriture validée, avec un motif, pour la corriger'],
            ['budget.code_comptable.associer', 'budget', 'Associer un code comptable à une ligne du PTBA, à l\'import des engagements'],
            ['indicateurs.consulter', 'indicateurs', 'Consulter le catalogue des indicateurs de performance'],
            ['indicateurs.definir', 'indicateurs', 'Définir un indicateur'],
            ['indicateurs.saisir', 'indicateurs', "Saisir une valeur d'indicateur"],
            ['indicateurs.valider', 'indicateurs', "Valider une valeur d'indicateur"],
            ['indicateurs.validation_directe', 'indicateurs', "Valeurs d'indicateurs validées dès leur saisie, sans second contrôle"],
            ['indicateurs.inviter', 'indicateurs', 'Inviter un sectoriel à saisir un indicateur'],
            ['structures.gerer', 'structures', 'Gérer les structures'],
            ['points_focaux.gerer', 'points_focaux', 'Gérer les points focaux'],
            ['parties_prenantes.consulter', 'structures', 'Consulter les parties prenantes, leurs points focaux, rapports et activités'],
            ['rapports.transmettre', 'rapports', 'Transmettre le rapport périodique d\'une structure'],
            ['admin.roles', 'admin', 'Gérer les rôles et permissions'],
            ['admin.parametres', 'admin', 'Gérer les paramètres'],
            ['admin.utilisateurs', 'admin', 'Gérer les comptes utilisateurs'],
            ['journal.consulter', 'journal', "Consulter le journal d'activité"],
            ['documents.gerer', 'documents', 'Déposer et retirer des documents de la bibliothèque'],
            ['exports.generer', 'exports', 'Générer un export'],
            ['graphiques.exporter', 'exports', 'Exporter les graphiques en image'],
            ['initiatives.consulter', 'initiatives', 'Consulter le suivi des projets (module réservé à l\'UGP)'],
            ['initiatives.gerer', 'initiatives', 'Gérer le suivi des projets'],
            ['rh.consulter', 'rh', 'Consulter le suivi des ressources humaines'],
            ['rh.gerer', 'rh', 'Gérer le personnel, les contrats et les effectifs'],
        ];

        $permissions = [];
        foreach ($definitions as [$code, $groupe, $libelle]) {
            $permission = new Permission($code, $groupe, $libelle);
            $this->em->persist($permission);
            $permissions[$code] = $permission;
        }

        return $permissions;
    }

    /**
     * @param array<string, Permission> $permissions
     *
     * @return array<string, Role> code => Role
     */
    public function semerRoles(array $permissions): array
    {
        $accorder = static function (Role $role, array $permissions, array $codes): void {
            foreach ($codes as $code) {
                $role->accorder($permissions[$code]);
            }
        };

        $coordonnateur = new Role('coordonnateur', 'Coordonnateur', true);
        $accorder($coordonnateur, $permissions, [
            'activites.consulter', 'activites.creer', 'activites.modifier', 'activites.supprimer', 'activites.valider',
            'budget.engagement.valider', 'budget.depense.valider', 'budget.dotation.reviser', 'budget.ecriture.corriger', 'indicateurs.consulter', 'indicateurs.valider',
            'indicateurs.inviter', 'structures.gerer', 'points_focaux.gerer', 'parties_prenantes.consulter',
            'rapports.transmettre', 'admin.roles', 'admin.parametres',
            'admin.utilisateurs', 'journal.consulter', 'exports.generer', 'graphiques.exporter', 'initiatives.consulter', 'initiatives.gerer',
            'rh.consulter', 'rh.gerer', 'documents.gerer',
        ]);

        // Dérogation assumée à la séparation saisie/validation (§ 7.2),
        // décidée après la réunion du 22/09/2026 : le responsable
        // suivi-évaluation tient le budget de bout en bout dans les faits,
        // l'UGP n'ayant pas deux agents distincts à y consacrer. Elle est
        // bornée et traçable — journal_activite retient qui a saisi, modifié
        // et validé chaque dotation, engagement et dépense, avec l'état
        // avant et après, et l'écran du budget expose ce fil. Aucun autre
        // rôle opérationnel ne cumule les deux : le gestionnaire budgétaire
        // saisit sans valider, le coordonnateur valide sans saisir.
        //
        // Depuis le 28/10/2026 (budget.validation_directe), ses propres
        // engagements et dépenses sont validés dès la saisie, plafond compris,
        // sans second contrôle par le coordonnateur : le RSE valide, mais n'a
        // pas besoin d'être validé. Le journal garde la trace de chaque
        // écriture ; retirer cette permission au rôle rétablit le contrôle.
        //
        // Même chose pour les indicateurs depuis le 26/10/2026 : le RSE valide
        // les valeurs que saisissent les sectoriels (il est leur interlocuteur
        // direct), et en saisit lui-même. Depuis le 03/11/2026
        // (indicateurs.validation_directe), ses propres saisies sont validées
        // d'emblée, comme au budget : le coordonnateur ne repasse plus
        // derrière lui. Pour tous les autres, le serveur refuse toujours
        // qu'une personne valide sa propre saisie
        // (IndicateurController::validerValeur).
        $suiviEvaluation = new Role('responsable_suivi_evaluation', 'Responsable suivi-évaluation', true);
        $accorder($suiviEvaluation, $permissions, [
            'activites.consulter', 'activites.creer', 'activites.modifier', 'activites.valider',
            'budget.engagement.saisir', 'budget.engagement.valider',
            'budget.depense.saisir', 'budget.depense.valider', 'budget.validation_directe', 'budget.dotation.reviser', 'budget.ecriture.corriger',
            'budget.code_comptable.associer',
            'indicateurs.consulter', 'indicateurs.definir', 'indicateurs.saisir', 'indicateurs.valider', 'indicateurs.validation_directe', 'indicateurs.inviter',
            'parties_prenantes.consulter', 'journal.consulter', 'exports.generer', 'graphiques.exporter', 'initiatives.consulter', 'initiatives.gerer', 'admin.parametres',
            'rh.consulter', 'rh.gerer', 'documents.gerer',
        ]);

        // Le libellé a changé le 30/12/2026 (« responsable administratif et
        // financier »), pas le code : il est porté par les comptes déjà
        // attribués et par la configuration des alertes. Les bases déjà en
        // service sont reprises par Version20261230100000.
        $gestionnaireBudgetaire = new Role('gestionnaire_budgetaire', 'Responsable administratif et financier', true);
        $accorder($gestionnaireBudgetaire, $permissions, [
            'activites.consulter', 'budget.engagement.saisir', 'budget.depense.saisir',
            'indicateurs.consulter', 'parties_prenantes.consulter', 'initiatives.consulter', 'exports.generer',
        ]);

        // Séparation saisir/valider (§ 7.2) : le gestionnaire budgétaire ne
        // détient jamais budget.*.valider, le coordonnateur ne détient
        // jamais budget.*.saisir. Le module Indicateurs de performance est
        // réservé à l'équipe PHASAOC (indicateurs.consulter en portée
        // globale, absent ici) : un point focal de structure renseigne
        // seulement l'avancement des activités dont sa structure est
        // responsable, jamais la saisie ni la validation des indicateurs
        // (portée-aware pour activites.modifier, cf.
        // SousActivite::getStructurePourPortee()).
        //
        // Depuis le 26/10/2026, le point focal n'a plus accès au module Parties
        // prenantes (fiches, points focaux, liaison de comptes) : il ne gère
        // plus les points focaux, et transmet seulement les rapports
        // périodiques de sa structure, depuis l'écran « Mes rapports ».
        $pointFocalStructure = new Role('point_focal_structure', 'Point focal de structure', true);
        $accorder($pointFocalStructure, $permissions, [
            'activites.consulter', 'activites.modifier', 'rapports.transmettre',
        ]);

        // Rôle d'administration de la plateforme, pas un rôle opérationnel :
        // il détient TOUTES les permissions, donc budget.*.saisir ET
        // budget.*.valider à la fois. C'est une dérogation assumée à la
        // séparation saisie/validation du § 7.2, au même titre que
        // celle accordée au responsable suivi-évaluation : elle ne doit jamais
        // être attribuée à quelqu'un qui traite réellement des écritures
        // budgétaires. Sa contrepartie est le journal d'activité, qui trace
        // qui a saisi, modifie ou valide quoi.
        //
        // Seules exceptions : budget.validation_directe et
        // indicateurs.validation_directe. L'administrateur peut saisir et
        // valider, jamais faire passer seul sa propre écriture — ce raccourci
        // est réservé au RSE (décisions du 28/10/2026 et du 03/11/2026). Et
        // budget.dotation.reviser et budget.ecriture.corriger (décisions du
        // 09/11/2026) : changer un plafond ou défaire une écriture validée sont
        // des décisions budgétaires, réservées au RSE et au coordonnateur. Et
        // budget.code_comptable.associer (décision du 31/12/2026), au seul RSE :
        // c'est choisir la ligne qui portera toutes les dépenses d'un code.
        $administrateur = new Role('administrateur', 'Administrateur', true);
        $accorder($administrateur, $permissions, array_values(array_diff(array_keys($permissions), ['budget.validation_directe', 'indicateurs.validation_directe', 'budget.dotation.reviser', 'budget.ecriture.corriger', 'budget.code_comptable.associer'])));
        $this->em->persist($administrateur);

        $lecteur = new Role('lecteur', 'Lecteur', true);
        $accorder($lecteur, $permissions, ['activites.consulter', 'indicateurs.consulter', 'parties_prenantes.consulter']);

        $roles = [
            'administrateur' => $administrateur,
            'coordonnateur' => $coordonnateur,
            'responsable_suivi_evaluation' => $suiviEvaluation,
            'gestionnaire_budgetaire' => $gestionnaireBudgetaire,
            'point_focal_structure' => $pointFocalStructure,
            'lecteur' => $lecteur,
        ];

        foreach ($roles as $role) {
            $this->em->persist($role);
        }

        return $roles;
    }

    /**
     * Gabarits d'étapes de départ, seulement si le catalogue est vide — un
     * catalogue vide laissait les lignes du PTBA impossibles à structurer en
     * production (le jeu de démonstration était seul à en créer). Modèles
     * modifiables et supprimables ensuite depuis l'administration ; jamais
     * ajoutés par-dessus des gabarits que l'UGP a déjà définis.
     *
     * @return int nombre de gabarits créés
     */
    public function semerGabaritsSiCatalogueVide(): int
    {
        if (0 < $this->em->getRepository(GabaritEtapes::class)->count([])) {
            return 0;
        }

        $gabarits = [
            ["Cycle standard d'une activité", 'Quatre phases applicables à toute activité du PTBA.', ['Préparation', 'Mise en œuvre', 'Suivi', 'Restitution']],
            ['Enquête ou recensement', 'Opération de collecte de terrain, de la méthodologie à la diffusion.', [
                'Élaboration de la méthodologie et des outils',
                'Recrutement des agents de collecte',
                'Formation des enquêteurs',
                'Phase pilote',
                'Collecte / dénombrement',
                "Atelier de traitement et d'apurement des données",
                'Analyse et rédaction du rapport',
                'Validation et diffusion des résultats',
            ]],
            ['Acquisition (passation de marché)', 'Achat de biens, travaux ou services.', [
                'Expression des besoins et termes de référence',
                'Lancement de la consultation',
                'Évaluation des offres et attribution',
                'Livraison ou exécution',
                'Réception',
            ]],
            ['Atelier ou formation', 'Atelier, séminaire ou session de formation.', [
                'Préparation (termes de référence, participants, logistique)',
                "Tenue de l'atelier",
                'Rapport et restitution',
            ]],
        ];

        foreach ($gabarits as [$libelle, $description, $etapes]) {
            $gabarit = new GabaritEtapes($libelle);
            $gabarit->setDescription($description);
            $this->em->persist($gabarit);
            foreach ($etapes as $ordre => $etape) {
                $this->em->persist(new EtapeGabarit($gabarit, $etape, $ordre + 1));
            }
        }

        return \count($gabarits);
    }

    /** Seuils de vigilance § 5.3 — éditables ensuite depuis /admin/parametres (P6). */
    public function semerParametres(): int
    {
        $definitions = [
            ['vigilance.seuil_retard', '-0.10', "Écart taux d'exécution / taux attendu en-deçà duquel une activité passe en \"en retard\""],
            ['vigilance.seuil_risque', '-0.20', "Écart taux d'exécution / taux attendu en-deçà duquel une activité passe en \"risque élevé\""],
            ['rapport.echeance_jours', '15', 'Délai (jours) après la fin du trimestre pour transmettre le rapport périodique'],
            ['initiatives.seuil_duree_risque', '0.6667', 'Fraction de la durée d\'une activité de projet écoulée à partir de laquelle une faible progression déclenche "à risque"'],
            ['initiatives.seuil_ecart_risque', '-0.20', 'Écart progression / durée écoulée en-deçà duquel une activité de projet passe "à risque"'],
            ['alertes.destinataires', '', 'Adresses destinataires des récapitulatifs d\'alertes, séparées par des virgules (vide : les comptes coordonnateur, suivi-évaluation et RAF). Sans effet sur le rappel adressé à chaque agent, qui part toujours à son adresse en fiche.'],
            ['alertes.contrat_jours', '30,15,7,0', "Jours restants déclenchant une alerte d'échéance de contrat"],
            ['alertes.relance_intervalle_jours', '7', 'Délai minimal (jours) entre deux relances automatiques du même rapport'],
            ['alertes.trimestre_jours', '30,7,0', "Jours restants avant la fin du trimestre déclenchant une alerte d'exécution budgétaire"],
            ['alertes.trimestre_seuil_depense', '-0.20', 'Écart consommation du trimestre / part du trimestre écoulée en-deçà duquel la dépense est jugée trop faible'],
            ['alertes.trimestre_reste_minimum', '1000000', "Reliquat minimal (FCFA) d'engagements non décaissés signalé en fin de trimestre"],
        ];

        foreach ($definitions as [$code, $valeur, $description]) {
            $this->em->persist(new Parametre($code, $valeur, $description));
        }

        return \count($definitions);
    }

    /**
     * Premier compte d'administration, créé seulement s'il n'existe pas.
     *
     * Le mot de passe est temporaire par construction : `doitChangerMdp` est
     * vrai sur tout compte créé, et l'application impose un changement à la
     * première connexion. C'est le seul moment où un mot de passe transite
     * en clair ; il est affiché à l'écran plutôt qu'écrit dans un fichier.
     */
    public function creerAdministrateur(string $email, string $motDePasseTemporaire, Role $role): ?Utilisateur
    {
        if (null !== $this->em->getRepository(Utilisateur::class)->findOneBy(['email' => $email])) {
            return null;
        }

        $administrateur = new Utilisateur($email, 'temporaire', 'Administrateur', 'SISEP');
        $administrateur->setFonction('Administrateur de la plateforme');
        $administrateur->setMotDePasseHash($this->hacheur->hashPassword($administrateur, $motDePasseTemporaire));
        $this->em->persist($administrateur);
        $this->em->persist(new UtilisateurRole($administrateur, $role, null));

        return $administrateur;
    }

    /**
     * Nouveau mot de passe temporaire pour un compte existant — le recours
     * quand le mot de passe d'amorçage a été perdu. Le changement reste
     * imposé à la connexion suivante, et l'écriture passe par le journal
     * d'activité comme toute modification de compte.
     */
    public function reinitialiserMotDePasse(Utilisateur $utilisateur, string $motDePasseTemporaire): void
    {
        $utilisateur->setMotDePasseHash($this->hacheur->hashPassword($utilisateur, $motDePasseTemporaire));
        $utilisateur->exigerChangementMdp();
        $utilisateur->setActif(true);
    }
}
