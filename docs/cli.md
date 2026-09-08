# CLI

myCrudCI4 includes developer-oriented CLI commands.

## Generate one CRUD

```bash
php spark mycrud:generate film
```

By default, the command combines the current database schema with the persistent Builder configuration when available.

Options:

```bash
--architecture=basic|standard|full
--from-schema
--save-config
--force
```

Examples:

```bash
php spark mycrud:generate film --force
php spark mycrud:generate film --architecture=full
php spark mycrud:generate film --from-schema
```

## Publish staging to the application

Preview:

```bash
php spark mycrud:publish film --dry-run
```

Publish without overwriting different operational files:

```bash
php spark mycrud:publish film
```

Explicit overwrite:

```bash
php spark mycrud:publish film --force
```

`app/Generated/` remains intact after publishing.

## Diff

```bash
php spark mycrud:diff film
php spark mycrud:diff film --details
php spark mycrud:diff film --target=generated
```

## Regenerate

```bash
php spark mycrud:regenerate film
php spark mycrud:regenerate film --force
```

## Generate all configured tables

```bash
php spark mycrud:generate-all
php spark mycrud:generate-all --force
```

## Diagnostics

```bash
php spark mycrud:doctor
php spark mycrud:doctor film
php spark mycrud:benchmark film
php spark mycrud:explain film
```

## Regression / generated-code checks

```bash
php spark mycrud:test film
php spark mycrud:test-all film
php spark mycrud:check-api film
php spark mycrud:check-query-layer film
```

## AI project context

```bash
php spark mycrud:ai-context
php spark mycrud:ai-context film
```

Run `php spark list` in your CodeIgniter project to inspect all registered commands and their descriptions.


## Release downloads

### `mycrud:update`

Check the latest published stable GitHub release (default), or download its source ZIP:

```bash
php spark mycrud:update --check
php spark mycrud:update --download
```

Reads the installed version from `MyCrudVersion::VERSION`. Compares stable and
development versions and prints the release notes URL. Git tags alone are not
published releases; drafts and prereleases are excluded. An installed development
version ahead of stable is reported as such, never automatically downgraded.

Downloads the official tag source archive from `maxgamb/myCrudCI4` into
`writable/updates/myCrudCI4-<tag>-source.zip`, even if that stable version is already
installed. Dependencies are not bundled. Nothing is extracted, installed, merged,
or overwritten; an existing download causes an error. Review and apply updates
separately, preserving local configuration and custom code.

Requires PHP cURL for HTTPS and ZIP for archive validation. Network/HTTP/rate-limit,
missing-release and filesystem errors return a nonzero exit code. Requests time out
after 180 seconds; source downloads are limited to 200 MB. Incomplete files are
removed on handled failures and a validated archive is published only at completion.
The printed SHA-256 is computed locally, not a publisher-provided signature.
