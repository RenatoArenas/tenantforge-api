# ADR 004 — Async provisioning

Status: Proposed (Phase 1)

## Context
Creating schemas/migrations in the HTTP request times out under load.

## Decision
`POST /platform/tenants` returns 202; Redis job provisions schema. Phase 0 runs pipeline sync for spike only.

## Consequences
UI must handle `provisioning` / `ready` / `failed`.
