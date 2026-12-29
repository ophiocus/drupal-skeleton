# Site Seed

One seeder for every site. A site keeps the content its code depends on as
seed data (`data/seeds/*.yml`); this module converges that data onto the
database, idempotently, on every deploy. It replaces the seeder each site used
to carry its own copy of (PROTOCOL D27).

## How a site uses it

1. Enable `site_seed` (in `config/sync`, `core.extension`).
2. Put the seed data in the site's custom module, `data/seeds/*.yml`.
3. Delete the site's own seed command. `property:seed`, the alias every deploy
   runs, belongs to this module (`drush site-seed:site`): it runs
   `data/seeds/*.yml` of every installed module that is not core or contrib, in
   path order. A site that defines `property:seed` itself while `site_seed` is
   enabled has two commands under one alias.
4. If the site's install hook seeds, it calls the same thing:

   ```php
   $result = \Drupal::service('site_seed.runner')->runSite();
   // $result['tally']: what changed, by kind. $result['unhandled']: sections
   // no handler took. $result['files']: the seed files run.
   ```

By hand: `drush property:seed --check` for the whole site, or
`drush site-seed:run <file> [--check]` for one file. `--check` compares and
counts as a real run and writes nothing.

Upstream modules never ship `data/seeds/`: seed data is the site's. A module
with a section of its own ships a handler for it instead (below);
`appointments` does this for `appointment_services`.

## Sections

| Section | Matched by | Notes |
|---|---|---|
| `stores` | name, or a name under `formerly:` | the default store is born under the uuid `commerce_store.settings` names; address keys the row leaves out are kept; an optional `location: {field, lat, lon}` puts the store on the map through its Maper point field (compared at seven decimals) |
| `taxonomy` | vocabulary + name, or `formerly:` | keyed by vocabulary id |
| `products` | the variations' SKUs, never the title | price, status, body, stores, category, image; variations titled (see below) |
| `menu` | menu + link URI | optional `parent`: the URI of another link in the same menu, whose row comes earlier in the file (a dropdown); optional `expanded: true` shows a parent's children open. A link's URI must be unique in its menu |
| `shipping_methods` | name | created once, never converged: fees and zones are the shop's |
| `aliases` | system path | |
| `translations` | .po strings | a string customised in the admin is never overwritten |

A section no handler takes is returned in `unhandled`, and `property:seed`
warns about it. A module adds a handler for its own section by tagging a
service `site_seed.handler` (see `Handler\SeedHandlerInterface`). A module that
must also work without `site_seed` registers that service from its service
provider only when `site_seed` is installed (see
`appointments\AppointmentsServiceProvider`).

**Variation titles.** A variation saved without a title breaks add-to-cart
(the cart message prints its label; a NULL label is a TypeError, a 500). Where
the variation type generates titles, Commerce owns the title and an empty one
is repaired; elsewhere the row's `title` (or the product's) is the title.

## Options

The seed file's `site_seed:` section names fields that differ from the shop
format: `category_field` (`field_categoria`), `category_vocabulary`
(`categoria`), `image_field` (`field_image`), `image_directory`
(`public://productos/seed`), `body_format` (`basic_html`).

## Keeping what people change on the site

By default the seed owns every field its rows name: a value changed in the admin
goes back to the seed's on the next deploy. That is right for content nobody
edits, and wrong for a shop whose owner works in the admin. For those, in each
seed file:

```yaml
site_seed:
  keep_edits: true
```

`SeedLedger` then remembers, per entity and field, the value the seed last
wanted (key-value collection `site_seed.ledger`, in the site's database, so a
backup carries it):

| On the site | In the seed | What a deploy does |
|---|---|---|
| as the seed left it | changed | writes the seed's new value |
| changed by somebody | unchanged | keeps the site's value |
| changed by somebody | changed too | keeps the site's value and logs a warning that names the entity and the field |
| deleted | still there | does not make it again |
| renamed (term, store) | still under the old name | finds it by its uuid; no second one is made |
| a variation added, removed or moved | - | the product's list stays as it is; only new seed variations are added at its end |

- **The first run keeps every difference it finds**, since it cannot tell an edit
  from an old seed value. So turn the option on in a release that changes no
  seed data: a new value shipped in that same release would be taken for an edit
  and kept out.
- To take the seed's value for a field somebody changed, enter it in the admin.
  From then on the field follows the seed again.
- `property:seed` counts `kept` (fields left as the site has them) and
  `deleted_on_site`. `--check` leaves the ledger as it is.
- A handler of your own must ask before it writes: `$context->find()` for the
  entity (FALSE means the site deleted it: skip the row), `$context->created()`
  after making one (with the values it was made with), and `$context->changes($entity, $field, $have, $want)`
  instead of comparing by itself. Without `keep_edits` they behave as a plain
  comparison. The handlers of `stores`, `taxonomy`, `products`, `menu` and
  `aliases` do this; a handler that does not keeps overwriting.

## Rules it keeps

No update, post-update or deploy hooks (D25): the seed step runs on every
deploy, and a handler is idempotent. Only the fields a row names are written;
everything else on an entity is the editors'.
