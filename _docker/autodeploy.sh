#!/bin/bash
#
# Runs on the HOST every minute via the leadformcraft-autodeploy.timer systemd unit
# (see _docker/systemd). Deploys only when origin/main has new commits.
#
# To deploy: push to main. Nothing else is needed.
#
# Logs: journalctl -u leadformcraft-autodeploy
#
set -euo pipefail

cd /var/www/LeadFormConstructor

# Skip if the previous deploy is still running
exec 9>/tmp/leadformcraft-deploy.lock
flock -n 9 || exit 0

git fetch -q origin main

if [ "$(git rev-parse HEAD)" = "$(git rev-parse origin/main)" ]; then
    exit 0
fi

echo "=== $(date '+%F %T') deploy started: $(git log --oneline -1 origin/main)"

previousHead="$(git rev-parse HEAD)"
git merge --ff-only origin/main

# Rebuild the app image only when its build inputs changed: a full rebuild takes several minutes
if git diff --quiet "$previousHead" HEAD -- _docker/app _docker/supervisor; then
    docker compose up -d --remove-orphans
else
    docker compose up -d --build --remove-orphans
fi

docker compose exec -T app bash _docker/deploy.sh

# nginx reads its config only on start
if ! git diff --quiet "$previousHead" HEAD -- _docker/nginx; then
    docker compose restart nginx
fi

echo "=== $(date '+%F %T') deploy finished"
