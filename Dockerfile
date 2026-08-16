# syntax=docker/dockerfile:1

ARG GLPI_VERSION=11
ARG COMPOSER_VERSION="2-debian13-php8.4-dev"

# ---------------------------------------------------------------------------
# Builder: assemble the self-contained plugin archive with `make dist`.
# Requires make, Bun (frontend) and Composer (PHP dependencies).
# ---------------------------------------------------------------------------
FROM dhi.io/composer:${COMPOSER_VERSION} AS builder

RUN apt-get update \
    && apt-get install -y --no-install-recommends make curl unzip ca-certificates \
    && curl -fsSL https://bun.sh/install | bash \
    && mv /root/.bun/bin/bun /usr/local/bin/bun \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /src

COPY . .

RUN make dist

# ---------------------------------------------------------------------------
# Runtime image.
# ---------------------------------------------------------------------------
FROM glpi/glpi:${GLPI_VERSION}

ARG COOKIE_SECURE="1"
ARG COOKIE_HTTPONLY="1"
ARG COOKIE_SAMESITE="Lax"

# Extract the archive produced by `make dist` into the plugins directory.
COPY --from=builder /src/dist/cloud4storage-*.tar.bz2 /tmp/
RUN tar -xjf /tmp/cloud4storage-*.tar.bz2 -C /var/www/glpi/plugins/ \
    && rm -f /tmp/cloud4storage-*.tar.bz2

# Cookie/session hardening.
RUN cat <<EOF > /var/www/glpi/config/local_define.php
<?php
    ini_set('session.cookie_secure', ${COOKIE_SECURE});
    ini_set('session.cookie_httponly', ${COOKIE_HTTPONLY});
    ini_set('session.cookie_samesite', '${COOKIE_SAMESITE}');
    if (isset(\$_SERVER['HTTP_X_FORWARDED_PROTO']) && \$_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') {
        \$_SERVER['HTTPS'] = 'on';
        \$_SERVER['SERVER_PORT'] = 443;
    }
EOF
