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

## Outstanding publication gates

The complete `php spark mycrud:release-check film customer staff store rental`
was executed on version 2.9.4 and returned exit code 1: five failed gates.

| Scope | CRUD / relations | API / OpenAPI | Query layer | Published generated tests |
|---|---|---|---|---|
| film | PASS | PASS | PASS | Missing scaffold |
| customer | PASS | PASS | PASS | Missing scaffold |
| staff | PASS | PASS | PASS | Missing scaffold |
| store | PASS | PASS | PASS | Missing scaffold |
| rental | PASS | PASS | PASS | Missing scaffold |

Shield contracts, CLI documentation and Architecture/Builder guards passed.
The matrix reports Dashboard as PASS because its command returns zero on skip;
the separate Dashboard run establishes that it was actually SKIPPED due to absent
configuration. This is not runtime Dashboard certification.

Before promotion, generate and review the representative CRUDs, publish them in
an isolated validation application, then rerun generated contract tests and the
Dashboard runtime checks with a configured Dashboard. Stable publication remains
pending these gates. No tag, main merge or GitHub release was created.

Once approved and published, use the release notes above and tag the reviewed commit
as v2.9.4. `mycrud:update --check` will see 2.9.4 only after the GitHub release is published.
