# Testing

Pest is the test runner. Keep the suite small and layered.

## Layout

| Folder | What belongs there |
| --- | --- |
| `tests/Unit` | Pure values, builders, naming and arch rules. No database. |
| `tests/Feature` | The manager, cache, revisions, commands, endpoints and read models. |
| `tests/js` | Frontend helpers and the committed bundle. |
| `tests/Fixtures` | Small models and panel providers. |

## Rules

- Every new public method gets at least one unit test.
- Every query path gets a feature test on SQLite.
- Every cache or revision change gets a test that proves invalidation.
- Use `RefreshDatabase` only in feature tests that touch tables.
- Do not assert implementation details such as query count unless the count is
  the contract (for example the budget in `performance.md`).
- Arch tests are part of the contract. If a new core namespace appears, add it
  to `tests/Unit/ArchTest.php`.

## Commands

```bash
vendor/bin/pest
vendor/bin/phpstan analyse --memory-limit=1G
vendor/bin/pint --test
npm test
```

All four must pass on Linux. PHPStan paths are `src` and `database`; a new
source folder must be added to `phpstan.neon.dist` if it lives outside them.
