FROM php:8.3-fpm-bookworm

# Apply current Debian security updates before installing application dependencies.
RUN apt-get update \
    && apt-get upgrade -y --no-install-recommends \
    && apt-get install -y --no-install-recommends nginx libonig-dev \
    && docker-php-ext-install mysqli mbstring \
    && rm -rf /var/lib/apt/lists/* \
    && rm -f /etc/nginx/sites-enabled/default \
    && chown -R www-data:www-data /var/www/html

COPY nginx.conf /etc/nginx/nginx.conf
COPY www.conf /usr/local/etc/php-fpm.d/www.conf
COPY php.ini /usr/local/etc/php/conf.d/zz-security.ini
COPY index.php action.php style.css /var/www/html/
COPY entrypoint.sh /usr/local/bin/container-entrypoint

RUN chmod 0755 /usr/local/bin/container-entrypoint

WORKDIR /var/www/html
EXPOSE 8080

USER 33:33
ENTRYPOINT ["/usr/local/bin/container-entrypoint"]
