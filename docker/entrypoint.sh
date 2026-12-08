#!/usr/bin/env bash
set -euo pipefail

cd /var/www/html

if [ ! -f vendor/autoload.php ]; then
  echo "[entrypoint] composer install..."
  composer install --no-interaction --prefer-dist --no-audit
fi

echo "[entrypoint] waiting for postgres..."
until php -r 'try { new PDO("pgsql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT").";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); exit(0);} catch (Throwable $e) { exit(1);}'; do
  sleep 1
done

echo "[entrypoint] waiting for redis..."
until php -r 'try { $r=new Redis(); $r->connect(getenv("REDIS_HOST") ?: "redis", (int)(getenv("REDIS_PORT") ?: 6379), 1.0); exit($r->ping() ? 0 : 1);} catch (Throwable $e) { exit(1);}'; do
  sleep 1
done

# Always keep .env aligned with docker defaults for Compose (host IDE may create a local .env)
cp .env.docker .env

if [ "${SKIP_BOOTSTRAP:-0}" != "1" ]; then
  php artisan migrate --force --no-interaction
  php artisan db:seed-demo --no-interaction
fi

exec "$@"
