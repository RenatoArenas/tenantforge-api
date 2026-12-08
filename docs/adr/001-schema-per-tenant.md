# ADR 001 — Schema-per-tenant

Status: Accepted (Phase 0)

## Context
Multi-org products often leak data via forgotten `tenant_id` filters.

## Decision
Use PostgreSQL schema-per-tenant (`tenant_{slug}`) via `stancl/tenancy` + `PostgreSQLSchemaManager`.

## Consequences
- Stronger isolation than shared-table filters
- Provisioning must create schema + run tenant migrations
- Spike validates CreateDatabase / MigrateDatabase on Postgres 16
