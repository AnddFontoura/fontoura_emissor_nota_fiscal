FROM php:8.4-fpm

# Dependências de sistema + extensões PHP usadas pela aplicação.
# - openssl/dom/xml: leitura do certificado A1 (.pfx) e assinatura XMLDSig da DPS
# - zlib: compressão GZip exigida pela API da NFS-e Nacional
# - intl/bcmath: formatação e cálculos monetários
# - sockets: php-amqplib (fila RabbitMQ/CloudAMQP, igual ao sisbrasfute)
RUN apt-get update && apt-get install -y --no-install-recommends \
        git curl unzip zip libzip-dev libicu-dev libxml2-dev libonig-dev \
        libpng-dev libjpeg-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql mbstring bcmath intl zip gd pcntl dom xml sockets \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# OpenSSL 3 não lê PFX com algoritmos legados (RC2/3DES), comuns em certificados
# A1 emitidos por ACs brasileiras. Habilita o provider "legacy".
RUN printf '\n[openssl_init]\nproviders = provider_sect\n[provider_sect]\ndefault = default_sect\nlegacy = legacy_sect\n[default_sect]\nactivate = 1\n[legacy_sect]\nactivate = 1\n' >> /usr/lib/ssl/openssl.cnf \
    && sed -i 's/^#\?\s*openssl_conf\s*=.*/openssl_conf = openssl_init/' /usr/lib/ssl/openssl.cnf \
    && grep -q '^openssl_conf' /usr/lib/ssl/openssl.cnf || sed -i '1i openssl_conf = openssl_init' /usr/lib/ssl/openssl.cnf

# Node 22 (npm) (o front usa Vite+ / Inertia 3, que exigem Node >= 20)
RUN curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y nodejs && apt-get clean

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/app.ini

ARG USER_ID=1000
ARG GROUP_ID=1000
RUN groupadd -f -g ${GROUP_ID} app && useradd -l -u ${USER_ID} -g ${GROUP_ID} -m app

WORKDIR /var/www
USER app
