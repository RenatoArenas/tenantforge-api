# QA-1 — Foundations

## Precondiciones

- Docker Desktop running
- Desde `tenantforge-api`: `docker compose up -d --build`
- Entrypoint corre `migrate` y `db:seed-demo`
- Password de todos los usuarios demo: `Password1!`

## Usuarios

| Email | Qué esperar en el login |
|---|---|
| `admin@tenantforge.test` | `tid` null, `is_platform_admin` true |
| `owner@acme.test` | `tid` = `acme` |
| `multi@tenantforge.test` | `tid` null, dos memberships |
| `inactive@acme.test` | 401 `Invalid credentials.` |
| `spike@tenantforge.test` | `tid` = `demo` (canario anterior) |

Tenants seed: `demo`, `acme`, `globex` en status `ready`. Schemas `tenant_demo`, `tenant_acme`, `tenant_globex`.

## Casos

Ejecutar en Postman (`qa/TenantForge.postman_collection.json` + environment local) o con curl. El rate limit va **al final**: bloquea la IP 60 segundos.

| ID | Esperado |
|---|---|
| QA-1-001 | Login platform: `tid` null y `is_platform_admin` true |
| QA-1-002 | Login `owner@acme.test`: `tid` acme |
| QA-1-003 | Login `multi@`: `tid` null y 2 memberships |
| QA-1-004 | `GET /me` con token de owner: profile `Acme Owner` |
| QA-1-005 | Switch multi → acme: nuevo token `tid` acme |
| QA-1-006 | Switch multi → globex: `tid` globex |
| QA-1-007 | `POST /platform/tenants` newco: **202**. Reintentar `GET /platform/tenants` hasta `ready`. Schema `tenant_newco`. Login `owner@newco.test` con `tid` newco |
| QA-1-008 | `\dn` incluye `tenant_acme` y `tenant_globex` |
| QA-1-009 | Logout y el mismo token en `/me` → 401 |
| QA-1-010 | Response trae `X-Request-Id` |
| QA-1-020 | Password incorrecto → 401 `Invalid credentials.` |
| QA-1-021 | `inactive@acme.test` → mismo 401 |
| QA-1-022 | `tid` acme + `X-Tenant: globex` en `/smoke` → 403 `tenant_mismatch` |
| QA-1-023 | Switch sin membresía → 403 `forbidden` |
| QA-1-024 | Owner llama `POST /platform/tenants` → 403 |
| QA-1-025 | Slug `Bad_Slug` → 422 `validation_error` |
| QA-1-026 | Slug `acme` otra vez → 422 |
| QA-1-027 | 6º login → 429 `rate_limited` |
| QA-1-028 | JWT alterado → 401 |
| QA-1-029 | Suspend `acme`, luego `/smoke` con owner → 403 `tenant_not_ready` |
| QA-1-030 | Con worker parado el POST sigue en 202 y el status no pasa a `ready` (cubierto por test; en Postman el worker local sí corre) |
| QA-1-031 | Marcar un tenant `failed` y `POST .../retry-provision` → vuelve a `ready`. Si no está `failed`, 422 |
| QA-1-032 | Segundo provision del mismo tenant no duplica profiles (test) |
| QA-1-033 | Profile de Acme no aparece en el schema globex (test) |

### SQL útil para QA-1-031

```sql
UPDATE tenants SET status = 'failed', provision_error = 'qa' WHERE slug = 'newco';
```

Luego `POST /api/v1/platform/tenants/newco/retry-provision` con el token platform.

### Tests automáticos

```bash
docker compose exec api php artisan test
```

Usan la base `tenantforge_testing`. No tocan la base `tenantforge`.

## Fuera de este corte

Cases, permisos, impersonation, audit log. Suspender sí está, porque QA-1-029 lo necesita. No hay endpoint de activate.

## Exit criteria

- [ ] QA-1-001…010 PASS
- [ ] S1 de esta matriz PASS (022, 023, 024, 028, 029, 032, 033)
- [ ] `php artisan test` verde
- [ ] Postman actualizado en `qa/TenantForge.postman_collection.json`

## Reporte

```text
Fase: QA-1
Build: <git commit>
Resultado: PASS | FAIL | PASS CON WAIVERS
```
