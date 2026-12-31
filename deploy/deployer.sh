#!/usr/bin/env bash
#
# Déploiement de SISEP en production.
#
# Le script est idempotent : relancé après une mise à jour du code, il
# reconstruit les images, applique les migrations manquantes et redémarre.
# Il ne charge les données que si la base est vide, et ne lance JAMAIS le jeu
# de démonstration.
#
#   ./deploy/deployer.sh            # déploiement ou mise à jour
#   ./deploy/deployer.sh --donnees  # + rechargement des classeurs sources
#
# À lancer depuis la racine du dépôt, sur le serveur.

set -euo pipefail

cd "$(dirname "$0")/.."

COMPOSE="docker compose -f docker-compose.prod.yml"
RECHARGER_DONNEES=0
[ "${1:-}" = "--donnees" ] && RECHARGER_DONNEES=1

CLASSEURS="docs/SISEP_-_Système_d’Information_et_de_Suivi-Évaluation_du_PHASAOC"
PTBA="$CLASSEURS/PTBA-2026_Révisé-soumis-DG_17 mars 2026 - v19-05-26.xlsx"
CONTACTS="$CLASSEURS/PHASAOC -  Contacts des Points Focaux 2026.xlsx"
PERSONNEL="$CLASSEURS/Situation du personnel en 2026.xlsx"
# Le classeur porte les engagements et, depuis le 30/12/2026, les dépenses
# qui les soldent. Le plus récent fait foi : le nom change à chaque version
# livrée par la comptabilité, on prend donc le dernier par ordre naturel
# plutôt qu'un nom figé qu'il faudrait corriger ici à chaque fois.
ENGAGEMENTS=$(ls -1 "$CLASSEURS"/SISEP\ -\ Engagements*.xlsx 2>/dev/null | sort | tail -n 1 || true)

etape() { printf '\n\033[1;34m==> %s\033[0m\n' "$1"; }
echec() { printf '\n\033[1;31mERREUR : %s\033[0m\n' "$1" >&2; exit 1; }

# --- Vérifications préalables ---------------------------------------------
# Mieux vaut échouer ici, avant d'avoir rien construit, qu'au milieu d'une
# migration.
[ -f .env ] || echec "Fichier .env absent. Le créer depuis .env.prod.example et le remplir."

# Ce script ne met pas le code à jour : il construit ce qui est dans la copie
# de travail. Le `git pull` est une étape à part (§ 6 de
# docs/deploiement-production.md), et l'oublier donne un déploiement qui
# réussit sans rien changer — symptôme déroutant, puisque tout est vert.
# D'où ce rappel : on dit quelle révision on déploie, et on refuse de
# déployer une copie en retard sur son distant.
if command -v git >/dev/null 2>&1 && git rev-parse --git-dir >/dev/null 2>&1; then
    etape "Révision déployée"
    git log -1 --format='%h %ad %s' --date=short || true

    amont=$(git rev-parse --abbrev-ref '@{upstream}' 2>/dev/null || true)
    if [ -n "$amont" ]; then
        git fetch --quiet "${amont%%/*}" 2>/dev/null || true
        retard=$(git rev-list --count "HEAD..$amont" 2>/dev/null || echo 0)
        [ "$retard" = "0" ] || echec "La copie de travail est en retard de $retard commit(s) sur $amont : lancer « git pull --ff-only » avant de déployer, sinon ce script reconstruit l'ancien code."
    fi
fi

# Lit une valeur de .env sans exécuter le fichier. Le sourcer avec bash fait
# interpréter chaque ligne comme une commande : la première valeur contenant
# une espace (« SISEP — PHASAOC ») devient une commande inconnue et le
# script s'arrête. Docker Compose, lui, lit ce fichier comme des données ;
# on fait de même, guillemets englobants retirés comme il le fait.
valeur_env() {
    local ligne
    ligne=$(grep -E "^[[:space:]]*$1=" .env | tail -n 1) || true
    ligne=${ligne#*=}
    ligne=${ligne%$'\r'}
    if [[ ${#ligne} -ge 2 && ( $ligne == \"*\" || $ligne == \'*\' ) ]]; then
        ligne=${ligne:1:${#ligne}-2}
    fi
    printf '%s' "$ligne"
}

for variable in APP_SECRET MYSQL_PASSWORD MYSQL_ROOT_PASSWORD APP_URL_WEB; do
    [ -n "$(valeur_env "$variable")" ] || echec "$variable n'est pas renseignée dans .env."
done

# Le service web se raccorde au réseau du nginx frontal (celui du forum).
# Ce réseau appartient à une autre composition : s'il manque, compose
# échouerait au démarrage, une fois les images déjà reconstruites.
RESEAU_FRONTAL=$(valeur_env SISEP_RESEAU_FRONTAL)
RESEAU_FRONTAL=${RESEAU_FRONTAL:-forum-ansd_default}
docker network inspect "$RESEAU_FRONTAL" >/dev/null 2>&1 \
    || echec "Réseau Docker « $RESEAU_FRONTAL » introuvable. C'est celui du nginx frontal du forum : vérifier qu'il tourne, ou corriger SISEP_RESEAU_FRONTAL dans .env (docker network ls)."

MYSQL_ROOT_PASSWORD=$(valeur_env MYSQL_ROOT_PASSWORD)
APP_URL_WEB=$(valeur_env APP_URL_WEB)
PORT=$(valeur_env SISEP_PORT)
PORT=${PORT:-8080}
if command -v ss >/dev/null 2>&1 && ss -ltn "sport = :$PORT" 2>/dev/null | grep -q LISTEN; then
    if ! $COMPOSE ps --services --filter status=running 2>/dev/null | grep -q web; then
        echec "Le port $PORT est déjà occupé par un autre service. Changer SISEP_PORT dans .env."
    fi
fi

# --- Construction et démarrage --------------------------------------------
etape "Construction des images"
$COMPOSE build

etape "Démarrage des services"
$COMPOSE up -d

etape "Attente de la base"
for _ in $(seq 1 60); do
    if $COMPOSE exec -T db mysqladmin ping -h localhost -u root -p"$MYSQL_ROOT_PASSWORD" >/dev/null 2>&1; then
        break
    fi
    sleep 2
done

etape "Migrations"
$COMPOSE exec -T api php bin/console doctrine:migrations:migrate --no-interaction

# L'arbre du PTBA est mis en cache une heure : une version de l'application
# qui change ce qu'il contient (portée, calculs) doit repartir d'un cache vide.
etape "Vidage du cache applicatif"
$COMPOSE exec -T api php bin/console cache:pool:clear cache.app

# --- Amorçage et données ---------------------------------------------------
# `app:amorcer` se tait si le référentiel est déjà en place : on peut la
# lancer à chaque déploiement sans risque.
etape "Référentiel des droits et compte d'administration"
$COMPOSE exec -T api php bin/console app:amorcer

# Les rapports trimestriels attendus du trimestre en cours, pour chaque
# structure active. C'est le rôle de la tâche planifiée quotidienne ; la
# lancer ici aussi garantit qu'ils existent dès le déploiement, même si la
# tâche n'est pas (encore) en place. Idempotente, n'envoie aucun courriel.
etape "Rapports trimestriels du trimestre en cours"
$COMPOSE exec -T api php bin/console app:rapports:generer

BASE_VIDE=$($COMPOSE exec -T api php bin/console dbal:run-sql \
    "SELECT COUNT(*) FROM composantes" 2>/dev/null | grep -oE '[0-9]+' | head -1 || echo 0)

if [ "$BASE_VIDE" = "0" ] || [ "$RECHARGER_DONNEES" = "1" ]; then
    etape "Chargement des données du projet"
    $COMPOSE exec -T api php bin/console app:ptba:importer "$PTBA" --annee="$(date +%Y)"
    $COMPOSE exec -T api php bin/console app:points-focaux:importer "$CONTACTS"
    $COMPOSE exec -T api php bin/console app:rh:importer-personnel "$PERSONNEL"

    # L'historique des engagements, en dernier : il désigne des lignes du
    # PTBA, qui doivent déjà exister.
    #
    # Le compte signataire décide du statut des écritures. Celui qui détient
    # budget.validation_directe (le RSE) les valide dès l'import ; tout autre
    # compte — l'administrateur compris — les laisse en brouillon, à valider
    # en lot depuis « Écritures à valider ». D'où SISEP_AUTEUR_ENGAGEMENTS
    # dans .env : sur deux mille écritures, le choix ne se fait pas au hasard
    # d'une valeur par défaut.
    AUTEUR_ENGAGEMENTS=$(valeur_env SISEP_AUTEUR_ENGAGEMENTS)
    AUTEUR_ENGAGEMENTS=${AUTEUR_ENGAGEMENTS:-$(valeur_env ADMIN_EMAIL)}
    if [ -z "$ENGAGEMENTS" ] || [ ! -f "$ENGAGEMENTS" ]; then
        printf 'Aucun classeur « SISEP - Engagements*.xlsx » dans %s : import ignoré.\n' "$CLASSEURS"
    elif [ -z "$AUTEUR_ENGAGEMENTS" ]; then
        printf 'SISEP_AUTEUR_ENGAGEMENTS et ADMIN_EMAIL vides : import des engagements ignoré.\n'
    else
        printf 'Engagements signés par %s\n' "$AUTEUR_ENGAGEMENTS"
        # --creer-exercices ouvre 2024, absent de SISEP ; --dotations-
        # reconstituees pose, sur les seuls exercices qui n'ont aucune
        # dotation (2024 et 2025, dont le PTBA n'a jamais été chargé), une
        # dotation par ligne égale au net importé. L'exercice courant, doté
        # depuis son PTBA, n'est jamais touché. Relancer ne duplique rien.
        $COMPOSE exec -T api php bin/console app:budget:importer-engagements "$ENGAGEMENTS" \
            --auteur="$AUTEUR_ENGAGEMENTS" --creer-exercices --dotations-reconstituees
    fi
else
    etape "Données déjà présentes — chargement ignoré (relancer avec --donnees pour forcer)"
fi

etape "État des services"
$COMPOSE ps

printf '\n\033[1;32mSISEP est déployé sur %s\033[0m\n' "${APP_URL_WEB}"
printf 'Journaux : %s logs -f api\n' "$COMPOSE"
