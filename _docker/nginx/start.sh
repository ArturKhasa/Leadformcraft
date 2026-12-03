#!/bin/sh
#
# nginx container entry point: serves HTTPS as soon as a certificate exists, plain HTTP until then.
#
set -e

if [ -f /etc/letsencrypt/live/leadformcraft.ru/fullchain.pem ]; then
    source=/etc/nginx/project/conf.d-ssl
else
    source=/etc/nginx/project/conf.d
fi

rm -f /etc/nginx/conf.d/*.conf
cp "$source"/*.conf /etc/nginx/conf.d/

exec nginx -g 'daemon off;'
