# 2.9.6 release validation

Date: 2026-09-12. Baseline: c69911d plus the managed installer, documentation and 2.9.6 version alignment.

## Isolation

Exported tracked source into `/tmp/mycrud-296-validation`, overlaid only release files and copied dependencies. Connection settings were copied privately for the Sakila regression matrix. Application-specific files and saved role choices were excluded. CRUD/Dashboard generation and publication occurred only in this isolated application.

## Automated results

- MyCrud PHPUnit suite: 82 tests, 546 assertions, PASS.
- Installer tests include preview, preservation of configuration and upstream-unchanged local edits, conflicts, added/deleted files, later-edit rollback protection, standalone recovery, interrupted-run recovery, concurrent-run rejection, ZIP path/symlink/version checks and unsupported runtime/dependency changes.
- Generated Full CRUD contracts: film 20 tests / 145 assertions; customer 19 / 128; staff 19 / 131; store 19 / 126; rental 19 / 128. Total 96 tests / 658 assertions, PASS.
- Syntax checks passed for command, installer and in-app documentation.

## Upgrade verification

Built a candidate ZIP from tracked release source plus the explicit release allowlist, excluding local environment, vendor and generated fixtures. Starting from official source archives, applied the documented two-file bootstrap, previewed and installed the candidate, and rolled back:

- 2.9.4 → 2.9.6 → pre-install state: PASS; 10 managed changes.
- 2.9.5 → 2.9.6 → pre-install state: PASS; 3 managed changes.

Restored managed bytes match the pre-install state. Synthetic private .env content and saved Domain configuration remained unchanged. Prior implementation validation also exercised the actual Spark commands against official 2.9.4/2.9.5 releases in a disposable application, including standalone recovery. No user application was upgraded as part of these tests.

## Release matrix

`php spark mycrud:release-check film customer staff store rental` completed with
exit code 0 and all 24 gates PASS (`READY FOR RC1`, the command's existing label).
Dashboard validation included a four-widget runtime fixture (count, average
rental rate, rating grouping and recent films).
