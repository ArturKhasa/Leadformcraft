# LeadFormConstructor

Laravel 13 + Vue 3 (Vite, Tailwind 4). Production: [app.leadformcraft.ru](https://app.leadformcraft.ru);
`leadformcraft.ru` and `www` redirect there.

## Local development

```sh
composer install
npm install
cp .env.example .env   # then fill in DB_*
php artisan key:generate
php artisan migrate
php artisan serve      # and in another terminal: npm run dev
```

Tests run on in-memory SQLite: `php artisan test`.

## Deploy

Push to `main`. On the server a systemd timer (`leadformcraft-autodeploy.timer`) runs
`_docker/autodeploy.sh` every minute; when `origin/main` has new commits it pulls them,
rebuilds the image if `_docker/app` or `_docker/supervisor` changed, and runs
`_docker/deploy.sh` inside the app container (composer, npm build, migrations, caches).

- Project path on the server: `/var/www/LeadFormConstructor`
- Deploy log: `journalctl -u leadformcraft-autodeploy`
- Stack: `docker-compose.yml` (php-fpm + supervisor, nginx); PostgreSQL is external
- The server keeps its own `.env`, it is not in the repository

## HTTPS

Once DNS for `app.leadformcraft.ru`, `leadformcraft.ru` and `www.leadformcraft.ru` points to the server, run there:

```sh
bash /var/www/LeadFormConstructor/_docker/ssl.sh issue you@example.com
```

nginx switches to HTTPS on its own; `leadformcraft-ssl-renew.timer` renews the certificate.
