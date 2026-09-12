# Updating an existing myCrudCI4 application

Starting with 2.9.6, `mycrud:update` can install managed generator changes. It does
not regenerate CRUDs, update Composer dependencies, run migrations or change rows.
`--download` remains a source-only download. Do not extract a full release over an
existing application directory.

## First setup on 2.9.4 or 2.9.5

These versions do not understand `--install`. A one-time setup introduces the new
command while keeping the installed baseline version unchanged.

1. Put the application into maintenance using its deployment mechanism. The updater
   does not enable maintenance; files are published atomically one at a time, not
   as a single application-directory swap.
2. Back up the complete application directory, including hidden configuration,
   permissions and custom code. Keep the backup outside the application directory.
   Record its location. This backup covers the initial setup as well as the update.
3. Run `php spark mycrud:update --download` from the application directory, or
   obtain the [official 2.9.6 source](https://github.com/maxgamb/myCrudCI4/releases/tag/v2.9.6).
   Extract into a **separate** temporary directory. Use trusted release source.
4. Copy only these two files from the extracted source into the matching paths:
   - `app/Commands/MyCrudUpdate.php`
   - `app/Libraries/MyCrud/Updates/ReleaseInstaller.php`
5. Do **not** copy `VERSION`, `MyCrudVersion.php`, `.env`, or application configuration
   during setup. The installer needs the true old version for baseline comparison.

Example after taking the full backup and extracting the source (replace both paths):

```bash
app_dir=/var/www/html/sakila
release_dir=/path/to/extracted/myCrudCI4-2.9.6
cp "$release_dir/app/Commands/MyCrudUpdate.php" "$app_dir/app/Commands/MyCrudUpdate.php"
cp "$release_dir/app/Libraries/MyCrud/Updates/ReleaseInstaller.php" "$app_dir/app/Libraries/MyCrud/Updates/ReleaseInstaller.php"
cd "$app_dir"
php spark mycrud:update --install --dry-run
```

Use a deployment account with permission to replace generator files and create
`writable/updates/installer/`. PHP cURL and ZIP extensions are required. Existing
PHP/Composer requirements still apply. Do not make the application world-writable.

## Preview and apply

```bash
php spark mycrud:update --install --dry-run
php spark mycrud:update --install
php spark mycrud:update --check
```

The target is the latest published stable GitHub release, not an arbitrary local
ZIP or a version pinned by this guide. Check the displayed version before applying.
The preview downloads fresh official archives for the installed and target releases;
temporary archives are removed. It does not modify application source files.

The installer updates only `app/Libraries/MyCrud/`, `app/Controllers/MyCrud/`,
`app/Views/mycrud/`, `app/Commands/MyCrud*.php`, `app/Config/MyCrud.php`,
`app/Config/MyCrudRoutes.php`, and `VERSION`. It compares each upstream change
against the local file. Already matching target files are retained; upstream-unchanged
files retain local edits. All conflicts block the update before application writes.
There is no `--force` option. Development-version baselines and downgrades are unsupported.

Application `.env`, CRUD configuration, Domain confirmations, generated CRUDs,
extensions, uploads and data are outside the managed set. Dependency changes or
upstream runtime changes outside the allowlist require a manual update. The
installer does not copy repository README, docs or tests into the application;
the in-app documentation is updated because it belongs to `app/Views/mycrud/`.

If conflicts appear, keep the existing files and inspect the baseline/target diff.
Do not delete local edits merely to pass the check. Merge manually or use a manual
update when the change cannot be handled by the managed installer.

Record the printed backup ID and keep `writable/updates/installer/`. Restart PHP
workers/clear their OPcache if enabled, then check the version, a representative
CRUD and Domain Analyzer (including saved confirmations) before ending maintenance.

## Restore or recover an interrupted update

```bash
php spark mycrud:update --rollback BACKUP_ID
# If Spark cannot start:
php writable/updates/installer/recover.php BACKUP_ID
```

Ordinary installation failures attempt automatic restoration. Interrupted updates
leave a journal and block further installations until recovery. Rollback checks
all recorded files first and refuses to overwrite later edits. Preserve those
edits separately and review them rather than forcing restoration.

The backup restores the state immediately before installation, **after** the two
initial setup copies. It therefore leaves those setup files in place. To revert
the entire setup too, restore the full directory backup taken in step 2.
Backups are retained rather than automatically pruned. The standalone helper is
available independently of Spark, including after restoring an older command.
Restart PHP workers and validate the application after recovery as well.
