#!/usr/bin/env bash
# Starts the CMS with Docker and fills it with demo content, in one step.
#
#   ./docker/setup.sh           first run, or after pulling changes (keeps the data)
#   ./docker/setup.sh --fresh   erases the database and loads the demo content again
set -euo pipefail
cd "$(dirname "$0")/.."

if ! command -v docker >/dev/null 2>&1; then
    echo "O Docker não está instalado. Instala o Docker Desktop, ou arranca sem Docker com o PostgreSQL do Homebrew (passos no README, em \"Sem Docker\")." >&2
    exit 1
fi

if [ ! -f .env ]; then
    cp .env.example .env
    echo "Criado o .env a partir do .env.example"
fi

# Docker runs its own PostgreSQL ("db" container) and serves on port 8080: switch .env from the
# no-Docker defaults (PostgreSQL on 127.0.0.1, port 8000). An older .env with SQLite is switched too.
# The database password is random; the "db" container is created with it on its first start.
if grep -qE '^DB_HOST=(127\.0\.0\.1|localhost)$|^DB_CONNECTION=sqlite' .env; then
    sed -i.bak -E '/^#? ?DB_(CONNECTION|HOST|PORT|DATABASE|USERNAME|PASSWORD)=/d; s|^APP_URL=http://localhost:8000|APP_URL=http://localhost:8080|' .env && rm -f .env.bak
    [ -n "$(tail -c 1 .env)" ] && echo >> .env
    printf 'DB_CONNECTION=pgsql\nDB_HOST=db\nDB_PORT=5432\nDB_DATABASE=cms\nDB_USERNAME=cms\nDB_PASSWORD=%s\n' "$(openssl rand -hex 16)" >> .env
    echo "O .env passou a usar o PostgreSQL do Docker e a porta 8080"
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
  Painel:                ${app_url}/admin   (admin@example.test ou editor@example.test)
  Palavra-passe:         a que aparece mais acima em "Palavra-passe:" quando a demonstração é carregada,
                         ou a de CMS_DEMO_PASSWORD no .env
  Base de dados (Adminer): http://localhost:8081   (utilizador cms, palavra-passe em DB_PASSWORD no .env)
  Emails de teste:       http://localhost:8025
MSG
