# QA — TenantForge API

## Postman (regla de fase)

Al **cerrar cada fase** (incluyendo Fase 0), actualizar **un solo** archivo:

| Archivo | Uso |
|---|---|
| [`TenantForge.postman_collection.json`](TenantForge.postman_collection.json) | Importar en Postman — todos los endpoints y casos |
| [`TenantForge.local.postman_environment.json`](TenantForge.local.postman_environment.json) | Environment local (`baseUrl`, credenciales) |

**No** crear `phase-N.postman_collection.json`. Ampliar carpetas/requests en la colección viva.

### Organización de carpetas

```text
Health
  GET Health
Auth
  POST Login …
  POST Logout …        (Fase 1+)
Tenant
  POST Switch …        (Fase 1+)
  GET Members …        (Fase 2+)
Cases
  …                    (Fase 2+)
Platform
  …                    (Fase 1+)
Smoke                  (canario temporal; al quitar el endpoint, borrar esta carpeta)
```

### Convención al añadir requests

1. Carpeta = dominio (`Auth`, `Tenant`, `Cases`, `Platform`, …).
2. Nombre = método + recurso + variante (`POST Login (spike demo)`, `GET Smoke (sin JWT → 401)`).
3. Scripts de test con status + `code` cuando aplique.
4. Login guarda `accessToken` (y `tid` si viene) en variables de colección.
5. Rutas tenant-scoped: Bearer `{{accessToken}}` + header `X-Tenant: {{tid}}`.
6. Referenciar el ID QA en la descripción (`QA-0-004`, …).

### Importar

Postman → **Import** → seleccionar ambos JSON → activar environment **TenantForge Local**.

Orden sugerido Fase 0: **Login** → **Smoke OK** → negativos.

## Checklists por fase

- [PHASE-0.md](PHASE-0.md)
