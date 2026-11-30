#!/usr/bin/env bash
#
# Deploys a release of Skribblio Tools on the production server.
#
# It is the forced command of the deploy key used by the Deploy workflow, in ~/.ssh/authorized_keys:
#
#   restrict,command="projects/skribblio/deploy.sh" ssh-ed25519 AAAA… github-actions-deploy@skribblio
#
# so that key can only run one of these commands, whatever it asks for:
#
#   check           shows the state of the server (branch, remote, local changes, versions), changes nothing
#   deploy vX.Y.Z   fast-forwards main to that release tag, which must be on origin/main, then installs it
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
            echo "Usage: check | deploy vX.Y.Z" >&2
            exit 64
            ;;
    esac
}

check() {
    echo "Directory: $(pwd)"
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
    local tag=$1

    if ! [[ $tag =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
        echo "'$tag' is not a release tag such as v2.1.0" >&2
        exit 64
    fi

    if [[ $(git branch --show-current) != main ]]; then
        echo "The server is not on main" >&2
        exit 1
    fi

    echo "Deploying $tag"
    git fetch --tags origin main

    if ! git merge-base --is-ancestor "refs/tags/$tag" origin/main; then
        echo "$tag is not on origin/main" >&2
        exit 1
    fi

    git merge --ff-only "refs/tags/$tag"

    php artisan down --retry=15
    trap 'php artisan up' EXIT

    composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader
    npm ci --no-audit --no-fund
    npm run build
    php artisan migrate --force
    php artisan optimize
    php artisan queue:restart
}

main "$@"
exit
