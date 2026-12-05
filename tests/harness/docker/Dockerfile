# Interpreters for the release gate. Nothing here is installed on the machine
# running the gate. Build with --build-arg PHP=<minor> and --target <name>.
ARG PHP=8.2

# What the Pest suite and the linters need, matching the extensions and tools
# the plugin's CI installs: gd with FreeType and JPEG (the engine draws maps),
# gmp, intl, mbstring, pcntl (the concurrency tests fork), rrdtool and fping
# (the data sources call them), git (the coverage suite reads history) and
# gettext (the i18n suite rebuilds the template).
FROM php:${PHP}-cli AS unit
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        git gettext procps rrdtool fping \
        libgmp-dev libonig-dev libpng-dev libjpeg-dev libfreetype-dev libicu-dev; \
    docker-php-ext-configure gd --with-freetype --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" gd gmp intl mbstring pcntl; \
    rm -rf /var/lib/apt/lists/*
RUN printf 'memory_limit=1G\ndate.timezone=UTC\n' > "$PHP_INI_DIR/conf.d/zz-gate.ini"

# The unit image plus pcov, for the changed-line coverage check. pcov is built
# only for the PHP this target is asked for, not for the whole matrix.
FROM unit AS coverage
RUN set -eux; \
    pecl install pcov; \
    docker-php-ext-enable pcov; \
    rm -rf /tmp/pear

# What a live Cacti 1.2.x needs to install, poll and draw graphs and maps.
FROM unit AS live
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        snmp mariadb-client \
        libxml2-dev libsnmp-dev libldap2-dev; \
    docker-php-ext-install -j"$(nproc)" mysqli pdo_mysql sockets snmp ldap; \
    rm -rf /var/lib/apt/lists/*
# Cacti's installer reads the loaded php.ini to check recommended settings, and
# the official image ships none.
RUN set -eux; \
    cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"; \
    printf 'date.timezone=UTC\nmemory_limit=512M\nmax_execution_time=60\npost_max_size=256M\n' > "$PHP_INI_DIR/conf.d/zz-cacti.ini"
# Containers from this image run as an ordinary user unless the suite asks for
# root (stack.sh does, for the live web container).
USER www-data
