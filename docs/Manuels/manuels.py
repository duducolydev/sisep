# -*- coding: utf-8 -*-
"""
Composition des six manuels, un par rôle.

Un manuel n'est pas « tout SISEP, filtré » : c'est la suite des gestes que
ce rôle fait vraiment, dans l'ordre où il les fait. Un responsable
administratif et financier n'a pas à lire le chapitre sur les rôles et
permissions, et un point focal n'a pas à lire celui sur les imports. Ce qu'un rôle ne peut pas
faire est dit une fois, au chapitre 1, pour qu'il sache à qui s'adresser.
"""

import contenu as c

MANUELS = {}


def _m(cle, role, chapo, destinataires, chapitres):
    MANUELS[cle] = {
        "fichier": f"SISEP - Manuel {role}",
        "role": role,
        "chapo": chapo,
        "destinataires": destinataires,
        "chapitres": chapitres,
    }


# --------------------------------------------------------------------------

_m(
    "administrateur",
    "Administrateur",
    "Vous tenez la plateforme : les comptes, les rôles, les référentiels et le journal. Ce manuel "
    "couvre l'application entière, parce que vous devez pouvoir répondre à une question venue de "
    "n'importe quel écran.",
    "Administrateur de la plateforme SISEP, et son suppléant.",
    [
        ("SISEP en deux minutes", c.ch_bienvenue(
            "Administrateur",
            "L'administrateur tient la plateforme, pas le budget. Vous avez accès à tous les écrans et "
            "à presque toutes les actions, mais trois décisions budgétaires vous sont volontairement "
            "fermées : elles appartiennent à ceux qui répondent du budget devant le bailleur.",
            [
                "Créer, modifier et désactiver les <b>comptes</b>, leur attribuer un rôle et une portée.",
                "Régler les <b>rôles et permissions</b>, les <b>modèles d'étapes</b>, le <b>référentiel des indicateurs</b>.",
                "Gérer les <b>parties prenantes</b>, les <b>ressources humaines</b>, les <b>documents</b> et les <b>projets</b>.",
                "Saisir des écritures budgétaires et en valider — mais jamais les vôtres.",
                "Consulter le <b>journal d'activité</b> de toute la plateforme.",
            ],
            [
                "<b>Valider vos propres écritures.</b> La validation directe est réservée au responsable suivi-évaluation.",
                "<b>Réviser une dotation.</b> Changer un plafond est une décision budgétaire : RSE ou coordonnateur.",
                "<b>Annuler une écriture validée.</b> Même raison.",
            ],
        )),
        ("Se connecter", c.ch_connexion()),
        ("Se repérer", c.ch_reperes(mentionne_admin=True)),
        ("Lire une barre", c.ch_lire_barre()),
        ("Tableau de bord", c.ch_tableau_bord()),
        ("Parcourir le PTBA", c.ch_composantes_lecture()),
        ("Structure du PTBA", c.ch_composantes_gestion()),
        ("Fiche d'activité", c.ch_fiche_activite(avec_saisie=True)),
        ("Dotations", c.ch_dotations(peut_reviser=False)),
        ("Engagements et dépenses", c.ch_engagements(validation_directe=False)),
        ("Valider", c.ch_validation(peut_corriger=False)),
        ("Imports", c.ch_imports_budget()),
        ("Budget et exécution", c.ch_budget_execution(avec_journal=True)),
        ("Indicateurs", c.ch_indicateurs_lecture()),
        ("Saisir une valeur", c.ch_indicateurs_saisie()),
        ("Définir un indicateur", c.ch_indicateurs_definition()),
        ("Parties prenantes", c.ch_parties_prenantes()),
        ("Ressources humaines", c.ch_rh()),
        ("Projets", c.ch_projets()),
        ("Documents", c.ch_documents()),
        ("Administration", c.ch_administration()),
        ("Exporter", c.ch_exports()),
        ("Aide", c.ch_aide("Administrateur")),
    ],
)

# --------------------------------------------------------------------------

_m(
    "coordonnateur",
    "Coordonnateur",
    "Vous validez ce que d'autres saisissent, vous arbitrez les plafonds et vous répondez de "
    "l'avancement devant le comité de pilotage. Ce manuel va droit à ces trois gestes.",
    "Coordonnateur du projet PHASAOC et son adjoint.",
    [
        ("SISEP en deux minutes", c.ch_bienvenue(
            "Coordonnateur",
            "Le coordonnateur valide sans saisir. C'est volontaire : sur un projet financé par "
            "bailleur, la personne qui engage l'argent ne doit pas être celle qui l'approuve. Vous "
            "détenez en revanche les deux décisions qui corrigent le cadre : réviser une dotation, "
            "et annuler une écriture validée.",
            [
                "<b>Valider</b> engagements et dépenses, à l'unité ou en lot.",
                "<b>Réviser</b> le montant notifié d'une dotation, avec motif.",
                "<b>Annuler pour corriger</b> une écriture déjà validée.",
                "Créer et modifier les <b>activités</b> et la structure du PTBA ; valider leur clôture.",
                "Gérer les <b>structures</b>, les <b>points focaux</b>, les <b>ressources humaines</b> et les <b>documents</b>.",
                "Valider les <b>valeurs d'indicateurs</b> saisies par d'autres ; consulter tout le cadre de résultats.",
                "Consulter le <b>journal</b>, gérer les <b>comptes</b> et les <b>rôles</b>.",
            ],
            [
                "<b>Saisir un engagement ou une dépense.</b> Vous valideriez votre propre écriture : le serveur le refuse, et le rôle ne porte pas le droit.",
                "<b>Définir un indicateur.</b> C'est le responsable suivi-évaluation qui tient le référentiel.",
            ],
        )),
        ("Se connecter", c.ch_connexion()),
        ("Se repérer", c.ch_reperes(mentionne_admin=True)),
        ("Lire une barre", c.ch_lire_barre()),
        ("Tableau de bord", c.ch_tableau_bord()),
        ("Parcourir le PTBA", c.ch_composantes_lecture()),
        ("Structure du PTBA", c.ch_composantes_gestion()),
        ("Fiche d'activité", c.ch_fiche_activite(avec_saisie=False)),
        ("Dotations", c.ch_dotations(peut_reviser=True)),
        ("Valider", c.ch_validation(peut_corriger=True)),
        ("Budget et exécution", c.ch_budget_execution(avec_journal=True)),
        ("Indicateurs", c.ch_indicateurs_lecture()),
        ("Parties prenantes", c.ch_parties_prenantes()),
        ("Ressources humaines", c.ch_rh()),
        ("Projets", c.ch_projets()),
        ("Documents", c.ch_documents()),
        ("Exporter", c.ch_exports()),
        ("Aide", c.ch_aide("Coordonnateur")),
    ],
)

# --------------------------------------------------------------------------

_m(
    "rse",
    "Responsable suivi-évaluation",
    "Vous tenez le budget de bout en bout et le cadre de résultats. C'est le manuel le plus "
    "complet des six, parce que c'est le rôle qui touche au plus grand nombre d'écrans.",
    "Responsable suivi-évaluation de l'UGP et son équipe.",
    [
        ("SISEP en deux minutes", c.ch_bienvenue(
            "Responsable suivi-évaluation",
            "Votre rôle cumule la saisie et la validation, au budget comme aux indicateurs. C'est une "
            "dérogation assumée à la séparation des tâches, décidée parce que l'UGP n'a pas deux "
            "agents à y consacrer. Elle a trois contreparties : le journal retient chacun de vos "
            "gestes, l'écran Budget l'expose, et ce raccourci n'est accordé à personne d'autre — pas "
            "même à l'administrateur.",
            [
                "<b>Saisir et valider</b> engagements et dépenses. Vos écritures sont validées dès la saisie, plafond contrôlé.",
                "<b>Notifier et réviser</b> les dotations, avec motif.",
                "<b>Annuler pour corriger</b> une écriture validée.",
                "<b>Importer</b> engagements et dépenses depuis un extrait de la comptabilité.",
                "<b>Définir</b> les indicateurs, <b>saisir</b> et <b>valider</b> leurs valeurs, <b>inviter</b> un sectoriel.",
                "Créer et modifier les <b>activités</b>, gérer les <b>ressources humaines</b>, les <b>documents</b> et les <b>projets</b>.",
            ],
            [
                "<b>Gérer les comptes et les rôles.</b> C'est l'administrateur.",
                "<b>Gérer les structures et les points focaux.</b> C'est le coordonnateur ou l'administrateur.",
            ],
        )),
        ("Se connecter", c.ch_connexion()),
        ("Se repérer", c.ch_reperes()),
        ("Lire une barre", c.ch_lire_barre()),
        ("Tableau de bord", c.ch_tableau_bord()),
        ("Parcourir le PTBA", c.ch_composantes_lecture()),
        ("Structure du PTBA", c.ch_composantes_gestion()),
        ("Fiche d'activité", c.ch_fiche_activite(avec_saisie=True)),
        ("Dotations", c.ch_dotations(peut_reviser=True)),
        ("Engagements et dépenses", c.ch_engagements(validation_directe=True)),
        ("Valider", c.ch_validation(peut_corriger=True)),
        ("Imports", c.ch_imports_budget()),
        ("Budget et exécution", c.ch_budget_execution(avec_journal=True)),
        ("Indicateurs", c.ch_indicateurs_lecture()),
        ("Saisir une valeur", c.ch_indicateurs_saisie()),
        ("Définir un indicateur", c.ch_indicateurs_definition()),
        ("Ressources humaines", c.ch_rh()),
        ("Projets", c.ch_projets()),
        ("Documents", c.ch_documents()),
        ("Exporter", c.ch_exports()),
        ("Aide", c.ch_aide("Responsable suivi-évaluation")),
    ],
)

# --------------------------------------------------------------------------

_m(
    "raf",
    "Responsable administratif et financier",
    "Vous saisissez les écritures : dotations, engagements, dépenses, et les imports qui les "
    "remplacent quand la comptabilité fournit un extrait. La validation revient à quelqu'un "
    "d'autre — ce manuel dit pourquoi, et ce que cela change pour vous.",
    "Responsable administratif et financier de l'UGP et son suppléant. Le rôle s'appelait « gestionnaire budgétaire » jusqu'au 30 décembre 2026.",
    [
        ("SISEP en deux minutes", c.ch_bienvenue(
            "Responsable administratif et financier",
            "Vous saisissez, vous ne validez pas. Ce n'est pas un manque de confiance : c'est la règle "
            "de contrôle interne du projet. Toute écriture que vous enregistrez part en brouillon et "
            "attend un valideur — le coordonnateur ou le responsable suivi-évaluation.",
            [
                "<b>Notifier une dotation</b> sur une ligne d'activité.",
                "<b>Saisir</b> engagements et dépenses.",
                "<b>Importer</b> engagements et dépenses depuis un classeur.",
                "Consulter le <b>PTBA</b>, le <b>budget</b>, l'<b>exécution</b>, les <b>indicateurs</b> et les <b>projets</b>.",
                "<b>Exporter</b> les données de chaque écran.",
            ],
            [
                "<b>Valider une écriture</b>, la vôtre comme celle d'un autre.",
                "<b>Réviser une dotation</b> ou <b>annuler une écriture validée</b>.",
                "<b>Modifier le PTBA</b> : créer ou modifier une activité.",
            ],
        )),
        ("Se connecter", c.ch_connexion()),
        ("Se repérer", c.ch_reperes()),
        ("Lire une barre", c.ch_lire_barre()),
        ("Tableau de bord", c.ch_tableau_bord()),
        ("Parcourir le PTBA", c.ch_composantes_lecture()),
        ("Fiche d'activité", c.ch_fiche_activite(avec_saisie=False)),
        ("Dotations", c.ch_dotations(peut_reviser=False)),
        ("Engagements et dépenses", c.ch_engagements(validation_directe=False)),
        ("Imports", c.ch_imports_budget()),
        ("Budget et exécution", c.ch_budget_execution(avec_journal=False)),
        ("Exporter", c.ch_exports()),
        ("Aide", c.ch_aide("Responsable administratif et financier")),
    ],
)

# --------------------------------------------------------------------------

_m(
    "point-focal",
    "Point focal de structure",
    "Votre structure pilote des activités du PTBA. SISEP vous demande deux choses : tenir leur "
    "avancement à jour, et transmettre votre rapport chaque trimestre. Ce manuel ne parle que de "
    "cela.",
    "Points focaux désignés dans les directions de l'ANSD et les structures partenaires.",
    [
        ("SISEP en deux minutes", c.ch_bienvenue(
            "Point focal de structure",
            "Vous ne voyez que les activités dont votre structure est responsable, et vous n'agissez "
            "que sur elles. Le budget, les indicateurs et les référentiels sont tenus par l'UGP : ils "
            "ne vous sont pas ouverts, et ce n'est pas un oubli.",
            [
                "Consulter les <b>activités</b> de votre structure et leur avancement.",
                "<b>Renseigner les étapes</b> de vos lignes d'activité.",
                "<b>Transmettre</b> le rapport trimestriel de votre structure.",
            ],
            [
                "<b>Saisir ou valider une écriture budgétaire.</b>",
                "<b>Saisir une valeur d'indicateur</b>, sauf si l'UGP vous a invité nommément sur un indicateur précis.",
                "<b>Voir les activités des autres structures.</b>",
            ],
        )),
        ("Se connecter", c.ch_connexion()),
        ("Se repérer", c.ch_reperes()),
        ("Lire une barre", c.ch_lire_barre()),
        ("Avancement et reporting", c.ch_point_focal()),
        ("Aide", c.ch_aide("Point focal de structure")),
    ],
)

# --------------------------------------------------------------------------

_m(
    "lecteur",
    "Lecteur",
    "Vous consultez : le tableau de bord, l'exécution du budget, l'avancement des activités et le "
    "cadre de résultats. Ce manuel vous apprend surtout à lire ce que SISEP affiche.",
    "Membres du comité de pilotage, partenaires et observateurs du projet.",
    [
        ("SISEP en deux minutes", c.ch_bienvenue(
            "Lecteur",
            "Votre compte est en lecture seule. Vous voyez les mêmes chiffres que l'équipe projet, sans "
            "pouvoir les modifier — ce qui est exactement ce qu'il faut pour un comité de pilotage ou "
            "un partenaire.",
            [
                "Consulter le <b>tableau de bord</b>, le <b>PTBA</b> et l'avancement des activités.",
                "Consulter les <b>indicateurs de performance</b> et le cadre de résultats.",
                "Consulter les <b>parties prenantes</b> du projet.",
            ],
            [
                "<b>Saisir ou modifier</b> quoi que ce soit.",
                "<b>Valider</b> une écriture ou une valeur.",
            ],
        )),
        ("Se connecter", c.ch_connexion()),
        ("Se repérer", c.ch_reperes()),
        ("Lire une barre", c.ch_lire_barre()),
        ("Tableau de bord", c.ch_tableau_bord()),
        ("Parcourir le PTBA", c.ch_composantes_lecture()),
        ("Budget et exécution", c.ch_budget_execution(avec_journal=False)),
        ("Indicateurs", c.ch_indicateurs_lecture()),
        ("Aide", c.ch_aide("Lecteur")),
    ],
)
