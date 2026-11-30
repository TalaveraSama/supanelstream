# ADR 0001 — Clean-room architecture and licensing boundary

- Status: Accepted
- Date: 2026-11-27
- Owner: TalaveraSama

## Context

The first-generation panel is a fork of XC_VM, licensed AGPL-3.0. It works, but:

1. Its license cannot be changed to proprietary by removing notices.
2. Its PHP streaming path carries video bytes and does not scale horizontally.
3. The legacy domain model (streams, lines, servers) is coupled to a specific
   panel's history, not to our product requirements.
4. A commercial product needs a clean copyright provenance.

## Decision

1. Start a **new repository** (`fork-panel-core`) from an empty tree.
2. Write all code originally; use public specifications and black-box behavior
   for protocol compatibility. Do not copy source, templates, SQL dumps, assets,
   or generated code from any panel.
3. Split the product into:
   - **control plane**: Symfony 8 / PHP 8.4, API-first, PostgreSQL;
   - **data plane**: Go 1.24+, signed grants, single-flight cache, later FFmpeg
     ingest/fanout;
   - **edge**: nginx for TLS, rate limits and segment delivery.
4. Use open-source libraries under permissive licenses (MIT/BSD/Apache-2.0),
   pin them, and keep the dependency inventory reviewed.
5. Keep the AGPL panel running until the new panel reaches functional parity.
   Do not copy its database or code into this repository.

## Clean-room protocol

1. Write a protocol specification from public documentation and observed
   request/response behavior (black-box only).
2. Freeze it in `api/openapi.yaml` and protocol fixtures under `tests/contract`.
3. Implement from the specification, not from another implementation.
4. Keep a provenance log for every module: author, date, sources consulted.
5. Require two reviewers for any compatibility code.

## Consequences

- Slower first release than forking an existing panel.
- Lower legal risk and a clean ownership chain.
- Better scaling: PHP is removed from the media path.
- Operational complexity increases (two services, Postgres, Redis, NATS).
- Feature parity is a roadmap, not a single migration.
