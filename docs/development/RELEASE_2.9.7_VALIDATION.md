# 2.9.7 candidate validation

Updated: 2026-12-23. Release validation for v2.9.7.

## Isolation and scope

Generation and publication took place only in a disposable application copy.
The local database was used for schema inspection and read-only Dashboard queries.
Private application configurations and custom extensions were excluded.
The final full release matrix was run with a clean Composer install using the
candidate lockfile (CodeIgniter 4.7.4, PHPUnit 10.5.64), without mandatory Shield.

## Results

- Complete tests/MyCrud suite after diagnostic fixes: 91 tests, 866 assertions, PASS on PHP 8.5.4 with ZIP.
- Full CRUDs generated and published in isolation: film, customer, staff, store, rental.
- CRUD/relations, generated contract tests and API/OpenAPI: PASS for all five resources.
- Query Layer: PASS for all five resources after updating its export expectations; each run exercises all four independent CSV/Word combinations.
- Dashboard: 8 checks PASS, including a runtime fixture with four typed widgets (count, average rental rate, rating grouping, recent films).
- Shield contracts, CLI documentation and architecture/Builder guards: PASS.
- Final full matrix: all 24 gates PASS in one run using the exact candidate dependencies; see clean-matrix.log. Dashboard uses the explicit four-widget fixture, so this is not a missing-configuration skip.
- Browser check: navigation away from a modified menu was blocked; restoring its original group label allowed navigation. No menu configuration was saved during this test.
- Managed upgrade rehearsal from the local v2.9.6 Git tag archive to the candidate: 21 managed changes, no conflicts, successful install, private sentinel files preserved, byte-identical rollback.
- PHP syntax and git diff --check: PASS.

## Corrections during validation

Architecture toolbar diagnostics expected both exports unconditionally.
The Query Layer diagnostic made the same assumption. Both now respect explicit
export settings; Query Layer also explicitly selects Full architecture and tests
all four export combinations. The release checker also distinguishes a missing
Dashboard configuration as SKIP and does not declare readiness when gates are skipped.
Menu Builder now warns before leaving a modified draft, excluding valid Save/Generate submissions.

## Candidate packaging

`build/release-2.9.7/myCrudCI4-2.9.7-candidate.zip` contains tracked source plus an
explicit allowlist of new release files. It excludes local environment, generated
CRUDs, project menu/domain data and custom service extensions.
Composer files use the v2.9.6 baseline: the workspace's new Shield dependency and
other dependency changes are preserved locally but are outside this candidate.
Logs and the candidate SHA-256 are retained in the same build directory.

## Publication boundary

Publication uses an explicit allowlist of the validated generator, tests and
documentation files. Local Shield setup, Composer changes, credentials and
application-specific configuration are excluded. README stable references are
aligned with v2.9.7. Historical reports apply only to their own versions.
