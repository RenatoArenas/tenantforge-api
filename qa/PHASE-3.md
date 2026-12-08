# QA-3 — Web Angular (TenantForge)

## Precondiciones

- API: `cd tenantforge-api && docker compose up -d` → `GET http://localhost:8000/api/v1/health` = 200
- Web: `cd tenantforge-web && npm start` → http://localhost:4200
- Password demo: `Password1!`
- DevTools → Network abierto para checks de headers/query

## Credenciales

| Quién | Email | Esperado |
|---|---|---|
| Owner Acme | `owner@acme.test` | Cases Acme |
| Multi | `multi@tenantforge.test` | Pick-tenant → Acme/Globex |
| Platform | `admin@tenantforge.test` | Platform (+ impersonate) |
| Agent | `agent@acme.test` | Cases (RBAC más limitado) |

## Casos UI

| ID | Escenario | Sev | ✓ |
|---|---|---|---|
| QA-3-001 | App carga login | S1 | |
| QA-3-002 | Login `owner@acme` entra a Cases | S1 | |
| QA-3-003 | Login fail (password mala) no navega + error | S2 | |
| QA-3-004 | Logout → login; atrás no revive sesión | S1 | |
| QA-3-010 | Lista cases Acme visible | S1 | |
| QA-3-011 | Filtros status/priority multi cambian list | S1 | |
| QA-3-012 | Crear case → aparece en list/board | S1 | |
| QA-3-013 | Cambiar estado (modal o board DnD) | S1 | |
| QA-3-014 | Comentario + timeline | S1 | |
| QA-3-015 | Empty state con filtros imposibles | S2 | |
| QA-3-016 | API caída → toast, no pantalla blanca | S2 | |
| QA-3-017 | Network: status/priority = CSV IN | S1 | |
| QA-3-018 | Search `q` + sort + pager cambian query | S1 | |
| QA-3-019 | Board respeta mismos filtros que table | S2 | |
| QA-3-020 | Multi: switch Acme↔Globex sin mezcla | S1 | |
| QA-3-021 | Tras switch: Bearer nuevo + `X-Tenant` = tid | S1 | |
| QA-3-022 | Switcher solo muestra memberships del user | S1 | |
| QA-3-023 | Pick-tenant sola (sin shell) antes del dashboard | S1 | |
| QA-3-024 | Clear limpia q + multis y recarga | S2 | |
| QA-3-025 | Labels i18n (Estado/Open…), no slugs crudos | S2 | |
| QA-3-026 | Modal: priority editable → evento timeline | S1 | |
| QA-3-027 | Selects/desc/comentario disabled mientras guarda | S2 | |
| QA-3-028 | Impersonate: picker de usuarios (no UUID a mano) | S1 | |
| QA-3-030 | Platform visible solo admin | S1 | |
| QA-3-031 | Owner no entra Platform (URL directa) | S1 | |
| QA-3-032 | Crear tenant UI → pasa a ready (poll) | S1 | |
| QA-3-033 | Impersonate → banner + Cases del tenant | S1 | |
| QA-3-034 | Stop impersonation vuelve a admin | S1 | |
| QA-3-035 | Impersonate: switch tenant bloqueado/403 | S2 | |
| QA-3-036 | Platform: filtro status multi + q + pager + Clear | S2 | |

**Edges:** 1280px / 768px usables; consola limpia en flujos felices; ES/EN switch.

## Exit criteria

- [ ] Todos los S1 PASS
- [ ] S2 PASS o waiver documentado
- [ ] Consola limpia en login → cases → switch → platform feliz
- [ ] Postman no obligatorio (API ya en QA-2); collection OK si tocó endpoints nuevos

## Reporte (pegar en chat)

```text
Fase: QA-3
Build: <git commit o "working tree">
Resultado: PASS | FAIL | PASS CON WAIVERS
Waivers:
-
Notas:
-
```
