# 2.9.4 isolated release validation

Date: 2026-09-08. Source commit: `7b8dd15` on `2.9.4-dev`.
PHP 8.4.25, CodeIgniter 4.7.4, PHPUnit 10.5.64.

## Isolation and method

- Exported committed source into `/tmp/mycrud-294-validation` and copied installed
  dependencies, so application and Composer paths resolve inside the copy.
- Environment connection settings were copied privately; database access used the
  existing schema. No database migrations or data mutations were performed.
- All generation and publication occurred inside the disposable copy. The user's
  `agenda.php`, extension files and live application were not changed.
- For each table, generated a Full CRUD, reviewed publication output, published
  into the copy, and ran `mycrud:test-generated`.

```bash
php spark mycrud:generate film --architecture full --force
php spark mycrud:publish film --dry-run
php spark mycrud:publish film
php spark mycrud:test-generated film
# Same generate/publish/test sequence for customer, staff, store and rental.
```

## Published CRUD contract results

| Table | Tests | Assertions | Result |
|---|---:|---:|---|
| film | 20 | 145 | PASS |
| customer | 19 | 128 | PASS |
| staff | 19 | 131 | PASS |
| store | 19 | 126 | PASS |
| rental | 19 | 128 | PASS |
| Total | 96 | 658 | PASS |

## Dashboard runtime fixture

Saved a `main` configuration via DashboardConfigRepository, generated through
DashboardGenerator, reviewed and published with DashboardPublishService in the
isolated copy. The four widgets use the existing `film` table:

- KPI count;
- AVG of `rental_rate`;
- grouped COUNT by `rating`;
- three recent records with `film_id`, `title`, `rental_rate`.

`php spark mycrud:test-dashboard` returned PASS 8, WARN 0, FAIL 0, SKIP 0.
The runtime service returned DashboardData with four typed widgets; no empty
Dashboard or skipped runtime check was accepted as evidence.

## Complete release matrix

```bash
php spark mycrud:release-check film customer staff store rental
```

Completed with exit code 0: all 24 gates PASS, final output `READY FOR RC1`.
This confirms the project release-check matrix; it does not itself publish a stable release.
