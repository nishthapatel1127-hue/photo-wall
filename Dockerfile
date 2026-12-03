FROM php:8.3-apache
RUN apt-get update && apt-get install -y libjpeg62-turbo-dev libpng-dev libwebp-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp && docker-php-ext-install gd \
 && rm -rf /var/lib/apt/lists/*
COPY src /var/www/app/src
COPY public /var/www/app/public
RUN sed -ri 's#/var/www/html#/var/www/app/public#' /etc/apache2/sites-available/000-default.conf \
 && printf '<Directory /var/www/app/public>\n Require all granted\n</Directory>\n' >> /etc/apache2/apache2.conf \
 && printf 'upload_max_filesize=8M\npost_max_size=45M\nmemory_limit=256M\n' > /usr/local/etc/php/conf.d/uploads.ini \
 && mkdir -p /data && chown www-data /data
ENV STORAGE_DIR=/data
VOLUME /data
