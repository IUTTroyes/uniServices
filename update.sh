#!/usr/bin/env bash
# shellcheck disable=SC2016,SC2329  # code PHP entre apostrophes voulu ; fonctions appelées par trap
# =============================================================================
#  update.sh — Mise à jour de uniServices sur le serveur de production
# =============================================================================
#
#  À lancer sur le serveur, depuis le dossier de l'application (la racine du
#  dépôt), avec l'utilisateur propriétaire des fichiers (pas root) :
#
#      ./update.sh                 # déploie la dernière version de la branche
#      ./update.sh --dry-run       # montre ce qui serait déployé, sans rien changer
#      ./update.sh --ref v0.14.1   # déploie un tag ou un commit précis (retour arrière)
#      ./update.sh --help          # liste complète des options
#
#  Déroulé (chaque étape est numérotée et chronométrée à l'écran) :
#
#    1. Pré-requis      outils et versions (PHP 8.4, Node 22, pnpm, composer…)
#    2. Code source     git fetch puis avance rapide (fast-forward) uniquement
#    3. Dépendances PHP composer install --no-dev dans back/ + contrôle du .env
#    4. Frontend        pnpm install + build Vite dans un dossier temporaire
#    5. Renderer        build du rendu SSR des portfolios UniFolio (si modifié)
#    6. Sauvegarde BDD  dump MySQL (mysqldump) compressé, seulement si des
#                       migrations sont en attente
#    7. Migrations      doctrine:migrations:migrate
#    8. Mise en ligne   bascule du frontend, cache Symfony, assets des bundles
#    9. Services        rechargement PHP-FPM (OPcache), arrêt propre des workers
#                       Messenger (le planificateur Symfony Scheduler en dépend)
#   10. Vérifications   état du schéma BDD et appel HTTP de contrôle
#
#  Principes :
#   - Rien n'est détruit : le code avance en fast-forward, l'ancien frontend est
#     conservé dans back/var/deploy/, la base est sauvegardée avant migration.
#   - Les étapes coûteuses (build front, renderer) sont sautées si les fichiers
#     concernés n'ont pas changé depuis le dernier déploiement (--force pour
#     tout refaire).
#   - Un seul déploiement à la fois (verrou flock).
#   - Tout l'affichage est aussi écrit dans back/var/log/deploy/.
#   - En cas d'erreur, le script s'arrête, indique l'étape et la commande en
#     échec, puis affiche la marche à suivre pour revenir en arrière.
#
#  Configuration : les variables de la section CONFIGURATION ci-dessous ont une
#  valeur par défaut. Pour les changer sans modifier ce fichier (qui est
#  versionné), les définir dans l'environnement ou dans un fichier
#  « update.conf » placé à côté de ce script (format : VARIABLE=valeur).
# =============================================================================

# -e : arrêt à la première erreur ; -u : variable non définie = erreur ;
# -o pipefail : une erreur dans un pipe n'est pas masquée ; -E : le trap ERR
# est hérité par les fonctions.
set -Eeuo pipefail

# Tout le script est contenu dans des fonctions et main() est appelée à la
# toute fin : bash lit donc l'intégralité du fichier avant de l'exécuter.
# Indispensable ici, car « git » peut remplacer ce fichier pendant son exécution.

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# Fichier de configuration local optionnel (non versionné).
UPDATE_CONF="${UPDATE_CONF:-${SCRIPT_DIR}/update.conf}"
if [[ -f "$UPDATE_CONF" ]]; then
    # shellcheck source=/dev/null
    source "$UPDATE_CONF"
fi

# =============================================================================
#  CONFIGURATION (valeurs par défaut, surchargeables)
# =============================================================================

# Racine du dépôt sur le serveur. Par défaut : le dossier qui contient ce script.
APP_DIR="${APP_DIR:-$SCRIPT_DIR}"

# Dépôt distant et branche déployée.
GIT_REMOTE="${GIT_REMOTE:-origin}"
DEPLOY_BRANCH="${DEPLOY_BRANCH:-main}"

# Exécutables (chemins absolus possibles, ex. PHP_BIN=/usr/bin/php8.4).
PHP_BIN="${PHP_BIN:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"
PNPM_BIN="${PNPM_BIN:-pnpm}"
NODE_BIN="${NODE_BIN:-node}"

# Sauvegardes de la base : dossier et nombre de sauvegardes conservées.
# Placé hors du dépôt pour survivre à une réinstallation de l'application.
BACKUP_DIR="${BACKUP_DIR:-${HOME}/backups/uniservices}"
KEEP_BACKUPS="${KEEP_BACKUPS:-10}"

# Nombre de journaux de déploiement conservés.
KEEP_LOGS="${KEEP_LOGS:-30}"

# Génère back/.env.local.php (composer dump-env prod) : Symfony ne relit plus
# les fichiers .env à chaque requête (gain de performance). Il est régénéré à
# chaque déploiement : une modification de back/.env.local n'est donc prise en
# compte qu'au déploiement suivant (ou en relançant « composer dump-env prod »).
DUMP_ENV="${DUMP_ENV:-1}"

# Service PHP-FPM à recharger pour vider l'OPcache (vide = ne rien recharger).
# Nécessite le droit « sudo -n systemctl reload <service> » sans mot de passe
# pour l'utilisateur de déploiement (voir l'aide en bas de fichier).
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.4-fpm}"

# Services systemd supplémentaires à redémarrer, séparés par des espaces
# (ex. le worker du planificateur : "uniservices-scheduler"). Vide = aucun ;
# les workers Messenger sont de toute façon arrêtés proprement par
# messenger:stop-workers et relancés par leur superviseur.
RESTART_SERVICES="${RESTART_SERVICES:-}"

# URL appelée en fin de déploiement pour vérifier que l'application répond.
# Suggestion : https://<domaine>/api/installation (endpoint public, réponse JSON).
# Vide = contrôle HTTP ignoré.
HEALTHCHECK_URL="${HEALTHCHECK_URL:-}"

# Autoriser l'exécution en root (déconseillé : les fichiers de cache créés
# appartiendraient à root et PHP-FPM ne pourrait plus les écrire).
ALLOW_ROOT="${ALLOW_ROOT:-0}"

# =============================================================================
#  VARIABLES INTERNES (ne pas modifier)
# =============================================================================

BACK_DIR="${APP_DIR}/back"
FRONT_OUT_DIR="${BACK_DIR}/public/app"              # sortie du shell Vue (base /app/)
RENDERER_DIR="${APP_DIR}/packages/unifolio-bundle/renderer"
DEPLOY_DIR="${BACK_DIR}/var/deploy"                 # builds temporaires, ancien front, verrou
LOG_DIR="${BACK_DIR}/var/log/deploy"
RUN_ID="$(date +%Y%m%d-%H%M%S)"
LOG_FILE="${LOG_DIR}/update-${RUN_ID}.log"
LOCK_FILE="${DEPLOY_DIR}/update.lock"

# Options de la ligne de commande
OPT_DRY_RUN=0
OPT_FORCE=0
OPT_NO_BACKUP=0
OPT_SKIP_FRONT=0
OPT_INSTALL_TASKS=0
OPT_REF=""

# État du déploiement (alimenté au fil des étapes)
TOTAL_STEPS=10
STEP_NUM=0
STEP_NAME=""
STEP_START=0
SCRIPT_START=$SECONDS
SUMMARY=()        # lignes du résumé final
WARNINGS=()       # avertissements à rappeler en fin d'exécution
PREV_COMMIT=""
NEW_COMMIT=""
BACKUP_FILE=""
FRONT_BUILT=0
TMP_FILES=()
DEPLOY_STARTED=0  # passe à 1 dès que le code du serveur a été modifié

# =============================================================================
#  AFFICHAGE ET JOURNALISATION
# =============================================================================

# Couleurs uniquement si la sortie est un terminal.
if [[ -t 1 ]]; then
    C_RESET=$'\e[0m'; C_BOLD=$'\e[1m'; C_DIM=$'\e[2m'
    C_RED=$'\e[31m'; C_GREEN=$'\e[32m'; C_YELLOW=$'\e[33m'; C_BLUE=$'\e[34m'; C_CYAN=$'\e[36m'
else
    C_RESET=""; C_BOLD=""; C_DIM=""; C_RED=""; C_GREEN=""; C_YELLOW=""; C_BLUE=""; C_CYAN=""
fi

# Horodatage affiché devant chaque message.
ts() { date '+%H:%M:%S'; }

info()    { printf '%s %s\n' "${C_DIM}$(ts)${C_RESET}" "$*"; }
detail()  { printf '%s   %s\n' "${C_DIM}$(ts)${C_RESET}" "${C_DIM}$*${C_RESET}"; }
success() { printf '%s %s\n' "${C_DIM}$(ts)${C_RESET}" "${C_GREEN}✔ $*${C_RESET}"; }
warn()    { printf '%s %s\n' "${C_DIM}$(ts)${C_RESET}" "${C_YELLOW}⚠ $*${C_RESET}"; WARNINGS+=("$*"); }
error()   { printf '%s %s\n' "${C_DIM}$(ts)${C_RESET}" "${C_RED}✖ $*${C_RESET}" >&2; }
die()     { error "$*"; exit 1; }

# Durée lisible : 75 -> « 1 min 15 s ».
fmt_duration() {
    local s=$1
    if (( s >= 60 )); then printf '%d min %02d s' $((s / 60)) $((s % 60)); else printf '%d s' "$s"; fi
}

# Clôture l'étape en cours et l'ajoute au résumé.
end_step() {
    [[ -z "$STEP_NAME" ]] && return 0
    local d=$((SECONDS - STEP_START))
    success "Étape ${STEP_NUM} terminée ($(fmt_duration "$d"))"
    SUMMARY+=("${C_GREEN}✔${C_RESET} [${STEP_NUM}/${TOTAL_STEPS}] ${STEP_NAME} ${C_DIM}($(fmt_duration "$d"))${C_RESET}")
    STEP_NAME=""
}

# Ouvre une nouvelle étape numérotée.
step() {
    end_step
    STEP_NUM=$((STEP_NUM + 1))
    STEP_NAME="$1"
    STEP_START=$SECONDS
    printf '\n%s\n' "${C_BOLD}${C_BLUE}━━ [${STEP_NUM}/${TOTAL_STEPS}] ${STEP_NAME}${C_RESET}"
}

# Marque l'étape en cours comme ignorée (avec la raison).
skip_step() {
    info "${C_CYAN}↷ Ignorée : $*${C_RESET}"
    SUMMARY+=("${C_CYAN}↷${C_RESET} [${STEP_NUM}/${TOTAL_STEPS}] ${STEP_NAME} ${C_DIM}(ignorée : $*)${C_RESET}")
    STEP_NAME=""
}

# Exécute une commande en l'affichant ; sa sortie est indentée pour rester lisible.
# CURRENT_CMD permet au trap d'erreur de nommer la commande réellement en échec.
CURRENT_CMD=""
run() {
    detail "\$ $*"
    CURRENT_CMD="$*"
    "$@" 2>&1 | sed -u 's/^/      /'
    CURRENT_CMD=""
}

# Comme run(), mais depuis le dossier donné en premier argument.
run_in() {
    local dir=$1; shift
    detail "\$ (${dir#"$APP_DIR"/}) $*"
    CURRENT_CMD="$*"
    (cd "$dir" && "$@") 2>&1 | sed -u 's/^/      /'
    CURRENT_CMD=""
}

# Console Symfony, toujours depuis back/ et sans interaction.
console() { (cd "$BACK_DIR" && "$PHP_BIN" bin/console --no-interaction "$@"); }

# Lit une variable d'environnement telle que Symfony la résout
# (.env, .env.local, .env.prod, .env.local.php, variables du système).
symfony_env() {
    (cd "$BACK_DIR" && "$PHP_BIN" -r '
        require "vendor/autoload.php";
        (new Symfony\Component\Dotenv\Dotenv())->bootEnv(getcwd() . "/.env");
        echo $_SERVER[$argv[1]] ?? "";
    ' -- "$1")
}

# Vrai si des fichiers correspondant aux chemins donnés ont changé entre
# l'ancien et le nouveau commit (ou si --force est demandé).
changed() {
    (( OPT_FORCE == 1 )) && return 0
    [[ "$PREV_COMMIT" == "$NEW_COMMIT" ]] && return 1
    ! git -C "$APP_DIR" diff --quiet "$PREV_COMMIT" "$NEW_COMMIT" -- "$@"
}

# Version applicative (gérée par release-please) à un commit donné.
version_at() {
    git -C "$APP_DIR" show "$1:.release-please-manifest.json" 2>/dev/null \
        | grep -oE '"[0-9]+\.[0-9]+\.[0-9]+[^"]*"' | head -n 1 | tr -d '"' || true
}

# Exécute une commande système avec sudo si l'on n'est pas root (sans mot de passe).
as_root() {
    if (( EUID == 0 )); then "$@"; else sudo -n "$@"; fi
}

usage() {
    cat <<EOF
Usage : ./update.sh [options]

  --dry-run         Affiche ce qui serait déployé (commits, zones modifiées) sans rien changer.
  --ref <ref>       Déploie un tag, une branche ou un commit précis au lieu de
                    ${GIT_REMOTE}/${DEPLOY_BRANCH} (utile pour revenir à une version antérieure).
  --branch <nom>    Branche à déployer (défaut : ${DEPLOY_BRANCH}).
  --force           Refait toutes les étapes, même si rien n'a changé.
  --no-backup       Ne sauvegarde pas la base avant les migrations (déconseillé).
  --skip-front      Ne reconstruit pas le frontend.
  --install-tasks   Lance les commandes « *:taches:installer » et « app:notifications:taches »
                    (création, sans doublon, des tâches planifiées). Utile au premier
                    déploiement ou à l'ajout d'un module ; attention, une tâche supprimée
                    volontairement depuis l'administration serait recréée.
  -h, --help        Affiche cette aide.

Configuration : voir l'en-tête du script (variables surchargeables via
l'environnement ou le fichier ${UPDATE_CONF}).
EOF
}

parse_args() {
    while (( $# > 0 )); do
        case "$1" in
            --dry-run)       OPT_DRY_RUN=1 ;;
            --force)         OPT_FORCE=1 ;;
            --no-backup)     OPT_NO_BACKUP=1 ;;
            --skip-front)    OPT_SKIP_FRONT=1 ;;
            --install-tasks) OPT_INSTALL_TASKS=1 ;;
            --ref)           [[ $# -ge 2 ]] || die "--ref attend une valeur"; OPT_REF="$2"; shift ;;
            --branch)        [[ $# -ge 2 ]] || die "--branch attend une valeur"; DEPLOY_BRANCH="$2"; shift ;;
            -h|--help)       usage; exit 0 ;;
            *)               usage; die "Option inconnue : $1" ;;
        esac
        shift
    done
}

# =============================================================================
#  GESTION DES ERREURS ET DE LA SORTIE
# =============================================================================

# Appelé automatiquement à la première commande en échec.
on_error() {
    local code=$1 line=$2 cmd=$3
    # Les sous-shells (cd … && commande) héritent du trap : seul le shell
    # principal rapporte l'erreur, pour ne pas l'afficher plusieurs fois.
    (( BASH_SUBSHELL > 0 )) && return 0
    trap - ERR
    printf '\n'
    error "Échec à l'étape ${STEP_NUM}/${TOTAL_STEPS} « ${STEP_NAME:-initialisation} »"
    error "Commande : ${CURRENT_CMD:-$cmd}"
    error "Ligne ${line}, code de sortie ${code}"
    if [[ -n "$STEP_NAME" ]]; then
        SUMMARY+=("${C_RED}✖${C_RESET} [${STEP_NUM}/${TOTAL_STEPS}] ${STEP_NAME} ${C_DIM}(échec)${C_RESET}")
        STEP_NAME=""
    fi
}

# Appelé à la fin du script, en succès comme en échec.
on_exit() {
    local code=$?
    trap - EXIT
    if (( code == 0 )); then
        end_step
    elif [[ -n "$STEP_NAME" ]]; then
        # Arrêt via die() : l'étape en cours est marquée en échec.
        SUMMARY+=("${C_RED}✖${C_RESET} [${STEP_NUM}/${TOTAL_STEPS}] ${STEP_NAME} ${C_DIM}(échec)${C_RESET}")
        STEP_NAME=""
    fi
    for f in "${TMP_FILES[@]+"${TMP_FILES[@]}"}"; do rm -rf -- "$f"; done

    # Pas de résumé pour --help ou une erreur d'option.
    (( STEP_NUM == 0 )) && exit "$code"

    printf '\n%s\n' "${C_BOLD}━━ Résumé ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━${C_RESET}"
    local l
    for l in "${SUMMARY[@]+"${SUMMARY[@]}"}"; do printf '  %s\n' "$l"; done

    if [[ -n "$PREV_COMMIT" && -n "$NEW_COMMIT" ]]; then
        local v_prev v_new
        v_prev="$(version_at "$PREV_COMMIT")"; v_new="$(version_at "$NEW_COMMIT")"
        printf '\n  Version : %s (%s) → %s (%s)\n' "${v_prev:-?}" "${PREV_COMMIT:0:9}" "${v_new:-?}" "${NEW_COMMIT:0:9}"
    fi
    [[ -n "$BACKUP_FILE" ]] && printf '  Sauvegarde BDD : %s\n' "$BACKUP_FILE"
    printf '  Journal : %s\n' "$LOG_FILE"
    printf '  Durée totale : %s\n' "$(fmt_duration $((SECONDS - SCRIPT_START)))"

    if (( ${#WARNINGS[@]} > 0 )); then
        printf '\n  %s\n' "${C_YELLOW}Avertissements :${C_RESET}"
        for l in "${WARNINGS[@]}"; do printf '   - %s\n' "$l"; done
    fi

    if (( code == 0 )); then
        printf '\n%s\n' "${C_BOLD}${C_GREEN}Déploiement terminé avec succès.${C_RESET}"
    else
        printf '\n%s\n' "${C_BOLD}${C_RED}Déploiement interrompu (code ${code}).${C_RESET}"
        if (( DEPLOY_STARTED == 1 )) && [[ -n "$PREV_COMMIT" ]]; then
            cat <<EOF

  Pour revenir à la version précédente du code :
      ./update.sh --ref ${PREV_COMMIT}
  (le script sera relancé depuis l'ancienne version ; les migrations déjà
  appliquées ne sont pas annulées.)
EOF
            if [[ -n "$BACKUP_FILE" ]]; then
                cat <<EOF
  Si les migrations ont échoué en laissant la base incohérente, restaurer :
      gunzip -c ${BACKUP_FILE} | mysql -u <utilisateur> -p <base>
EOF
            fi
            if [[ -d "${DEPLOY_DIR}/app.previous" ]] && (( FRONT_BUILT == 1 )); then
                cat <<EOF
  L'ancien frontend est conservé dans ${DEPLOY_DIR}/app.previous
EOF
            fi
        fi
    fi
    exit "$code"
}

# =============================================================================
#  ÉTAPES
# =============================================================================

# --- 1. Pré-requis -----------------------------------------------------------
check_prerequisites() {
    step "Pré-requis"

    if (( EUID == 0 )) && [[ "$ALLOW_ROOT" != "1" ]]; then
        die "Ne pas lancer ce script en root : utiliser le propriétaire des fichiers de l'application (ALLOW_ROOT=1 pour forcer)."
    fi
    info "Utilisateur : $(id -un) — dossier : ${APP_DIR}"

    [[ -d "${APP_DIR}/.git" ]]      || die "${APP_DIR} n'est pas un dépôt git."
    [[ -f "${BACK_DIR}/bin/console" ]] || die "back/bin/console introuvable : APP_DIR est-il correct ?"

    local owner
    owner="$(stat -c '%U' "$BACK_DIR" 2>/dev/null || echo '?')"
    if [[ "$owner" != "$(id -un)" ]]; then
        warn "back/ appartient à « ${owner} » et non à « $(id -un) » : risque de problèmes de droits sur var/ et public/."
    fi

    # Outils indispensables.
    local tool missing=()
    for tool in git "$PHP_BIN" "$COMPOSER_BIN" "$NODE_BIN" "$PNPM_BIN" flock gzip; do
        command -v "$tool" >/dev/null 2>&1 || missing+=("$tool")
    done
    (( ${#missing[@]} == 0 )) || die "Outils introuvables : ${missing[*]}"

    # PHP >= 8.4 (exigé par back/composer.json).
    local php_v
    php_v="$("$PHP_BIN" -r 'echo PHP_VERSION;')"
    "$PHP_BIN" -r 'exit(PHP_VERSION_ID >= 80400 ? 0 : 1);' || die "PHP ${php_v} détecté, 8.4 minimum requis."
    info "PHP ${php_v}"

    # Extensions PHP utilisées par l'application (CLI ; vérifier aussi côté FPM).
    local ext modules missing_ext=()
    modules="$("$PHP_BIN" -m)"
    for ext in ctype iconv simplexml pdo_mysql intl mbstring; do
        grep -qix "$ext" <<<"$modules" || missing_ext+=("$ext")
    done
    (( ${#missing_ext[@]} == 0 )) || die "Extensions PHP manquantes : ${missing_ext[*]}"
    for ext in zip gd "Zend OPcache"; do
        grep -qix "$ext" <<<"$modules" || warn "Extension PHP « ${ext} » absente en CLI."
    done

    # Node 22 (version de la CI) ; une version plus ancienne n'est pas garantie.
    local node_v node_major
    node_v="$("$NODE_BIN" -v)"; node_major="${node_v#v}"; node_major="${node_major%%.*}"
    (( node_major >= 22 )) || warn "Node ${node_v} détecté ; la CI utilise Node 22."
    info "Node ${node_v} — pnpm $("$PNPM_BIN" -v) — $("$COMPOSER_BIN" --version 2>/dev/null | head -n 1)"

    # Outils optionnels selon la configuration.
    if [[ -n "$HEALTHCHECK_URL" ]] && ! command -v curl >/dev/null 2>&1; then
        warn "curl absent : le contrôle HTTP final sera ignoré."
        HEALTHCHECK_URL=""
    fi

    # Le dépôt ne doit pas contenir de modification locale sur des fichiers
    # suivis : elles seraient écrasées ou bloqueraient la mise à jour.
    if ! git -C "$APP_DIR" diff --quiet || ! git -C "$APP_DIR" diff --cached --quiet; then
        git -C "$APP_DIR" status --short --untracked-files=no | sed 's/^/      /'
        die "Modifications locales sur le serveur : les committer ailleurs ou les annuler avant de déployer."
    fi

    local free_mb
    free_mb="$(df -Pm "$APP_DIR" | awk 'NR==2 {print $4}')"
    info "Espace disque libre : ${free_mb} Mo"
    (( free_mb >= 1024 )) || warn "Moins de 1 Go libre sur le disque de l'application."
}

# --- 2. Code source ----------------------------------------------------------
update_code() {
    step "Code source"
    PREV_COMMIT="$(git -C "$APP_DIR" rev-parse HEAD)"
    info "Version actuelle : $(version_at "$PREV_COMMIT") ($(git -C "$APP_DIR" log -1 --format='%h %s' HEAD))"

    run git -C "$APP_DIR" fetch --prune --tags "$GIT_REMOTE"

    # Cible : un ref explicite (--ref) ou la tête de la branche distante.
    local target
    if [[ -n "$OPT_REF" ]]; then
        # Branche distante d'abord (à jour après le fetch), puis tag ou commit.
        target="$(git -C "$APP_DIR" rev-parse --verify --quiet "${GIT_REMOTE}/${OPT_REF}^{commit}" \
               || git -C "$APP_DIR" rev-parse --verify --quiet "${OPT_REF}^{commit}")" \
               || die "Référence introuvable : ${OPT_REF}"
    else
        target="$(git -C "$APP_DIR" rev-parse --verify --quiet "${GIT_REMOTE}/${DEPLOY_BRANCH}^{commit}")" \
            || die "Branche distante introuvable : ${GIT_REMOTE}/${DEPLOY_BRANCH}"
    fi

    if [[ "$target" == "$PREV_COMMIT" ]]; then
        info "Aucun nouveau commit."
        if (( OPT_FORCE == 0 )); then
            NEW_COMMIT="$PREV_COMMIT"
            skip_step "le serveur est déjà à jour (--force pour redéployer)"
            exit 0
        fi
    else
        local count
        count="$(git -C "$APP_DIR" rev-list --count "${PREV_COMMIT}..${target}" 2>/dev/null || echo '?')"
        info "Commits à déployer : ${count} — nouvelle version : $(version_at "$target")"
        git -C "$APP_DIR" log --no-merges --format='%h %s (%an)' "${PREV_COMMIT}..${target}" 2>/dev/null \
            | head -n 30 | sed 's/^/      /' || true
    fi

    if (( OPT_DRY_RUN == 1 )); then
        NEW_COMMIT="$target"
        info "Zones modifiées :"
        changed back/composer.lock back/composer.json        && detail "dépendances PHP"
        changed back/migrations                               && detail "migrations Doctrine"
        changed 'packages/*/assets' packages/shell shared package.json pnpm-lock.yaml 'packages/*/package.json' \
                                                              && detail "frontend (build Vite)"
        changed packages/unifolio-bundle/renderer             && detail "renderer UniFolio"
        changed back/src back/config 'packages/*/src'         && detail "code PHP / configuration"
        skip_step "simulation (--dry-run) : aucune modification effectuée"
        exit 0
    fi

    # À partir d'ici, le serveur est modifié.
    DEPLOY_STARTED=1
    if [[ -n "$OPT_REF" ]]; then
        # Ref explicite : HEAD détachée sur ce commit.
        run git -C "$APP_DIR" checkout --quiet --detach "$target"
    else
        # Branche : avance rapide uniquement, jamais de fusion ni de réécriture.
        run git -C "$APP_DIR" checkout --quiet "$DEPLOY_BRANCH"
        run git -C "$APP_DIR" merge --ff-only --quiet "$target"
    fi
    NEW_COMMIT="$(git -C "$APP_DIR" rev-parse HEAD)"
    success "Code positionné sur ${NEW_COMMIT:0:9}"

    if changed update.sh; then
        warn "update.sh a été modifié par ce déploiement : la nouvelle version s'appliquera au prochain lancement."
    fi
}

# --- 3. Dépendances PHP ------------------------------------------------------
install_php_dependencies() {
    step "Dépendances PHP"
    # --no-scripts : cache:clear et assets:install sont lancés plus loin, une
    # seule fois, au moment de la mise en ligne.
    run_in "$BACK_DIR" "$COMPOSER_BIN" install --no-dev --no-interaction --no-progress \
        --prefer-dist --optimize-autoloader --no-scripts

    if [[ "$DUMP_ENV" == "1" ]]; then
        run_in "$BACK_DIR" "$COMPOSER_BIN" dump-env prod
    fi

    # Contrôle de la configuration effective (sans afficher les secrets).
    local app_env
    app_env="$(symfony_env APP_ENV)"
    [[ "$app_env" == "prod" ]] || die "APP_ENV vaut « ${app_env} » : définir APP_ENV=prod dans back/.env.local."
    [[ "$(symfony_env APP_DEBUG)" =~ ^(0|false|)$ ]] || warn "APP_DEBUG est activé en production."
    [[ -n "$(symfony_env APP_SECRET)" ]] || die "APP_SECRET est vide."
    [[ -n "$(symfony_env DATABASE_URL)" ]] || die "DATABASE_URL est vide."
    [[ "$(symfony_env JWT_COOKIE_SECURE)" =~ ^(1|true)$ ]] || warn "JWT_COOKIE_SECURE n'est pas activé (cookies JWT envoyés hors HTTPS)."
    if [[ -n "$(symfony_env INSTALL_TOKEN)" ]]; then
        detail "INSTALL_TOKEN est défini : le retirer une fois l'assistant d'installation terminé."
    fi

    # Clés JWT (lexik) : sans elles, aucune connexion n'est possible.
    local key path
    for key in JWT_SECRET_KEY JWT_PUBLIC_KEY; do
        path="$(symfony_env "$key")"
        path="${path//'%kernel.project_dir%'/$BACK_DIR}"
        [[ -r "$path" ]] || die "${key} : fichier illisible (${path}). Générer les clés : php bin/console lexik:jwt:generate-keypair"
    done
    success "Configuration de production valide"
}

# Installe les dépendances JS une seule fois par exécution.
NODE_MODULES_READY=0
ensure_node_modules() {
    (( NODE_MODULES_READY == 1 )) && return 0
    # CYPRESS_INSTALL_BINARY=0 : évite de télécharger le binaire Cypress
    # (~500 Mo, inutile en production). Les devDependencies restent
    # nécessaires : Vite en fait partie.
    CYPRESS_INSTALL_BINARY=0 run_in "$APP_DIR" "$PNPM_BIN" install --frozen-lockfile --prefer-offline
    NODE_MODULES_READY=1
}

# --- 4. Frontend -------------------------------------------------------------
build_frontend() {
    step "Frontend (shell Vue)"
    if (( OPT_SKIP_FRONT == 1 )); then skip_step "--skip-front"; return 0; fi
    if [[ -f "${FRONT_OUT_DIR}/index.html" ]] \
        && ! changed 'packages/*/assets' packages/shell shared package.json pnpm-lock.yaml \
                     pnpm-workspace.yaml vite.config.js 'packages/*/package.json'; then
        skip_step "aucun fichier frontend modifié"
        return 0
    fi

    ensure_node_modules

    # Build dans un dossier temporaire : le frontend en ligne reste intact
    # pendant toute la durée du build et n'est remplacé qu'à l'étape 8.
    local build_dir="${DEPLOY_DIR}/app.build"
    rm -rf -- "$build_dir"
    # Commande de build documentée (AGENTS.md) ; les options sont transmises à vite build.
    run_in "$APP_DIR" "$PNPM_BIN" --filter @uni-service/shell run build \
        --outDir "$build_dir" --emptyOutDir
    [[ -f "${build_dir}/index.html" ]] || die "Build terminé sans index.html dans ${build_dir}."
    info "Taille du build : $(du -sh "$build_dir" | cut -f1)"
    FRONT_BUILT=1
}

# --- 5. Renderer UniFolio ----------------------------------------------------
build_renderer() {
    step "Renderer UniFolio (portfolios)"
    if [[ -f "${RENDERER_DIR}/dist/cli.mjs" ]] \
        && ! changed packages/unifolio-bundle/renderer packages/unifolio-bundle/assets shared pnpm-lock.yaml; then
        skip_step "aucun fichier du renderer modifié"
        return 0
    fi
    ensure_node_modules
    run_in "$APP_DIR" "$PNPM_BIN" run build:unifolio-renderer
    [[ -f "${RENDERER_DIR}/dist/cli.mjs" ]] || die "Le build du renderer n'a pas produit dist/cli.mjs."
}

# --- 6. Sauvegarde de la base ------------------------------------------------
PENDING_MIGRATIONS=0
backup_database() {
    step "Sauvegarde de la base"

    # Connexion à la base (échoue proprement si elle est injoignable).
    console dbal:run-sql 'SELECT 1' >/dev/null 2>&1 || die "Base de données injoignable avec DATABASE_URL."

    local n_files
    n_files="$(find "${BACK_DIR}/migrations" -maxdepth 1 -name 'Version*.php' 2>/dev/null | wc -l)"
    if (( n_files == 0 )); then
        die "Aucun fichier de migration dans back/migrations : le dépôt est incomplet (les migrations doivent être versionnées)."
    fi

    # up-to-date renvoie un code non nul s'il reste des migrations à exécuter.
    local status_out
    if status_out="$(console doctrine:migrations:up-to-date 2>&1)"; then
        PENDING_MIGRATIONS=0
        info "Base à jour : $(echo "$status_out" | grep -v '^\s*$' | tail -n 1 | sed 's/^ *//')"
    else
        PENDING_MIGRATIONS=1
        info "$(echo "$status_out" | grep -v '^\s*$' | tail -n 1 | sed 's/^ *//')"
    fi

    if (( PENDING_MIGRATIONS == 0 && OPT_FORCE == 0 )); then skip_step "aucune migration en attente"; return 0; fi
    if (( OPT_NO_BACKUP == 1 )); then warn "Sauvegarde désactivée (--no-backup)."; skip_step "--no-backup"; return 0; fi

    # Décomposition de DATABASE_URL par PHP (gère l'encodage URL du mot de passe).
    # L'URL est passée sur l'entrée standard (here-string) : elle n'apparaît pas dans « ps ».
    local db_url fields scheme host port user pass name
    db_url="$(symfony_env DATABASE_URL)"
    fields="$("$PHP_BIN" -r '
        $u = parse_url(trim(stream_get_contents(STDIN)));
        echo implode("\n", [$u["scheme"] ?? "", $u["host"] ?? "", $u["port"] ?? "",
            urldecode($u["user"] ?? ""), urldecode($u["pass"] ?? ""), ltrim($u["path"] ?? "", "/")]);
    ' <<<"$db_url")"
    { IFS= read -r scheme; IFS= read -r host; IFS= read -r port
      IFS= read -r user;   IFS= read -r pass; IFS= read -r name; } <<<"$fields"
    [[ "$scheme" =~ ^(mysql|mariadb|pdo-mysql)$ ]] || die "Sauvegarde gérée pour MySQL/MariaDB uniquement (schéma « ${scheme} ») ; utiliser --no-backup après une sauvegarde manuelle."

    local dump_bin
    # mysqldump (client MySQL) ; mariadb-dump en repli si le serveur est un MariaDB.
    dump_bin="$(command -v mysqldump || command -v mariadb-dump || true)"
    [[ -n "$dump_bin" ]] || die "mysqldump introuvable (paquet mysql-client)."

    # MySQL 8 avec GTID activé : sans --set-gtid-purged=OFF, le dump contient
    # une instruction GTID qui fait échouer sa restauration sur une base existante.
    local dump_opts=(--single-transaction --quick --routines --triggers --no-tablespaces --default-character-set=utf8mb4)
    if "$dump_bin" --help 2>/dev/null | grep -q -- '--set-gtid-purged'; then
        dump_opts+=(--set-gtid-purged=OFF)
    fi

    # Identifiants passés par un fichier temporaire (chmod 600) plutôt qu'en
    # argument : ils n'apparaissent ni dans « ps » ni dans le journal.
    local cnf
    cnf="$(mktemp)"; TMP_FILES+=("$cnf"); chmod 600 "$cnf"
    # Échappement des \ et " pour le format my.cnf.
    local esc_user esc_pass
    esc_user="${user//\\/\\\\}"; esc_user="${esc_user//\"/\\\"}"
    esc_pass="${pass//\\/\\\\}"; esc_pass="${esc_pass//\"/\\\"}"
    printf '[client]\nuser="%s"\npassword="%s"\nhost="%s"\n' "$esc_user" "$esc_pass" "${host:-127.0.0.1}" >"$cnf"
    [[ -n "$port" ]] && printf 'port=%s\n' "$port" >>"$cnf"

    mkdir -p "$BACKUP_DIR"; chmod 700 "$BACKUP_DIR"
    BACKUP_FILE="${BACKUP_DIR}/${name}-${RUN_ID}-${PREV_COMMIT:0:9}.sql.gz"
    info "Dump de « ${name} » vers ${BACKUP_FILE}"
    # --single-transaction : dump cohérent sans verrouiller les tables InnoDB.
    # --defaults-extra-file doit être la première option.
    "$dump_bin" --defaults-extra-file="$cnf" "${dump_opts[@]}" "$name" | gzip -6 >"$BACKUP_FILE"
    gzip -t "$BACKUP_FILE" || die "Sauvegarde corrompue : ${BACKUP_FILE}"
    chmod 600 "$BACKUP_FILE"
    info "Taille : $(du -h "$BACKUP_FILE" | cut -f1)"

    # Rotation : conserve les KEEP_BACKUPS sauvegardes les plus récentes.
    find "$BACKUP_DIR" -maxdepth 1 -name "${name}-*.sql.gz" -printf '%T@ %p\n' \
        | sort -rn | tail -n +$((KEEP_BACKUPS + 1)) | cut -d' ' -f2- | xargs -r rm -f --
}

# --- 7. Migrations -----------------------------------------------------------
run_migrations() {
    step "Migrations Doctrine"
    if (( PENDING_MIGRATIONS == 0 )); then skip_step "aucune migration en attente"; return 0; fi
    # --allow-no-migration : pas d'erreur s'il n'y a rien à exécuter.
    # (Pas de --all-or-nothing : avec MySQL, les ordres DDL (CREATE, ALTER) valident
    # implicitement la transaction, l'option n'apporterait aucune garantie.)
    run console doctrine:migrations:migrate --allow-no-migration
}

# --- 8. Mise en ligne --------------------------------------------------------
go_live() {
    step "Mise en ligne"

    # Bascule du frontend : deux renommages successifs (quasi instantané).
    # L'ancienne version est gardée dans back/var/deploy/app.previous.
    if (( FRONT_BUILT == 1 )); then
        rm -rf -- "${DEPLOY_DIR}/app.previous"
        mkdir -p -- "$(dirname "$FRONT_OUT_DIR")"
        [[ -d "$FRONT_OUT_DIR" ]] && mv -- "$FRONT_OUT_DIR" "${DEPLOY_DIR}/app.previous"
        mv -- "${DEPLOY_DIR}/app.build" "$FRONT_OUT_DIR"
        success "Frontend publié dans back/public/app"
    fi

    # Cache Symfony : vidage puis préchauffage en environnement prod.
    run console cache:clear --no-debug
    # Assets publics des bundles (équivalent de l'auto-script Composer).
    run console assets:install public --no-debug
}

# --- 9. Services -------------------------------------------------------------
reload_services() {
    step "Services"

    # Recharger PHP-FPM vide l'OPcache sans couper les requêtes en cours.
    if [[ -n "$PHP_FPM_SERVICE" ]]; then
        if as_root systemctl reload "$PHP_FPM_SERVICE" 2>/dev/null; then
            success "${PHP_FPM_SERVICE} rechargé"
        else
            warn "Impossible de recharger ${PHP_FPM_SERVICE} (droit sudo manquant ou service inconnu) : l'OPcache peut servir l'ancien code. Lancer : sudo systemctl reload ${PHP_FPM_SERVICE}"
        fi
    fi

    # Demande aux workers Messenger (dont le planificateur Symfony Scheduler,
    # « messenger:consume scheduler_default ») de s'arrêter après leur message
    # en cours ; leur superviseur (systemd, supervisor) les relance avec le
    # nouveau code.
    run console messenger:stop-workers

    local svc
    for svc in $RESTART_SERVICES; do
        if as_root systemctl restart "$svc" 2>/dev/null; then
            success "${svc} redémarré"
        else
            warn "Impossible de redémarrer ${svc}."
        fi
    done

    # Tâches planifiées des modules (optionnel, voir --install-tasks).
    if (( OPT_INSTALL_TASKS == 1 )); then
        local cmd
        run console app:notifications:taches
        while read -r cmd; do
            [[ -n "$cmd" ]] && run console "$cmd"
        done < <(console list --raw 2>/dev/null | awk '{print $1}' | grep -E ':taches:installer$' || true)
    fi
}

# --- 10. Vérifications -------------------------------------------------------
verify() {
    step "Vérifications"

    # Écart entre le mapping Doctrine et la base (informatif).
    if console doctrine:schema:validate --skip-mapping >/dev/null 2>&1; then
        success "Schéma de base synchronisé avec les entités"
    else
        warn "Le schéma de la base diffère des entités (php bin/console doctrine:schema:validate pour le détail)."
    fi

    # Appel HTTP : quelques essais, le temps que PHP-FPM recharge.
    if [[ -z "$HEALTHCHECK_URL" ]]; then
        detail "HEALTHCHECK_URL non défini : contrôle HTTP ignoré."
    else
        local http
        for _ in 1 2 3 4 5; do
            http="$(curl -sS -o /dev/null -w '%{http_code}' --max-time 10 "$HEALTHCHECK_URL" 2>/dev/null || echo 000)"
            [[ "$http" =~ ^2 ]] && break
            sleep 2
        done
        if [[ "$http" =~ ^2 ]]; then
            success "${HEALTHCHECK_URL} répond (HTTP ${http})"
        else
            die "${HEALTHCHECK_URL} ne répond pas correctement (HTTP ${http}). Voir back/var/log/prod.log."
        fi
    fi

    # Rotation des journaux de déploiement.
    find "$LOG_DIR" -maxdepth 1 -name 'update-*.log' -printf '%T@ %p\n' \
        | sort -rn | tail -n +$((KEEP_LOGS + 1)) | cut -d' ' -f2- | xargs -r rm -f --
}

# =============================================================================
#  PROGRAMME PRINCIPAL
# =============================================================================
main() {
    parse_args "$@"

    mkdir -p "$DEPLOY_DIR" "$LOG_DIR"

    # Journal : tout l'affichage est dupliqué dans le fichier, sans couleurs.
    exec > >(tee >(sed -u -E 's/\x1B\[[0-9;]*[mK]//g' >>"$LOG_FILE")) 2>&1

    trap 'on_error $? $LINENO "$BASH_COMMAND"' ERR
    trap on_exit EXIT

    # Verrou : empêche deux déploiements simultanés.
    exec 9>"$LOCK_FILE"
    flock -n 9 || die "Un déploiement est déjà en cours (verrou ${LOCK_FILE})."

    printf '%s\n' "${C_BOLD}uniServices — déploiement du $(date '+%d/%m/%Y à %H:%M:%S') sur $(hostname)${C_RESET}"
    (( OPT_DRY_RUN == 1 )) && printf '%s\n' "${C_YELLOW}Mode simulation : aucune modification ne sera faite.${C_RESET}"

    check_prerequisites
    update_code
    install_php_dependencies
    build_frontend
    build_renderer
    backup_database
    run_migrations
    go_live
    reload_services
    verify
    end_step
}

main "$@"
exit

# =============================================================================
#  ANNEXE — préparation du serveur (à faire une fois, hors script)
# =============================================================================
#
#  Autoriser le rechargement de PHP-FPM sans mot de passe pour l'utilisateur
#  de déploiement (ici « deploy »), via « sudo visudo -f /etc/sudoers.d/uniservices » :
#
#      deploy ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.4-fpm
#
#  Worker du planificateur (Symfony Scheduler) supervisé par systemd, par
#  exemple /etc/systemd/system/uniservices-scheduler.service :
#
#      [Service]
#      User=deploy
#      WorkingDirectory=/chemin/vers/uniServices/back
#      ExecStart=/usr/bin/php bin/console messenger:consume scheduler_default --time-limit=3600
#      Restart=always
#
#  Le rendu des portfolios UniFolio appelle Node depuis PHP-FPM : définir
#  UNIFOLIO_NODE=/usr/bin/node (chemin absolu) dans back/.env.local.
