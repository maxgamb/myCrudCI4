# myCrudCI4 2.9.7

Release date: 2026-12-23.

## Optional exports

Quick generation and Builder expose separate Excel-compatible CSV and
Word-compatible HTML switches, both disabled by default for new configurations.
Saved explicit choices are preserved by Builder; Quick applies its selected
options to the resources it generates. Generated buttons, routes and public
export methods follow these settings. List AJAX refresh also works without
export buttons. These formats are CSV and HTML, not native XLSX or DOCX.

Existing generated CRUD files are not changed automatically: review the export
choices before regenerating and publishing affected resources. Legacy saved
configurations without explicit export flags now use the disabled defaults.

## Menu proposal from Domain Analyzer

Menu Builder can suggest a first draft using analyzed and confirmed resource
roles. It preserves existing assignments and groups, and leaves pivots and
ambiguous resources unassigned for review. Repeating the proposal does not add
duplicate assignments. Review the draft, then use Save/Generate to persist it.

Menu Builder warns before leaving an unsaved draft. Release checks report a
missing Dashboard configuration as SKIP rather than PASS and do not claim readiness
when a required gate is skipped.

## Validation and release boundary

The complete MyCrud suite passes: 91 tests, 866 assertions on PHP 8.5.4 with ZIP.
See [validation details](docs/development/RELEASE_2.9.7_VALIDATION.md).
All 24 release gates passed together on the exact candidate dependencies,
including a four-widget Dashboard. A local v2.9.6 tag archive upgrade
rehearsal applied 21 managed changes and rolled back byte-identically.
A clean installation with the candidate Composer lockfile also passed all
91 MyCrud tests / 866 assertions.

No dependency upgrade is required by these changes. Shield remains optional. Application configurations, saved project menu/domain
data, custom service extensions, credentials and generated application artifacts
are excluded from the release.
