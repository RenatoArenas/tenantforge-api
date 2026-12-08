# ADR 005 — OpenAPI + two repos

Status: Accepted

## Context
`tenantforge-api` and `tenantforge-web` ship separately.

## Decision
API owns the contract (`openapi.yaml` now; Scribe artifact later). Web generates the client and pins versions.

## Consequences
CI on web fails on contract drift.
