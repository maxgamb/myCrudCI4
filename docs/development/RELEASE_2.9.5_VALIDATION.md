# 2.9.5 release validation

Date: 2026-09-12. Baseline: 929d960 plus the Domain Analyzer changes and 2.9.5 version alignment.

## Isolation

Exported tracked source into `/tmp/mycrud-295-validation`, overlaid the reviewed release files and copied installed dependencies. Connection settings were copied privately and the validation schema set to Sakila. No application-specific untracked files or saved role confirmations were copied. Generated CRUDs, published test fixtures and Dashboard configuration stayed in this disposable application.

## Results

- `vendor/bin/phpunit --no-logging --no-coverage --do-not-cache-result tests/MyCrud`: 70 tests, 507 assertions, PASS after version alignment.
- Generated Full CRUDs for film, customer, staff, store and rental, reviewed dry-run publication and published inside the isolated application.
- Published contracts: film 20 tests / 145 assertions; customer 19 / 128; staff 19 / 131; store 19 / 126; rental 19 / 128. Total 96 / 658, PASS.
- Dashboard fixture: film count, average rental_rate, count by rating, and three recent films. Runtime Dashboard gate PASS.
- `php spark mycrud:release-check film customer staff store rental`: exit code 0, all 24 gates PASS, final `READY FOR RC1` (the command's existing readiness label).
- Syntax and whitespace checks passed for the changes.

Earlier focused validation covered 21 tests / 230 assertions across the analyzer, graph and confirmation workflow. Live-schema confirmation tests saved choices only in a disposable configuration directory and verified new-instance persistence, summary/root changes, reset, and invalid scope/table/view/role rejection.

The Northwind fixture is a metadata-only DDL check, not a live MySQL import or proof of semantic accuracy. Remaining ambiguities are recorded in `docs/domain-analyzer-validation.md`.
