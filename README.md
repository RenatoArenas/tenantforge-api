# TenantForge API

> **Español:** [docs/es/README.es.md](docs/es/README.es.md)

Multi-tenant support-desk API built as a portfolio piece: one Laravel app that isolates each customer in its own PostgreSQL schema, issues JWTs with an optional tenant claim, and exposes a cases domain plus a small platform-admin surface.

Companion UI: [tenantforge-web](https://github.com/RenatoArenas/tenantforge-web).

## What it does

- **Schema-per-tenant tenancy** with `stancl/tenancy` (`tenant_{slug}` schemas). Central data (users, memberships, tenants) stays in the public schema; case data lives inside the active tenant schema.
- **JWT auth** (`tid` claim when the user has a single ready membership). Tenant-scoped routes also require the `X-Tenant` header and refuse suspended / not-ready tenants.
- **Cases API** — create/list/filter/sort, status transitions, comments, assignee rules, and a timeline of domain events (including title/description changes).
- **Platform admin** — provision tenants asynchronously (queue worker), suspend/activate/retry, list members for impersonation, impersonate with an auditable reason.
- **Contract + QA kit** — `openapi.yaml`, a living **Postman** collection under `qa/`, and PHPUnit feature tests for foundations and domain flows.

## Stack

| Layer | Choice |
|---|---|
| Runtime | PHP 8.4, Laravel 12 |
| Data | PostgreSQL 16, Redis 7 |
| Tenancy | `stancl/tenancy` (schema manager) |
| Auth | `php-open-source-saver/jwt-auth` |
| Jobs | Redis queue + `queue:work` container |
| Local run | Docker Compose |

## Prerequisites

- Docker Desktop (or equivalent) with Compose v2
- Ports free: `8000` (API), `5432` (Postgres), `6379` (Redis)

## Quick start

```bash
git clone https://github.com/RenatoArenas/tenantforge-api.git
cd tenantforge-api
docker compose up -d --build
```

The API entrypoint waits for Postgres/Redis, runs migrations, and seeds the demo tenants. When healthy:

```bash
curl http://localhost:8000/api/v1/health
```

Expected: HTTP 200 with Postgres + Redis OK.

### Demo users

Password for every seeded user: `Password1!` (demo only).

| Email | Role / behaviour |
|---|---|
| `owner@acme.test` | Acme owner — lands with `tid=acme` |
| `agent@acme.test` | Acme agent — narrower case permissions |
| `multi@tenantforge.test` | Multi-tenant — `tid` null until `POST /tenants/switch` |
| `admin@tenantforge.test` | Platform admin — tenants + impersonation |
| `owner@globex.test` | Globex owner — use to prove isolation |

### Useful commands

```bash
# Feature tests (inside the API container)
docker compose exec api php artisan test

# Reset local DB volume and reseed
docker compose down -v
docker compose up -d --build

# Tail API logs
docker compose logs -f api worker
```

## Try it in Postman (recommended)

Fastest way to exercise the HTTP contract without the UI:

1. Open Postman and **Import**:
   - [`qa/TenantForge.postman_collection.json`](qa/TenantForge.postman_collection.json) — living collection (Health, Auth, Tenant, Cases, Platform)
   - [`qa/TenantForge.local.postman_environment.json`](qa/TenantForge.local.postman_environment.json) — local `baseUrl` + demo credentials
2. Select the **TenantForge local** environment.
3. Run **POST Login** (owner / platform / multi). Test scripts store `accessToken` and `tid`.
4. Tenant-scoped requests already send `Authorization: Bearer {{accessToken}}` and `X-Tenant: {{tid}}`.

Folder layout and conventions: [`qa/README.md`](qa/README.md). Keep extending this one collection — do not add per-phase Postman files.

## Pair with the web app

1. Keep this API on `http://localhost:8000`.
2. In [tenantforge-web](https://github.com/RenatoArenas/tenantforge-web): `npm install && npm start` → `http://localhost:4200`.
3. CORS is driven by `FRONTEND_URL` in `.env.docker` (default `http://localhost:4200`).

The SPA stores the JWT in `sessionStorage` and sends `Authorization: Bearer …` plus `X-Tenant` on tenant-scoped calls.

## Project layout (high level)

```text
app/Actions          Use-case classes (login token, cases, events, …)
app/Support          Tenancy context, list filters/sort helper, permissions
app/Jobs             ProvisionTenantJob (async schema + seed)
database/migrations  Central + tenant migrations
qa/                  Postman collection, phase checklists
openapi.yaml         HTTP contract (paths / request shapes)
docker-compose.yml   postgres + redis + api + worker
```

## Configuration notes

- `.env` is gitignored. Compose loads **`.env.docker`** (local demo values only — rotate before any real deploy).
- Do not commit a personal `.env` with production keys.
- JWT secret and `APP_KEY` in `.env.docker` are for localhost demos, not shared environments.

## API surface (map)

| Area | Examples |
|---|---|
| Health | `GET /api/v1/health` |
| Auth | `POST /api/v1/auth/login`, `logout`, `GET /me` |
| Tenant | `POST /tenants/switch`, `GET /tenant/members` |
| Cases | `GET/POST /cases`, `PATCH /cases/{id}`, `POST /cases/{id}/events` |
| Platform | `CRUD-ish tenants`, `…/members`, impersonate start/stop |

Full detail: [`openapi.yaml`](openapi.yaml) and [`qa/TenantForge.postman_collection.json`](qa/TenantForge.postman_collection.json).

## Automated tests

```bash
docker compose exec api php artisan test
```

Manual QA checklists live under [`qa/`](qa/) (`PHASE-*.md`). Prefer the Postman collection above for exploratory HTTP checks.

## Design choices worth knowing

- **Schema-per-tenant** over row-level `tenant_id` filters for a clearer isolation story in demos and interviews.
- **Actions + thin controllers** keep HTTP validation at the edge and domain rules in one place.
- **Impersonation** issues a short-lived token with `imp_by`, auditable on case events, and stop blacklists that token.
- **ListQuery** centralizes CSV multi-filters and `-column` sort so cases / members / platform tenants behave the same.

## License

Private portfolio code unless noted otherwise — ask before reusing in a commercial product.
