# myCrudCI4 2.9.4 — Release preparation

Target tag: `v2.9.4`. This document does not mean the tag or GitHub release has
been published. The currently published stable release remains v2.9.3.

## Changes

- Read-only Domain Graph next to Analysis: declared FK column pairs, existing
  classifications and Potential Structural Roots; filters, search, direct-neighbour
  focus, keyboard-accessible details, zoom and collapsible details panel.
- Large Builder forms submit configuration compactly so the last fields are not
  truncated by PHP's input-variable limit. Incomplete submissions are rejected.
- `php spark mycrud:update --check` compares the installed version with GitHub's
  latest stable release; `--download` validates and stores the source ZIP in
  `writable/updates/`, without extraction, installation or overwriting application files.
- Parent table list scrolling and Dashboard chart guidance restored. Obsolete
  architecture tests corrected; spatial tests distinguish geometry from point.
- CLI reference, in-app `mycrud/docs`, README and supporting documentation updated.
- Central version and root VERSION file aligned to 2.9.4. Existing saved configuration
  version metadata is historical and is not rewritten.

## Compatibility

Existing classification and generation rules remain authoritative. No migration
or new Composer dependency is required. Builder submission requires JavaScript;
PHP post_max_size remains applicable and compact payloads are capped at 2 MB.
The update command requires cURL and ZIP for source downloads. Local application
configuration, custom extensions and generated CRUDs are not bundled into a release.

## Validation record — 2026-09-08

- MyCrud PHPUnit suite: 52 tests, 285 assertions, all passing after version alignment.
- Browser fixtures: Domain Graph interaction regressions and actual POST of 300
  Builder fields with max_input_vars=1000 passed during feature validation.
- Live GitHub check and source download of v2.9.3 passed during feature validation.
- `php spark mycrud:doctor`: PASS 40, WARN 1 (no generated directory yet), FAIL 0.
- `php spark mycrud:test-all film`: PASS 326, WARN 0, FAIL 0, SKIP 0.
- `php spark mycrud:test-all customer`: PASS 301, WARN 0, FAIL 0, SKIP 1
  (many-to-many persistence not applicable to customer).
- `php spark mycrud:check-api film`: passed.
- `php spark mycrud:check-query-layer film` and `customer`: passed.
- `php spark mycrud:test-dashboard`: skipped because no persistent Dashboard
  configuration is available in this checkout. Not counted as a pass.

## Isolated validation completed

The missing publication prerequisites were subsequently completed in a disposable
application exported from commit `7b8dd15`. All five Full CRUDs were generated,
reviewed and published there. Their contracts passed: **96 tests, 658 assertions**.
A four-widget Dashboard was generated and published: **8 PASS, 0 WARN, 0 FAIL,
0 SKIP**, including the real runtime service smoke test.

The complete release matrix was rerun there and returned **exit code 0, all 24
gates PASS**, with final output `READY FOR RC1`. See
[the detailed validation record](docs/development/RELEASE_2.9.4_VALIDATION.md).

These results supersede the missing-scaffold/absent-Dashboard limitations of the
original checkout. No database rows were changed; fixture publication was limited
to the isolated application. Main merge, stable tag and GitHub release remain
separate publication steps and have not been executed.

Once approved and published, use the release notes above and tag the reviewed commit
as v2.9.4. `mycrud:update --check` will see 2.9.4 only after the GitHub release is published.
