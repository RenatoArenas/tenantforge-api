# ADR 002 — JWT + X-Tenant

Status: Accepted (Phase 0)

## Context
Header-only tenant selection is spoofable.

## Decision
Access JWT carries claim `tid` (slug). Header `X-Tenant` must match. No refresh tokens in v1 (TTL 60m).

## Consequences
- Middleware rejects mismatches with `tenant_mismatch`
- Front must re-issue token on tenant switch (Phase 1)
