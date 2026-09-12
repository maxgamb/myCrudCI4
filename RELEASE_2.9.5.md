# myCrudCI4 2.9.5

Domain Analyzer improvements and persistent user-confirmed resource roles.

## Changes

- Recognizes sparse autonomous resources referenced outside FK cycles; counts composite FKs by constraint.
- Distinguishes attributed relations from simple pivots and supports single-parent event evidence.
- Recognizes camelCase/PascalCase temporal names and paired validity bounds, while excluding explicit geographic state/province fields.
- Adds database-scoped role confirmation, close alternatives, automatic provenance and reset in each resource card.
- Applies the effective role to summaries, graph, root estimates, development guidance and AI context. Confidence continues to describe the automatic proposal.
- Adds schema fixtures for Sakila, ClassicModels, synthetic dbdeployer and an offline Northwind DDL check.

## Compatibility and limits

No database migration or new Composer dependency is required. Saved role choices are created only when explicitly requested, under `app/MyCrudConfig/Domain/`; the application needs write access there. Choices are isolated by database connection and table, and persist until reset. Review them after schema migrations. SQL views retain their read-only classification.

Automatic roles remain hypotheses. Known Northwind ambiguities (including orders and purchase_order_details) are documented in `docs/domain-analyzer-validation.md`; manual confirmation does not imply algorithmic certainty. Existing generated code is not rewritten by confirming a role.

## Validation — 2026-09-12

- MyCrud PHPUnit suite: **70 tests, 507 assertions**, passing.
- Five published Full CRUD contract suites: **96 tests, 658 assertions**, passing.
- Official release matrix on film, customer, staff, store and rental: **24/24 gates PASS**, exit code 0.
- Dashboard included a four-widget runtime fixture in the isolated application.
- Persistent role confirmation/reset, scope isolation, view protection and invalid-input rejection were verified; the user also confirmed the browser workflow.

Generation and fixture publication were performed in an isolated temporary application. Local application configuration, custom extensions, saved manual choices and credentials are excluded from this release.
