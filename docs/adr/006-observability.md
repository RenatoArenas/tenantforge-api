# ADR 006 — Observability

Status: Proposed (Phase 2)

## Context
Jobs and cross-tenant bugs are hard to diagnose without correlation ids.

## Decision
`X-Request-Id` from Phase 0. Horizon, structured logs, audit, OTel follow in Phase 2. OTel exporter must not block MVP (logging exporter ok).

## Consequences
QA can waive OTel backend (S3) if logging spans exist.
