# The upstream — how sites built on this skeleton stay current

This repository is two things. It is the **starter** a new site is copied from,
and it is the **upstream** every site keeps merging afterwards. The model is a
custom upstream in the Pantheon sense: one repository carries what all sites
share, each site carries only what is its own, and a fix made once in the
upstream reaches every site through a merge, not through five hand edits.

The point is advisories. When a security release lands for something every site
runs, it is resolved here, once, and each site's next sync takes it.

## Who owns what

`upstream/OWNERSHIP` is the list, and it is exact: a path is either the
upstream's or the site's, never both.

| The upstream owns (a sync replaces it exactly) | The site owns (a sync never touches it) |
|---|---|
| `upstream-configuration/composer.json`: core and the shared contrib baseline | root `composer.json`: the site's own packages; `composer.lock` (re-resolved by a sync, never replaced) |
| `Dockerfile`, `.dockerignore`, `deploy/entrypoint.sh`, `deploy/settings.prod.php`, `deploy/docker-compose.yaml`, `deploy/.env.example` | `deploy/settings.site.php`: settings that are this site's alone |
| `.github/workflows/build-and-push.yml`, `security-scan.yml`, `test-gate.yml`, `upstream-sync.yml` (and the retired `composer-audit.yml`, listed so a sync deletes it) | `config/`: the site's configuration; `deploy/known_hosts`: the deploy host's pinned keys |
| `scripts/ci/`, `scripts/upstream/`, `phpcs.xml.dist`, `phpstan.neon`, `phpunit.xml.dist` | `web/modules/custom/`, `web/themes/custom/`: the site's code |
| `docs/UPSTREAM.md`, `docs/DEPLOY.md`, `docs/INSTALL_PROFILES.md`, `docs/GOOGLE_BUSINESS.md` | `.ddev/`, `README.md`, `CHANGELOG.md`, its other docs and seeds |
| `web/modules/upstream/`: modules every site carries and enables as it chooses | `recipes/` other than the upstream's: the site's own recipes |
| `web/profiles/upstream/`: `skeleton_site`, the install profile every site names (PROTOCOL D33) | |
| `recipes/appointments/`, `recipes/maper-map/`, `recipes/google-business/`, `recipes/google-business-shop/`: one recipe per upstream feature (D33) | |

What Google needs from a local business (structured data, sitemap, readable
URLs, meta tags, the facts shown on the page) is one upstream feature:
[GOOGLE_BUSINESS.md](GOOGLE_BUSINESS.md) says what the upstream gives and what
each site supplies.

The skeleton's sample module and theme are copied out when a site is minted and
belong to the site from then on.

Because ownership is exact, a sync is not a three-way merge and cannot
conflict. A site that needs an upstream-owned file to behave differently does
not edit it. It sets a variable the file already reads, or puts the difference
in a site-owned file the upstream file includes (`deploy/settings.site.php` is
included last by `deploy/settings.prod.php`), or it changes the upstream for
everyone.

## Composer: one metapackage, one line

`upstream-configuration/composer.json` is a metapackage
(`ophiocus/upstream-configuration`): core, drush, and the contrib every site
runs. A site's root `composer.json` reaches it through a path repository and one
requirement:

```json
"repositories": {
    "upstream-configuration": { "type": "path", "url": "upstream-configuration" },
    "drupal": { "type": "composer", "url": "https://packages.drupal.org/8" }
},
"require": {
    "ophiocus/upstream-configuration": "^1.0",
    "drupal/some_module_only_this_site_uses": "^1.0"
}
```

The site's own packages sit beside it. `require-dev` (test and analysis
tooling) stays in the root, because a dependency's dev requirements are never
installed.

Core is pinned by a floor within the minor the fleet runs, e.g.
`"drupal/core-recommended": "~11.4.10"` (at least 11.4.10, below 11.5). A
security release raises the floor; a minor upgrade is a separate, deliberate
change.

## Syncing

```bash
# in a site, from its root (DDEV for composer)
COMPOSER_CMD="ddev composer" bash scripts/upstream/sync.sh
```

The script fetches the upstream, records its history (`git merge -s ours`, so
`git log` shows which upstream commit the site runs), takes every
upstream-owned path exactly as the upstream has it, deletions included, and
re-resolves `composer.lock` when the upstream's requirements moved. It leaves
one merge commit; pushing it is a deploy, so that stays a person's decision.

In CI the same script runs weekly in `upstream-sync.yml`: sync on a branch,
production audit, the full test gate, then a pull request (or, where the
repository does not let Actions open pull requests, an issue linking the
branch). With the `UPSTREAM_SYNC_TOKEN` secret set, the pull request runs the
test gate as its own check and the workflow does not run it a second time.
Merging the pull request deploys the site the usual way, and the deploy reuses
that gate rather than running it again.

The script runs the upstream's own copy of itself: right after fetching, if
the upstream's `scripts/upstream/sync.sh` differs from the one running, it
re-executes that one. A change to how a sync works applies on the sync that
brings it. A site whose `sync.sh` predates this (before 2026-11-01) runs its
first such sync with the upstream's copy by hand, once:

```bash
git -C ../drupal-skeleton show origin/master:scripts/upstream/sync.sh > /tmp/sync.sh
SYNC_ROOT="$PWD" COMPOSER_CMD="ddev composer" bash /tmp/sync.sh
```

`scripts/upstream/sync.sh --check` fails when `composer.lock` no longer matches
`upstream-configuration/composer.json`. The test gate runs it, so a site can
never quietly install a baseline the upstream has moved past.

## An advisory, end to end

**The upstream is the only security path.** No site patches an advisory by
itself: no `composer update` in a site, no security branch or pull request of a
site's own, no cherry-pick of the upstream's fix. A site whose composer audit
fails stops and waits for the upstream.

1. The advisory turns the composer audit red, in the upstream and in every
   affected site: the weekly `security-scan.yml` run, and the build's audit on
   the next push.
2. In the upstream, set the floor in `upstream-configuration/composer.json`:
   - a package the baseline requires: raise its constraint
     (`"drupal/captcha": "^2.0.11"`);
   - any other package a site may lock, a dependency's dependency or a module
     only some sites install: a `conflict` below the fixed version
     (`"conflict": {"symfony/mime": "<7.4.22", "drupal/commerce": "<3.3.13"}`).
     A conflict installs nothing; it only forbids the vulnerable versions
     wherever the package is.

   Then re-resolve the upstream's own lock and push. The upstream's CI goes green.
   **A lock-only bump in the upstream reaches no site**: `sync.sh` re-resolves a
   site's lock only when the metapackage's `require` or `conflict` changed.
3. In each site: the next upstream sync (or a manual dispatch of
   `upstream-sync.yml`) proposes the merge with the site's own lock
   re-resolved, already audited and tested.
4. Merge, and the site deploys.

### When core's own pin blocks the fix

`drupal/core-recommended` pins some libraries to a patch range (`~2.12.0`). When the fixed version is
outside that range and `drupal/core` itself accepts it (`^2.12.0`), no floor can resolve. Composer reads
an inline alias from the **root** `composer.json` only, so this is the one advisory fix that touches a
file the site owns:

1. In the upstream's root `composer.json`: `"vendor/package": "<fixed> as <a version core pins>"`, then
   re-resolve the lock and run the tests. Add no `conflict` for that package: composer checks a conflict
   against the alias too, and nothing would resolve. The release audit is what keeps the old version out.
2. In each site, on top of the upstream sync: the same line, and
   `composer update <package> --no-install --no-scripts`.
3. When core-recommended allows the fixed version, remove the line everywhere in the sync that raises
   core. A forgotten alias stops that sync with a resolution error naming the package.

An audit exception (`config.audit.ignore`) is not this: it ships the vulnerable version.

In force today: `masterminds/html5` `2.14.0 as 2.12.0` (2026-12-28, core-recommended 11.4.15).

## Adopting a site that was copied, not forked

A site minted by copying shares no history with the upstream and has drifted
from it. Adoption happens once per site, as one pull request:

1. Move the shared requirements out of the site's root `composer.json` into the
   one line above; keep the site's own packages. Commit it (the sync starts
   from a clean tree).
2. Run `bash scripts/upstream/sync.sh --adopt`. It records the upstream as
   merged (`--allow-unrelated-histories`) and brings every upstream-owned file
   to the upstream's version.
3. Read the diff of the upstream-owned files. Anything in them that was the
   site's own (a hostname, a fallback, a value only it needs) moves to
   `deploy/settings.site.php` or to a repository variable, never back into an
   upstream-owned file.
4. Set the repository's deploy variables (`DEPLOY_HOST`, `PROD_URL`; see
   `build-and-push.yml`). Without `DEPLOY_HOST` the build warns and deploys
   nothing.
5. Delete the site's own copy of any module the upstream now owns under the
   same name (`web/modules/custom/edge_purge`, PROTOCOL D26): two copies of
   one module name break discovery. A setting the site gave that copy moves to
   `deploy/settings.site.php`.
6. The cache protocol (`docs/DEPLOY.md` §7): set `automated_cron` interval `0`
   in the site's config/sync once the host runs its cron, and size
   `CACHE_MAX_ROWS_*` in the host's `.env` if the site has more than ~5,000
   pages.
7. Run the test gate locally (`ddev exec bash scripts/ci/tests.sh`) and make
   the site's own code pass it. A site that had no test gate before gets one
   with the adoption.
