# QA-0 — Phase 0 Spike

## Precondiciones

- Docker Desktop running
- Ports free: `5432`, `6379`, `8000`
- From `tenantforge-api`: `docker compose up -d --build`

## Credenciales

| Campo | Valor |
|---|---|
| email | `spike@tenantforge.test` |
| password | `Password1!` |
| tid / X-Tenant | `demo` |

## Casos

### QA-0-001 — Compose healthy (S1)

```bash
docker compose ps
```

Esperado: `postgres`, `redis`, `api`, `worker` up (api finished entrypoint).

### QA-0-002 — Health (S1)

```bash
curl -s -i http://localhost:8000/api/v1/health
```

Esperado: `200`, `"status":"ok"`, checks postgres/redis ok. Header `X-Request-Id` presente.

### QA-0-003 — Schema tenant_demo (S1)

```bash
docker compose exec postgres psql -U tenantforge -d tenantforge -c "\dn"
```

Esperado: lista incluye `tenant_demo`.

### QA-0-004 — JWT smoke (S2)

```bash
TOKEN=$(curl -s -X POST http://localhost:8000/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"spike@tenantforge.test","password":"Password1!","tid":"demo"}' | jq -r .access_token)

curl -s -i http://localhost:8000/api/v1/smoke \
  -H "Authorization: Bearer $TOKEN" \
  -H "X-Tenant: demo"
```

Esperado: `200`, `"message":"smoke ok"`, `tid`/`x_tenant` = `demo`.

### QA-0-005 — Sin JWT (S2)

```bash
curl -s -i http://localhost:8000/api/v1/smoke -H "X-Tenant: demo"
```

Esperado: `401`.

### QA-0-005b — Mismatch (extra / S1 habit)

```bash
curl -s -i http://localhost:8000/api/v1/smoke \
  -H "Authorization: Bearer $TOKEN" \
  -H "X-Tenant: other"
```

Esperado: `403`, `"code":"tenant_mismatch"`.

### QA-0-006 — Docs (S3)

- `docs/adr/001` … `006` existen
- README menciona Fly.io + Cloudflare Pages

### QA-0-007 — Postman collection (regla de fase)

Importar en Postman:

- `qa/TenantForge.postman_collection.json`
- `qa/TenantForge.local.postman_environment.json` (environment)

Esperado: carpetas `Health`, `Auth`, `Smoke`; Login guarda token; Smoke OK / 401 / mismatch ejecutables.

Convención (todas las fases): ver [README.md](README.md).

## Exit criteria

- [ ] QA-0-001…003 PASS
- [ ] Tenancy schema path confirmed (or fallback noted)
- [ ] Sin S1 abiertos
- [ ] Postman collection actualizada en `qa/TenantForge.postman_collection.json`
- [ ] Tras PASS/waiver: commits Conventional Commits del cambio aprobado (sin etiquetar por fase)

## Reporte

```text
Fase: QA-0
Build: <git commit or compose image id>
Resultado: PASS | FAIL | PASS CON WAIVERS
...
```
