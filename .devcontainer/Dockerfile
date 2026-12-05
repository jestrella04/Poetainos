FROM php:8.5-fpm

# Install system dependencies and PHP extensions
RUN apt-get update && apt-get install -y \
        git \
        unzip \
        libzip-dev \
        curl \
        gnupg \
        ca-certificates \
        lsb-release \
        build-essential \
        libfreetype-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libgmp-dev \
        && docker-php-ext-configure gd --with-jpeg --with-freetype \
        && docker-php-ext-install -j$(nproc) pdo_mysql gd pcntl sockets gmp bcmath \
        && docker-php-ext-enable pdo_mysql gd pcntl sockets gmp bcmath \
        && apt-get purge -y --auto-remove build-essential \
        && rm -rf /var/lib/apt/lists/*

# Install Node.js 24 (via NodeSource)
RUN curl -fsSL https://deb.nodesource.com/setup_24.x | bash - \
    && apt-get update && apt-get install -y nodejs \
    && npm --version

# Install Chromium's runtime libraries for Pest's browser (Playwright) testing plugin.
# Delegated to Playwright's own installer rather than a hand-picked apt list: it
# detects the base image's distro/codename and resolves the correct package names
# (which differ across Debian releases), instead of us hardcoding names that can
# silently go stale. The browser binary itself is downloaded by devcontainer.json's
# postCreateCommand, with the project's locked Playwright version, so it matches the
# version Pest's browser plugin runs instead of whatever @latest is at image build time.
RUN npx --yes playwright@latest install-deps chromium

# Install Inkscape CLI (used for SVG -> PNG/PDF conversion)
RUN apt-get update \
    && apt-get install -y --no-install-recommends inkscape \
    && rm -rf /var/lib/apt/lists/*

# Install Composer globally
RUN curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php \
    && php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer \
    && rm /tmp/composer-setup.php \
    && composer --version

# Create a non-root user
RUN useradd -m -u 1000 -s /bin/bash jon

# Pre-create the mount points for the persistent named volumes (see docker-compose.yml)
# owned by jon: Docker seeds an empty named volume with the image directory's ownership,
# otherwise the volumes would be created root-owned and unwritable for the remote user.
RUN mkdir -p /commandhistory /home/jon/.claude \
    && touch /commandhistory/.bash_history \
    && chown -R jon:jon /commandhistory /home/jon/.claude \
    && echo 'export PROMPT_COMMAND="history -a${PROMPT_COMMAND:+; $PROMPT_COMMAND}"' >> /home/jon/.bashrc \
    && echo 'export HISTFILE=/commandhistory/.bash_history' >> /home/jon/.bashrc

# Set working directory
WORKDIR /var/www/poetainos