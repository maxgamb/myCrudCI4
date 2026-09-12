# CLI Reference

myCrudCI4 currently registers **20 Spark commands** under the `mycrud:` namespace.

This page is the canonical command inventory. Usage strings below mirror the command classes in `app/Commands/`.

## Generation

### `mycrud:generate`

Generates a CRUD from the DB schema and the Builder persistent configuration.

```bash
php spark mycrud:generate <table> [--architecture basic|standard|full] [--from-schema] [--save-config] [--force]
```

### `mycrud:generate-all`

Generates all CRUDs in app/MyCrudConfig/ using their saved architecture.

```bash
php spark mycrud:generate-all [--force]
```

### `mycrud:regenerate`

Rigenera da config persistente dopo aver mostrato il diff rispetto al codice operativo.

```bash
php spark mycrud:regenerate <table> [--force]
```

## Review and publishing

### `mycrud:diff`

Confronta la nuova generazione con app/ o app/Generated/ senza modificare file.

```bash
php spark mycrud:diff <table> [--target app|generated] [--all] [--details]
```

### `mycrud:publish`

Publishes one configured CRUD from app/Generated/ to app/.

```bash
php spark mycrud:publish <table> [--dry-run] [--force]
```

### `mycrud:publish-all`

Publishes all configured CRUDs from app/Generated/ to app/ and tests/.

```bash
php spark mycrud:publish-all [--dry-run] [--force]
```

## Tests

### `mycrud:test`

Generates and verifies a CRUD on a real table.

```bash
php spark mycrud:test <table> [--no-force] [--json] [--report path]
```

### `mycrud:test-all`

Runs Basic/Standard/Full regression tests and the persistent-configuration lifecycle.

```bash
php spark mycrud:test-all <table>
```

### `mycrud:test-generated`

Runs published scaffold tests for a single CRUD.

```bash
php spark mycrud:test-generated <table> [--list] [--stop-on-failure]
```

### `mycrud:test-dashboard`

Tests the generated Dashboard DTO/object boundaries and published runtime.

```bash
php spark mycrud:test-dashboard
```


### `mycrud:release-check`

Runs the release-candidate readiness matrix across one or more real tables. Per-table gates cover CRUD/relations, published generated tests, API/OpenAPI, and the common query layer. Project-wide gates cover Dashboard, Shield contracts, CLI documentation coverage, and architecture/Builder guards.

```bash
php spark mycrud:release-check <table> [table ...]
```

Example release matrix:

```bash
php spark mycrud:release-check film customer staff store rental
```

The command does not publish application files. Some gates regenerate replaceable staging output under `app/Generated/`. A non-zero exit code means the project is not RC-ready.

## Diagnostics

### `mycrud:doctor`

Checks the project or table schema/indexes/performance.

```bash
php spark mycrud:doctor [table] [--explain] [--benchmark] [--json] [--report path]
```

### `mycrud:benchmark`

Measures COUNT, first page, deep page, and indexed filter.

```bash
php spark mycrud:benchmark <table> [--iterations 5] [--per-page 50]
```

### `mycrud:explain`

Runs EXPLAIN on representative CRUD list queries.

```bash
php spark mycrud:explain <table> [--per-page 50]
```

### `mycrud:check-api`

Generates and checks API controller, Resource, Routes, and OpenAPI.

```bash
php spark mycrud:check-api <table>
```

### `mycrud:check-query-layer`

Generates the Full CRUD and checks Bootstrap AJAX, CSV, Word, Query Layer, and lint.

```bash
php spark mycrud:check-query-layer <table>
```

### `mycrud:ai-context`

Generates AI_PROJECT_CONTEXT.md and the project/CRUD AI map.

```bash
php spark mycrud:ai-context [table]
```

## MCP

### `mycrud:mcp-doctor`

Checks MCP configuration, manifest, and the official PHP SDK.

```bash
php spark mycrud:mcp-doctor [table]
```

### `mycrud:mcp-serve`

Run il server MCP STDIO read-only di un CRUD pubblicato.

```bash
php spark mycrud:mcp-serve <table> --no-header
```

The MCP server uses STDIO. Keep protocol STDOUT free from banners or debug output.
`--no-header` is required for `mycrud:mcp-serve` to avoid corrupting JSON-RPC STDOUT.


## Release downloads

### `mycrud:update`

Check the latest published stable GitHub release (default), download its source ZIP, or install managed generator changes:

```bash
php spark mycrud:update --check
php spark mycrud:update --download
php spark mycrud:update --install --dry-run
php spark mycrud:update --install
php spark mycrud:update --rollback BACKUP_ID
```

Reads the installed version from `MyCrudVersion::VERSION`. Compares stable and
development versions and prints the release notes URL. Git tags alone are not
published releases; drafts and prereleases are excluded. An installed development
version ahead of stable is reported as such, never automatically downgraded.

Downloads the official tag source archive from `maxgamb/myCrudCI4` into
`writable/updates/myCrudCI4-<tag>-source.zip`, even if that stable version is already
installed. Dependencies are not bundled. With `--download`, nothing is extracted, installed, merged,
or overwritten; an existing download causes an error. Review and apply updates
separately, preserving local configuration and custom code.

Requires PHP cURL for HTTPS and ZIP for archive validation. Network/HTTP/rate-limit,
missing-release and filesystem errors return a nonzero exit code. Requests time out
after 180 seconds; source downloads are limited to 200 MB. Incomplete files are
removed on handled failures and a validated archive is published only at completion.
The printed SHA-256 is computed locally, not a publisher-provided signature.

### Managed installation and rollback

`--install --dry-run` downloads fresh official archives for the installed stable
version and the latest stable release, validates their versions and computes a
baseline comparison. It lists changes/conflicts and leaves application files
untouched (temporary downloads are removed). Development baselines and downgrades
are unsupported. If already current, installation is a no-op.

`--install` applies that same plan after rechecking under an exclusive lock. Put
the application into maintenance first: individual file publication is atomic,
but the entire application tree is not swapped atomically. This command does
not enable maintenance automatically. It does not run SQL, migrations or Composer.

Managed paths are `app/Libraries/MyCrud/`, `app/Controllers/MyCrud/`,
`app/Views/mycrud/`, `app/Commands/MyCrud*.php`, `app/Config/MyCrud.php`,
`app/Config/MyCrudRoutes.php`, and `VERSION`. A changed managed file is updated
only when its local content matches the old release or already matches the new
release. Conflicts abort before application writes; there is no force-overwrite
option. Missing baseline files also require review. Unchanged upstream files
retain local edits. Upstream runtime changes outside this allowlist, or changed
Composer files, block automatic installation and require a manual update.

`.env`, application/CRUD configuration, manual Domain confirmations, generated
CRUDs, custom extensions, vendor, uploads and application data are not replaced.
The command does not merge configuration or update README/docs/tests in the
application. Symlink targets and unsafe ZIP entries are rejected.

Before application writes, a private backup journal and standalone recovery
helper are created under `writable/updates/installer/`. The backup ID is printed
after installation. Ordinary failures attempt automatic restoration; interrupted
runs must be recovered before another installation. Backups are retained.

```bash
php spark mycrud:update --rollback BACKUP_ID
# If Spark cannot start:
php writable/updates/installer/recover.php BACKUP_ID
```

Rollback restores/deletes only recorded managed files, and refuses to overwrite
edits made after installation. A rollback may restore an older command without
`--rollback`; the standalone helper remains available. After install/rollback,
restart PHP workers/clear their OPcache if enabled and verify the application
before ending maintenance. Filesystem permissions must allow the executing user
to replace generator files and write the backup directory.

Bootstrap: releases 2.9.4 and 2.9.5 only have check/download. To introduce this
installer into an existing copy, first back it up, then copy the new
`app/Commands/MyCrudUpdate.php` and `app/Libraries/MyCrud/Updates/ReleaseInstaller.php`
from a trusted checkout containing this feature. Their existing ReleaseUpdater
is reused. This initial step does not change the installed version constant.

See [the step-by-step 2.9.4/2.9.5 upgrade guide](UPGRADING.md) for initial setup, backup and restoration.
