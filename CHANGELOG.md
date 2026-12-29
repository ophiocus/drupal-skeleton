# Changelog

All notable changes to this skeleton are recorded here. Format
loosely follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).
Skeletons don't really do semantic versioning — date stamps tell
you whether the foundation you cloned is recent enough.

## 2026-12-29 — a deploy can keep what people change in the admin

- `site_seed`: new option `site_seed: { keep_edits: true }` in a seed file. The seed remembers what it last wrote
  and never overwrites a value changed on the site, brings back something deleted there, or doubles something
  renamed there. Off by default: a site without it behaves as before. Rules, and what a site's own handler must
  do, in `web/modules/upstream/site_seed/README.md`, "Keeping what people change on the site".
- **Turn it on in a release that changes no seed data**: its first run keeps every difference it finds.

## 2026-12-28 — maper 1.0.0-beta1

- `upstream-configuration`: `drupal/maper` 1.0.0-alpha4 → **1.0.0-beta1**, from alpha3 or alpha4, no reinstall.
  Two post-updates move the location card's settings into a `card` group: `card_slots`, `media_field`,
  `meta_field`, `status_field`, `status_tone_field`, `detail_field`, `body_field` and every `action_N_*`, in
  `maper_locator` formatters and `maper_map` Views styles. `drush deploy` runs them.
- **A site that keeps such a display in `config/sync` changes those files in the same pull request** (run
  `drush updb` and `drush cex` on a copy filled from production, commit only those files). maper regroups the old
  shape on import, so maps keep working either way, but the old files show as Different in `config:status`.
- An edge that stores maper's answers must drop `/maper/frame/<token>` **and** `/maper/frame/<token>/drawing`:
  they are held 30 days and their tokens do not change with the release.

## 2026-12-28 — maper 1.0.0-alpha4; email-validator and html5 advisories

- `upstream-configuration`: `drupal/maper` 1.0.0-alpha3 → **1.0.0-alpha4**. New code only: no
  configuration, no database change, no update hook; a deploy's cache rebuild is all it needs. Two
  things a visitor or a crawler can notice: a placed map with no point to show draws its frame under
  clouds (alpha3 drew nothing), and every `/maper/frame/…` answer carries `X-Robots-Tag: noindex`.
- Security: `egulias/email-validator` floor `<4.0.7` (GHSA-gqww-hx7q-rvqm and GHSA-8fc8-4g95-gg3h, high:
  SMTP command injection through an unfolded CRLF; quadratic CPU on long Unicode labels).
- Security: `masterminds/html5` 2.12.0 → 2.14.0 (GHSA-qx53-78cf-2vg2, GHSA-f6fp-hx42-x958,
  GHSA-5pf2-7x9w-gq6g, medium; GHSA-9w6p-xgqj-g3jr, low). `drupal/core-recommended` 11.4.15 still pins
  `~2.12.0`, so the fix comes in through a root alias, `"masterminds/html5": "2.14.0 as 2.12.0"`, here
  and in each site's root `composer.json`. **Remove the alias when core-recommended allows 2.14**:
  `docs/UPSTREAM.md`, "When core's own pin blocks the fix".

## 2026-12-21 — robots.txt is cached for an hour, not a year

- Security: `twig/twig` floor `<3.32.1` in `upstream-configuration` (CVE-2026-156287, high: sandbox bypass when
  sandboxed renders interleave; CVE-2026-156286 and CVE-2026-156288, low). The lock moves `twig/twig` to 3.32.1,
  `twig/html-extra` to 3.32.0 and `pear/pear-core-minimal` to 1.10.19. Sites take it with the next upstream sync.
- `Dockerfile`: Apache answers `robots.txt` with `max-age=3600`. Core's `.htaccess` gave it the
  one-year header every static file gets, so a crawler could keep a wrong file that long. Other
  static files are unchanged. `docs/GOOGLE_BUSINESS.md`.

## 2026-11-15 — CI spends fewer Actions minutes; the deploy host's key is pinned

- `composer-audit.yml` is retired; `upstream/OWNERSHIP` still lists it so the next sync deletes it
  from every site. Its weekly run moves into `security-scan.yml`, which is now the one weekly
  security run: the lock's audit and the ZAP baseline in one job. A lock change is audited once, by
  the build before its image; an upstream sync still audits before proposing.
- `build-and-push.yml`, `reuse`: a passing gate counts under both of its check names, `test` (run on
  the PR) and `test / test` (called by another workflow). The lookup asked for `test` only, so every
  upstream-sync merge ran the gate a second time.
- `upstream-sync.yml`: the gate runs once per synced commit. With `UPSTREAM_SYNC_TOKEN` set the
  PR's own check is the gate and the workflow skips its own run; without it, as before.
- `test-gate.yml`: a newer push to a PR cancels its gate in progress; runs called by another
  workflow are never cancelled. No paths filter: `test` is required on this repository's master,
  and a filtered-out required check would leave docs-only PRs waiting.
- `scripts/ci/tests.sh`: a site's PHPUnit suites skip the upstream extensions its
  `config/sync/core.extension.yml` does not enable. The upstream has no such file and tests all of
  them; phpcs and phpstan still cover every one.
- `build-and-push.yml`, deploy: the host's SSH key is pinned (`StrictHostKeyChecking=yes`) from the
  variable `DEPLOY_KNOWN_HOSTS` or the site's own `deploy/known_hosts`. Without either the deploy
  still runs, trusting the first key, with a warning (docs/DEPLOY.md §2). The upstream ships no
  key: the line names the host's address.
- `.dockerignore`: also leaves out `web/private*` (a private path mistyped as `private:/`),
  `deploy/known_hosts`, `scripts/harvest/*.json` and `scripts/import_events.php`.
- `docs/DEPLOY.md`: all four workflows listed; the drainer named as the upstream's reference
  script, which sites do not carry. `docs/UPSTREAM.md`: `security-scan.yml` in the ownership table.

## 2026-11-08 — ad_inventory: no text in the HTML before a reader's choice

- A banner space printed its label and its "turned off" notice in every page's HTML, for readers
  and crawlers alike: a quarter of the words on a thin page. The HTML now carries an empty space
  that keeps its size; `ad-inventory.js` adds the label with the creative on a grant, or the notice
  on a refusal, and adds nothing while the reader has not answered. Still one cached page for
  everyone. The dashed border belongs to the refused state only.

## 2026-11-07 — Drupal core 11.4.12; database health check hourly

- `upstream-configuration/composer.json`: the core floor is `~11.4.12` (bug-fix release of
  2026-11-06), for `core-recommended`, `core-composer-scaffold` and `core-project-message`. The
  skeleton lock also takes metatag 2.2.6, phpstan 2.3.5 and symfony/lock 7.4.23. A site picks it up
  through its upstream sync. 11.5 and 12.0 are still in beta.
- `deploy/docker-compose.yaml`: the MariaDB health check runs every hour instead of every 10 s.
  Each check is a `docker exec`; with ten sites on one host, ten-second checks kept the Docker
  daemon busy. `start_period: 60s` and `start_interval: 5s` (Docker 25 or later) keep start-up
  fast, so `depends_on: service_healthy` still clears in seconds. The host copy in
  `/srv/tecnocratica/sites/<apex>/` is placed by hand: edit it there as well.

## 2026-11-03 — business_schema and the Google recipes (PROTOCOL D35)

- New upstream module `business_schema`. On the front page it prints Organization and LocalBusiness
  JSON-LD: types, address, point, hours, special hours, departments and the return policy. On
  Commerce product pages it prints Product and Offer. Its **Business details** block shows the same
  name, address, phone and hours. Address and point come from the default Commerce store when there
  is one. Empty facts are left out; no review or rating markup.
- `recipes/google-business` (any site) and `recipes/google-business-shop` (a Commerce shop). They
  bring the sitemap, meta descriptions and Open Graph, `/producto/<title>` and `/<vocabulary>/<term>`
  URLs, and products in the sitemap.
- `deploy/settings.prod.php`: simple_sitemap's base URL is `https://<APEX>`. Sitemaps built by the
  host's cron said `http://default`.
- `deploy/entrypoint.sh`: `robots.txt` gets `Sitemap: https://<APEX>/sitemap.xml` at start, unless
  it names one already or `ROBOTS_SITEMAP=0`.
- `docs/GOOGLE_BUSINESS.md`: what Google asks, what the upstream gives, what each site supplies,
  graduation. Upstream-owned.

## 2026-11-01 — sign_in_guard: Turnstile on the public forms too

- With `TURNSTILE_KEYS`, Turnstile was the challenge of the sign-in and password-reset forms only;
  the contact forms and registration kept the image CAPTCHA. Their challenge is now Turnstile as
  well (`SignInGuardOverrides::TURNSTILE_CHALLENGE_FORMS`); whether each is protected stays the
  site's CAPTCHA point. `$settings['sign_in_guard_turnstile_forms']` adds a site's own forms, so a
  site needs no Turnstile override of its own.

## 2026-11-01 — appointments: the service list builder survives unserialization on PHP 8.3

- `AppointmentServiceListBuilder` declared its `Calendar` as a promoted `readonly` property. Its parent
  uses `DependencySerializationTrait`, whose `__wakeup()` cannot set a readonly property declared in a
  child class on PHP < 8.4. A site still pinned to PHP 8.3 (`config.platform.php`) fails phpstan on it
  and would fail at runtime when the list builder is unserialized. Plain `protected` now.

## 2026-11-01 — security floors: the upstream is the only security path

- The 2026-10-28 entry below bumped only this repository's own lock. `scripts/upstream/sync.sh`
  re-resolves a site's lock only when the metapackage's requirements change, so that bump reached
  no site; the sites were then patched one by one, which the upstream exists to prevent.
- `upstream-configuration/composer.json` now carries the floors: `drupal/captcha` `^2.0.11`, and a
  `conflict` for `symfony/mime <7.4.22`, `drupal/commerce <3.3.13` and
  `drupal/commerce_shipping <3.0.6` (the Commerce modules are installed by the shop sites, not the
  baseline; a conflict installs nothing, it only forbids those versions).
- `sync.sh` treats a changed `conflict` like a changed requirement: the lock is stale, and the
  packages it names are re-resolved where the site's lock has them.
- `docs/UPSTREAM.md`, "An advisory, end to end": no site patches an advisory by itself, and how to
  set a floor for a package the baseline does not require.
- `sync.sh` now runs the upstream's own copy of itself (re-executes it after the fetch when it
  differs), so a change to how a sync works applies on the sync that brings it. Proved needed on
  the first try: a site's older `sync.sh` cannot raise a `conflict` floor on a package the site
  requires itself (Commerce), and stops with "resolve by hand". A site whose `sync.sh` predates
  this runs its first sync with the upstream's copy once (`SYNC_ROOT`, docs/UPSTREAM.md).
## 2026-11-01 — edge_purge: dead pages stay at the edge until their address may answer

- Core invalidates `4xx-response` on every create and update of any entity with a page, and the
  queue forwarded it (it even passed while a router rebuild held the queue): every save emptied
  every cached 404, 403 and 410 at the edge, so each crawler request for an old address went back
  to the origin as a full render. Measured on one site over 24 h: a third of the readers' HTML
  misses were 404s and 410s.
- `4xx-response` is now kept off the edge (`EdgeTags::NOT_AT_EDGE`): out of the `Cache-Tag`
  header and never queued. A 4xx response carries its own address instead,
  `edge_purge:path:<path>`, purged by `PathPurger` only when that address may answer
  differently: an entity with a page created, published or unpublished, or an alias created,
  changed or deleted (old and new address, every language prefix).
- A router rebuild now queues nothing at all. An address that starts answering without a save
  (a new route) goes with `drush edge-purge:path <path>…`.

## 2026-10-30 — edge_purge: clearing the render cache no longer empties the edge

- `drush cache:clear render` (and a theme setting saved) invalidates core's `rendered` tag,
  which every rendered page carries, and the purge queue forwarded it: one
  `drush cache:clear render` on production emptied the whole edge. (It was a suspect for the
  near-empty edge seen after releases, but measured post-deploy steps never queued it; that
  cause is still open, and the tag names below are how to find it.) The queue now
  drops `rendered` from ordinary invalidations (`EdgeTags::WHOLE_EDGE`); a purge of every page
  stays possible on purpose with `drush edge-purge:release --purge-all`.
- `drush edge-purge:claim` also prints `tag <hash> <name>` lines, so the host's purger can log
  which tags it purged (it logged counts only, which left a whole-edge purge after a release
  untraceable). Readers that take only the hash lines are unaffected.
## 2026-10-30 — managing_admins: never promote an account it did not create

- `managing-admins:converge` used to give the administrator role to any existing account that
  held a listed e-mail, whoever had opened it. On a site where visitors register, anyone could
  take a listed e-mail first and be made an administrator by the next deploy. It now promotes
  only accounts it created (marked in user data, key `managing_admins.managed`), keeps the role
  on accounts that already hold it (and marks them), and reports any other as
  `not promoted: an account it did not create`, for a person to check.

## 2026-10-28 — security: CAPTCHA 2.0.11, symfony/mime 7.4.22

- Lock-only bump for the advisories of 2026-10-28: `drupal/captcha` 2.0.10 → 2.0.11
  (SA-CONTRIB-2026-281) and `symfony/mime` v7.4.19 → v7.4.22 (CVE-2026-45070), made with
  `composer update drupal/captcha symfony/mime --with-dependencies --minimal-changes` so
  nothing else moves. `composer audit` is clean again.
- Sites carry their own lock: each needs the same command, plus `drupal/commerce` and
  `drupal/commerce_*` where Commerce is installed (SA-CONTRIB-2026-254 to 262).
## 2026-10-28 — appointments: the one-time step repairs content_translation's fields

- **The bug:** on a deployed bilingual site, `/en` kept showing services in the
  default language after the 2026-10-28 upgrade. `drush deploy` imports config
  before `appointments:entity-updates` can run. Its import of "translate
  services" made content_translation install its own fields for the old,
  untranslatable shape: its own changed time, and no translation status,
  because `status` used to be translatable. Every translation then read as
  unpublished, and the language fallback dropped it. Found on a production copy
  of a bilingual site.
- **The fix:** `drush appointments:entity-updates` (and `--check`) now also:
  - installs content_translation's field storage definitions that are missing
    from the installed ones (`content_translation_status`);
  - removes the ones the definitions no longer have
    (`content_translation_changed`);
  - publishes any translation left without a status.

  It is idempotent, so the deploy order `drush deploy` → entity-updates →
  `property:seed` heals a site with no step by hand.
- `EntitySchemaTest::testTranslationEnabledBeforeTheStep` reproduces that
  order: translation enabled on the old shape, then the step, then a
  translation shown by the picker's listing in its language. README (the
  adoption step had said the import was enough) and PROTOCOL D34 are corrected.

## 2026-10-28 — The fleet install profile, and recipes as the feature switch

- `web/profiles/upstream/skeleton_site`: the install profile every site names in
  `core.extension` (PROTOCOL D33). It carries `keep_english: true` and nothing
  else: on `standard`, `site:install --existing-config` of a non-English site
  could delete English and its config translations (core #3545306).
- `scripts/upstream/profile-converge.php`: moves a deployed site from `standard`
  to the profile its `config/sync` names, which config import refuses to do.
  The host runs it before every config import (`docs/DEPLOY.md` §3 now lists
  it in `deploy-prod`). `--check` prints the plan.
- Tests: `KeepEnglishInstallTest` (a Spanish site with English installed from
  config keeps both), `ProfileConvergeTest` (the switch, its refusals, a half-done
  run finished). The gate now covers `web/profiles/upstream/` (tests.sh,
  phpcs, phpstan) and phpcs skips `*/tests/fixtures/*` as phpstan does.
- `recipes/appointments`: the first feature recipe, with `AppointmentsRecipeTest`.
  `recipes/appointments/` and `recipes/maper-map/` are now upstream-owned.
- `docs/INSTALL_PROFILES.md` (upstream-owned): the profile, the migration of a
  deployed site, the rollout order and the recipes evaluation.
- A site that piloted its own `web/profiles/custom/skeleton_site` deletes it in
  the sync pull request that brings this one.

## 2026-10-28 — appointments: a cacheable picker, translatable services

- **The booking page is cacheable**, by Drupal and at the edge, for as long as
  what it shows stays true. It carries the tags `appointment_list`,
  `appointment_service_list`, `config:appointment_room_list`,
  `config:appointments.settings` and `config:system.date`, so any booking,
  service, room or settings change purges it, at the CDN too through
  edge_purge. It varies by `?service=`, `?room=`, `?from=`, `?reschedule=` and
  the content language.
- **Its lifetime N** is the shortest of: the earliest start shown minus the
  minimum notice minus now, the next midnight, and one step. It is 0 for
  `?reschedule=`. `no_cache` is gone from `appointments.book` only.
  - New `EventSubscriber\FreshHeaders` at -10. It sends `public, max-age=N` and
    `Cloudflare-CDN-Cache-Control: max-age=N` where core made the page public,
    and `Expires: now + N` always, so Drupal's page cache drops the page on
    time even where the site's page max-age is 0. For N = 0 it triggers the
    kill switch and sends `no-cache, private`.
  - New `StackMiddleware\FreshMiddleware`, outside the page cache, re-ages a
    copy served again from it.
- **edge_purge:** `CacheTagHeader` sets the CDN lifetime only when the page set
  none.
- **Services are translatable**: a data table
  (`appointment_service_field_data`), with label, description and changed per
  language. Key, duration, buffer, price, weight and bookable are shared. The
  *Translate* operation comes from content_translation's link templates under
  `/admin/appointments/services/{id}/translations`. Rooms keep config
  translation, as before.
- **Listings are language-aware**: `Calendar::services()` (picker, service
  list, room form) reads the default-language rows and renders each service in
  the content language, ordered by weight, translated name and id.
  `Appointment::getService()` returns the translation, and mails use their own
  language.
- **Seeds:** an `appointment_services` row takes
  `translations: { <langcode>: { label, description } }`. A check run no longer
  leaves its changes on the loaded entity.
- **One-time step for deployed sites:** `drush appointments:entity-updates`
  (`EntitySchema`, idempotent, `--check`). It makes services translatable, with
  every service copied over, and it also records `appointment_room` if
  missing, replacing that release's php:eval line. There is no update hook
  (D25). The step is rehearsed by `EntitySchemaTest`, starting from the old
  one-table schema.
- Tests: `PickerCacheTest`, `TranslatedServicesTest`, `EntitySchemaTest`
  (kernel), `FreshnessTest` (unit), `PickerEdgeCacheTest` and
  `BilingualPickerTest` (functional), plus a new `CacheTagHeaderTest` case.
- README: *Caching*, *Languages*, the one-time step, and adoption steps for a
  site with one language and for a bilingual one. PROTOCOL D34.

## 2026-10-27 — ad_inventory (PROTOCOL D32)

- New upstream module `ad_inventory`: banner spaces for a site whose public
  pages are cached. Booked banners, network units and house banners; every
  reader gets the same HTML, and nothing is shown or counted before the
  reader's advertising consent. Built first in a site (site-first, then
  upstream) and moved here unchanged, so a site that carried it keeps its
  config names (`ad_inventory.slot.*`, `ad_inventory.format.*`,
  `ad_inventory.provider.*`) and needs no rename or data move.
- Config entities `ad_format` (six default formats with their image styles),
  `ad_slot` and `ad_provider`; content entities `ad_creative`, `ad_booking`
  and `ad_override` (per-page settings). Fill order: a booking in force, then
  the first approved provider, then approved house banners picked at random
  in the browser; nothing approved prints nothing.
- No space is declared in code: spaces and their placements are
  configuration. A template prints a theme region with the `ad_inventory_region`
  element, never a space.
- Submodule `ad_inventory_snippet`: the pasted-snippet provider, behind its
  own restricted permission.
- Counting without sessions, cookies or reader records; mail spaces; a
  report page with CSV at `/admin/content/ad-inventory/report`. The module's
  README covers installing, configuring, consent, counting, mail, extending
  and troubleshooting.
- Baseline: `drupal/adstxt ^1.5` in `upstream-configuration/composer.json`
  (lock updated).

## 2026-10-27 — CI spends fewer Actions minutes

- `build-and-push.yml`: a new `reuse` job skips the test gate when the pushed
  commit is a PR's merge whose tree is identical to the PR head the gate
  passed on. Any other push still runs the full gate. The build still needs a
  passed or a proven-reused gate.
- `composer-audit.yml`: runs on push and PR only when `composer.json` or
  `composer.lock` changes, plus the weekly schedule. The build's own audit
  step is unchanged.
- `docs/DEPLOY.md` §4 "Actions minutes". Measured on a fleet of private sites:
  the gate ran twice per change, and the audit ran on every push.

## 2026-10-26 — PHP 8.4 (security: CVE-2026-109618, CVE-2026-109619)

- `Dockerfile`: both stages `FROM drupal:11-php8.4-apache` (PHP 8.4.27). The
  `php8.3-apache` tag has not been rebuilt since 2026-01-09 and still ships
  PHP 8.3.29, so no rebuild could pick up the 2026-10-21 fixes (D31,
  BATTLE_SCARS §47).
- `test-gate.yml` and `upstream-sync.yml` run setup-php `8.4`.
- `.ddev/config.yaml`: `php_version: "8.4"`. `.ddev/` belongs to each site, so
  a site moves its own DDEV to 8.4; the sync does not.

## 2026-10-26 — appointments: rooms and a one-page picker

- Rooms: a config entity `appointment_room` (the services each offers, the
  calendar's hours), a `room` field on appointments, and the setting
  `room_choice` (`any`: the client sees every room's times and gets a free one;
  `required`: the client picks). Without rooms nothing changes.
- `/book` is one picker page (service, rooms, a week of free times; never
  cached). `/book/{service}` redirects to it. The `appointments_services` and
  `appointments_slots` templates are gone; `appointments_picker` and
  `js/picker.js` replace them.
- New `RoomsTest`; kernel, functional and commerce tests updated; README now
  covers install, configuration, extension and troubleshooting.
- Built on a lab site and ported here. A site that already has the module
  records the room entity type once at that deploy (README, "Rules it keeps").

## 2026-10-26 — the test gate runs shop_delivery and appointments_commerce on shops

- `scripts/ci/unmet_upstream.php` counted a module only where its directory
  carried its name, so it missed Commerce's submodules (`commerce_checkout`
  lives under `modules/checkout/`) and left `shop_delivery` and
  `appointments_commerce` untested on every Commerce site. It now takes every
  `*.info.yml` outside `tests/` and `node_modules/`. Sites without Commerce
  still skip both. Found by the Panapolis lab (21 tests, 390 assertions pass).

## 2026-10-26 — site_seed: nested menu links

- `menu:` rows take an optional `parent` (the URI of an earlier row's link in
  the same menu) and `expanded` (bool). Parent, expanded, title and weight are
  all converged; a link moved by hand returns. A check run resolves a parent
  the same file creates. A parent no earlier row seeds is a SeedException.
  Kernel tests `testMenuParent`, `testMenuUnknownParent`; README updated.

## 2026-10-26 — site_seed: a store's place on the map

- `stores:` rows take an optional `location: {field, lat, lon}`: the store's
  Maper point field, converged like any seeded field (compared at the
  column's seven decimals; a point moved by hand returns). A shop with a map
  no longer writes a handler of its own for it. Commerce kernel test
  `testStoreLocation`; README updated.

## 2026-10-26 — property:seed is site_seed's; appointments and shop_delivery are upstream (D30)

- `site_seed`: `drush site-seed:site` (alias `property:seed`, `--check`) runs
  `data/seeds/*.yml` of every installed module that is not core or contrib.
  `SeedRunner::runSite()` and `seedFiles()` do the same from PHP, for a site's
  install hook. A site enabling `site_seed` deletes its own seed command. The
  README no longer claims `--check` is a rolled-back transaction. Kernel
  tests `testRunSiteFindsModuleSeeds` and `testRunSiteWithoutSeedFiles`.
- New upstream module `appointments` (+ `appointments_commerce`): booking on
  one calendar. It ships a `site_seed` handler for `appointment_services`,
  registered only where `site_seed` is installed. `ServiceSeeder::converge()`
  takes `$write` for check runs.
- New upstream module `shop_delivery`: home delivery on Commerce (Domicilio
  shipping method, door pin on a maper map, dispatch board, courier page,
  settlement, tracking link). Permissions `dispatch shop deliveries`,
  `settle shop deliveries`, `deliver shop shipments`.
- Test gate: `scripts/ci/unmet_upstream.php` lists upstream extensions whose
  dependencies the codebase lacks. `tests.sh` leaves them out of phpstan and
  PHPUnit, and now also runs upstream submodules' suites.
- **For a site that carries its own copy** of `appointments` (or the delivery
  module under its old name), the pull request that syncs these in also
  deletes the copy (D26: two copies of one module name break discovery).

## 2026-10-26 — managing_admins: the fleet's managing admins on every site

- New upstream module `web/modules/upstream/managing_admins` (PROTOCOL D29).
  `drush managing-admins:converge [--check]` makes every account the host
  lists in `MANAGING_ADMINS` (`Name:mail,…`, the site's `.env`) exist, matched
  by e-mail, with the `administrator` role. New accounts get no password;
  existing ones only gain the role; no other account is touched and no mail
  is sent. It prints names, never addresses.
- The list stays off this public repository: the host is its source. Without
  `MANAGING_ADMINS` (local, CI, a fresh build) the command does nothing.
- `deploy/.env.example` documents the key.
- **A site syncing to this** enables the module in the same pull request
  (`managing_admins: 0` in `core.extension.yml`; it ships no config). The
  host's seed step (`tec-seed`) runs the command on every deploy where it
  exists.

## 2026-10-26 — maper 1.0.0-alpha3: one location field

- `upstream-configuration`: `drupal/maper` 1.0.0-alpha2 → **1.0.0-alpha3**.
  The lock also takes `drupal/metatag` 2.2.1 and `guzzlehttp/guzzle` 7.16.1.
- alpha3 places every node by a Maper point field. Gone: the site-wide
  coordinate fields (`maper.settings` `coordinates`), the block's "site's
  coordinate fields" option, the Views style's `latitude_field` /
  `longitude_field` (now `point_field`), and Maper: Nominatim's
  `town_lat_field` / `town_lon_field` (now `point_field` and
  `town_point_field`). Nothing changes in the database.
- **A site syncing to this brings its config to the new shape in the same
  pull request:** `maper.settings` without `coordinates`, and every Views
  style, block and Nominatim setting on a point field. Maper's release
  notes: drupal.org/project/maper, 1.0.0-alpha3.

## 2026-10-24 — ga4_report: the edge hit rate is readers', the cache warmer counted apart

- `CloudflareSource`: the minute series (the 24 h hit-rate tile, the minute
  card) leaves out the platform's cache warmer (`webrunners-cache-warm/1`,
  `userAgent_neq`), and a second aggregate counts the warmer over the same
  window (`warmRequests`, `warmHitRate`, its own tile). On one site and day,
  the warmer made 53 % of the edge's requests, and the tile read 64.5 % while
  readers got 88 %. The daily dataset cannot be filtered by user agent and
  still includes it; the README says so.

## 2026-10-23 — Kernel tests run in separate processes

- `edge_purge` (`PurgeQueueInvalidatorTest`, `SoftRebuildTest`) and
  `site_seed` (`SeedRunnerCoreTest`, `SeedRunnerCommerceTest`) Kernel tests
  carry `#[RunTestsInSeparateProcesses]`. Without it, Drupal 11.3+ reports a
  deprecation and Drupal 12 throws. Every upstream Kernel and Functional test
  now has it.

## 2026-10-23 — sign_in_guard: two-factor for staff, Turnstile on sign-in (D28)

- New upstream module `web/modules/upstream/sign_in_guard`: TOTP two-factor
  sign-in required for administrators and content editors once the host sets
  `TFA_ENCRYPTION_KEY`, and Cloudflare Turnstile on the sign-in and
  password-reset forms once it sets `TURNSTILE_KEYS`. Runtime overrides only;
  without the keys it changes nothing. Kernel test `SignInGuardTest`; README in
  the module.
- `upstream-configuration`: `drupal/tfa` ^1.13, `drupal/key` ^1.22,
  `drupal/encrypt` ^3.2, `drupal/real_aes` ^2.6, `drupal/captcha` ^2.0,
  `drupal/turnstile` ^1.2, and `drupal/security_review` ^3.1 (for a local
  review, never enabled in `config/sync`).
- New workflow `security-scan.yml` (upstream-owned): a weekly OWASP ZAP
  baseline of the live site at the repository variable `SITE_URL`; passive,
  report as the run's artifact, never fails, opens no issue.
- `deploy/.env.example`: `TFA_ENCRYPTION_KEY`, `TURNSTILE_KEYS`.

## 2026-10-22 — image_fallback: the logo in place of an empty image or media field

- New upstream module `web/modules/upstream/image_fallback`: an empty listed
  field renders a fallback image at render time, inside the field's own
  wrapper plus an `image-fallback` class. `image_fallback.settings` holds a
  `default` (`logo`, the default theme's logo; `path`, a file relative to the
  Drupal root; or `none`) and a list of `fields`, each taking the default or
  naming its own source, path and alt. No field is listed by default, so
  enabling it changes nothing. No file entity, no field config, no update
  hook. Cache tags only on the renders it touches; listing a field
  invalidates that entity type's renders once. Kernel test
  `ImageFallbackTest`; README in the module.

## 2026-10-22 — site_seed: one seeder for every site (D27)

- New upstream module `web/modules/upstream/site_seed`: converges a site's
  seed file (stores, taxonomy, products, menu, shipping methods, aliases,
  translations) onto the database, matched on SKUs and names (with
  `formerly:`), idempotently. `drush site-seed:run <file> [--check]`.
- Every variation gets a title (an untitled one made add-to-cart answer 500),
  and the default store is born under the uuid `config/sync` names.
- Kernel tests: the core handlers everywhere; the Commerce handlers wherever
  Commerce is installed (skipped in the upstream itself).

## 2026-10-22 — ga4_report: no empty page-kinds card

- The report page draws the page-kinds card only when the settings name at
  least one kind. Without kinds, the landing-pages card stands alone with a
  note pointing to the settings. Functional test `testNoKindsNoKindsCard`.

## 2026-10-21 — image: optional assets/ for the scaffold, per-site Apache workers

- `Dockerfile`: `assets/` is copied before `composer install`, so a site whose
  composer scaffold appends a file from it (e.g. `assets/robots-additions.txt`
  onto robots.txt) builds. The copy is a wildcard: a site without `assets/`
  copies nothing and builds as before.
- `Dockerfile` + `build-and-push.yml`: the prefork numbers come from the build
  argument `APACHE_PREFORK`, fed by the repository variable of the same name
  (default `3 2 6 20`, the previous values). A site with a larger container
  sets it, e.g. `4 3 10 40`. The build stops on anything but four integers.
  The rest of the tuning block stays identical in every site.

## 2026-10-21 — maper pin to 1.0.0-alpha2 (PROTOCOL D23)

- `upstream-configuration/composer.json`: `drupal/maper` `1.0.0-alpha1` →
  `1.0.0-alpha2`, still exact. A site already running alpha2 could not adopt
  the upstream without being pulled back to alpha1, and alphas carry no upgrade
  path between them.
- Reinstall note (D23): a site with maper **enabled** on alpha1 follows
  maper's alpha2 release notes when its sync brings this in. A site that only
  carries the code (maper not enabled) needs nothing.
- The lock re-resolution also took Drupal core 11.4.10 → 11.4.11, within the
  `~11.4.10` floor. Production audit clean.

## 2026-10-21 — one cache protocol for every site: edge_purge becomes upstream (PROTOCOL D26)

- `web/modules/custom/edge_purge` → `web/modules/upstream/edge_purge`, now
  upstream-owned, with the current module: `X-Edge-Hash` on every tagged
  response, `Cloudflare-CDN-Cache-Control` from `edge_purge_cdn_max_age`,
  `drush edge-purge:release` (purges only when render code changed, and then
  only the pages whose HTML changed), `drush edge-purge:rebuild` (core's full
  flush with the page, dynamic page and render bins kept unless render code
  changed), `RouterRebuildHold` and the never-queued tags. Kernel and unit
  tests.
- `RenderFingerprint` counts `modules/upstream`; a file moved unchanged
  between roots is not a change.
- `deploy/settings.prod.php`: `EDGE_PURGE_CDN_MAX_AGE` (default 30 days),
  `CACHE_MAX_ROWS_PAGE` / `_DYNAMIC_PAGE` / `_RENDER`, 127.0.0.1 always a
  trusted proxy. `deploy/.env.example` lists them.
- `Dockerfile` platform block: `zend.assertions=-1`.
- `scripts/edge-purge-drain.sh`: drains by tag only, up to 5 requests a run;
  never a hostname purge.
- `docs/DEPLOY.md` §7: the edge and origin checklist. BATTLE_SCARS §44–§46,
  §40 amended by §45.

## 2026-10-20 — one container cache key per image; Apache compresses JSON; BATTLE_SCARS §43

- `Dockerfile` (build stage): a hash of every file under `/opt/drupal` is
  written to `/opt/drupal/deployment-identifier`;
  `deploy/settings.prod.php` sets `$settings['deployment_identifier']` from
  it. A new image compiles its own service container on its first request
  instead of running the previous image's until the deploy rebuilds caches.
- `Dockerfile` (platform tuning block, copy verbatim into every property):
  `conf-enabled/zz-platform-deflate.conf` adds `application/json` to
  mod_deflate. The base image's list has no JSON type.

## 2026-10-20 — a visits report in the admin: ga4_report (PROTOCOL D24)

- `web/modules/upstream/ga4_report`: the visits report (`/admin/reports/ga4`)
  from three sources: Google Analytics 4, Cloudflare (edge cache per minute and
  per day) and AdSense (earnings per day); `drush ga4-report:google-consent`
  mints the AdSense credential. The GA4 report page,
  settings (`/admin/config/services/ga4-report`), `drush ga4-report:refresh`
  and `ga4-report:status`, cron on an interval. Snapshot in key-value; every
  chart also a table. Unit, Kernel and Functional tests.
- `web/modules/upstream/` is upstream-owned (`upstream/OWNERSHIP`); phpcs,
  phpstan, `phpunit.xml.dist` and `scripts/ci/tests.sh` lint and test it.
- `upstream-configuration/composer.json`: `google/auth` `^1.55`.
- Root `composer.json` (starter): `npm-asset/echarts` `6.1.0`.
- `deploy/settings.prod.php`: `GA4_REPORT_CREDENTIALS`,
  `GA4_REPORT_CLOUDFLARE_TOKEN`, `GA4_REPORT_ADSENSE_CREDENTIALS` (paths of
  credential files), `GA4_PROPERTY_ID`, `GA4_REPORT_CLOUDFLARE_ZONE`, and
  `ADSENSE_PUBLISHER_ID` naming the AdSense account; `.env.example` documents
  them.
  `deploy/docker-compose.yaml` mounts `./secrets` read-only at
  `/opt/drupal/secrets`; `/secrets/` is in `.gitignore` and `.dockerignore`.

## 2026-10-19 — one map for the fleet: maper (PROTOCOL D23); deploy rehearsal; BATTLE_SCARS §41–§42

- `upstream-configuration/composer.json`: `drupal/maper` `1.0.0-alpha1`, exact
  (alphas reinstall between versions). It is installed everywhere and enabled
  per site.
- `recipes/maper-map`: maper + maper_openfreemap, cached live fetch on,
  `view maper maps` for anonymous and authenticated. Apply with
  `drush recipe ../recipes/maper-map`.
- `deploy/settings.prod.php`: maper's contact is `MAPER_CONTACT`, else
  `+https://$APEX`; `.env.example` documents it.
- Root `composer.json` (starter): the asset-packagist repository,
  `oomphinc/composer-installers-extender` with `installer-types`, and
  `npm-asset/vue` `3.5.43`, so Vue installs to `web/libraries/vue`. A site
  adopting the upstream adds these to its own root.
- DDEV: `scripts/dev/private-path.sh` (post-start hook) gives the local site
  `<repo>/private` as its private files path, as production has
  `/opt/drupal/private`. `/private/` is in `.gitignore` and `.dockerignore`.
- The lock was re-resolved the way an upstream sync does it
  (`update ophiocus/upstream-configuration -W`). That also refreshed drush to
  13.8.0, guzzle to 7.16.0 and their dependencies. Production audit is clean.
- `docs/DEPLOY.md` §4: rehearse on production's database before a push that
  changes modules.
- BATTLE_SCARS §41: a module whose code leaves composer cannot be uninstalled
  by that deploy; remove it in two deploys, never with a hook. §42: locale rewrites imported
  config's langcode on a non-English site; export what the import produced.

## 2026-10-18 — the skeleton is now an upstream (docs/UPSTREAM.md, PROTOCOL D22)

Sites built on this skeleton keep merging it, so an advisory resolved here once
reaches all of them.

- `upstream-configuration/composer.json`: a metapackage with core (floor
  `~11.4.10`) and the shared contrib. The root `composer.json` requires it with
  one line through a path repository; a site's own packages sit beside it.
- `upstream/OWNERSHIP`: the exact list of paths the upstream owns. Everything
  else belongs to the site.
- `scripts/upstream/sync.sh`: takes upstream-owned paths exactly, never touches
  the site's, re-resolves the lock; `--adopt` for a copied site, `--check` for
  a stale lock.
- `.github/workflows/test-gate.yml`: the test job, now reusable.
  `build-and-push.yml` calls it, and so does the new `upstream-sync.yml`
  (weekly: sync on a branch, audit, test gate, pull request).
- `build-and-push.yml` warns when `DEPLOY_HOST` is unset on master instead of
  building green and deploying nothing.
- `deploy/settings.prod.php` includes `deploy/settings.site.php` last: the
  site's own settings, which no sync touches.

## 2026-10-10 — integrity gate: conflict markers and config YAML (BATTLE_SCARS §37)

- `scripts/ci/tests.sh` gains a first gate, `integrity`: it fails on a
  merge-conflict marker in any tracked file and on any YAML in `config/sync`
  or custom code that does not parse (`scripts/ci/yaml_lint.php`). The other
  suites install from `config/install`, so a broken `config/sync` passed them.

## 2026-10-10 — tests gate every deploy (BATTLE_SCARS §36)

The workflow built and deployed every push without running a test. Now a
`test` job runs first and `build` needs it:

- `scripts/ci/tests.sh` runs phpcs, phpstan, the Unit, Kernel and Functional
  suites of all custom code (modules, submodules, themes; found by directory)
  and `npm test` in custom packages that define one. Every gate runs, and the
  run fails if any did. Locally: `ddev exec bash scripts/ci/tests.sh [gate…]`.
- In CI: PHP 8.3 (setup-php), MariaDB 11.4 as a service, Node 22, PHP's built-in
  server for functional tests. Keep those in step with the image and
  `.ddev/config.yaml`.
- `phpunit.xml.dist`'s `unit` suite now reaches submodules' tests too.

## 2026-10-12 — Behind a CDN: origin certificates, two-proxy client IP, purge traps (BATTLE_SCARS §38–§40)

The edge work was half in the skeleton: the cache settings were, the rest of
the topology was not, and the template still assumed Let's Encrypt.

- **`deploy/docker-compose.yaml`** — the router asks only for `tls=true`; no
  `tls.certresolver` label. Behind a CDN, Traefik serves the CDN's origin
  certificate from its file provider (§38). `TRAEFIK_CERTRESOLVER` removed from
  `.env.example`; a directly exposed host adds the label back (comment shows it).
- **`deploy/settings.prod.php`** — `DRUPAL_REVERSE_PROXY_ADDRESS` takes a
  comma-separated list of IPs/CIDRs; behind a tunnel set the edge network's
  CIDR, or every visitor logs as the tunnel connector (§39). Documented in
  `.env.example`. Max-age comment points at `edge_purge` (86400 once purging).
- **`docs/DEPLOY.md`** — §3 TLS options (origin certificate vs ACME),
  `deploy-dev` hosts are `<slug>--dev.<apex>`, `deploy-prod` purges and warms
  behind a CDN; new **§7 Behind a CDN**: DNS, origin TLS, client IP, cache rule,
  max-age, purge on save and on deploy, sessions, token handling, verification.
- **`scripts/edge-purge-drain.sh`** (new) — the reference host drainer for
  `edge_purge`: claim ≤100 tags, purge by tag, ack; a backlog over 500 becomes
  one hostname purge. Token read from a mode-600 file, passed to curl on stdin,
  `-4` by default (§40).
- **BATTLE_SCARS** §25 scoped to ACME-issuing proxies; **§38** closing the
  origin strands HTTP-01 renewals; **§39** the visitor is two proxies away;
  **§40** a URL purge that purges nothing, and an IPv4 filter IPv6 walks around.

## 2026-10-07 — `edge_purge`: purge the CDN by cache tag

With a page max age of an hour, an editor's save could stay invisible behind
the CDN for an hour. `web/modules/custom/edge_purge` closes that gap so the
max age can go to a day:

- every cacheable response carries a `Cache-Tag` header naming its Drupal
  cache tags, each hashed to 12 characters (Cloudflare's header cap is 16 KB;
  a page carries hundreds of tags);
- every invalidated tag is queued in `edge_purge_queue`, inside the save's
  own transaction;
- the host drains the queue (`drush edge-purge:claim` → purge-by-tag API →
  `drush edge-purge:ack --through=<seq>`). Drupal never holds the CDN token,
  and the host batches to the CDN's rate limit (Cloudflare Free: 5 purge
  requests a minute, 100 tags each).

Enable it through `core.extension.yml` so `drush deploy` installs it, run the
host drainer, then raise `cache.page.max_age`. The contrib `cloudflare` module
was passed over: beta, minimally maintained, needs the Purge framework, and
keeps the token inside Drupal. See the module's README.

## 2026-10-07 — edge cache + one-level names (BATTLE_SCARS §32, §33)

A property behind a CDN served every page from the origin: the CDN does not
cache HTML by default, and Drupal's page max-age of 0 tells it not to anyway.

- **`deploy/settings.prod.php`** — `cache.page.max_age` from
  `DRUPAL_PAGE_MAX_AGE` (default **3600**), so a new site sends
  `Cache-Control: public, max-age=3600` to anonymous visitors from its first
  deploy. 0 disables edge caching. The CDN side (one cache rule that bypasses
  Drupal session cookies and admin/cart paths, tiered caching, browser TTL
  from origin) is described in §32.
- **Trusted hosts** — branch environments are named `<slug>--dev.<apex>`,
  one label under the apex, because a free wildcard edge certificate covers one
  level only (§33). Comment and `.env.example` show the pattern.
- **`deploy/.env.example`** — `DRUPAL_PAGE_MAX_AGE` added.
- **BATTLE_SCARS §34** (CLI-rendered URLs need `drush --uri`, or sitemaps say
  `http://default`) and **§35** (an anonymous session, e.g. from a module writing
  the private tempstore on render, bypasses every cache layer).

## 2026-08-17 — outbound mail + contact form (PROTOCOL D18)

The runtime image has no MTA, so every property minted so far could not send a
single email — and a Drupal contact form says "Your message has been sent"
regardless, so the hole is invisible. Mail is now part of the foundation.

- **`drupal/symfony_mailer_lite`** (+ `mailsystem`) in `composer.json`. Chosen
  over `drupal/smtp`, which keeps the SMTP password in `smtp.settings` — i.e.
  in `config/sync`. A DSN is one string and stays out of git entirely.
- **`scripts/setup_mail.php`** (new, idempotent, the fleet's `setup_*.php`
  convention): enables `contact` + `symfony_mailer_lite`, creates a `dsn`
  transport `env` with an **empty** dsn, **points `mailsystem.settings`
  defaults at `symfony_mailer_lite`**, creates the site-wide contact form,
  grants anonymous access to it, and adds the `/contact` menu link (skipped
  gracefully where `menu_link_content` is absent, e.g. the `minimal` profile).
- **`deploy/settings.prod.php`** — runtime `MAILER_DSN`, `SITE_MAIL` and
  `CONTACT_RECIPIENT` overrides. Unset `MAILER_DSN` leaves the native
  transport so mail fails *loudly*; the `null` transport is deliberately not
  the default.
- **`deploy/.env.example`** — the three keys, with relay examples.
- **docs** — `DEPLOY.md` §6 (incl. the two-sided verification recipe),
  PROTOCOL D18, BATTLE_SCARS §22.

Verified end-to-end in DDEV: anonymous submission of the real form delivered to
Mailpit with zero errors; the same submission against a dead relay produced a
visitor-facing error, `Connection refused` in dblog, and **no** phantom
delivery. That second half is what caught the module being installed but not
actually routing mail (§22).

## 2026-08-17 — production deploy scaffold, by construction

Until now the skeleton stopped at "a module/theme in DDEV"; how a site
reached production was copied property-to-property and drifted (four
properties, four Dockerfiles, three workflow variants, two of them without
a health gate). The skeleton now carries the whole path and is opinionated
about it (PROTOCOL D17). Distilled from the properties that already run it;
verified end-to-end locally — image build, `deploy/docker-compose.yaml` up
against it, `drush site:install` through the stack, a real 200 page,
wrong-Host → 400, `config:export` into `config/sync`.

- **`Dockerfile` + `.dockerignore`** — multi-stage: composer `--no-dev`
  from the committed lock in a build stage, clean runtime stage,
  docroot `/opt/drupal/web`, drush on `PATH`, `deploy/settings.prod.php`
  installed as `settings.php`, `PHP_MEMORY_LIMIT` build-arg (512M
  default). Carries every Dockerfile lesson from the fleet as comments
  (`--classmap-authoritative` is incompatible with Drupal; bcmath and
  mariadb-client are absent from the base image but present in DDEV;
  128M is below the `drush recipe` floor) plus one new: **git + unzip in
  the build stage** — see BATTLE_SCARS §21.
- **`deploy/docker-compose.yaml`** — the host stack (drupal + MariaDB
  11.4, Traefik labels, external edge network, bind-mounted
  `data/{db,drupal-files,drupal-private}`), 100 % interpolated from
  `.env`, identical across properties. Adds a private-files volume the
  fleet was missing.
- **`deploy/.env.example`** — every key, grouped by who reads it.
- **`deploy/settings.prod.php`** — env-driven DB, hash salt, trusted
  hosts, private path; reverse-proxy headers; `config_sync_directory
  = ../config/sync`; unusable fallback host so misconfiguration fails
  loudly. Project settings go below a marker, env-driven the same way.
- **`deploy/entrypoint.sh`** — re-asserts `www-data` ownership of the
  bind-mounted `files/` and `private/` on every start (Docker creates
  missing host dirs as root on first boot — BATTLE_SCARS §21). No manual
  `chown 33:33` on first deploy any more.
- **`.github/workflows/build-and-push.yml`** — audit gate → buildx →
  GHCR → `deploy-dev` (dev/**) / `deploy-prod` (master) over SSH →
  post-deploy HTTP health gate (status + body size + no fatal markers,
  BATTLE_SCARS §19). Every `uses:` on a Node-24 major. Per-property values
  come from repo Actions settings (`PROD_URL`, `DEPLOY_HOST`,
  `VPS_DEPLOY_KEY`); deploy/health steps self-skip until they exist, so a
  fresh clone builds and pushes its image from day one.
- **`config/sync/.gitkeep`** — the deploy source of truth has a home.
- **DDEV `webserver_type` nginx-fpm → apache-fpm** — parity with the
  production image from day one (D17 supersedes D3).
- **docs** — new `docs/DEPLOY.md` (repo ↔ CI ↔ host contract, what each
  gate proves, first deploy, rollback, local parity); README section;
  PROTOCOL D17; BATTLE_SCARS §21.

## 2026-08-17 — full-health baseline

The weekly audit turned red on a runtime advisory (see BATTLE_SCARS §20);
this entry is the sweep that followed. A clone at this date passes all
four health checks — `composer audit --locked` (incl. dev), `composer lint`
with zero errors *and* zero warnings, PHPUnit with zero deprecations, and a
supported Node LTS in the container.

- **Lock fully refreshed within existing constraints** — 36 packages.
  Notables: `drupal/core` 11.4.4 → **11.4.5**, `guzzlehttp/guzzle` 7.15.1 →
  **7.15.3** (clears CVE-2026-69246 / CVE-2026-69245),
  `squizlabs/php_codesniffer` 3.13.5 → **3.13.6** (clears CVE-2026-67434,
  dev-only), phpstan 2.2.8, phpstan-drupal 2.1.2, phpunit 11.5.56, symfony
  7.4.16 line.
- **CI on the Node 24 runtime** — `actions/checkout@v4` → `@v7`
  (`composer-audit.yml`). GitHub deprecated Node 20 for actions; v4 warns
  on every run and will hard-fail when Node 20 is removed.
- **DDEV `nodejs_version` 20 → 22** — Node 20 reached EOL 2026-04-30.
- **PHPUnit 11 idioms** — `#[CoversClass]` attribute instead of the
  deprecated `@coversDefaultClass` doc-comment; `phpunit.xml.dist` schema
  10.5 → 11.5.
- **phpstan.neon** — dropped the deprecated `drupal.drupal_root` parameter
  (phpstan-drupal ≥ 2.1 auto-discovers it and warned on every run).
- **Template code sniffs clean** — `HealthController` injects
  `datetime.time` via `create()` instead of `\Drupal::time()`; test methods
  and the drush helper carry proper doc comments; the open health route
  documents *why* it is public. Zero phpcs errors, zero warnings.
- **PROTOCOL** — D1 refreshed to Drupal 11.4 / PHP 8.3; new D16 (Node
  runtime line).

## 2026-05-22 — linting/sniffing as standard

Code quality is now built in, not bolted on — every project minted
from the skeleton lints from day one (distilled while prepping a module
for Drupal.org, where the GitLab CI runs exactly these checks).

- **`drupal/coder` (phpcs Drupal + DrupalPractice)** + **`mglaman/phpstan-drupal`**
  + **`phpstan/extension-installer`** added to `require-dev`. The
  phpcs + phpstan composer plugins were already allowed; now the tools
  that use them ship too.
- **`phpcs.xml.dist`** — Drupal + DrupalPractice over `web/modules/custom`
  + `web/themes/custom`; excludes vendor/contrib/core/node_modules and
  any `js/vendor` third-party bundles.
- **`phpstan.neon`** — level 1 (the Drupal.org default for new projects),
  `drupal_root: web`, scoped to custom code.
- **Composer scripts:** `composer cs` (sniff), `composer cbf` (auto-fix),
  `composer stan` (analyse), `composer lint` (cs + stan). Run them before
  every commit; they are the same gates Drupal.org enforces.

## 2026-05-10 — initial reduction

What earned permanent residence in the skeleton:

- **DDEV stack baseline.** PHP 8.3, MariaDB 11.4, nginx-fpm with
  apache-fpm fallback notes, mutagen, Composer 2, Node 20.
- **Composer baseline.** Drupal 11.3 + drush 13 + devel; PSR-4
  autoload skeleton; `minimum-stability: dev` + `prefer-stable: true`
  for projects that need bleeding-edge contrib (any AI/embedding
  work, paragraphs RC, etc.).
- **PHPUnit baseline.** Strict mode on; `unit` suite default;
  kernel/functional suites scaffolded but commented (uncomment as
  the project grows).
- **`example_module` template.** Routing (`/example/health`),
  services.yml with logger channel + DI'd service, install hook
  with config baseline, controller with the `(string) $renderer
  ->renderRoot()` cast, Drush 12+ command class with attribute
  discovery and the `line()` helper, unit smoke test.
- **`example_theme` template.** Olivero child by default, libraries
  declaration, `.theme` file, page.html.twig override pattern,
  CSS folder, dist target.
- **`optional/vite-bundle/`.** Drop-in Vite + TypeScript + Vitest
  for themes that want a modern JS pipeline. Not pulled in by
  default; theme without JS doesn't pay any of the cost.
- **`docs/PROTOCOL.md`.** DDEV-only working principle; decision-log
  scaffold (D1, D2, ...).
- **`docs/BATTLE_SCARS.md`.** The lessons that earned permanent
  residence: shell-quoting through Win→WSL→DDEV, ext-mongodb +
  Sury PHP repo, Drupal config dot-keys, RendererInterface return
  cast, DrushCommands writeln() collision, Atlas App Services
  sunset → RESTHeart sidecar, etc.
