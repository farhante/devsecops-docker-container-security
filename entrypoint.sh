#!/bin/sh
set -eu
mkdir -p /run/nginx /var/log/nginx
php-fpm -D
exec nginx -g 'daemon off;'
