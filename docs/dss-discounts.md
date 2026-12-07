# DSS discount application

Only approved admins whose access has not been revoked may apply discounts. Staff
may use the simulator but cannot apply prices. Simulation, URL preload, selection,
slider changes, and cancellation do not write product prices. Application requires
an explicit confirmation POST, CSRF protection, and server authorization.

The Apply Discount button stays visible below the projected outcome and is disabled
with an explanation until an authorized admin has a valid preview. Before issuing
applicable snapshots, the page checks the revision column, price trigger, and audit
availability (including transactional MySQL product/audit tables). Missing or
unverifiable safeguards keep the action disabled; deployment
is not inferred from the presence of a migration file. These checks also run on POST.

Explicit confirmation submits asynchronously and displays success or validation
errors in the simulator without navigating away or losing its selected product,
slider, or projected outcome. Successful, expired, or stale previews cannot be
applied again without reloading current prices. Only the selected product ID and
discount are saved in per-user session storage to restore local simulation on
reload; signed tokens and prices are never persisted there. Reload uses fresh
server prices/snapshots and never automatically applies a discount.

Applied discounts are 5% through 50% in increments of 5%. Zero is preview-only.
The server rejects any `new_price` field and calculates from the signed original
price using integer centavos: `intdiv(original * (100 - percent) + 50, 100)`.
This rounds half up to a centavo. The result must be positive and strictly lower
than the original. There is no free-product exception; tiny prices whose markdown
rounds back to the original are rejected. Existing Sales arithmetic is unchanged.

Snapshots use HMAC-SHA256 with the application encryption key and expire after
15 minutes. They bind purpose, admin identity, product identity, original price
in centavos, and price revision. A single conditional update checks the signed
price and revision, rejecting conflicts with HTTP 409. A fresh preview is required
after a price change or successful application. Tokens do not grant authorization.

The migration installs a database trigger to increment `price_revision` on every
stored price change, including Inventory, Excel imports, model saves, bulk updates,
and raw query-builder upserts. This catches same-second changes and prices changed
away and back. Stock-only updates do not invalidate previews. Inserts start at
revision zero. Do not disable the trigger or manually reset revisions. Destructive
reseeding/truncation is not a supported operation while price previews are active.

The price, revision, promo timestamp, and actor-attributed audit record commit in
one transaction. Disabled/failed auditing prevents application; an audit connection
different from the product connection is rejected before the price update.
Rejected requests create no discount audit and do not change product prices.

## Deployment requirements (not executed by this change)

- Review and separately authorize applying only
  `2026_10_22_000000_add_price_revision_to_products_table.php` to the target database.
  The migration supports SQLite and MySQL. MySQL requires permission to create
  its trigger; runtime transactions require transactional product/audit tables.
- Deploy the migration and code together during a controlled release. Without
  the revision column, the page does not issue applicable signed previews.
- Verify intended admins have `is_approved = true` and `revoked_at = null`.
  Older seeders create unapproved admins; this change does not alter accounts.
- Keep auditing enabled on the same database connection and maintain a stable
  application key. Existing tabs must reload to obtain signed previews.
- On October 22, 2026, the user separately authorized applying this migration to
  local `kens_marketing` at `127.0.0.1:3307` (MariaDB 10.4.32 via the MySQL driver).
  Only this migration ran, in batch 12. Read-only metadata verification confirmed
  the revision column, BEFORE UPDATE trigger, transactional tables, and readiness.
  No discount was applied and no product selling price was updated during deployment.
  Other database targets still require separate release authorization.

## Focused verification

`php vendor/phpunit/phpunit/phpunit --configuration phpunit.xml tests/Feature/DssDiscountSecurityTest.php`

The suite checks the existing isolation guards before any schema/fixture writes:
testing environment, SQLite `:memory:`, no URL override, SQLite auditing, and array
services. Other database drivers are disabled for this suite. It builds minimal
in-memory tables and exercises only the new migration, never seeders or MySQL.

To run Chromium checks, create a directory under the system temporary directory
and set `DSS_BROWSER_FIXTURE_DIR` to it for the focused PHP test run. Then run:

`node tests/Browser/DssSimulatorSecurityTest.mjs <temporary-fixture-directory>`

The browser test uses an installed Chrome/Edge, a temporary profile, static
SQLite-rendered Blade fixtures, blocked external assets, and a local capture
endpoint with no database. It does not start Laravel or load the live system.
Run `npm run build` first so the test can load the local stylesheet. Add `--preview`
to capture desktop, mobile, and dark-mode simulator previews in the fixture directory.
