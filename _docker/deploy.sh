#!/bin/bash
#
# Runs INSIDE the app container. From the project root on the host:
#   docker compose exec -T app bash _docker/deploy.sh
#
set -e

cd /var/www

composer install --no-dev --optimize-autoloader --no-interaction

npm ci
npm run build

php artisan migrate --force
[ -L public/storage ] || php artisan storage:link

chown -R www-data:www-data storage bootstrap/cache

php artisan optimize
php artisan queue:restart

cp _docker/supervisor/supervisord.conf /etc/supervisor/supervisord.conf
supervisorctl update
# On the very first deploy the workers gave up before vendor/ existed; start whatever is not running
supervisorctl start all
# The Telegram support poller is a long-running process: restart it to load the new code
supervisorctl restart laravel-support-telegram:*
