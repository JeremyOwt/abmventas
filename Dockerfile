FROM php:8.2-apache

# Extensiones: mysqli para la base, gd para mPDF (comprobantes PDF; mPDF >= 8.1.3 la exige).
# mbstring, curl y openssl ya vienen compiladas en la imagen oficial. unzip lo usa Composer.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev libfreetype6-dev unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install mysqli pdo pdo_mysql gd \
    && rm -rf /var/lib/apt/lists/*

# Composer (binario oficial) para instalar las dependencias PHP desde composer.lock.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Primero solo composer.json/lock: si no cambian, Docker reutiliza esta capa y no reinstala.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --optimize-autoloader

# Copiar el resto de la app (ver .dockerignore: ni secretos.php ni el vendor de Composer local —
# en producción la configuración llega por variables de entorno: DB_HOST, DB_USER,
# APP_ENCRYPTION_KEY, etc.)
COPY . /var/www/html/

# Habilitar mod_rewrite y mod_headers
RUN a2enmod rewrite headers

# La imagen oficial trae AllowOverride None (ignora .htaccess), así que el blindaje de la carpeta
# de subidas (ver storage/uploads/.htaccess) se replica acá directo en la config de Apache:
# nunca ejecutar código subido por usuarios.
RUN printf '%s\n' \
    '<Directory /var/www/html/storage/uploads>' \
    '    php_flag engine off' \
    '    Options -ExecCGI -Indexes' \
    '    <FilesMatch "\.(php\d?|phtml|phar|pht|phps|cgi|pl|py|sh|asp|aspx|jsp|shtml|htaccess)$">' \
    '        Require all denied' \
    '    </FilesMatch>' \
    '    Header set X-Content-Type-Options "nosniff"' \
    '</Directory>' \
    > /etc/apache2/conf-available/uploads-seguro.conf \
    && a2enconf uploads-seguro

# Establecer permisos correctos
RUN chown -R www-data:www-data /var/www/html
