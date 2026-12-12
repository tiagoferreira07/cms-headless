#!/usr/bin/env bash
# Starts the CMS with Docker and fills it with demo content, in one step.
#
#   ./docker/setup.sh           first run, or after pulling changes (keeps the data)
#   ./docker/setup.sh --fresh   erases the database and loads the demo content again
set -euo pipefail
cd "$(dirname "$0")/.."

if [ ! -f .env ]; then
    cp .env.example .env
    echo "Criado o .env a partir do .env.example"
fi

# The key goes into .env before the containers start, because they read .env only when they start.
if ! grep -q '^APP_KEY=base64:' .env; then
    key="base64:$(openssl rand -base64 32)"
    sed -i.bak "s|^APP_KEY=.*|APP_KEY=${key}|" .env && rm -f .env.bak
    echo "Gerada a APP_KEY"
fi

docker compose up -d --build --wait db
docker compose up -d --build

docker compose exec -T app composer install --no-interaction --no-progress

if [ "${1:-}" = "--fresh" ]; then
    docker compose exec -T app php artisan migrate:fresh --seed --force
else
    docker compose exec -T app php artisan migrate --seed --force
fi
docker compose exec -T app php artisan storage:link 2>/dev/null || true

# Admin panel and demo site assets. Uses your Node if you have it, otherwise a Node container.
if command -v npm >/dev/null 2>&1; then
    npm install --no-audit --no-fund && npm run build
else
    docker run --rm -v "$PWD":/app -w /app node:22-alpine sh -c "npm ci --no-audit --no-fund && npm run build"
fi

app_url=$(grep '^APP_URL=' .env | cut -d= -f2-)
cat <<MSG

Pronto.
  Site de demonstração:  ${app_url}
  Painel:                ${app_url}/admin   (admin@example.test / password)
  Base de dados (Adminer): http://localhost:8081
  Emails de teste:       http://localhost:8025
MSG
