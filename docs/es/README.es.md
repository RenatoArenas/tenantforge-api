# TenantForge API (ES)

> Versión en español. El documento canónico es el [README en inglés](../../README.md).

API multi-tenant de mesa de soporte: una app Laravel que aísla a cada cliente en su propio schema de PostgreSQL, emite JWT con claim de tenant opcional y expone el dominio de cases más una superficie de admin de plataforma.

UI compañera: [tenantforge-web](https://github.com/RenatoArenas/tenantforge-web).

## Qué hace

- **Tenancy schema-per-tenant** con `stancl/tenancy` (schemas `tenant_{slug}`). Datos centrales (users, memberships, tenants) en el schema público; cases dentro del schema del tenant activo.
- **Auth JWT** (claim `tid` si hay una sola membership ready). Rutas tenant-scoped también exigen header `X-Tenant` y rechazan tenants suspendidos / no ready.
- **API de cases** — crear/listar/filtrar/ordenar, transiciones de estado, comentarios, reglas de assignee y timeline de eventos (incluye cambios de título/descripción).
- **Platform admin** — provisionar tenants en async (worker de cola), suspender/activar/reintentar, listar members para impersonation, impersonar con motivo auditable.
- **Contrato + kit QA** — `openapi.yaml`, colección Postman viva en `qa/` y tests PHPUnit de foundations y domain.

## Stack

| Capa | Elección |
|---|---|
| Runtime | PHP 8.4, Laravel 12 |
| Datos | PostgreSQL 16, Redis 7 |
| Tenancy | `stancl/tenancy` (schema manager) |
| Auth | `php-open-source-saver/jwt-auth` |
| Jobs | Cola Redis + contenedor `queue:work` |
| Local | Docker Compose |

## Prerrequisitos

- Docker Desktop (o equivalente) con Compose v2
- Puertos libres: `8000` (API), `5432` (Postgres), `6379` (Redis)

## Inicio rápido

```bash
git clone https://github.com/RenatoArenas/tenantforge-api.git
cd tenantforge-api
docker compose up -d --build
```

El entrypoint espera Postgres/Redis, corre migraciones y siembra tenants demo. Cuando esté sano:

```bash
curl http://localhost:8000/api/v1/health
```

Esperado: HTTP 200 con Postgres + Redis OK.

### Usuarios demo

Password de todos los seeds: `Password1!` (solo demo).

| Email | Rol / comportamiento |
|---|---|
| `owner@acme.test` | Owner Acme — entra con `tid=acme` |
| `agent@acme.test` | Agent Acme — permisos de case más estrechos |
| `multi@tenantforge.test` | Multi-tenant — `tid` null hasta `POST /tenants/switch` |
| `admin@tenantforge.test` | Platform admin — tenants + impersonation |
| `owner@globex.test` | Owner Globex — para probar aislamiento |

## Probar con Postman (recomendado)

La forma más rápida de ejercitar el contrato sin UI:

1. Abre Postman e importa:
   - [`qa/TenantForge.postman_collection.json`](../../qa/TenantForge.postman_collection.json) — colección viva (Health, Auth, Tenant, Cases, Platform)
   - [`qa/TenantForge.local.postman_environment.json`](../../qa/TenantForge.local.postman_environment.json) — `baseUrl` + credenciales locales
2. Selecciona el environment **TenantForge local**.
3. Corre **POST Login** (owner/platform/multi): los scripts guardan `accessToken` / `tid`.
4. Las rutas tenant-scoped ya mandan Bearer + header `X-Tenant`.

Detalle de carpetas y convenciones: [`qa/README.md`](../../qa/README.md).

```bash
# Tests automatizados (dentro del contenedor API)
docker compose exec api php artisan test
```

## Emparejar con el front

1. Deja esta API en `http://localhost:8000`.
2. En [tenantforge-web](https://github.com/RenatoArenas/tenantforge-web): `npm install && npm start` → `http://localhost:4200`.
3. CORS usa `FRONTEND_URL` en `.env.docker` (default `http://localhost:4200`).

## Notas de configuración

- `.env` está gitignoreado. Compose carga **`.env.docker`** (valores demo locales — rota antes de un deploy real).
- No subas un `.env` personal con keys de producción.

## Licencia

Código de portafolio — pregunta antes de reutilizarlo en un producto comercial.
