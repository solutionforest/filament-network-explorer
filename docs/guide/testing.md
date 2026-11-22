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

## Manual browser check

Automated tests can't see the 3D picture itself, so before a release, check
these in a real browser with the demo running:

- [ ] `npm run docs:capture -- --screenshots` passes. It checks each picture
      against the API, the viewport and the theme. Then look at the images:
      it cannot judge whether a layout reads well.
- [ ] All four explorers draw a picture in the admin and client panels.
- [ ] Drag rotates, scroll and pinch zoom, hover shows a summary, click opens
      details.
- [ ] Search finds an item (for example `Pixel`) and opens its details.
- [ ] Opening a referral network shows arrows from inviter to invitee, and
      "Back to overview" returns to the list.
- [ ] The picture resizes with the window and when the sidebar is toggled.
- [ ] Dark mode switches the picture's colours.
- [ ] On a narrow screen, details open as a bottom sheet.
- [ ] With "reduce motion" on, auto-rotate and pulsing stop.
- [ ] With WebGL turned off, the 2D view appears with a note.
- [ ] The client panel shows no raw ids.
