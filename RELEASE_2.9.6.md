# myCrudCI4 2.9.6

Managed generator installation, conflict detection and recovery are now available in `mycrud:update`.

## Commands

```bash
php spark mycrud:update --check
php spark mycrud:update --download
php spark mycrud:update --install --dry-run
php spark mycrud:update --install
php spark mycrud:update --rollback BACKUP_ID
```

The installer compares fresh official archives for the installed and latest stable versions. It updates managed generator files only when local changes do not conflict, creates retained backups before writing, and protects later edits during rollback. A standalone recovery helper works even if Spark cannot start.

Application configuration, generated CRUDs, saved Domain confirmations, extensions and data are preserved. No SQL migrations or Composer commands are run. Unsupported runtime/dependency changes require manual review. Put the application into maintenance before applying; the updater does not enable maintenance automatically.

## Important for existing 2.9.4 / 2.9.5 applications

Those versions only support check/download. Before the first automatic installation:

1. Back up the entire application and enter maintenance.
2. Extract the official 2.9.6 source into a separate directory.
3. Copy only `app/Commands/MyCrudUpdate.php` and `app/Libraries/MyCrud/Updates/ReleaseInstaller.php` into the matching application paths.
4. Keep the old version constants unchanged, run `--install --dry-run`, then `--install` after reviewing the output.
5. Record the backup ID, restart PHP workers/OPcache if needed and verify the application before ending maintenance.

The installer backup covers the state after the initial two-file copy; use the full application backup to undo that setup too.

Full instructions: [docs/UPGRADING.md](https://github.com/maxgamb/myCrudCI4/blob/v2.9.6/docs/UPGRADING.md). In-app `mycrud/docs`, the CLI reference and README are aligned with these steps.

## Validation

- MyCrud suite: 82 tests, 546 assertions, PASS.
- Published Full CRUD contracts: 96 tests, 658 assertions, PASS.
- Candidate upgrades from both official 2.9.4 and 2.9.5: installation and byte-identical rollback after documented setup passed; private application configuration was preserved.
- The real Spark install/dry-run/rollback workflow was also exercised in a disposable application.
- Official release matrix: all 24 gates PASS, including the four-widget runtime Dashboard.

No application-specific configuration, credentials, generated test fixtures or custom extensions are included in the release.
