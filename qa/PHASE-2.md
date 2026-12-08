# QA-2 — Domain (Cases, RBAC, impersonation)

## Precondiciones

- Docker Desktop running
- Desde `tenantforge-api`: `docker compose up -d --build`
- Entrypoint: migrate + `db:seed-demo` (schemas + cases seed)
- Password demo: `Password1!`

## Seed cases

| Tenant | Títulos |
|---|---|
| acme | Billing portal blank, VPN dropouts on floor 3, Printer jammed in lobby |
| globex | Warehouse scanner offline, SSO cert rotation |

## Casos (Postman o curl)

Orden sugerido: Auth (owner/admin/agent/platform) → Cases → Tenant members → Platform impersonation → Usage. Rate limit y suspend al final si los corres.

| ID | Esperado |
|---|---|
| QA-2-001 | `POST /cases` → 201 + event `created` |
| QA-2-002 | List acme no incluye títulos de globex |
| QA-2-003 | Event `status_changed` válido → status nuevo + event |
| QA-2-004 | Event `comment` → event con body |
| QA-2-005 | Admin `PATCH` assign a otro user → ok |
| QA-2-006 | Agent assign a otro → 403 |
| QA-2-007 | Agent assign a sí mismo → ok |
| QA-2-008 | `GET /cases?status=open` filtra |
| QA-2-009 | Timeline en `GET /cases/{id}` orden `created` → cambios → comment |
| QA-2-014 | `GET /cases?q=&status=open,in_progress&priority=high,medium&sort=` (filtros IN) |
| QA-2-015 | `GET /platform/tenants?status=ready,suspended&q=&sort=` + `meta` |
| QA-2-016 | `GET /tenant/members?role=agent,owner&q=&sort=` (IN) |
| QA-2-010 | Globex no lista cases acme |
| QA-2-011 | Token acme + `X-Tenant: globex` → 403 `tenant_mismatch` |
| QA-2-012 | Globex `GET` id de acme → 404 |
| QA-2-013 | Globex `PATCH` id de acme → 404 |
| QA-2-030 | Platform impersonate agent@acme → token con `tid=acme` y `imp_by` |
| QA-2-031 | Create case con token impersonado → event con `impersonator_id` |
| QA-2-032 | Stop con admin + `access_token` impersonado → ese token 401 |
| QA-2-033 | Owner llama impersonate → 403 |
| QA-2-034 | Impersonate user sin membership en ese tenant → 403 |
| QA-2-035 | Switch con token impersonado → 403 `impersonation_switch_forbidden` |
| QA-2-036 | reason corto → 422 |
| QA-2-040 | Responses llevan `X-Request-Id` / `request_id` |
| QA-2-041 | Job fallido visible en `failed_jobs` (sin Horizon UI en local) |
| QA-2-042 | OTel: waiver S3 OK |
| QA-2-043 | `GET /platform/tenants/acme/usage` → `cases` ≥ 3 |

### Tests automáticos

```bash
docker compose exec api php artisan test
```

## Fuera de este corte

Angular (Fase 3). Horizon UI y OTel OTLP (waiver). Smoke sigue como canario; se quita con su carpeta Postman cuando Cases basten.

## Exit criteria

- [ ] Aislamiento S1 (010–013) PASS
- [ ] Impersonation S1 (030–035) PASS
- [ ] `php artisan test` verde
- [ ] Postman collection actualizada (Cases / Platform impersonation)

## Reporte

```text
Fase: QA-2
Build: <git commit>
Resultado: PASS | FAIL | PASS CON WAIVERS
```
