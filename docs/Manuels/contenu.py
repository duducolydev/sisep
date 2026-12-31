# -*- coding: utf-8 -*-
"""
Contenu des manuels SISEP : chapitres partagés et chapitres métier.

Chaque fonction renvoie une liste de blocs ; un manuel est une liste de
chapitres, et un chapitre une liste de blocs. Les règles énoncées ici sont
celles que le serveur applique vraiment — elles sont reprises du code et du
CLAUDE.md du projet, pas d'une intention. Quand une règle est susceptible de
surprendre (le taux d'exécution ignore l'engagé, le plafond est le notifié et
non le COPIL), elle est dite explicitement plutôt que sous-entendue.
"""

from generer import (
    Cadre, Fleche, Pin,
    encadre, encadre_liste, etapes, figure, h3, h4, liste, p, separateur,
    tableau, titre_chapitre,
)

# --------------------------------------------------------------------------
# 1. Bienvenue — ce qu'est SISEP, et ce que le rôle y fait
# --------------------------------------------------------------------------


def ch_bienvenue(role: str, resume: str, peut: list[str], ne_peut_pas: list[str]) -> list[str]:
    return [
        titre_chapitre(
            "Chapitre 1",
            "SISEP en deux minutes",
            "SISEP est le système de suivi-évaluation du projet PHASAOC. Il réunit au même endroit "
            "le plan de travail (PTBA), l'exécution budgétaire, les indicateurs de performance et "
            "le reporting des structures partenaires.",
        ),
        h3("Les quatre mots à connaître"),
        p(
            "Tout SISEP repose sur une arborescence unique, celle du PTBA. On la retrouve dans "
            "chaque écran, et c'est elle qui relie le budget aux activités."
        ),
        tableau(
            ["Niveau", "Ce que c'est", "Exemple"],
            [
                ["Composante", "Les grands axes du projet. Il y en a quatre.", "1 — Soutenir l'harmonisation et la production de statistiques"],
                ["Sous-composante", "Un domaine à l'intérieur d'une composante.", "1.2 — Soutenir les statistiques démographiques et socio-économiques"],
                ["Activité", "Une opération du PTBA, confiée à une structure responsable.", "1.2.1 — Recensements de la population"],
                ["Ligne d'activité", "Le détail budgété d'une activité. C'est <b>la maille du budget</b> : dotations, engagements et dépenses s'y rattachent.", "RGPH-5_2023 (Recrutement personnel études thématiques)"],
            ],
        ),
        encadre(
            "info",
            "Où va l'argent",
            "Une <b>dotation</b> est notifiée sur une ligne d'activité pour un exercice. Les "
            "<b>engagements</b> se rattachent à cette dotation et ne peuvent pas la dépasser. Les "
            "<b>dépenses</b> se rattachent à un engagement et ne peuvent pas le dépasser. Cette "
            "chaîne — dotation → engagement → dépense — n'est jamais contournable, quel que soit "
            "votre rôle.",
        ),
        h3(f"Votre rôle : {role}"),
        p(resume),
        encadre_liste("ok", "Ce que vous pouvez faire", peut),
        encadre_liste("warn", "Ce que vous ne pouvez pas faire", ne_peut_pas),
        p(
            "Si un bouton décrit dans ce manuel n'apparaît pas sur votre écran, c'est que votre "
            "compte n'a pas le droit correspondant. SISEP ne grise pas les actions interdites : il "
            "ne les affiche pas. Rapprochez-vous de l'administrateur de la plateforme."
        ),
    ]


# --------------------------------------------------------------------------
# 2. Se connecter
# --------------------------------------------------------------------------


def ch_connexion() -> list:
    return [
        titre_chapitre(
            "Chapitre 2",
            "Se connecter et gérer son compte",
            "SISEP est accessible depuis n'importe quel navigateur récent, à l'adresse "
            "sisephasaoc.ansd.sn. Aucun logiciel n'est à installer.",
        ),
        figure(
            "1.png",
            "L'écran de connexion. Votre identifiant est l'adresse e-mail communiquée à l'administrateur.",
            cadres=[
                Cadre(0.598, 0.455, 0.235, 0.075),
                Cadre(0.598, 0.560, 0.235, 0.075),
                Cadre(0.598, 0.685, 0.235, 0.060, "bleu"),
            ],
            pins=[Pin(0.615, 0.470, 1), Pin(0.615, 0.575, 2), Pin(0.615, 0.700, 3)],
            reperes=[
                "Votre adresse e-mail professionnelle, telle qu'elle a été enregistrée.",
                "Votre mot de passe. L'icône en bout de champ l'affiche en clair le temps de le vérifier.",
                "<b>Se connecter</b>. En cas d'oubli, le lien <b>Mot de passe oublié ?</b> envoie un lien de réinitialisation à votre adresse.",
            ],
        ),
        encadre(
            "warn",
            "Première connexion",
            "Un compte créé par l'administrateur reçoit un mot de passe temporaire. SISEP vous "
            "demandera de le changer avant d'accéder à quoi que ce soit : c'est normal, et ce "
            "mot de passe temporaire ne fonctionnera plus ensuite.",
        ),
        h3("Votre profil"),
        p(
            "Cliquez sur votre nom, en bas du menu de gauche, pour ouvrir <b>Mon profil</b>. Vous y "
            "trouvez votre adresse, la structure à laquelle vous êtes rattaché, vos rôles et la "
            "portée de chacun."
        ),
        figure(
            "73.png",
            "Mon profil. La <b>portée</b> d'un rôle dit sur quelles structures il s'applique : « Portée globale » signifie tout le projet.",
            cadres=[Cadre(0.180, 0.610, 0.460, 0.120, "bleu"), Cadre(0.180, 0.765, 0.460, 0.120)],
            pins=[Pin(0.196, 0.625, 1), Pin(0.196, 0.780, 2)],
            reperes=[
                "Vos rôles et leur portée. Vous ne pouvez pas les modifier vous-même.",
                "<b>Modifier</b> votre mot de passe.",
            ],
            largeur=0.82,
        ),
        figure(
            "72.png",
            "Changer de mot de passe : l'ancien est demandé, le nouveau doit être saisi deux fois.",
            largeur=0.82,
        ),
        encadre(
            "info",
            "Se déconnecter",
            "Le menu de votre nom, en bas du bandeau de gauche, porte la déconnexion. Sur un poste "
            "partagé, déconnectez-vous : la session reste ouverte tant que le navigateur l'est.",
        ),
    ]


# --------------------------------------------------------------------------
# 3. Se repérer
# --------------------------------------------------------------------------


def ch_reperes(mentionne_admin: bool = False) -> list:
    blocs = [
        titre_chapitre(
            "Chapitre 3",
            "Se repérer dans l'application",
            "Tous les écrans de SISEP suivent la même ossature : un menu à gauche, un bandeau de "
            "filtres en haut, puis des cartes de synthèse et des tableaux.",
        ),
        figure(
            "2.png",
            "Le tableau de bord, et avec lui la structure commune à tous les écrans.",
            cadres=[
                Cadre(0.004, 0.042, 0.130, 0.950, "bleu"),
                Cadre(0.148, 0.248, 0.482, 0.046),
                Cadre(0.148, 0.318, 0.845, 0.132, "vert"),
                Cadre(0.148, 0.478, 0.845, 0.106, "vert"),
                Cadre(0.148, 0.600, 0.508, 0.395),
                Cadre(0.668, 0.600, 0.325, 0.395),
            ],
            pins=[
                Pin(0.066, 0.062, 1), Pin(0.141, 0.240, 2), Pin(0.141, 0.312, 3),
                Pin(0.141, 0.472, 4), Pin(0.141, 0.594, 5), Pin(0.661, 0.594, 6),
            ],
            reperes=[
                "<b>Le menu.</b> « Pilotage » regroupe la consultation et la saisie, « Acteurs et paramètres » les référentiels. Les chiffres à droite d'une entrée comptent ce qu'elle contient.",
                "<b>Les filtres.</b> L'exercice et la période s'appliquent à tout l'écran. <b>Exporter</b> produit un classeur Excel de ce que vous voyez.",
                "<b>Les montants clés</b> de l'exercice : notifié, engagements, dépenses exécutées, solde disponible.",
                "<b>Les indicateurs de pilotage</b> : progression physique, part des engagements payée, activités en alerte, rapports reçus.",
                "<b>L'arbre d'exécution</b>, déplié niveau par niveau — voir le chapitre suivant.",
                "<b>Les points d'attention</b> : les activités dont l'exécution décroche du calendrier.",
            ],
        ),
        h3("Choisir l'exercice et la période"),
        p(
            "Le sélecteur <b>Exercice</b> commande l'ensemble des montants affichés. Les boutons "
            "<b>Toutes périodes · Année · Trimestre · Mois · Jour</b> resserrent la fenêtre de temps "
            "des graphiques. Un écran qui semble vide est souvent un écran filtré sur la mauvaise "
            "période : c'est le premier réflexe à avoir."
        ),
        encadre(
            "info",
            "Le menu se replie",
            "Le bouton <b>Replier</b>, en haut du menu, libère de la largeur pour les grands "
            "tableaux. Les icônes restent visibles.",
        ),
    ]
    if mentionne_admin:
        blocs.append(
            encadre(
                "warn",
                "Entrée « Administration »",
                "Elle n'apparaît que pour les comptes qui en ont le droit. C'est là que vivent les "
                "référentiels, les comptes, les rôles et le journal.",
            )
        )
    return blocs


# --------------------------------------------------------------------------
# 4. Lire une barre d'exécution
# --------------------------------------------------------------------------


def ch_lire_barre() -> list:
    return [
        titre_chapitre(
            "Chapitre 4",
            "Lire une barre d'exécution",
            "La même barre revient sur presque tous les écrans. Mal lue, elle fait croire qu'une "
            "ligne n'a pas de budget alors qu'elle n'a simplement rien décaissé. Deux minutes ici "
            "font gagner beaucoup de temps ensuite.",
        ),
        figure(
            "9.png",
            "L'arbre d'exécution : une barre par niveau, du plus général au plus fin.",
            cadres=[
                Cadre(0.004, 0.018, 0.672, 0.060, "bleu"),
                Cadre(0.682, 0.125, 0.212, 0.038),
                Cadre(0.682, 0.160, 0.212, 0.040, "vert"),
            ],
            fleches=[Fleche(0.766, 0.074, 0.870, 0.124)],
            pins=[Pin(0.018, 0.106, 1), Pin(0.662, 0.144, 2), Pin(0.662, 0.180, 3), Pin(0.752, 0.070, 4)],
            reperes=[
                "<b>La légende</b> : elle annonce que toutes les parts se lisent <b>sur le montant notifié</b> de la ligne.",
                "<b>La barre</b> : bleu foncé = dépensé, bleu clair = engagé non décaissé, beige = disponible.",
                "<b>Les deux chiffres</b> : à gauche le <b>dépensé</b> en FCFA, à droite le <b>taux d'exécution</b>.",
                "<b>Le trait rouge</b> : le rythme attendu, c'est-à-dire la part de l'exercice déjà écoulée.",
            ],
        ),
        tableau(
            ["Ce que vous lisez", "Ce que cela veut dire", "Calcul"],
            [
                ["Notifié", "Le budget inscrit sur la ligne pour l'exercice. C'est le plafond des engagements.", "saisi"],
                ["Engagé", "Les engagements <b>validés</b>. Un brouillon ne compte pas.", "somme"],
                ["Dépensé", "Les dépenses <b>validées</b>.", "somme"],
                ["Disponible", "Ce qui reste à engager.", "notifié − engagé"],
                ["Taux d'exécution", "La part du budget réellement décaissée.", "dépensé ÷ notifié"],
                ["Rythme attendu", "La part de l'exercice écoulée à ce jour. Un repère de calendrier, pas un objectif.", "jours écoulés ÷ jours de l'exercice"],
            ],
        ),
        encadre(
            "warn",
            "Le taux d'exécution ignore l'engagé",
            "Une ligne engagée aux trois quarts mais sans aucune dépense affiche <b>0 % exécuté</b> "
            "et <b>Dépensé 0 FCFA</b>, sous une barre pourtant bien remplie de bleu clair. Ce n'est "
            "pas une incohérence : l'argent est engagé, il n'est pas encore payé. Survolez la barre "
            "pour voir d'un coup le notifié, l'engagé, le dépensé, le disponible et le taux.",
        ),
        encadre(
            "info",
            "Progression des étapes",
            "La pastille verte de la légende ne parle pas d'argent : c'est l'avancement physique, "
            "déduit des étapes cochées sur les lignes d'activité. Une activité peut être achevée à "
            "80 % et payée à 0 %.",
        ),
    ]


# --------------------------------------------------------------------------
# 5. Tableau de bord
# --------------------------------------------------------------------------


def ch_tableau_bord() -> list:
    return [
        titre_chapitre(
            "Chapitre 5",
            "Le tableau de bord",
            "La synthèse de l'exercice en une page : où en est l'argent, où en sont les activités, "
            "et ce qui mérite votre attention aujourd'hui.",
        ),
        figure(
            "3.png",
            "Décaissement cumulé mois par mois, et exécution physique et financière par composante.",
            cadres=[Cadre(0.150, 0.055, 0.505, 0.390, "bleu")],
            pins=[Pin(0.168, 0.075, 1)],
            reperes=[
                "Le <b>décaissement cumulé</b> compare le réalisé à la trajectoire prévue, déduite de la répartition trimestrielle des dotations. L'écart de fin d'année est rappelé sous le graphique.",
            ],
        ),
        figure(
            "4.png",
            "Engagements par nature, atteinte des indicateurs, activités par statut et exécution par structure.",
        ),
        liste([
            "<b>Engagements par nature</b> : où part l'argent engagé — salaires, services, ateliers, travaux…",
            "<b>Cadre de résultats</b> : la position de chaque indicateur entre sa référence et sa cible. Au-delà de 100 %, la cible est dépassée.",
            "<b>Activités par statut</b> : planifiées, en cours, terminées.",
            "<b>Exécution par structure</b> : les structures responsables, les plus dotées d'abord.",
        ]),
        encadre(
            "info",
            "Exporter ce que vous voyez",
            "<b>Exporter</b> produit un classeur Excel du tableau de bord. <b>Revue à mi-parcours</b> "
            "produit le classeur attendu pour la revue. Chaque graphique porte aussi un bouton "
            "<b>Image</b> qui l'enregistre en PNG, pour le coller dans une présentation.",
        ),
    ]


# --------------------------------------------------------------------------
# 6. Composantes — consulter
# --------------------------------------------------------------------------


def ch_composantes_lecture() -> list:
    return [
        titre_chapitre(
            "Chapitre 6",
            "Parcourir le PTBA",
            "L'écran <b>Composantes</b> est l'arbre du plan de travail. Tout part de là : une "
            "activité, sa ligne, son budget, ses étapes.",
        ),
        figure(
            "5.png",
            "L'écran Composantes : filtres, chiffres clés, puis l'arbre.",
            cadres=[Cadre(0.150, 0.245, 0.845, 0.050)],
            pins=[Pin(0.166, 0.262, 1)],
            reperes=[
                "Filtrez par composante, par statut, par structure responsable, ou cherchez une activité par son code ou son libellé.",
            ],
        ),
        figure(
            "12.png",
            "L'arbre déplié jusqu'aux lignes d'activité. Le triangle ouvre et ferme un niveau ; la flèche <b>→</b> ouvre la fiche de l'activité.",
            cadres=[Cadre(0.100, 0.300, 0.060, 0.075)],
            pins=[Pin(0.113, 0.318, 1)],
            reperes=[
                "Le triangle déplie le niveau. Les deux boutons en haut à droite de l'arbre déplient ou replient tout d'un coup.",
            ],
        ),
        encadre(
            "info",
            "Chercher plutôt que dérouler",
            "Avec 26 activités et plus de 70 lignes, la recherche est plus rapide que le dépliage. "
            "Tapez un code (« 1.2.1 ») ou un fragment de libellé (« EHCVM »).",
        ),
    ]


# --------------------------------------------------------------------------
# 7. Composantes — créer et modifier
# --------------------------------------------------------------------------


def ch_composantes_gestion() -> list:
    return [
        titre_chapitre(
            "Chapitre 7",
            "Créer et modifier la structure du PTBA",
            "Composantes, sous-composantes et activités se créent depuis le même écran. En usage "
            "courant, l'arborescence vient de l'import du PTBA : ces écrans servent aux ajustements "
            "en cours d'année.",
        ),
        h3("Ajouter une composante ou une sous-composante"),
        figure(
            "7.png",
            "<b>Nouvelle composante</b> : un code, un libellé, une description facultative.",
            largeur=0.76,
        ),
        figure(
            "10.png",
            "<b>Nouvelle sous-composante</b> : le code est pré-rempli avec celui de la composante parente (« 1. »), à compléter.",
            largeur=0.76,
        ),
        h3("Ajouter une activité"),
        etapes([
            "Depuis <b>Composantes</b>, cliquez sur <b>Créer une activité</b>, ou sur le <b>+</b> en bout de ligne d'une sous-composante.",
            "Choisissez la <b>sous-composante</b> de rattachement.",
            "Saisissez le <b>code</b> hiérarchique (ex. 1.2.5) et le <b>libellé</b>.",
            "Désignez la <b>structure responsable</b> : c'est elle qui verra l'activité dans son périmètre et qui en rendra compte.",
        ]),
        figure(
            "13.png",
            "<b>Créer une activité</b>. La structure responsable n'est pas un détail : elle commande la portée des droits et le reporting.",
            cadres=[Cadre(0.230, 0.580, 0.495, 0.095)],
            pins=[Pin(0.248, 0.598, 1)],
            reperes=["La structure responsable de l'activité."],
            largeur=0.78,
        ),
        h3("Modifier"),
        p(
            "Le crayon, en bout de chaque ligne de l'arbre, ouvre la même fenêtre en modification. "
            "La corbeille supprime — mais une suppression dans SISEP est toujours <b>logique</b> : "
            "l'élément disparaît des écrans et reste en base, parce qu'il peut déjà porter des "
            "engagements et des dépenses."
        ),
        figure(
            "11.png",
            "<b>Modifier la composante</b> : mêmes champs qu'à la création.",
            largeur=0.72,
        ),
        encadre(
            "rule-b",
            "Ce qui ne se supprime jamais",
            "Activités, engagements, dépenses et valeurs d'indicateurs ne sont jamais effacés "
            "physiquement. Une écriture validée ne se réécrit pas non plus : elle s'annule avec un "
            "motif, puis se ressaisit. Le journal garde tout.",
        ),
    ]


# --------------------------------------------------------------------------
# 8. La fiche d'une activité
# --------------------------------------------------------------------------


def ch_fiche_activite(avec_saisie: bool) -> list:
    blocs = [
        titre_chapitre(
            "Chapitre 8",
            "La fiche d'une activité",
            "C'est l'écran de travail : le budget de l'activité, ses lignes, les étapes de chacune, "
            "et les écritures rattachées.",
        ),
        figure(
            "15.png",
            "Fiche de l'activité 1.2.1. Le budget d'une activité découpée en lignes est porté par ses lignes, pas par elle.",
            cadres=[
                Cadre(0.190, 0.380, 0.800, 0.170, "bleu"),
                Cadre(0.845, 0.608, 0.140, 0.040),
                Cadre(0.190, 0.665, 0.800, 0.330, "vert"),
            ],
            pins=[Pin(0.206, 0.398, 1), Pin(0.860, 0.620, 2), Pin(0.206, 0.682, 3)],
            reperes=[
                "<b>Exécution budgétaire</b> de l'activité : notifié, engagé, dépensé. La mention à droite rappelle si le budget est porté par l'activité ou par ses lignes.",
                "<b>Ajouter une ligne d'activité</b> — une nouvelle ligne du PTBA sous cette activité.",
                "<b>Les lignes</b> : chacune avec son statut, ses étapes, sa dotation et ses écritures.",
            ],
        ),
        figure(
            "19.png",
            "Le bloc d'une ligne d'activité, en détail.",
            cadres=[
                Cadre(0.025, 0.440, 0.300, 0.120, "bleu"),
                Cadre(0.705, 0.580, 0.290, 0.095),
                Cadre(0.025, 0.730, 0.955, 0.215, "vert"),
            ],
            pins=[Pin(0.042, 0.462, 1), Pin(0.722, 0.600, 2), Pin(0.042, 0.752, 3)],
            reperes=[
                "<b>Étapes</b> : le découpage de la ligne. « non structurée » signifie qu'aucune étape n'a encore été posée.",
                "<b>Notifier une dotation</b> et <b>Saisir un engagement</b> : les deux actions budgétaires de la ligne.",
                "<b>Les écritures</b> rattachées, avec leur statut (Brouillon, Validé, Annulé) et les actions possibles.",
            ],
        ),
        h3("Les étapes, et la progression"),
        p(
            "Une ligne d'activité se découpe en étapes (« Expression des besoins », « Lancement de "
            "la consultation », « Réception »…). Dépliez <b>Étapes</b> pour les cocher au fur et à "
            "mesure. La progression de la ligne est la moyenne de ses étapes ; celle de l'activité "
            "est la moyenne de ses lignes. Rien ne se saisit directement en pourcentage."
        ),
        encadre(
            "info",
            "Modèles d'étapes",
            "Plutôt que de recréer le même découpage à chaque ligne, appliquez un <b>modèle "
            "d'étapes</b> (Acquisition, Atelier ou formation, Opération de collecte…). Le modèle "
            "copie ses étapes dans la ligne ; le modifier ensuite ne touche pas aux lignes déjà "
            "structurées.",
        ),
    ]
    if avec_saisie:
        blocs += [
            h3("Ajouter une ligne d'activité"),
            figure(
                "17.png",
                "Une ligne porte un libellé et, facultativement, une date de début et une échéance. L'échéance alimente les alertes de retard.",
                largeur=0.80,
            ),
        ]
    return blocs


# --------------------------------------------------------------------------
# 9. Dotations
# --------------------------------------------------------------------------


def ch_dotations(peut_reviser: bool) -> list:
    blocs = [
        titre_chapitre(
            "Chapitre 9",
            "Notifier et réviser une dotation",
            "La dotation est le budget notifié d'une ligne pour un exercice. C'est elle qui plafonne "
            "les engagements : sans dotation, aucun engagement ne peut être validé.",
        ),
        h3("Notifier une dotation"),
        etapes([
            "Ouvrez la fiche de l'activité, puis repérez la ligne concernée.",
            "Cliquez sur <b>Notifier une dotation</b>.",
            "Vérifiez l'<b>exercice</b> et saisissez le <b>montant notifié</b>, en FCFA entiers.",
            "Dépliez <b>Répartition trimestrielle</b> si vous connaissez le calendrier : il alimente la trajectoire prévue du décaissement.",
            "Dépliez <b>Référence COPIL</b> pour conserver le montant arbitré par le comité de pilotage.",
        ]),
        figure(
            "16.png",
            "<b>Notifier une dotation</b>, sections optionnelles repliées.",
            cadres=[Cadre(0.330, 0.545, 0.340, 0.050), Cadre(0.330, 0.620, 0.340, 0.050)],
            pins=[Pin(0.346, 0.560, 1), Pin(0.346, 0.635, 2)],
            reperes=["La répartition trimestrielle.", "La référence COPIL."],
            largeur=0.80,
        ),
        figure(
            "20.png",
            "Répartition trimestrielle dépliée : quatre montants, TRIM 1 à TRIM 4.",
            cadres=[Cadre(0.240, 0.500, 0.440, 0.140, "bleu")],
            largeur=0.72,
        ),
        encadre(
            "rule-b",
            "Le plafond est le montant notifié, jamais le COPIL",
            "La référence COPIL est affichée à côté du notifié, pour information. Elle n'entre dans "
            "aucun calcul et ne plafonne rien. C'est le montant notifié, et lui seul, que la "
            "validation d'un engagement contrôle.",
        ),
    ]
    if peut_reviser:
        blocs += [
            h3("Réviser une dotation"),
            p(
                "Le montant notifié ne se réécrit pas en silence : il se <b>révise</b>, avec un motif "
                "obligatoire. L'ancien montant, le nouveau et le motif restent au journal."
            ),
            figure(
                "23.png",
                "<b>Réviser la dotation</b> : nouveau montant, motif, et répartition trimestrielle.",
                cadres=[
                    Cadre(0.262, 0.270, 0.475, 0.070),
                    Cadre(0.262, 0.385, 0.475, 0.145, "bleu"),
                    Cadre(0.262, 0.545, 0.475, 0.200, "vert"),
                ],
                pins=[Pin(0.278, 0.288, 1), Pin(0.278, 0.402, 2), Pin(0.278, 0.562, 3)],
                reperes=[
                    "Le <b>nouveau montant notifié</b>. Il ne peut pas descendre sous ce qui est déjà engagé et validé sur la ligne.",
                    "Le <b>motif</b>, obligatoire. C'est lui qui rend la révision contrôlable.",
                    "La <b>répartition trimestrielle</b>. Laissée vide, celle en place est conservée ; dès qu'un trimestre est saisi, les quatre sont remplacés. Le total réparti et l'écart au notifié s'affichent à la saisie.",
                ],
                largeur=0.86,
            ),
            encadre(
                "warn",
                "Avant de relever une dotation",
                "Un dépassement signifie que la comptabilité a engagé au-delà du budget notifié, ou "
                "qu'une écriture pointe sur la mauvaise ligne. Regardez les écritures concernées "
                "avant d'augmenter le plafond pour les faire passer.",
            ),
        ]
    else:
        blocs.append(
            encadre(
                "warn",
                "Réviser n'est pas de votre ressort",
                "Changer un montant notifié est réservé au responsable suivi-évaluation et au "
                "coordonnateur. Si une ligne est à l'étroit, signalez-la : ne contournez pas le "
                "plafond en saisissant ailleurs.",
            )
        )
    return blocs


# --------------------------------------------------------------------------
# 10. Engagements et dépenses
# --------------------------------------------------------------------------


def ch_engagements(validation_directe: bool) -> list:
    bandeau = (
        "Un bandeau bleu vous rappelle que <b>votre engagement sera validé dès l'enregistrement</b>, "
        "après contrôle du plafond : vous validez vos propres écritures."
        if validation_directe
        else
        "Votre engagement arrive <b>en brouillon</b>. Il comptera dans l'« Engagé » une fois validé "
        "par une autre personne."
    )
    return [
        titre_chapitre(
            "Chapitre 10",
            "Saisir un engagement, saisir une dépense",
            "Un engagement se rattache à une ligne dotée ; une dépense se rattache à un engagement "
            "validé. L'ordre n'est jamais inversable.",
        ),
        h3("Saisir un engagement"),
        etapes([
            "Sur la fiche de l'activité, repérez la ligne, puis cliquez sur <b>Saisir un engagement</b>.",
            "Vérifiez l'<b>exercice</b> : la date d'engagement doit tomber dedans.",
            "Choisissez la <b>nature</b> (salaire, atelier, travaux, frais de mission…).",
            "Saisissez le <b>montant</b> en FCFA entiers et la <b>date d'engagement</b>.",
            "La <b>référence marché</b> est facultative. Renseignée, c'est par elle que les dépenses se rattacheront à l'import.",
        ]),
        figure(
            "18.png",
            "<b>Saisir un engagement</b>. " + bandeau,
            cadres=[Cadre(0.340, 0.182, 0.320, 0.072, "bleu")],
            pins=[Pin(0.356, 0.198, 1)],
            reperes=["Le bandeau qui annonce ce que deviendra l'écriture à l'enregistrement."],
            largeur=0.86,
        ),
        encadre(
            "rule-b",
            "Le plafond est contrôlé au serveur",
            "La somme des engagements validés de la ligne, plus le vôtre, ne peut pas dépasser la "
            "dotation notifiée de l'exercice. Le contrôle est fait sous verrou, au moment de la "
            "validation : deux personnes qui valident en même temps ne peuvent pas franchir le "
            "plafond ensemble.",
        ),
        h3("Saisir une dépense"),
        p(
            "Une dépense se saisit <b>depuis l'engagement</b> qu'elle paie : repérez-le sur la fiche "
            "de l'activité, puis <b>Saisir une dépense</b>. Le total des dépenses validées ne peut "
            "pas dépasser le montant de l'engagement, et l'engagement doit lui-même être validé."
        ),
        figure(
            "24.png",
            "<b>Saisir une dépense</b> : montant, date de paiement, et référence de paiement facultative.",
            largeur=0.72,
        ),
        figure(
            "22.png",
            "Une ligne et ses écritures : trois dotations (2026, et 2024-2025 reconstituées depuis la comptabilité), puis les engagements validés.",
            cadres=[Cadre(0.190, 0.265, 0.800, 0.200, "bleu")],
            pins=[Pin(0.206, 0.282, 1)],
            reperes=[
                "Les dotations de la ligne, un exercice par ligne, avec leur commentaire de révision.",
            ],
        ),
    ]


# --------------------------------------------------------------------------
# 11. Valider les écritures
# --------------------------------------------------------------------------


def ch_validation(peut_corriger: bool) -> list:
    blocs = [
        titre_chapitre(
            "Chapitre 11",
            "Valider les écritures",
            "Une écriture en brouillon ne compte nulle part : ni dans l'engagé, ni dans le dépensé, "
            "ni dans les taux. La validation est ce qui la fait exister.",
        ),
        figure(
            "25.png",
            "<b>Budget → Écritures à valider</b>. Chaque ligne annonce d'avance ce que la validation en fera.",
            cadres=[
                Cadre(0.826, 0.248, 0.160, 0.046, "bleu"),
                Cadre(0.812, 0.325, 0.180, 0.660),
                Cadre(0.152, 0.325, 0.022, 0.050, "vert"),
            ],
            pins=[Pin(0.842, 0.264, 1), Pin(0.828, 0.345, 2), Pin(0.160, 0.345, 3)],
            reperes=[
                "Les deux onglets, <b>Engagements</b> et <b>Dépenses</b>, avec le nombre en attente.",
                "La colonne <b>Validation</b> : « Prête », ou le motif précis du refus à venir — plafond dépassé, dotation absente, écriture que vous avez saisie vous-même.",
                "La case d'en-tête sélectionne <b>les seules lignes prêtes</b>. Les lignes bloquées ne sont pas cochables.",
            ],
        ),
        etapes([
            "Ouvrez <b>Budget</b> ; les écritures en attente sont en haut de l'écran.",
            "Lisez la colonne <b>Validation</b> : elle vous dit sans essayer ce qui passera et ce qui ne passera pas.",
            "Cochez les lignes, ou la case d'en-tête pour prendre toutes celles qui sont prêtes.",
            "Cliquez sur <b>Valider la sélection</b>. Un récapitulatif indique le nombre validé et, le cas échéant, les refus avec leur motif.",
        ]),
        encadre(
            "rule-b",
            "On ne valide pas sa propre écriture",
            "Le serveur refuse qu'une personne valide ce qu'elle a saisi, quelles que soient ses "
            "permissions. Seul le responsable suivi-évaluation y échappe, par une décision explicite "
            "du projet. Un import fait par l'administrateur devra donc être validé par quelqu'un "
            "d'autre.",
        ),
        encadre(
            "info",
            "Au-delà de 500 écritures",
            "L'écran affiche les 500 plus anciennes. Validez-les, les suivantes apparaissent. Après "
            "un import d'historique, prévoyez plusieurs passages.",
        ),
    ]
    if peut_corriger:
        blocs += [
            h3("Corriger une écriture déjà validée"),
            p(
                "Une écriture validée ne se modifie pas. Elle s'<b>annule pour correction</b>, avec un "
                "motif, puis se ressaisit. Le lien <b>Annuler pour corriger</b> figure en bout de "
                "l'écriture, sur la fiche de l'activité. L'écriture annulée reste visible et "
                "journalisée ; elle ne compte plus dans les totaux."
            ),
            encadre(
                "warn",
                "Ce droit est restreint",
                "Annuler une écriture validée et réviser une dotation sont réservés au responsable "
                "suivi-évaluation et au coordonnateur : ce sont des décisions budgétaires, pas des "
                "corrections de saisie.",
            ),
        ]
    return blocs


# --------------------------------------------------------------------------
# 12. Imports budgétaires
# --------------------------------------------------------------------------


def ch_imports_budget() -> list:
    return [
        titre_chapitre(
            "Chapitre 12",
            "Importer des engagements et des dépenses",
            "Quand la comptabilité produit un extrait, il n'y a pas à le ressaisir. L'import lit le "
            "fichier, annonce ligne par ligne ce qu'il va faire, et n'écrit qu'après votre "
            "confirmation.",
        ),
        figure(
            "26.png",
            "<b>Importer des engagements</b>. Partez toujours du modèle : il porte les colonnes attendues, les listes de valeurs et une feuille d'instructions.",
            cadres=[Cadre(0.215, 0.425, 0.565, 0.085, "bleu")],
            pins=[Pin(0.232, 0.442, 1)],
            reperes=["<b>Télécharger le modèle Excel</b> — il reprend exactement les colonnes de l'extrait de la comptabilité."],
            largeur=0.86,
        ),
        h3("Comment l'import lit votre fichier"),
        tableau(
            ["Colonne", "Ce qu'elle doit contenir"],
            [
                ["Code", "Le code comptable à cinq chiffres de la ligne (ex. 41116). Il suffit à rattacher l'écriture."],
                ["Ligne", "Le libellé de la ligne tel que l'écrit la comptabilité. Il ne sert qu'à départager deux lignes d'un même code."],
                ["Oppération", "L'objet de l'écriture. Sans référence de marché, c'est la seule chose qui la décrit."],
                ["Nature, Montant, Date d'engagement", "Obligatoires. Montant en FCFA entiers."],
                ["Dépense : Montant, Date de dépense", "<b>La dépense qui a soldé l'engagement</b>, sur la même ligne. Les deux vont ensemble : un montant sans date est une ligne à corriger."],
                ["Référence de paiement", "Facultative. N° de chèque ou de virement. Un même paiement peut solder plusieurs engagements."],
            ],
        ),
        encadre_liste("info", "Ce que l'import fait tout seul", [
            "<b>La dépense d'une ligne déjà importée</b> est rattachée à l'engagement en place : recharger un extrait enrichi des paiements n'oblige pas à tout ressaisir.",
            "<b>Un décaissement sans engagement préalable</b> (colonne « Montant » à 0, fréquent sur les cotisations sociales) crée un engagement de régularisation du montant exactement payé — une dépense se rattache toujours à un engagement.",
            "<b>Les annulations en négatif</b> sont appariées à la ligne positive qu'elles effacent : les deux sont écartées, au statut « neutralisée ».",
            "<b>Les doublons</b> d'un même fichier sont repérés. Mais trois écritures rigoureusement identiques le même jour restent trois écritures : c'est fréquent sur les droits de timbre.",
            "<b>Un ré-import</b> du même fichier n'ajoute rien : les lignes déjà présentes sont reconnues.",
            "<b>Un code inconnu</b> est refusé et listé, jamais rattaché à la ligne la plus ressemblante.",
        ]),
        encadre(
            "warn",
            "Une dépense payée l'année suivante",
            "Engagé en décembre, payé en janvier : la dépense est rattachée quand même, avec un "
            "avertissement. Elle compte dans le dépensé de l'exercice, mais ne figure pas dans le "
            "décaissement mois par mois de cet exercice-là.",
        ),
        encadre(
            "warn",
            "Les lignes qui dépassent entrent quand même",
            "Au-delà du plafond, ou sans dotation notifiée, l'écriture est créée <b>en brouillon</b> "
            "avec un avertissement, au lieu d'être refusée. Vous retrouvez ces lignes dans "
            "« Écritures à valider », avec le motif en regard.",
        ),
        h3("Importer des dépenses seules"),
        p(
            "L'import « Dépenses » reste utile quand un fichier ne porte que des paiements, sans "
            "les engagements : chaque dépense s'y rattache alors par la référence de son "
            "engagement. Quand l'extrait porte les deux, l'import « Engagements » suffit."
        ),
        figure(
            "27.png",
            "<b>Importer des dépenses</b> : chaque dépense se rattache à son engagement par la référence. Importez donc les engagements d'abord.",
            largeur=0.86,
        ),
        etapes([
            "Téléchargez le modèle et remplissez-le, ou collez-y votre extrait.",
            "Déposez le fichier, puis <b>Analyser le fichier</b>.",
            "Lisez l'aperçu : à créer, déjà présentes, doublons, neutralisées, erreurs — ligne par ligne, avec le motif.",
            "Confirmez. Rien n'est écrit tant que vous ne confirmez pas.",
        ]),
    ]


# --------------------------------------------------------------------------
# 13. Budget et exécution
# --------------------------------------------------------------------------


def ch_budget_execution(avec_journal: bool) -> list:
    blocs = [
        titre_chapitre(
            "Chapitre 13",
            "Budget et exécution",
            "Deux écrans de lecture : <b>Budget</b> pour l'argent, <b>Exécution</b> pour le "
            "croisement du physique et du financier.",
        ),
        figure(
            "28.png",
            "<b>Budget</b> : exécution pluriannuelle, puis synthèse par composante.",
        ),
        figure(
            "29.png",
            "Décaissement cumulé et activités les moins exécutées — le point de départ d'une relance.",
            largeur=0.92,
        ),
        figure(
            "31.png",
            "<b>Exécution</b> : lignes réalisées, avancement moyen des étapes, taux d'engagement et exécution financière, filtrables par composante, activité et ligne.",
            cadres=[Cadre(0.150, 0.275, 0.845, 0.060, "bleu")],
            pins=[Pin(0.166, 0.292, 1)],
            reperes=["Les filtres : exercice, période, composante, activité, ligne."],
        ),
    ]
    if avec_journal:
        blocs += [
            h3("Le journal des écritures budgétaires"),
            p(
                "En bas de l'écran <b>Budget</b>, le journal retrace qui a saisi, modifié ou validé "
                "chaque dotation, chaque engagement et chaque dépense, avec l'état avant et après. "
                "C'est la contrepartie des dérogations accordées sur la séparation saisie / "
                "validation : tout est traçable."
            ),
            figure(
                "30.png",
                "Le journal des écritures budgétaires, filtrable par type d'écriture et par période. <b>Détail</b> ouvre l'état avant et après.",
                largeur=0.92,
            ),
        ]
    return blocs


# --------------------------------------------------------------------------
# 14. Indicateurs
# --------------------------------------------------------------------------


def ch_indicateurs_lecture() -> list:
    return [
        titre_chapitre(
            "Chapitre 14",
            "Les indicateurs de performance",
            "Le cadre de résultats du projet : les indicateurs d'objectif de développement (IOD) et "
            "les indicateurs de résultat intermédiaire (IRI), leur référence, leur cible et leur "
            "valeur du moment.",
        ),
        figure(
            "32.png",
            "<b>Vue d'ensemble</b> : la position de chaque indicateur entre sa référence (0 %) et sa cible (100 %), toutes unités confondues.",
            cadres=[Cadre(0.150, 0.232, 0.520, 0.055)],
            pins=[Pin(0.166, 0.248, 1)],
            reperes=["Filtres : type d'indicateur, place dans le cadre de résultats, structure responsable."],
        ),
        figure(
            "33.png",
            "Le tableau, groupé par objectif général puis par composante. Le crayon à côté de la valeur actuelle ouvre la saisie rapide.",
            cadres=[Cadre(0.555, 0.055, 0.420, 0.120, "bleu")],
            pins=[Pin(0.570, 0.072, 1)],
            reperes=["Référence, valeur actuelle, cible, et taux d'atteinte. Au-delà de 100 %, la barre passe au vert."],
        ),
        encadre(
            "info",
            "Taux d'atteinte",
            "Il rapporte le chemin parcouru depuis la référence à celui qui mène à la cible. Un "
            "indicateur à 871 % n'est pas une erreur : la cible a été dépassée très largement — "
            "souvent le signe d'une cible à revoir.",
        ),
    ]


def ch_indicateurs_saisie() -> list:
    return [
        titre_chapitre(
            "Chapitre 15",
            "Renseigner la valeur d'un indicateur",
            "Deux façons de saisir, selon ce que vous avez sous la main : la valeur totale, ou ce "
            "qui s'est ajouté depuis la dernière fois.",
        ),
        tableau(
            ["Mode", "Quand l'utiliser", "Ce que vous saisissez"],
            [
                ["<b>Ajustement</b>", "Vous connaissez ce qui s'est ajouté sur la période.", "Une quantité en plus (+5) ou en moins (−2,5)."],
                ["<b>Valeur absolue</b>", "Vous connaissez le total à date.", "La valeur totale (14,0)."],
            ],
        ),
        figure(
            "36.png",
            "<b>Saisir une valeur périodique</b>, mode Ajustement. La période est la date à laquelle la valeur se rapporte, pas la date de saisie.",
            cadres=[
                Cadre(0.330, 0.185, 0.340, 0.050, "bleu"),
                Cadre(0.330, 0.555, 0.340, 0.155, "vert"),
            ],
            pins=[Pin(0.346, 0.200, 1), Pin(0.346, 0.572, 2)],
            reperes=[
                "Le choix du mode.",
                "La <b>pièce justificative</b> : rapport, tableau de collecte, note. Facultative, mais c'est elle qui rend la valeur défendable.",
            ],
            largeur=0.86,
        ),
        figure(
            "37.png",
            "Les <b>désagrégations</b> : dimension (sexe), modalité (femmes), valeur. Autant de lignes que nécessaire.",
            cadres=[Cadre(0.330, 0.715, 0.345, 0.075)],
            largeur=0.86,
        ),
        h3("La saisie rapide, depuis le tableau"),
        p(
            "Le crayon affiché à côté de la valeur actuelle, dans le tableau des indicateurs, ouvre "
            "une saisie allégée sans quitter la liste : mode, valeur, période, commentaire, pièce "
            "jointe."
        ),
        figure("43.png", "Saisie rapide en mode Ajustement.", largeur=0.56),
        figure("44.png", "Saisie rapide en mode Valeur absolue.", largeur=0.46),
        h3("La fiche d'un indicateur"),
        figure(
            "39.png",
            "Évolution, accès des sectoriels, et série historique. Chaque valeur porte son auteur, son statut et son commentaire.",
            cadres=[Cadre(0.180, 0.855, 0.800, 0.110, "bleu")],
            pins=[Pin(0.196, 0.872, 1)],
            reperes=["La série historique : date, valeur, qui l'a validée, et le commentaire de saisie."],
        ),
        encadre(
            "rule-b",
            "On ne valide pas sa propre valeur",
            "Comme au budget, le serveur refuse qu'une personne valide la valeur qu'elle a saisie ou "
            "corrigée. Seul le responsable suivi-évaluation y échappe, par décision du projet.",
        ),
    ]


def ch_indicateurs_definition() -> list:
    return [
        titre_chapitre(
            "Chapitre 16",
            "Définir et confier un indicateur",
            "Définir un indicateur, c'est fixer ce qu'il mesure, d'où il part et où il doit aller. "
            "Les valeurs viendront ensuite.",
        ),
        etapes([
            "Depuis <b>Indicateurs de performance</b>, cliquez sur <b>Définir un indicateur</b>.",
            "Donnez le <b>code</b> et le <b>type</b> : IOD (objectif de développement) ou IRI (résultat intermédiaire).",
            "Rédigez le <b>libellé</b> et, si besoin, une <b>précision</b> méthodologique.",
            "Choisissez le <b>rattachement</b> : l'objectif général, ou une composante.",
            "Indiquez l'<b>unité</b> et le <b>sens</b> (croissant ou décroissant).",
            "Saisissez la <b>valeur de référence</b> et sa date, la <b>cible</b> et sa date, et la <b>fréquence</b> de mesure.",
            "Renseignez la <b>source</b> : l'enquête ou le dispositif d'où la valeur viendra.",
        ]),
        figure("34.png", "<b>Définir un indicateur</b> — première partie.", largeur=0.80),
        figure("35.png", "Seconde partie : référence, objectif intermédiaire, cible, fréquence et source.", largeur=0.80),
        encadre(
            "info",
            "Sens décroissant",
            "Pour un indicateur qui doit baisser (un délai, un taux d'erreur), choisissez "
            "<b>Décroissant</b> : le taux d'atteinte est alors calculé dans le bon sens.",
        ),
        h3("Confier un indicateur à un sectoriel"),
        p(
            "Un correspondant sectoriel n'a pas accès au module Indicateurs dans son ensemble. "
            "L'invitation lui ouvre <b>un seul indicateur</b>, en consultation et en saisie, sans "
            "lui accorder les permissions globales du module."
        ),
        figure(
            "40.png",
            "<b>Inviter un sectoriel</b>, depuis la section Accès de la fiche de l'indicateur.",
            largeur=0.86,
        ),
        h3("Modifier un indicateur"),
        figure("41.png", "<b>Modifier</b> : les mêmes champs qu'à la définition.", largeur=0.78),
        figure(
            "42.png",
            "La case <b>Indicateur actif</b> le retire du cadre de résultats sans l'effacer ni perdre ses valeurs.",
            largeur=0.78,
        ),
    ]


# --------------------------------------------------------------------------
# 17. Parties prenantes
# --------------------------------------------------------------------------


def ch_parties_prenantes() -> list:
    return [
        titre_chapitre(
            "Chapitre 17",
            "Les parties prenantes",
            "Les structures du projet, leurs points focaux, et le reporting trimestriel qu'elles "
            "doivent transmettre.",
        ),
        figure(
            "49.png",
            "<b>Parties prenantes</b> : les structures, leur type, leur point focal, et l'état du reporting du trimestre.",
            cadres=[
                Cadre(0.172, 0.268, 0.208, 0.050, "bleu"),
                Cadre(0.390, 0.268, 0.180, 0.050),
                Cadre(0.780, 0.268, 0.210, 0.050, "vert"),
            ],
            pins=[Pin(0.188, 0.284, 1), Pin(0.406, 0.284, 2), Pin(0.796, 0.284, 3)],
            reperes=[
                "<b>Rapport PDF</b> et <b>Exporter (Excel)</b> : l'état du reporting, prêt à diffuser.",
                "<b>Relancer les retardataires</b> : un courriel aux structures en retard, en un clic.",
                "<b>Ajouter une structure</b> et <b>Importer des points focaux</b> depuis un classeur.",
            ],
        ),
        h3("La fiche d'une structure"),
        figure(
            "53.png",
            "Points focaux, reporting trimestriel, activités pilotées et indicateurs dont la structure est responsable.",
            cadres=[
                Cadre(0.180, 0.405, 0.800, 0.195, "bleu"),
                Cadre(0.180, 0.675, 0.800, 0.075, "vert"),
            ],
            pins=[Pin(0.196, 0.422, 1), Pin(0.196, 0.692, 2)],
            reperes=[
                "Les <b>points focaux</b>. <b>Lier un compte</b> rattache le point focal à un compte SISEP : c'est ce lien qui lui donne accès à ses activités.",
                "Le <b>reporting trimestriel</b> : échéance, statut, et <b>Transmettre</b>.",
            ],
        ),
        h3("Ajouter une structure, importer des points focaux"),
        figure(
            "51.png",
            "<b>Ajouter une structure</b> : sigle, type, dénomination. L'adresse e-mail sert aux alertes de reporting.",
            largeur=0.80,
        ),
        figure(
            "50.png",
            "<b>Importer des points focaux</b> : même principe que les imports budgétaires — modèle, aperçu, confirmation.",
            largeur=0.80,
        ),
        encadre(
            "info",
            "Mettre à jour plutôt qu'ignorer",
            "La case <b>Mettre à jour les enregistrements déjà présents</b> remplace les "
            "coordonnées connues par celles du fichier. Décochée, les lignes déjà présentes sont "
            "simplement ignorées. Dans les deux cas, une cellule vide ne remplace jamais une valeur "
            "connue.",
        ),
    ]


# --------------------------------------------------------------------------
# 18. Ressources humaines
# --------------------------------------------------------------------------


def ch_rh() -> list:
    return [
        titre_chapitre(
            "Chapitre 18",
            "Ressources humaines",
            "Le personnel technique de l'UGP, ses contrats, et les effectifs d'enquêteurs mobilisés "
            "par opération. Aucune information salariale n'est stockée dans SISEP.",
        ),
        figure(
            "54.png",
            "<b>Ressources humaines</b>, onglet Personnel technique. Le bandeau ambre annonce les contrats qui arrivent à échéance dans les 90 jours.",
            cadres=[
                Cadre(0.180, 0.300, 0.270, 0.055, "bleu"),
                Cadre(0.180, 0.395, 0.800, 0.195),
            ],
            pins=[Pin(0.196, 0.316, 1), Pin(0.196, 0.412, 2)],
            reperes=[
                "Les trois onglets : <b>Personnel technique</b>, <b>Enquêteurs</b>, <b>Tableau de bord</b>.",
                "Les contrats proches de l'échéance — à renouveler avant qu'ils n'expirent.",
            ],
        ),
        h3("Ajouter et modifier un agent"),
        figure(
            "56.png",
            "<b>Nouvel agent</b> : identité, profil (ISE, ITS, AS…), fonction, opération de rattachement et contrat.",
            largeur=0.84,
        ),
        encadre(
            "info",
            "Opération de rattachement",
            "C'est la ligne du PTBA sur laquelle l'agent travaille. Elle alimente la lecture par "
            "opération, et le rapprochement avec le budget de la ligne.",
        ),
        h3("Les contrats"),
        p(
            "Le lien <b>Contrats</b>, en bout de ligne, ouvre l'historique contractuel de l'agent. "
            "Un renouvellement n'écrase pas le contrat précédent : il s'y ajoute."
        ),
        figure("57.png", "L'historique des contrats d'un agent.", largeur=0.56),
        figure(
            "58.png",
            "<b>Nouveau contrat (renouvellement)</b>. Au PHASAOC, tout le personnel technique est sous contrat de prestation : le type est pré-rempli.",
            largeur=0.56,
        ),
        h3("Le tableau de bord RH"),
        figure(
            "60.png",
            "Effectifs, contrats en cours, enquêteurs mobilisés et emplois créés, puis la répartition par profil.",
            largeur=0.92,
        ),
        figure(
            "61.png",
            "Répartition par spécialité, effectifs d'enquêteurs par opération, et répartition par sexe.",
            largeur=0.92,
        ),
        encadre(
            "info",
            "Importer plutôt que ressaisir",
            "<b>Importer (Excel)</b> charge l'état mensuel du personnel. Le rapprochement se fait "
            "sur prénom et nom : un agent déjà connu est mis à jour, jamais dupliqué, et un agent "
            "absent du fichier n'est jamais supprimé.",
        ),
    ]


# --------------------------------------------------------------------------
# 19. Projets et documents
# --------------------------------------------------------------------------


def ch_projets() -> list:
    return [
        titre_chapitre(
            "Chapitre 19",
            "Projets transverses",
            "Tout ce qui se pilote mais ne figure pas au PTBA : chantiers internes, travaux "
            "transverses, suivis ponctuels. Avec leurs activités, leurs tâches et leurs échéances.",
        ),
        figure(
            "45.png",
            "L'écran <b>Projets</b> : compteurs, répartitions, puis la liste filtrable.",
            cadres=[Cadre(0.745, 0.155, 0.245, 0.055, "bleu")],
            pins=[Pin(0.760, 0.172, 1)],
            reperes=["Exports <b>Excel</b> et <b>PDF</b>, et <b>Nouveau projet</b>."],
        ),
        figure(
            "46.png",
            "<b>Nouveau projet</b> : un projet peut être indépendant du PTBA, ou rattaché à une composante ou une sous-composante.",
            largeur=0.84,
        ),
        encadre(
            "info",
            "Trois vues",
            "La liste se présente en <b>Cartes KPI</b>, en <b>Tableau</b> ou en <b>Kanban</b>, selon "
            "que vous suivez des chiffres, des échéances ou un flux de travail.",
        ),
    ]


def ch_documents() -> list:
    return [
        titre_chapitre(
            "Chapitre 20",
            "La bibliothèque de documents",
            "Les documents de cadrage du projet et les pièces rattachées à une composante : "
            "rapports, manuels de procédures, comptes rendus.",
        ),
        figure(
            "47.png",
            "<b>Documents</b> : filtres par niveau de rattachement, type, format et période de dépôt.",
            cadres=[Cadre(0.192, 0.300, 0.790, 0.130, "bleu")],
            pins=[Pin(0.208, 0.318, 1)],
            reperes=["Les filtres, et la recherche par intitulé ou nom de fichier."],
        ),
        figure(
            "48.png",
            "<b>Déposer un document</b> : rattachement, type, intitulé, et surtout la <b>visibilité</b>.",
            cadres=[Cadre(0.330, 0.525, 0.340, 0.075)],
            pins=[Pin(0.346, 0.542, 1)],
            reperes=[
                "La <b>visibilité</b> décide qui verra la pièce : tous les comptes, ou un cercle restreint. 50 Mo au plus par fichier.",
            ],
            largeur=0.86,
        ),
    ]


# --------------------------------------------------------------------------
# 21. Administration
# --------------------------------------------------------------------------


def ch_administration() -> list:
    return [
        titre_chapitre(
            "Chapitre 21",
            "Administration",
            "Les référentiels de la plateforme, les comptes, les rôles et le journal. Sept onglets, "
            "réservés aux comptes qui en ont le droit.",
        ),
        figure(
            "62.png",
            "L'écran <b>Administration</b> et ses onglets.",
            cadres=[Cadre(0.178, 0.315, 0.810, 0.085, "bleu")],
            pins=[Pin(0.194, 0.332, 1)],
            reperes=[
                "Référentiel des indicateurs · Modèles d'étapes · Parties prenantes · Comptes utilisateurs · Rôles et permissions · Journal d'activité · Paramètres.",
            ],
        ),
        h3("Comptes utilisateurs"),
        figure(
            "68.png",
            "<b>Comptes utilisateurs</b> : nom, adresse, structure, rôles, statut et dernière connexion.",
            cadres=[Cadre(0.830, 0.480, 0.160, 0.055, "bleu"), Cadre(0.895, 0.745, 0.095, 0.220)],
            pins=[Pin(0.845, 0.496, 1), Pin(0.906, 0.762, 2)],
            reperes=[
                "<b>Ajouter un compte</b>, et <b>Exporter</b> la liste.",
                "Par compte : modifier, désactiver, supprimer. Désactiver vaut mieux que supprimer — l'historique reste lisible.",
            ],
        ),
        figure(
            "69.png",
            "<b>Ajouter un compte</b> : identité, adresse, structure, rôle et portée du rôle.",
            cadres=[Cadre(0.265, 0.620, 0.480, 0.070, "vert"), Cadre(0.265, 0.725, 0.480, 0.075)],
            pins=[Pin(0.281, 0.636, 1), Pin(0.281, 0.742, 2)],
            reperes=[
                "<b>Membre de l'équipe PHASAOC</b> : une simple étiquette pour reconnaître le personnel du projet. Elle n'ouvre aucun droit.",
                "Le <b>rôle</b> et sa <b>portée</b> : globale, ou limitée à une structure. C'est la portée qui restreint ce que la personne voit.",
            ],
            largeur=0.84,
        ),
        encadre(
            "warn",
            "Le mot de passe du premier accès",
            "SISEP génère un mot de passe temporaire à la création du compte et oblige la personne à "
            "le changer à sa première connexion. Ne communiquez jamais un mot de passe définitif à "
            "la place de l'utilisateur.",
        ),
        h3("Rôles et permissions"),
        figure(
            "70.png",
            "La matrice des droits : une ligne par permission, une colonne par rôle.",
            cadres=[Cadre(0.470, 0.510, 0.520, 0.075, "bleu")],
            pins=[Pin(0.486, 0.527, 1)],
            reperes=["Les six rôles du projet. L'interrupteur accorde ou retire la permission."],
        ),
        encadre(
            "rule-b",
            "Deux règles à ne pas défaire",
            "La séparation saisie / validation est une exigence de contrôle interne sur un projet "
            "financé par bailleur. Le responsable administratif et financier (RAF) ne doit jamais recevoir "
            "<b>budget.*.valider</b>, et le coordonnateur jamais <b>budget.*.saisir</b>. De même, "
            "<b>validation directe</b>, <b>réviser une dotation</b> et <b>corriger une écriture "
            "validée</b> ne s'accordent pas à l'administrateur : ce sont des décisions budgétaires.",
        ),
        h3("Modèles d'étapes"),
        figure(
            "63.png",
            "<b>Modèles d'étapes</b> : les découpages types appliqués aux lignes d'activité.",
            cadres=[Cadre(0.195, 0.600, 0.790, 0.195, "bleu")],
            pins=[Pin(0.211, 0.618, 1)],
            reperes=[
                "Un modèle, ses étapes dans l'ordre, et son état : au catalogue ou retiré. Le retirer ne touche pas aux activités déjà structurées.",
            ],
        ),
        figure(
            "65.png",
            "<b>Nouveau modèle d'étapes</b> : un libellé, et les étapes dans l'ordre.",
            largeur=0.70,
        ),
        h3("Référentiels et journal"),
        figure(
            "66.png",
            "<b>Parties prenantes</b> vues depuis l'administration : la même liste, en tableau.",
            largeur=0.92,
        ),
        figure(
            "71.png",
            "Le <b>journal d'activité</b> : qui a fait quoi, sur quelle entité, et quand. Filtrable par entité et par période, exportable.",
            largeur=0.92,
        ),
        encadre(
            "info",
            "Deux journaux, deux usages",
            "Le journal de l'administration couvre toute la plateforme. Celui du bas de l'écran "
            "<b>Budget</b> ne retient que les écritures budgétaires, avec l'état avant et après : "
            "c'est celui à ouvrir pour une question d'argent.",
        ),
    ]


# --------------------------------------------------------------------------
# 22. Point focal : avancement et reporting
# --------------------------------------------------------------------------


def ch_point_focal() -> list:
    return [
        titre_chapitre(
            "Chapitre 5",
            "Renseigner l'avancement de vos activités",
            "Votre travail dans SISEP tient en deux gestes : cocher les étapes au fur et à mesure, "
            "et transmettre le rapport de votre structure chaque trimestre.",
        ),
        h3("Ce que vous voyez"),
        p(
            "Votre compte est rattaché à une structure. SISEP ne vous montre que les activités dont "
            "cette structure est responsable — c'est la <b>portée</b> de votre rôle. Les autres "
            "existent, mais ne vous concernent pas."
        ),
        figure(
            "12.png",
            "L'arbre du PTBA. Dépliez jusqu'à vos lignes d'activité, puis ouvrez la fiche avec la flèche <b>→</b>.",
            cadres=[Cadre(0.880, 0.290, 0.030, 0.055)],
            pins=[Pin(0.893, 0.308, 1)],
            reperes=["La flèche ouvre la fiche de l'activité."],
        ),
        h3("Cocher les étapes"),
        etapes([
            "Ouvrez la fiche de l'activité, puis repérez votre ligne.",
            "Dépliez <b>Étapes</b>.",
            "Cochez les étapes achevées. La progression se recalcule aussitôt.",
            "Si la ligne n'est pas découpée (« non structurée »), appliquez un <b>modèle d'étapes</b> ou demandez à l'UGP de la structurer.",
        ]),
        figure(
            "19.png",
            "Le bloc d'une ligne d'activité. <b>Étapes</b> se déplie ; le reste de la ligne concerne le budget et ne vous est pas ouvert.",
            cadres=[Cadre(0.025, 0.440, 0.300, 0.120, "bleu")],
            pins=[Pin(0.042, 0.462, 1)],
            reperes=["<b>Étapes</b> — votre point d'entrée."],
        ),
        encadre(
            "info",
            "Pourquoi des étapes et pas un pourcentage",
            "Un pourcentage saisi à la main n'est vérifiable par personne. Une étape, si : elle est "
            "faite ou elle ne l'est pas. La progression d'une ligne est la moyenne de ses étapes, "
            "celle d'une activité la moyenne de ses lignes.",
        ),
        h3("Transmettre le rapport trimestriel"),
        p(
            "Chaque structure doit transmettre un rapport par trimestre. L'échéance figure sur la "
            "fiche de votre structure, dans la section <b>Reporting trimestriel</b> : cliquez sur "
            "<b>Transmettre</b> le moment venu."
        ),
        figure(
            "52.png",
            "La fiche d'une structure : le reporting trimestriel, son échéance et son statut.",
            cadres=[Cadre(0.180, 0.530, 0.800, 0.080, "vert")],
            pins=[Pin(0.196, 0.548, 1)],
            reperes=["Trimestre, échéance, statut, et le bouton <b>Transmettre</b>."],
        ),
        encadre(
            "warn",
            "Les relances sont automatiques",
            "Passé l'échéance, votre structure apparaît parmi les retardataires et reçoit une "
            "relance par courriel. Mieux vaut transmettre un rapport sobre à l'heure qu'un rapport "
            "complet en retard.",
        ),
    ]


# --------------------------------------------------------------------------
# 23. Exporter, et où trouver de l'aide
# --------------------------------------------------------------------------


def ch_exports() -> list:
    return [
        titre_chapitre(
            "Chapitre 22",
            "Exporter et diffuser",
            "Tout ce que SISEP affiche peut sortir de SISEP : en classeur pour retravailler, en "
            "image pour présenter, en PDF pour diffuser.",
        ),
        tableau(
            ["Bouton", "Où", "Ce que vous obtenez"],
            [
                ["<b>Exporter</b>", "Tableau de bord, Composantes, Budget, Exécution, Indicateurs, RH", "Un classeur Excel des données de l'écran, filtres compris."],
                ["<b>Revue à mi-parcours</b>", "Tableau de bord", "Le classeur de la revue, mis en forme."],
                ["<b>Image</b>", "Au-dessus de chaque graphique", "Le graphique en PNG, prêt à coller dans une présentation."],
                ["<b>Rapport PDF</b>", "Parties prenantes", "L'état du reporting trimestriel des structures."],
                ["<b>Excel</b> / <b>PDF</b>", "Projets", "La liste des projets transverses et leur avancement."],
            ],
        ),
        encadre(
            "info",
            "Les filtres suivent l'export",
            "Un export reprend l'exercice, la période et les filtres en cours. Vérifiez-les avant "
            "d'exporter : c'est la cause la plus fréquente d'un classeur « incomplet ».",
        ),
    ]


def ch_aide(role: str) -> list:
    return [
        titre_chapitre(
            "Chapitre 23",
            "Si quelque chose ne va pas",
            "Les situations qui reviennent le plus souvent, et ce qu'il faut en penser avant "
            "d'appeler à l'aide.",
        ),
        tableau(
            ["Ce que vous constatez", "Ce que c'est, le plus souvent"],
            [
                ["Un écran vide, ou des montants à zéro", "Un filtre d'exercice ou de période mal placé. Repassez sur « Exercice en cours » et « Toutes périodes »."],
                ["Une barre bien remplie mais « 0 % exécuté »", "Normal : la barre montre l'engagé, le taux ne compte que le dépensé. Survolez la barre pour le détail."],
                ["Un bouton dont parle ce manuel n'apparaît pas", "Votre rôle ne porte pas ce droit, ou l'activité est hors de votre portée."],
                ["« Aucune dotation n'a été notifiée pour cette cible »", "La ligne n'a pas de budget sur l'exercice. Il faut le notifier avant de valider un engagement."],
                ["« Le montant engagé atteindrait… au-delà de la dotation »", "Le plafond est atteint. Soit l'écriture vise la mauvaise ligne, soit la dotation doit être révisée."],
                ["« La personne qui a saisi l'engagement ne peut pas le valider »", "C'est la séparation saisie / validation. Une autre personne doit valider."],
                ["Un import qui refuse des lignes", "Lisez le motif en regard de chaque ligne dans l'aperçu : il dit exactement quoi corriger."],
            ],
        ),
        h3("À qui s'adresser"),
        liste([
            "<b>Un droit manquant, un compte à créer ou à réactiver</b> : l'administrateur de la plateforme.",
            "<b>Une dotation à notifier ou à réviser</b> : le responsable suivi-évaluation ou le coordonnateur.",
            "<b>Une écriture validée à corriger</b> : le responsable suivi-évaluation ou le coordonnateur.",
            "<b>Une ligne du PTBA manquante</b> : l'unité de gestion du projet.",
        ]),
        encadre(
            "ok",
            "Avant de signaler un problème",
            "Notez l'écran, l'exercice sélectionné, l'activité concernée et le message exact affiché. "
            "Avec ces quatre éléments, la plupart des incidents se règlent sans aller-retour.",
        ),
    ]
