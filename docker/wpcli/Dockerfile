# WP-CLI image for local development: the official wordpress:cli image plus
# Composer (for dev dependencies and tests) and git (used by Composer and by
# "wp package install" for Git-hosted packages).
ARG WPCLI_IMAGE=wordpress:cli-3.0.1-php8.3
ARG COMPOSER_IMAGE=composer:2.9.8

FROM ${COMPOSER_IMAGE} AS composer

FROM ${WPCLI_IMAGE}

USER root

RUN apk add --no-cache git

COPY --from=composer /usr/bin/composer /usr/local/bin/composer

# Run as uid/gid 33 (www-data in the Debian-based wordpress image) so files
# created by WP-CLI in the shared WordPress volume stay writable by Apache.
# The directories below back named volumes and must be owned by that user.
RUN mkdir -p /var/wpcli/packages /var/wpcli/composer /workspace/vendor \
	&& chown -R 33:33 /var/wpcli /workspace

ENV HOME=/var/wpcli \
	COMPOSER_HOME=/var/wpcli/composer \
	WP_CLI_PACKAGES_DIR=/var/wpcli/packages

# The /workspace bind mount is owned by the host user.
RUN git config --system --add safe.directory /workspace

USER 33:33
