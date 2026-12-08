# ADR 003 — Landlord users + tenant profiles

Status: Proposed (implemented from Phase 1)

## Context
Duplicating users per tenant causes auth drift.

## Decision
Users live in landlord (`public`). Per-tenant `tenant_profiles` hold local display data (no cross-schema FK).

## Consequences
Assignee fields store landlord user UUIDs as logical references.
