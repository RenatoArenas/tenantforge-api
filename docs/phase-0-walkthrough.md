# Fase 0 — Qué hicimos y qué hace el código

Documento de lectura (prosa normal). La Fase 0 es un **spike**: probar tenancy + JWT + Docker antes del dominio real (Cases).

## Objetivo

Demostrar que:

1. Compose levanta Postgres 16, Redis 7, API y worker.
2. Existe un schema PostgreSQL por tenant (`tenant_demo`).
3. Un JWT con claim `tid` + header `X-Tenant` funcionan juntos (y fallan si no coinciden).
4. Hay health check real (DB + Redis), OpenAPI mínimo, ADRs y colección Postman.

No es el producto final: login/membresías/provisioning completos llegan en Fase 1.

## Stack elegido

| Pieza | Valor |
|---|---|
| Framework | Laravel 12 (plan citaba 11; Composer/security empujó a 12) |
| PHP | 8.4 en Docker |
| DB | PostgreSQL 16 |
| Cache/cola | Redis 7 |
| Tenancy | `stancl/tenancy` + `PostgreSQLSchemaManager` (prefijo `tenant_`) |
| Auth | `php-open-source-saver/jwt-auth` |

## Cómo arranca local

```bash
cd tenantforge-api
docker compose up -d --build
```

Flujo del contenedor `api` (`docker/entrypoint.sh`):

1. `composer install` si falta `vendor`.
2. Espera Postgres y Redis.
3. Copia `.env.docker` → `.env` (evita que un `.env` de host con sqlite rompa el spike).
4. `php artisan migrate` (landlord: users, tenants, domains, jobs…).
5. `php artisan spike:tenant-demo` (user spike + schema `tenant_demo` + migración tenant).
6. `php artisan serve` en `:8000`.

El `worker` usa el mismo image con `SKIP_BOOTSTRAP=1` y corre `queue:work` (provisioning async es Fase 1; el worker ya está listo).

## Mapa de piezas en código

### Infra

- `docker-compose.yml` — servicios y puertos `5432`, `6379`, `8000`.
- `Dockerfile` — PHP 8.4 CLI + extensiones (pgsql, redis, etc.).
- `.env.docker` — variables para Compose (`DB_HOST=postgres`, `REDIS_HOST=redis`, JWT secret).

### Rutas (`routes/api.php`)

Prefijo `/api/v1`:

| Método | Ruta | Auth | Rol en Fase 0 |
|---|---|---|---|
| GET | `/health` | no | Liveness Postgres + Redis |
| POST | `/auth/login` | no | Emite JWT con claim `tid` |
| GET | `/smoke` | JWT + match `X-Tenant` | Canario tenancy |

### Controllers

**`HealthController`** — intenta PDO/`select 1` y `Redis::ping()`. Todo ok → `200` + `status: ok`; si algo falla → `503` + `degraded`.

**`AuthController::login`** — valida email/password/tid opcional; busca user landlord; emite token con `claims(['tid' => …])`. Spike: no valida membresía aún (eso es Fase 1).

**`SmokeController`** — con JWT válido: lee `tid` del payload, compara con `X-Tenant` (vía middleware), busca tenant, `tenancy()->initialize()`, comprueba tabla `spike_notes`, responde JSON de canario.

### Middleware

**`AssignRequestId`** — genera o reusa `X-Request-Id` en request y response (todos los requests).

**`EnsureJwtTenantMatchesHeader`** — si falta header o claim → `403 tenant_context_required`; si no coinciden → `403 tenant_mismatch`.

### Bootstrap API-only (`bootstrap/app.php`)

Sin esto, un request sin JWT a `/api/v1/smoke` intentaba `route('login')` y devolvía **500**.

- `redirectGuestsTo`: en `api/*` lanza `AuthenticationException` en vez de redirect web.
- Exception renderers: `AuthenticationException` y `JWTException` → JSON `401` + `code: unauthenticated`.

### Modelo `Tenant`

Stancl con `id_generator` null hacía que Eloquent tratara `id` como autoincrement → schema `tenant_0`. Overrides:

- `getIncrementing(): false`
- `getKeyType(): 'string'`

Así el id `demo` → schema `tenant_demo`.

### Comando `spike:tenant-demo`

1. Crea user `spike@tenantforge.test` / `Password1!`.
2. Limpia basura histórica `tenant_0` si existía.
3. Crea fila tenant `id=demo` + domain `demo.localhost`.
4. Crea schema vía manager de stancl si no existe.
5. Inicializa tenancy, corre migraciones en `database/migrations/tenant/` (tabla `spike_notes`).

### Tenancy config

`config/tenancy.php` + `TenancyServiceProvider` — eventos stancl (crear DB al crear tenant, migrar, etc.). En el spike el comando crea schema de forma explícita para control del QA-0.

### QA / contrato

- `qa/PHASE-0.md` — checklist manual.
- `qa/smoke-check.php` — script health → login → smoke → 401 → mismatch.
- `qa/TenantForge.postman_collection.json` — colección viva (Health / Auth / Smoke).
- `openapi.yaml` — contrato mínimo.
- `docs/adr/001`…`006` — decisiones (schema-per-tenant, JWT+X-Tenant, etc.).

## Credenciales spike

| Campo | Valor |
|---|---|
| email | `spike@tenantforge.test` |
| password | `Password1!` |
| tid / X-Tenant | `demo` |
| schema | `tenant_demo` |

## Qué NO está en Fase 0 (a propósito)

- Tenants Acme/Globex y seed demo → Fase 1.
- Membresías, switch, provisioning async, logout/denylist → Fase 1.
- Cases, RBAC, impersonation → Fase 2.
- Angular → Fase 3.

## Cómo verificar rápido

```bash
docker compose exec api php qa/smoke-check.php
```

Esperado: HEALTH 200, LOGIN 200, SMOKE 200, NO_JWT 401, MISMATCH 403.

Detalle de casos: [qa/PHASE-0.md](../qa/PHASE-0.md).
