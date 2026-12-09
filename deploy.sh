#!/usr/bin/env bash
#
# Deploys Gribouille on the server: a release of main in production, the latest push of the staging branch in staging.
#
# Each copy of the application (projects/gribouille, projects/gribouille-staging) has its own deploy key, used by the
# Deploy or the Deploy staging workflow, whose forced command in ~/.ssh/authorized_keys is that copy's script:
#
#   restrict,command="projects/gribouille/deploy.sh" ssh-ed25519 AAAA… github-actions-deploy@gribouille
#   restrict,command="projects/gribouille-staging/deploy.sh" ssh-ed25519 AAAA… github-actions-deploy@gribouille-staging
#
# so that key can only run one of these commands, whatever it asks for:
#
#   check           shows the state of the server (branch, remote, local changes, versions), changes nothing
#   deploy vX.Y.Z   in production (APP_ENV=production, or none): fast-forwards main to that release tag, which must be
#                   on origin/main, then installs it
#   deploy <sha>    elsewhere: resets the staging branch to that full commit hash, which must be the tip of
#                   origin/staging (the branch can be force-pushed and its local changes are dropped), then installs it
#
# The whole script is read before anything runs (main is called on the last line), as deploying replaces this file.

set -euo pipefail

main() {
    cd "$(dirname "${BASH_SOURCE[0]}")"

    local -a args
    read -r -a args <<< "${SSH_ORIGINAL_COMMAND:-$*}"

    case "${args[0]:-}" in
        check)
            check
            ;;
        deploy)
            deploy "${args[1]:-}"
            ;;
        *)
            echo "Usage: check | deploy vX.Y.Z (production) | deploy <commit sha> (staging)" >&2
            exit 64
            ;;
    esac
}

check() {
    echo "Directory: $(pwd)"
    echo "Env:       $(environment)"
    echo "Branch:    $(git branch --show-current)"
    echo "Origin:    $(git remote get-url origin)"
    echo "Version:   $(git describe --tags --always)"
    echo "Changes:"
    git status --short
    php --version | head -n 1
    composer --version
    echo "Node $(node --version), npm $(npm --version)"
}

deploy() {
    local target=$1

    if [[ $(environment) == production ]]; then
        deploy_release "$target"
    else
        deploy_staging "$target"
    fi

    php artisan down --retry=15
    trap 'php artisan up' EXIT

    composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader
    npm ci --no-audit --no-fund
    npm run build
    php artisan migrate --force
    php artisan optimize
    php artisan queue:restart
    php artisan reverb:restart
}

deploy_release() {
    local tag=$1

    if ! [[ $tag =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
        echo "'$tag' is not a release tag such as v2.1.0" >&2
        exit 64
    fi

    if [[ $(git branch --show-current) != main ]]; then
        echo "The server is not on main" >&2
        exit 1
    fi

    echo "Deploying $tag in production"
    git fetch --tags origin main

    if ! git merge-base --is-ancestor "refs/tags/$tag" origin/main; then
        echo "$tag is not on origin/main" >&2
        exit 1
    fi

    git merge --ff-only "refs/tags/$tag"
}

deploy_staging() {
    local commit=$1

    if ! [[ $commit =~ ^[0-9a-f]{40}$ ]]; then
        echo "'$commit' is not a full commit hash" >&2
        exit 64
    fi

    if [[ $(git branch --show-current) != staging ]]; then
        echo "The server is not on staging" >&2
        exit 1
    fi

    echo "Deploying $commit in $(environment)"
    git fetch origin staging

    if [[ $(git rev-parse origin/staging) != "$commit" ]]; then
        echo "$commit is not the tip of origin/staging: a newer push deploys it" >&2
        exit 1
    fi

    git reset --hard "$commit"
}

# The APP_ENV of this copy's .env, production when it is missing so that a doubt never loosens the rules.
environment() {
    local value
    value=$(sed -n 's/^APP_ENV=["'\'']\{0,1\}\([A-Za-z]*\).*/\1/p' .env 2>/dev/null | tail -n 1)
    echo "${value:-production}"
}

main "$@"
exit
