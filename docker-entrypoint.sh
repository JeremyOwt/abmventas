#!/bin/sh
# Arranque del contenedor (ver Dockerfile).
set -e

# Render manda el tráfico al puerto de la variable PORT (10000 por defecto). Apache viene
# escuchando en el 80: se lo cambia al que corresponda. Sin PORT (Docker local) queda en 80.
PORT="${PORT:-80}"
sed -ri "s/^Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# storage/uploads es donde se monta el disco persistente (render.yaml). Un disco recién montado
# es de root: Apache (www-data) no podría guardar las imágenes de productos.
mkdir -p /var/www/html/storage/uploads
chown www-data:www-data /var/www/html/storage/uploads

exec apache2-foreground
