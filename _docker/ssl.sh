#!/bin/bash
#
# Runs on the HOST, from anywhere. Let's Encrypt certificate for the site.
# DNS for every name below must already point to this server.
# One certificate (stored as "leadformcraft.ru") covers all of them; rerun "issue" after adding a name.
#
#   bash _docker/ssl.sh issue [email]   # first certificate, then nginx switches to HTTPS
#   bash _docker/ssl.sh renew           # run daily by leadformcraft-ssl-renew.timer
#
set -euo pipefail

cd "$(dirname "$0")/.."

certbot="docker compose --profile certbot run --rm certbot"

case "${1:-}" in
    issue)
        if [ -n "${2:-}" ]; then
            account=(--email "$2")
        else
            account=(--register-unsafely-without-email)
        fi
        $certbot certonly --webroot -w /var/www/certbot \
            --cert-name leadformcraft.ru --expand \
            -d leadformcraft.ru -d www.leadformcraft.ru -d app.leadformcraft.ru \
            "${account[@]}" --agree-tos --non-interactive
        # start.sh picks the HTTPS config once the certificate exists
        docker compose restart nginx
        ;;
    renew)
        $certbot renew --quiet
        docker compose exec -T nginx nginx -s reload
        ;;
    *)
        echo "Usage: $0 issue [email] | renew" >&2
        exit 1
        ;;
esac
