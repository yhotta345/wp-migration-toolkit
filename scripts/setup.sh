#!/usr/bin/env bash
# Sets up the local development environment. Safe to run repeatedly.
#
#   cp .env.example .env
#   ./scripts/setup.sh
#
# Use ENV_FILE to run a second, independent environment (for example the
# minimum supported versions) next to the default one:
#
#   ENV_FILE=.env.min ./scripts/setup.sh
#
# Steps: start containers, install WordPress (if needed), install Composer
# dev dependencies, install this repository as a WP-CLI package from the
# local path, and seed the small fixture set.
set -euo pipefail

cd "$(dirname "$0")/.."

ENV_FILE="${ENV_FILE:-.env}"
if [[ ! -f "${ENV_FILE}" ]]; then
	echo "Missing ${ENV_FILE}. Run: cp .env.example ${ENV_FILE}" >&2
	exit 1
fi

set -a
# shellcheck disable=SC1090 # The env file path is chosen at run time.
source "${ENV_FILE}"
set +a

compose() {
	docker compose --env-file "${ENV_FILE}" "$@"
}

wpcli() {
	compose run --rm -T wpcli "$@"
}

echo "==> Building the WP-CLI image and starting containers"
compose build wpcli
compose up -d --wait db wordpress

SITE_URL="http://localhost:${WP_PORT:-8080}"

if wpcli wp core is-installed >/dev/null 2>&1; then
	echo "==> WordPress is already installed"
else
	echo "==> Installing WordPress at ${SITE_URL}"
	wpcli wp core install \
		--url="${SITE_URL}" \
		--title="Migration Toolkit Dev" \
		--admin_user="${WP_ADMIN_USER:-admin}" \
		--admin_password="${WP_ADMIN_PASSWORD:-admin-local-only}" \
		--admin_email="${WP_ADMIN_EMAIL:-admin@example.com}" \
		--skip-email
fi

echo "==> Installing Composer dev dependencies"
compose run --rm -T --workdir /workspace wpcli composer install --no-interaction --no-progress

PACKAGE_NAME="$(sed -n 's/^    "name": "\(.*\)",$/\1/p' composer.json | head -n 1)"

if wpcli wp package list --fields=name --format=csv | grep -qx "${PACKAGE_NAME}"; then
	echo "==> WP-CLI package ${PACKAGE_NAME} is already installed"
else
	echo "==> Installing ${PACKAGE_NAME} as a WP-CLI package from /workspace"
	wpcli wp package install /workspace
fi

echo "==> Seeding the small fixture set"
wpcli wp eval-file /workspace/scripts/seed.php small

echo
echo "Done. Try:"
echo "  docker compose run --rm wpcli wp migration audit"
