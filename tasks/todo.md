# Search latency fix (2026-11-16)

- [x] 1.1 Slim autocomplete JSON (160,670 B → 2,101 B; cost_price leak closed; 3 queries)
- [x] 1.2 Defer search_queries insert (verified row written after response via artisan serve)
- [x] 1.3 header.js: AbortController, trim, client cache (Map, cap 30), spinner only on fetch
- [x] 1.4 throttle:60,1 on /search-books + /search-results
- [x] 2.1 withCount/withAvg reviews on results + related books (stars verified rendering)
- [x] 2.2 Meili attributesToRetrieve=[id] for the 500-id fetch
- [x] 2.3 relevance ordering (FIELD(id,...)) when no sort param — verified Harry Potter first
- [x] 2.4 single COUNT (paginate), cached sidebar categories, popularCategories only when empty, RAND() → bounded id pool + shuffle
- [x] 2.5 header mega-menu with('children'), cache key header_nav_categories_v2
- [x] 3.1 all 5 legacy route closures → LegacyRedirectController; route:cache verified OK; CLAUDE.md deploy steps now use config/route/view:cache
- [x] 3.2 Cloudflare guide given to user (DNS change is theirs to make; verify later with cf-ray header)
- [x] Deploy + verify VPS (results page local: 14 queries, was ~80)

## Review (2026-11-16, search latency)
Deployed commit 60177aa. Verified on alfokara.com:
- autocomplete: 2,108 B payload (was 160,670 B), 0.11s server-side, no cost_price leak
- search-results: 200, 0.19s server-side, relevance-ordered, stars render
- legacy /author/{id} + /moredetail-v2/{id} 301s work via LegacyRedirectController under route:cache
- deferred search_queries insert confirmed under php-fpm (row written post-response)
- config/route/view caches now BUILT in production — deploys must re-cache (CLAUDE.md updated)
Remaining latency from Morocco (~1-2s cold TTFB) is network distance → Cloudflare
onboarding is the user's next step; re-measure after nameserver switch.

# Author name variants (string aliases, no author row) — extension

- [x] 1. Migration: `author_names` table (author_id FK cascade, name, unique per author)
- [x] 2. `AuthorName` model + `Author::nameVariants()`; union variants into `allNames()`
- [x] 3. `Book::makeSearchableUsing` eager-loads variants (toSearchableArray already uses allNames)
- [x] 4. `publicIndex` q-search matches variants (own + aliases'); `publicShow` "also known as" uses allNames
- [x] 5. Admin: add/delete variant endpoints (re-index group books) + UI in edit-author modal
- [x] 6. Verify locally: variant search in Meili, listing search, author page display

## Review (2026-11-15, variants extension)
Verified locally with variant "البير كامي" on the Camus group: Meili search returns the
group's books top-ranked; /authors?q= surfaces the canonical row; author page lists the
variant under "يُعرف أيضاً باسم". Variants are added/removed live in the edit-author
modal and each change re-indexes the group's books via the queue.
Not yet deployed (needs: migrate --force + view/route/config clear + queue:restart;
no scout:import needed — docs only change when variants are added).

# Canonical Author Linking (multilingual author names)

Plan: C:\Users\zakar\.claude\plans\i-have-an-ess-greedy-tome.md (approved 2026-11-15)

- [x] 1. Migration: `authors.canonical_author_id` nullable self-FK, nullOnDelete
- [x] 2. `Author` model: canonical/aliases relations, isAlias, aliasBooks, scopeCanonicalOnly, groupRoot, groupIds, allNames
- [x] 3. `Book::toSearchableArray()` + `makeSearchableUsing`; scout config searchableAttributes
- [x] 4. `AuthorController::publicShow` — 301 alias→canonical, group-wide book queries; author.blade.php alias names; legacy /author/{id} redirect to root
- [x] 5. `AuthorController::publicIndex` — canonicalOnly, alias-name search, combined counts; authors.blade.php count display
- [x] 6. Admin: linkCanonical/unlinkCanonical routes + methods, destroy guard, getAuthorsApi badges, link/unlink UI (modal + JS)
- [x] 7. Local verify: migrate, scout re-index, search both scripts, author page merge, listing

## Review (2026-11-15)

Implemented the Goodreads model: one canonical `authors` row per real author, other-script
rows linked via `canonical_author_id` (always flat, flattened on link, cycle-guarded).
Books keep their own `author_id` so each displays its author name in its own script.

Verified locally (test pair: "ALBERT CAMUS" id 106 ← alias "ألبير كامو" id 504, kept in dev DB):
- Meilisearch search "كامو" returns The Stranger / THE PLAGUE / L'étranger ✔
- `/مؤلف/البير-كامو` → 301 → `/مؤلف/albert-camus`; merged page shows alias name + books ✔
- `/authors?q=كامو` surfaces the canonical Latin row; alias hidden from listing ✔
- legacy `/author/504` 301s straight to canonical slug ✔
- admin API returns `canonical` + `aliases_count`; authors.js passes `node --check` ✔

VPS deploy needs (beyond git pull): `migrate --force`, `scout:sync-index-settings`,
`scout:import "App\Models\Book"`, `queue:restart` — then link duplicate pairs in
admin → المؤلفون (ربط button). All as www-data per CLAUDE.md.

Known pre-existing gaps (unchanged): renaming an author doesn't re-index its books;
Arabic letter filter doesn't fold alif variants.

# Aseer Al Kotob scraper (2026-11-16)

Found: aseeralkotb.com has an open JSON:API (no Cloudflare challenge on /api/*,
robots.txt allows all). Single-book endpoint GET /api/v1/books/{id} returns
title, description, ISBN, cover, pages, year, authors, publisher, categories.
Ids are dense 1..~72,824 (404 on gaps). Listing endpoints don't paginate, so
the scraper walks ids. Prices are USD (not our retail) → stored null.

- [x] 1. `ak:scrape` command (id walk, chunked upserts, resume via max ak: id, --dry-run/--limit/--from/--to/--delay)
- [x] 2. Controller: allow `source=ak` + dedup_key filter (and exclude from almouggar)
- [x] 3. Blade: add Aseer Al Kotob to the source dropdown
- [x] 4. Smoke test: dry-run, then real 20-row run; verify dashboard shows them

## Review (2026-11-18, Aseer Al Kotob scrape)
Full run finished: 69,488 ak rows (ids 1..72,826; ~3,300 ids missing/broken on their side).
All have a description; 62,273 have a checksum-valid ISBN; 59,529 pass the default
quality>=7 filter; 56,737 Arabic; only 131 ISBNs already in our store.
Fixes made during the run:
- skip isolated server errors (id 4827 always 500s); abort only after 10 in a row
- CSP img-src += cdn.aseeralkotb.com (covers were blocked by our own CSP)
- normalizeCoverUrl() upgrades 250x375 thumbnails to 1000x1500 at read time
- memory: Ignition kept 200 queries w/ bindings (~45 MB) → unsetEventDispatcher();
  Laravel 8 Http::pool() per batch leaked + wedged in a curl spin → one Guzzle client,
  settle() promises, low-speed abort. Flat 28 MB for the whole run afterwards.
Not yet committed/deployed; VPS DB has no ak rows yet.

### Deployed 2026-11-18 (commit 40da15d)
Code: pull + config/route/view:cache on the VPS; `ak:scrape` + `lm:scrape` registered.
Data: 69,488 ak rows transferred via a staging table (mysqldump of `ak_transfer`,
md5-verified upload, INSERT…SELECT with explicit columns so local ids never
travelled, ON DUPLICATE KEY UPDATE on the unique dedup_key → re-runnable).
VPS catalogue_reference: 84,050 → 153,538. Verified on the VPS: all 69,488 have a
description, 59,529 pass quality>=7, 56,737 Arabic, 24/24 covers on page 1 use
1000x1500, and 0 suggested primary categories pointed at a non-existent id
(suggester resolves by name, so the local/VPS id mismatch is a non-issue).
Live CSP img-src confirmed to include cdn.aseeralkotb.com. Staging tables and
dumps dropped on both sides.
NOT deployed (still local WIP): low-stock panel (AdminBookController@updateStock,
dashboard.blade.php, products.update-stock route) and the Counter feature.

## Fix 2026-11-19 — أسير الكتب covers never downloaded (commit 9e2f88c)
Two independent faults, both found only when the user approved a real book:
1. `ImageService::downloadFromUrl()` fetched with `@file_get_contents()`; PHP's
   http wrapper sends the path verbatim, so these Arabic-named cover URLs
   failed. Now fetched via the HTTP client with the path percent-encoded when
   it holds non-ASCII; ASCII URLs pass through byte-identical (7 other callers
   unaffected — verified Google-Books-style and pre-encoded URLs unchanged).
2. On the VPS `public/images/books/large` was root:root, so www-data could not
   write it — main + thumb appeared, large silently didn't. chowned to
   www-data, along with 547 root-owned cover files in images/books.
Verified on the VPS: 3 sample books each produce main+thumb+large. Repaired the
one already-imported book (#1379) — its cover now serves 200 at alfokara.com.
Open follow-up: approve() still reports success when the cover fails; it should
warn the admin instead of silently creating an image-less book.

# Fold API book search into catalogue-import (2026-11-19)

- [x] 1. `CatalogueDraftService`: merge resolved sources -> one draft; assemble an
      `api:` catalogue_reference row (stable dedup_key, honest completeness,
      `langue` token, author de-crufting, junk-ISBN rejection)
- [x] 2. Endpoints: `find` (store + unfiltered catalogue, free), `api-search`
      (resolveSources*, read-only), `adopt` (persist + return a grid payload)
- [x] 3. UI: "find this book" panel from the empty state + toolbar; 3 steps;
      non-blocking; injects the card and opens the modal on adopt
- [x] 4. `api` source filter + quality auto-relax (added `ak`, which was missed)
- [x] 5. Author binding (hidden author_id, honoured when the name agrees) — both
      import screens; new authors enriched AFTER commit, not inside it
- [x] 6. Cross-source agreement (agree/conflict/unverified) in EnrichPreviewService,
      rendered in both enrich panels; description/image left uncompared
- [x] 7. `catalogue:import` preserves `api:` rows across its drop/recreate
- [x] 8. `catalogue:prune-api-drafts` + nightly schedule (replaces staging:prune-images)
- [x] 9. Retired the pending_books flow: controller, 3 views, 7 routes, 2 sidebar
      links, PendingBook, PruneStagingImages, staging files; BookIngestionService
      trimmed to the read-only lookup (resolveSources* + shared helpers kept)
- [x] 10. `books:ingest` CSV repointed at `api:` rows; real --dry-run now
- [x] 11. `pending:convert-to-catalogue` (idempotent, --dry-run); migration runs it
      before dropping the table
- [x] 12. Deployed; converted 19 rows locally and 5 on the VPS
- [ ] 13. VPS: run the gated `migrate --force` to drop the now-unused pending_books
      table (data already converted; backup at /root/backups/pending_books_*.sql)

## Review (2026-11-19)
Commits ec473de (feature + improvements) and e6b6140 (retirement). Verified:
both import screens render with no dead links; enrich resolves through the
trimmed service with agreement tags; approving a converted row creates the book
with real cover variants (400x622/150x233), review row, categories and author;
author binding reuses an existing author and correctly ignores a stale binding;
old /admin/books/ingest and /books/pending now 404; homepage 200; no new errors
in the VPS log. Catalogue on the VPS: 153,538 -> 153,543.

Two data-quality bugs found and fixed while testing:
- Open Library returns 200 + a 43-byte 1x1 GIF when it has no cover, so books
  silently got a 1-pixel cover. Remote covers under 50px a side are now treated
  as no cover, which makes the admin warning fire. 8 of 17 converted rows point
  at Open Library covers.
- Placeholder ISBNs ("0000000000") pass both ISBN checksums; since the ISBN is
  the row's dedup_key, unrelated books would have merged. Now rejected.

Still open: the A/B fork. catalogue-import and reader-import share ~400
byte-identical JS lines with no shared partial, and every change here widens
that gap. Extracting a shared partial + one JS asset is the next cleanup.

---

# Products CSV export (2026-11-20)

Goal: get the catalogue out of the app in a form another platform can import,
with cover images that actually render there.

- [x] 1. `BookExportService` streaming the file the way the orders report does
      (closure for `response()->stream()`, UTF-8 BOM, `chunkById(500)`).
- [x] 2. Narrow `select()` so `cost_price` / `profit_margin` / `api_*` /
      `rewrite_*` are never hydrated into a payload that leaves the server.
- [x] 3. Absolute cover URL on our own domain, guarded against the empty-image
      case rather than taken from `$book->thumbnail` / `$book->large_image`.
- [x] 4. `productFilterQuery()` shared by `showproduct()` and the export, so the
      file always matches the rows on screen.
- [x] 5. `admin.products.export` route above the `/products/{id}` wildcard.
- [x] 6. "تصدير CSV" button beside the reset button in the products toolbar.

## Review (2026-11-20)

Commit aa368d3. Deployed; `route:cache` clean, homepage 200 in 0.22s, only one
error in today's VPS log and it is from my own `tinker` call, not the export.

Verified on production (1,122 records, 20 columns, every row the same width):
all 1,122 image URLs and product URLs are `https://alfokara.com/...`; five cover
URLs taken straight out of the file were fetched **with a foreign `Referer`** and
all returned 200 with the right content type; two product URLs returned 200 HTML;
no internal column in the header; final-price arithmetic correct on every row.
Streaming 1,122 rows peaks at 34 MB.

Locally: 633 records; every image URL resolves to a file that exists on disk;
unauthenticated request 302s to login, admin request 200s with the right
`Content-Disposition`; the refactor of `showproduct()` was proven behaviourally
identical across 10 filter cases, including `search="0"` and a nonexistent
category id; export row count matches the listing count on all 7 filter cases.

Two things worth knowing, not defects:
- Covers are mostly WebP. Google Merchant accepts WebP; Facebook/Instagram
  catalogues historically do not. A JPEG variant pipeline would be a separate job.
- The exported cover is the 400px main image, because that is the only variant
  that reliably exists (VPS: 1,135 main, 642 thumbs, **53** large).
  `php artisan books:reprocess-covers --from-base` backfills the 800px variant,
  after which the image column could switch to `$book->large_image`.

Deliberately not done: CSV formula-injection escaping. Zero cells in either
environment start with `=`/`+`/`-`/`@`, and prefixing an apostrophe would corrupt
titles for the receiving platform. Worth revisiting only if the file is ever
handed to an untrusted recipient.

---

# Series picker in the import review modals (2026-11-23)

The review modal had no series field, so every volume had to be approved and
then edited from the products page just to set its series. `volume_number`
orders a series on the series page, in the "other volumes" list on a book page,
and in the bundle builder — production already has 73 series and 313 books in
one, so the main import path was silently dropping a feature in heavy use.

- [x] 1. `BookImportService::create()` passes `series_id` / `volume_number`
      into `Book::create()`. They were missing from that whitelist, so the
      columns would have been dropped even if the browser sent them. One edit,
      both screens.
- [x] 2. Both `approve()` actions validate them, with `max:65535` on the volume
      because the column is an unsigned smallint.
- [x] 3. Series dropdown + رقم الجزء input in both modals, copying
      `product.blade.php:321-339`. No inline creation (a typo would create a
      duplicate series); a link to إدارة السلاسل instead, `target="_blank"`
      because the modal is an unsaved working copy.
- [x] 4. The volume input stays disabled until a series is picked — a volume
      with no series is only read by series-scoped queries, so it is dead data.
      This is one deliberate improvement over the product modal.

## Review (2026-11-23)

Commit 4b8d5fa, 83 insertions and no deletions across 5 files. Deployed;
`route:cache` clean, homepage 200 in 0.17s, no root-owned files under storage/.

Verified end-to-end locally on **both** screens: a series + volume 3 survives
approve, `isPartOfSeries()` is true, the relation resolves and the book appears
in `Series->books()`; approving without a series still stores nulls and leaves
cover, author, categories and the review row untouched; and an out-of-range
volume, a volume of 0, a non-integer volume and an unknown `series_id` each
return **422 and create nothing**. Also confirmed `BookObserver` busts
`arabic_series_home` / `english_series_home`, so a book approved into a series
reaches the homepage carousels with no manual cache clear. All test rows were
removed afterwards (books back to 633, staging back to 493 pending).

On production both screens render all 73 series, and the two invalid-input
probes return 422 with the book count unchanged at 1,131.

Noted, not changed: `StoreBookProductRequest:42` and `UpdateBookRequest:44`
validate `volume_number` with `min:1` and **no max**, so the products page can
still turn an oversized volume into a 500. Same class of bug as the one fixed
here.

Unrelated finding from the VPS log while verifying: **405 logged errors from
spam bots posting a long promo payload into the registration `name` field**
(SQLSTATE 22001, `user.name` too long), on and off since 2026-11-15 and 232 of
them today. Registration has no length rule on `name`, so a bot gets a 500
instead of a 422 and the log fills up. Worth a separate fix.

Still open: the A/B fork. Everything above had to be written twice because
`catalogue-import` and `reader-import` share ~400 byte-identical JS lines with
no shared partial.

---

# Registration spam bots (2026-11-23)

## Correction to the note above

The entry under the series work said "Registration has no length rule on
`name`". Wrong. It had `max:255`. The real cause is
`AppServiceProvider.php:37` -> `Schema::defaultStringLength(191)`, so the column
is `varchar(191)`: a 192-255 char name passed validation and then threw
SQLSTATE 22001 on INSERT. `AuthController` caught it and logged
"Error in user creation" — all 405 of those entries. **Verify column widths by
measuring the live table, never by reading the migration.**

Worse, those log lines were only the *failures*. Payloads short enough to fit
191 chars succeeded, so **two spam accounts were live in production** (#24 from
April, #72 from 22 Nov; promo links as display names, disposable email domains,
zero orders).

Attack shape: 4,452 POSTs to `/adduser`, 314 IPs (two bulk addresses = 88%, the
rest mostly Tor exits), one spoofed UA, empty Referer, 1,862 on 22 Nov and 2,584
on 23 Nov. `throttle:3,1` was already on the route and the bots paced just under
it — so **no IP-based limit could have fixed this**, which is why every measure
added is source-agnostic.

- [x] 1. `AntiSpam` middleware: honeypot + minimum submit time (encrypted
      timestamp, unforgeable without `APP_KEY`). On `/adduser` and `/contact`.
      No per-request logging — a `spam_blocked:<date>` cache counter instead,
      since filling the log is half the problem and production is `LOG_LEVEL=error`.
- [x] 2. `not_regex` on the display name rejecting `<`, `>`, `://`, `http`, `www.`.
- [x] 3. Turnstile, shipped dormant; opt-in per route (`antispam:turnstile`) so a
      form without the widget cannot break when keys appear. Fails open on a
      Cloudflare timeout **or 5xx**. CSP updated.
- [x] 4. Lengths aligned to the real columns on register, contact and checkout
      (`city` had no rule at all; `password` capped at bcrypt's real 72 bytes).
- [x] 5. `JSON_HEX_TAG` in `json-ld.blade.php` — `SchemaBuilder:46` puts a review
      author's name inside a `<script>` block.
- [x] 6. Both spam accounts soft-deleted on production (recoverable).

## Review (2026-11-23)

Commit 545dc54. Deployed; homepage 200 in 0.27s, login2/contact 200, all six
JSON-LD blocks still parse with zero raw angle brackets.

The calibration test that matters: the name rule was run against **all 66 real
production users** and rejects **exactly the two spam accounts, nobody else**.

Local, through the real HTTP kernel: a normal signup still works, including a
190-char Arabic name, apostrophes and accents; honeypot, instant submits, and
missing / forged / stale / future-dated tokens are all blocked; a 4-second-old
token passes; all four captured spam payloads 422 on `name`; the length cases
422 with **zero** new "Error in user creation" entries. Turnstile verified both
dormant and active using Cloudflare's documented always-pass / always-fail test
secrets, and the payload sent to Cloudflare was captured to confirm it carries
only `secret`, `response`, `remoteip` — never the visitor's name or email.

On production after deploy: a real signup succeeds inside a rolled-back
transaction (no row left behind), every bot payload is blocked, and in the first
minutes **1 live bot attempt arrived, the counter incremented, and 0 new
"Error in user creation" lines appeared** (previously ~200/day).

Two test-harness traps worth remembering, neither a product bug:
- The session Store and auth guards are container singletons, so they survive
  between `kernel->handle()` calls in one process. A successful signup calls
  `Auth::login()`, and `ThrottleRequests` keys on the user id when one exists —
  so the harness tripped `throttle:3,1` on itself. Flush the session and
  `forgetGuards()` between requests.
- `Http::fake()` with a closure that throws **segfaults** this PHP build. To test
  the fail-open path, swap the `Http\Client\Factory` container binding for a
  stub instead.

## Reported, not fixed — public write-surface audit (23 endpoints)

- **`POST /checkout/apply-coupon`** — no validation, no throttle, and a distinct
  message per failure reason: an unthrottled oracle for enumerating coupon codes
  and their minimum-order amounts. The most exploitable item found.
- **`POST /login`** still exists beside `/userlogin` and keys its 5/min limit on
  *email + IP*, so one address can spray passwords past `/userlogin`'s per-IP cap.
- **`POST /checkout/store-cart`** — unvalidated, unthrottled, writes arbitrary
  JSON to a new session file per request. The value is never read anywhere: dead
  code and pure disk-growth abuse.
- `/remove-from-cart` and `/wishlist-session/*` with a non-numeric id raise
  `TypeError`, which `catch (\Exception)` misses -> uncaught 500.
- `CheckoutController:68-71` flashes the raw exception message to the visitor, so
  a `QueryException` would print SQL and bound values regardless of `APP_DEBUG`.
- `storage/logs/laravel.log` is **24 MB** and `LOG_CHANNEL=stack` never rotates
  it. `LOG_CHANNEL=daily` is a one-line `.env` change.
- ~17 admin form requests carry the same `max:255`-vs-`varchar(191)` mismatch.


---

## 2026-11-23 — Turnstile switched on

Keys were added to the production `.env` by the owner. Two things followed.

**Config cache.** Production runs cached, so the keys were inert until
`config:cache` was rebuilt — the widget stayed absent for ~5h after the keys
landed. Re-cached as part of the deploy below.

**Explicit rendering (commit 70e6201).** `#register-form` is `display:none`
until its tab is clicked, so the implicit `cf-turnstile` class would have built
the widget inside a hidden container — undocumented by Cloudflare. A widget that
produced no token would make `AntiSpam` reject *every genuine signup*, a failure
the honeypot and timing checks would not have caused. Now rendered via
`turnstile.render()` on first reveal, deferred one tick because `login.js` is
itself deferred and its tab handler runs after the inline listener.

### Verified
* Markup (local, against Cloudflare's test site key): widget container present,
  no implicit class, explicit render params, sitekey injected, secret absent.
* Server-side against the real siteverify endpoint with Cloudflare's test
  secrets: valid token → signup succeeds and the user row is created;
  invalid token, missing token, and filled honeypot → all blocked, nothing
  written. Rolled back; local user count unchanged.
* Production secret validated without a browser: siteverify returned
  `invalid-input-response`, not `invalid-input-secret` — the key is correct.
* Live page carries the widget; users 64 visible / 66 with trashed.
* Last `Error in user creation`: 16:54:34, before the 16:55 deploy. Zero since,
  against a `spam_blocked` count of 610 for the day.

### Not verifiable from here
The widget rendering in a real browser (no browser tool in session). Owner to
confirm: open /login2 → "إنشاء حساب" tab → widget appears → signup completes.

---

## Book Home backfill — complete and on production (2026-11-25)

The fifth reference source is fully scraped and transferred. `catalogue_reference`
on the VPS: **221,559 rows**, of which **68,016 are `bh:`** (almouggar 81,782,
ak 69,488, bod 2,268, api 5).

### The run
62,846 books found over ids 1–77,999; 15,153 ids missing or unusable (a yield of
80.6%, against the 87% a 30-id sample predicted). Added to the 5,170 from the
first slice, that is 68,016 rows spanning ids 11–83,375.

### Transfer (no migration, no git — these are rows, not files)
Dump of the `bh:` rows (86 MB → 19.5 MB gzipped, md5 verified after upload) →
`bh_staging` on the VPS → `INSERT IGNORE ... SELECT` with **`id` excluded** so
the server assigned its own keys (223,322–286,167). Staging dropped and the
upload deleted afterwards.

* `ROW_COUNT()` = **62,846** — exactly the 68,016 staged minus the 5,170 already
  held, so the unique `dedup_key` did the deduplicating and nothing was doubled.
* 68,016 `bh:` rows = 68,016 distinct keys.
* The 5,170 pre-existing rows were untouched: same fingerprint before and after,
  all still on their original ids, and 0 differing from the local copy.
  (`INSERT IGNORE` cannot update, which is the real guarantee; the first
  fingerprint I took was silently truncated by the default
  `group_concat_max_len`, so it was re-taken with the limit raised.)
* The dashboard's almouggar count is still exactly 81,782 — the `NOT LIKE 'bh:%'`
  guard holds, so no Book Home row is mislabelled.

### Two defects the full run exposed (both fixed, both repaired in place)
1. **Mangled numeric entities** (`ec9bf07`). The named-entity repair handles
   `Andlaquo;`, but the site mangles numeric references the same way
   (`And#8201;`, `And#39;`) and a name pattern cannot match `#8201`. 23 rows
   affected. Decimal and hex branches added; `And#;` and `And#999999999;` are
   still left alone, as is English prose like `and TOM SAWYER; 1896`.
2. **The placeholder cover stored as a real cover** (`ff6f50d`). A book with no
   artwork still carries an og:image: `/Content/images/siteDefult.jpg`.
   **10,591 of 68,016 rows** (15.6%) held it. It is site-relative, so the review
   grid resolved it against alfokara.com and showed a broken image, the importer
   would have fetched that 404 as a cover at approve time, and it scored a
   completeness point no cover had earned. Repaired to NULL with completeness
   decremented, taking the bh average from 5.37 to an honest **5.22**.
   `updated_at` preserved in both repairs, so a data fix does not read as a
   re-scrape and the rows do not jump in a recency sort.

Every cover that remains is on `bookhomemaster.com`, already in the CSP
`img-src` — 0 off-host covers, so the review grid has nothing to block.

### Still open (reported, not actioned — needs a decision)
* ~~`catalogue:import` would destroy all 68,016 `bh:` rows.~~ **Fixed**
  (`f451249`): the command now counts the 139,812 scraped rows the dump does
  not contain, prints them with the command that rebuilds each plus the number
  of review decisions that would be orphaned, and stops with exit 1 unless
  `--force` is given. almouggar rows are not treated as at risk, including the
  1,651 keyed `u:<sha1>` rather than unprefixed - the dump does contain those.
* Prices are USD and stored null, so review these with the quality filter
  lowered: **49,196 of 68,016 rows score below 7** and the default `>= 7`
  filter hides them.

---

# Review - contact-message spam purge (2026-11-26)

## What the inbox actually held

9,443 rows, **6 genuine**. Breakdown: 9,024 from one bot posting random
lowercase gibberish in name+subject+message across ~1,200 harvested addresses;
~354 from named campaigns (IsaacBup, Robertviarf, CarlosSpoon, Samuelrop,
RobertDeapy, ArturoLax) each posting 5 identical copies per burst; 79 from a
single throwaway address that was **a vulnerability scanner** (SQLi,
`waitfor delay`, `nslookup -q=cname`, path traversal) on 2026-06-26, stored
harmlessly; ~60 SEO/dropship pitches and loan/investment scams.

Kept: ids 1 (owner's own test), 207 (order cancellation), 8856-8858 (Hermann
Hesse enquiry, 3 identical resends), 9455 (opening hours + two English titles).

## Done

* **Purged production**: dump written to root's home (mode 0600, 1.3 MB, keeper
  ids verified present in it) then
  `DELETE ... WHERE id <= 9468 AND id NOT IN (6 keepers)`. 9,437 deleted,
  6 remain. Local DB untouched - it only ever had 3 of the owner's test rows.
* **Predicate uses the PK, not `created_at`**: `created_at` is a nullable
  TIMESTAMP, so its literal is read in session tz and a NULL row would be
  silently spared. `id` is monotonic, never null, tz-free, and gives a bounded
  range scan instead of a full scan that gap-locks concurrent inserts.
* `contact.blade.php` now renders `session('error')` - AntiSpam flashes it, and
  a genuine visitor blocked by the 2h timing bound previously saw nothing.
* `StoreContactRequest`: `not_regex` on `name` (links/HTML) and on `message`
  (anchor/BBCode only). `subject` deliberately untouched. **Array rule syntax
  is mandatory** - the patterns contain `|`.
* `PageController@storeContact`: auto-reply `->send()` -> `->queue()`. It was a
  synchronous SMTP handshake to a submitter-supplied address, so all 9,437 bot
  rows fired outbound mail while holding a php-fpm worker. Worker already runs
  under supervisor.
* Bulk delete: `POST admin/contact-messages/bulk-destroy` (POST matches
  `books.bulk-enrich`), one `whereIn` delete, **no `exists` on `ids.*`** (a
  SELECT per id, and one stale id would 422 the whole batch). Checkbox column,
  hidden-until-selected toolbar, second modal, `csrfFetch` + `Accept: json`,
  reload drops `?page=`.
* `spam_blocked:<date>` surfaced as a 4th stat card, labelled site-wide
  because AntiSpam also guards `/adduser`.

## Verified

13 throwaway feature tests, 37 assertions, all passing (file removed after):
bulk-delete scoping and idempotency, 422 on bad input, 401 guest / 403
non-admin, genuine Arabic submission stored, URL in body allowed, both spam
payloads rejected, honeypot and instant submit blocked, flashed error visible.
Deployed with `config:cache` + `route:cache` + `view:cache` as `www-data`;
route live in the cached table, `/contact` 200, storage still www-data-owned.

## Open - the honeypot is ~99.97%, not 100%

**One bot got past AntiSpam on 2026-11-24** (Spanish AI/CRM marketing pitch).
It was not stored only because it sent **invalid UTF-8** (CESU-8 surrogate
pairs), which MySQL rejected - the table is already utf8mb4 and a real browser
emoji is fine, so this is not a customer-facing bug. The new content rules
would **not** have caught it: no link in the name, no anchor markup in the
body. Note also that `preg_match` with `/u` returns `false` on invalid UTF-8,
so `not_regex` silently passes such input.

So roughly 1 attempt in ~8,000 beats honeypot + timing. The owner declined
Turnstile (keys are already configured, `SecurityHeaders` already whitelists
`challenges.cloudflare.com`); switching it on is the one-word change
`antispam` -> `antispam:turnstile` on `routes/web.php:427` plus the widget div.

Also found, not acted on: a spam **user account** (`user` id 72, display name
`* * * SCAM SERVICE 24/7 ... * * *`, created 2026-11-22, a day before the
middleware landed) - i.e. "sender has an account" is not a genuineness signal.
The pre-purge dump holds 9,443 addresses and should be deleted once the 6
remaining rows are confirmed good.

---

# Review - merging duplicate publishing houses (2026-12-04)

## The problem, measured on production

Every ingestion path resolves publishers with `firstOrCreate(['name' => ...])`
and `2026_03_10_100001_link_orphaned_publishing_houses.php` minted a row per
distinct legacy string, so one house exists as several rows.

**24 duplicate groups covering 51 of 378 publishers.** `عصير الكتب` is four
rows holding 86 books; `التنوير` is four rows holding 17; `مركز الأدب العربي`
is two holding 61. Cost per split group: a fragmented publisher page, competing
Organization schemas and sitemap entries, duplicate book-filter checkboxes, and
weaker "more from this publisher" scoring (`BookController.php:305`).

## Shape of the feature

Mirrors `authors.canonical_author_id` (in live use, 8 links) with three
deliberate differences:

* **Merging MOVES the books.** `books.publishing_house_id` is repointed, so
  every existing count, listing and filter keeps working. Authors resolves
  aliases at read time, which here would have meant teaching ~8 read paths
  about aliases (publisher page, index, counts, filters, sitemap, search,
  admin table, recommendations).
* **The alias row is kept live, NOT soft-deleted.** `publishing_houses.name` is
  UNIQUE and UNIQUE applies to trashed rows, so a trashed alias makes the
  importers' `first()` miss and then INSERT -> duplicate-key crash. And
  `Route::bind('publisher')` resolves with `->first()`, so the old URL would
  404 instead of 301. Keeping the row turns the unique name into a feature: it
  reserves the spelling.
* **`publisher_merges` records every moved book.** Moving loses which book came
  from which row, so without it "unlink" could not restore and a mis-merge of
  86 books would be unrecoverable.

**`Book::setPublishingHouseIdAttribute`** is the piece without which the feature
undoes itself: ten ingestion paths look publishers up by name and keep matching
the alias, re-splitting the group on the next scrape. One mutator covers all
ten instead of patching each.

Nothing merges automatically - the shared-prefix signal also pairs
`دار الفكر` with `دار الفكر المعاصر` and `Penguin` with `PENGUIN CLASSICS`,
which are different publishers. The modal suggests, the admin decides, and the
confirm step says how many books will move.

## Bug found by the tests

`moveFollows` first used a correlated `EXISTS` against `follows` inside a DELETE
on `follows` - **MySQL error 1093**, "can't specify target table for update in
FROM clause". The colliding users are now read in a separate statement. The
merge test caught it; it would have 500'd on every merge where anyone followed
the publisher.

## Verified

16 throwaway feature tests, 55 assertions, all passing (file removed after):
the move and its audit trail, exact restore on unlink (only the books that
merge moved, not the canonical's own), the mutator, self-link and own-alias
rejection, chain flattening in both directions, the delete guard, the follows
collision, the 301 plus its inactive-canonical fallback, one entry on the
public index, old-spelling search, the legacy numeric URL, suggestions, 401 for
non-admins. Chain-free invariant query returns 0.

Deployed with `migrate --force` + `config:cache` + `route:cache` + `view:cache`
as `www-data`. Production after deploy: 378 publishers, **0 aliased**, 0 audit
rows - nothing merged until the admin acts.

## Not done

* **No merges performed.** The 24 groups are the admin's to work through. Worth
  starting with `عصير الكتب` (4 rows, 86 books) and `التنوير` (4 rows, 17).
* **Publisher names are still not in Meilisearch.** `Book::toSearchableArray()`
  has no publisher field at all, so book search never matches a publisher name.
  Separate feature, not de-duplication.
* Local WAMP MySQL was stopped; started manually to test, shut down cleanly
  afterwards. The `wampmysqld64` service needs elevation to start.

# Multiple images per product (gallery) — 2026-12-07

Extra images beyond the single `books.image` cover, for books + accessories +
bundles (all rows in `books`). Cover stays primary everywhere; gallery is
additive. Admin panel in the existing edit modals with its own AJAX endpoints;
storefront gets a thumbnail strip that swaps the main image.

- [x] 1. Migration `create_book_images_table` (book_id FK, path, alt, sort_order, named indexes, unique path)
- [x] 2. `BookImage` model (derived thumb/large paths, no file_exists probe) + `Book::images()` + eager load in `BookController::getBookPageData()`
- [x] 3. `BookGalleryService` — add/delete/reorder; uniqid() in prefix; assert all 3 variants; deleteFiles() removes base+thumbs+large
- [x] 4. `StoreBookImagesRequest` + `AdminBookImageController` (index/store/reorder/destroy, one response shape) + 4 routes using `{product}` (never `{book}` — that bind is slug-first)
- [x] 5. Shared `partials/gallery-panel.blade.php` + `public/js/admin-book-gallery.js` (unnamed file input, no nested form)
- [x] 6. Wire the 3 admin screens: product.blade.php, accessories.blade.php, bundles.blade.php
- [x] 7. Storefront: strip + swap script in moredetail2.blade.php, CSS in moredetail-V2.css, cache-buster
- [x] 8. Verify end to end (schema via SHOW COLUMNS, route:cache, real UI upload on all 3 screens, 3 variants on disk with dimensions, delete removes all 3, strip absent without extras, +1 query)

## Review (2026-12-07, product gallery)

Shipped as planned, nothing deferred. `books.image` is untouched, so the ~25
cover call sites (cards, cart, checkout, orders, Open Graph, JSON-LD,
Meilisearch) are byte-identical; the gallery is purely additive.

**One table for all three kinds.** Books, accessories (`books.type='accessory'`)
and bundles (`books.product_type='bundle'`) are rows in `books`, and all three
render through `moredetail2.blade.php`, so `book_images.book_id -> books.id`
covers everything with no polymorphic relation. The only per-kind work was
including the shared panel in three edit modals.

**Gallery files reuse `public/images/books/`** (+ `thumbs/`, `large/`) rather
than a `gallery/` subtree. Those directories already exist and are already
www-data-writable; three new ones created by PHP's `mkdir()` as whoever runs
first is exactly the 2026-11-19 `large` root:root incident, which
`ImageService::saveLargeVariant()` only logs a warning for. Gallery files are
prefixed `gal{bookId}_{uniqid()}` so they are identifiable on disk.

**Four hazards found while reading the code, each fixed in the design:**
* The `{book}` route binding resolves **slug first, id second** on purpose
  (`RouteServiceProvider:56`) — a book slugged "1984" would shadow id 1984 and
  the admin would silently edit another product's gallery. The parameter is
  `{product}`, which has no bind.
* `ImageService::processLocalFile()` names files `{prefix}_{time()}_{mt_rand(100,999)}`,
  so two uploads in the same second collide ~1-in-900 and one silently
  overwrites the other. `uniqid()` now goes in the *prefix*; `uq_book_images_path`
  is the backstop.
* `saveLargeVariant()` only `Log::warning()`s, so a broken `large/` would ship a
  row whose 800w `srcset` 404s — invisible on desktop, broken on retina.
  `BookGalleryService::add()` now asserts all three variants exist and throws
  naming the directory. **Verified** by replacing `large/` with a file: it threw
  "تحقّق من صلاحيات الكتابة في images/books/large", wrote no row and left no
  stray files.
* `BookAdminService::processBookImage()` unlinks only the base file on replace,
  orphaning `thumbs/` and `large/` forever. `BookGalleryService::deleteFiles()`
  removes all three. (Pointing the cover path at it would fix the cover too —
  deliberately out of scope.)

**The panel's file input has no `name` attribute** and the partial contains no
`<form>` or submit button. `DashboardProduct.js:164` and `admin-accessories.js`
both build `new FormData(editForm)`; a named input would re-upload every gallery
file on each cover save, and `name="image"` would hijack the cover. Asserted in
`tests/js/book-gallery.test.js`.

**Verified** (local, MySQL started manually — `wampmysqld64` needs elevation, so
`mysqld --standalone`):
* `SHOW COLUMNS` on the real DB: `path varchar(191)` (not 255 — `defaultStringLength`),
  `sort_order smallint unsigned`, both named indexes, FK to `books.id`.
* `route:cache` and `view:cache` both build; all 4 routes carry
  `Authenticate` + `IsAdmin`.
* A throwaway PHPUnit harness drove the real HTTP stack — 102 assertions, all
  green: 401 unauthenticated, 403 non-admin, 3 uploads each producing 400/150/800
  WebP variants on disk, sequential `sort_order`, reorder persisting and
  rejecting foreign/short id sets, cross-product delete 404, delete removing the
  row and all three files, the cap of 8 holding with its Arabic message, and
  fake-image / oversize / empty uploads rejected with no row written. **Deleted
  afterwards**: `phpunit.xml` has its sqlite lines commented out, so tests run
  against the real `.env` MySQL database and a committed feature test would be a
  footgun (`RefreshDatabase` there would wipe the dev DB).
* Storefront: the strip renders with cover + N thumbs on a product with a
  gallery and is **entirely absent** without one; all six variant URLs return
  200; the `<link rel=preload>` still points at the cover; exactly **one**
  `book_images` query on the page (`order by sort_order asc, id asc`), 16 total.
* `npm run test:js`: **136 checks pass**, including 53 new for the admin panel
  and 21 for the storefront swap (which runs the script extracted from the Blade
  itself, so the test cannot drift from what ships). The panel suite caught a
  real double-init bug — two `DOMContentLoaded` events, or the file included
  twice, attached duplicate handlers and fired every upload/delete/reorder
  twice. Fixed with a `ready` latch plus a `readyState` branch, which also means
  the panel still boots if the script is ever evaluated after the event.

**Deployed 2026-12-16** (commits c6b935e + 893d596). On the VPS: `git pull`,
`migrate --force` (batch 77), then `config:cache` + `route:cache` + `view:cache`,
all as www-data, plus a graceful `systemctl reload php8.2-fpm`. Verified there:
* all 4 routes registered **under route:cache**, admin pages still 302 to login
  and `/admin/product-images/1` is refused unauthenticated;
* `SHOW COLUMNS` matches local exactly — `path varchar(191)` UNI,
  `sort_order smallint unsigned`, both named indexes, FK to `books.id`;
* `find public/images -type d ! -user www-data` prints **nothing**, and all three
  destinations (`images/books`, `/thumbs`, `/large`) test writable as www-data —
  this feature adds no directory, which was the point;
* `js/admin-book-gallery.js` 200, `css/moredetail-V2.css` 200 carrying the
  `v2-thumb` rules, cache-buster resolving to `?v=1797451390`;
* home/accessories/product pages 200, `id="v2MainImage"` present and the strip
  correctly **absent** (no gallery rows yet);
* zero new `production.ERROR` lines. The only two today predate or are unrelated
  to the deploy: a 17:36 "Update product error: Data too long for column 'url'"
  (pre-existing, ~2.5h before the deploy, not diagnosed) and a 20:03 psysh
  config-dir warning from running `artisan tinker` as www-data without `HOME`.

**Still unverified on production:** an actual upload through the live admin
panel — it is behind auth and this session had no browser. The full HTTP
lifecycle was proven locally (102 assertions) and the JS with 136 checks, but the
last mile on alfokara.com wants one manual add/reorder/delete.

Deliberately out of scope: no `alt` editor in v1 (the column ships, storefront
falls back to "<title> — صورة N"); no lightbox; `SchemaBuilder` still emits a
single `image` (emitting the gallery as an array is a real rich-result upside,
separate change); the missing `public/images/book-placeholder.png` that ~25
existing `onerror` handlers 404 on is left alone.

# Customer search: stale index, matching, speed (2026-12-16)

Trigger: "مئة وتسعة 109 (...)" not found by "109" (failed 18× in the search log)
while the admin `LIKE` search finds it. Plan: ~/.claude/plans (approved).

- [x] 1. Index sync: explicit `searchable()` in `updateProduct`; reindex in RewriteBookDescriptions; reindex on publisher rename/merge/unmerge
- [x] 2. Matching: `publisher` indexed, `stopWords ['ال']`, ASCII digits in title + query, `matchingStrategy: frequency`
- [x] 3. BookSearchService: one Meilisearch builder (ids only); `matchingIds` + `booksQuery`; dropdown sends slug `url` + thumbnail; drop dead `searchBooksAjax`
- [x] 4. header.js: 200 ms debounce, slug links, HTML escaping, `?v=` on all 20 includes
- [x] 5. Results sidebar: only matching categories/publishers, with counts
- [x] 6. Verify locally (query set, controller sync path, facets, JS suite)
- [x] 7. Deploy (queue:restart, scout:sync-index-settings, scout:import) + verify on production

## Review (local, before deploy)
Root cause of "109": the Meilisearch doc for book 1576 still had the old title.
`updateProduct()` saves with `saveQuietly()`, so Scout only heard about an edit
when the request also carried categories. Production showed no index job at all
for the 17:37 save. Description rewrites (`DB::table`) were never reindexed.

Verified locally:
- Throwaway HTTP test (deleted, not committed): an admin edit with no categories
  updates the index; the same test FAILS against the old controller. Publisher
  rename and description-rewrite reindex paths also pass. DB and index then
  agree on every field for every book (0 stale).
- Query set before/after: القرآن 334 → 4, القرءان (typo) 334 → 9 with the Quran
  first, الله 334 → 94, Arabic-Indic digits fold to ASCII; nothing regressed, so
  the `ال` stop word stays.
- All 45 sidebar badges equal the total you get after clicking them (parents
  roll up their subcategories; the category filter now includes subcategories).
- `npm run test:js`: 167 passed (31 new); the new suite fails against the old
  header.js. route:cache + view:cache build.

Out of scope, flagged to the user: `user_notifications.url` varchar(191) vs ~300
char Arabic slug URLs (the 500 on the admin's first save of book 1576); no cron
runs the Laravel scheduler on the VPS; `saveQuietly()` also skips the homepage
cache bust on admin edits.

## Deploy (2026-12-16, commit 4ce37d5)
pull → config/route/view:cache → queue:restart (waited for the new worker pid,
since SCOUT_QUEUE=true and the old worker would index without `publisher`) →
scout:sync-index-settings → scout:import → php8.2-fpm reload. All as www-data.

Verified on alfokara.com:
- Index: 1,349 docs = 1,349 books, 0 stale fields (was 1 title + 8 descriptions).
- "109", "١٠٩", "سجناء ١٥٠٠", "عصير الكتب" (96 = its whole catalogue),
  "مركز براهين" all find their books now; "القرآن" 872 → 13.
- Results page HTML: "109" 633 KB → 84 KB; "الرواية" 703 KB → 251 KB
  (gzip 38 KB → 25 KB). Server time unchanged (50–160 ms).
- Autocomplete: 864 B, ~30 ms server-side; suggestion URL answers 200 directly.
- header.js served as ?v=1797458413. 17 sidebar badges spot-checked: all match.
- 0 production.ERROR since deploy; admin pages still 302 to login.

# Notification url column too short (2026-12-16)

`user_notifications.url` was varchar(191) (Schema::defaultStringLength). It
stores route('moredetail2.page', $book), whose Arabic slug is percent-encoded
(6 bytes a letter): 73 of 1,357 production book URLs are longer, max 391.
Production log: 2 failures, "Data too long for column 'url'":
- 2026-06-12 22:38, adding book 1024: its new-book notices were lost, admin got a 500.
- 2026-12-16 17:36, restocking book 1576: admin got a 500; subscriber 31 was
  e-mailed but got no in-app notice; the exception ended the loop, so
  subscriber 32 was never e-mailed and is still waiting (nothing retries while
  the book stays in stock).

- [x] Migration 2026_12_16_000001: `url` → TEXT nullable (slugs have no cap,
      nothing indexes the column). down() shrinks back, failing rather than
      truncating if a longer url exists.
- [x] BookAdminService::notifyStockSubscribers: guard the in-app insert the way
      the e-mail already was, so one failure can't stop the remaining subscribers.

## Review (local)
Throwaway feature test (deleted; no RefreshDatabase): a book with a 417-char
URL, quantity 0, two subscribers, real PUT admin/products/api/{id} to quantity 5.
| code / column        | status | never e-mailed | in-app rows |
|----------------------|--------|----------------|-------------|
| old / varchar(191)   | 500    | 1              | 0           |  ← production's failure
| guard / varchar(191) | 200    | 0              | 0           |
| old / TEXT           | 200    | 0              | 2           |
| guard / TEXT         | 200    | 0              | 2 (full url)|
Rollback + re-migrate clean; existing rows kept; fixture fully removed.

## Not this bug (flagged)
3 other subscriptions wait on in-stock books with short URLs (book 904: id 22;
book 871: ids 23, 25) and no logged error: some stock path raises quantity
without calling notifyStockSubscribers.

## Deploy (2026-12-16, commit 5ef1d00)
pull → migrate --force → config/route/view:cache → php8.2-fpm reload, as www-data.
- `user_notifications.url` is `text`, NULL allowed; all 85 rows kept.
- Book 1576 catch-up: notifyStockSubscribers() picked only subscriber 32
  (user 82): e-mailed, notified_at set, in-app row 86. User 81 (already
  e-mailed at 17:36) got its missing in-app row 87. Both store the full
  249-char URL, which answers 200.
- 0 failed notifications and 0 production.ERROR since the deploy.

# Restock never reached "notify me" subscribers (2026-12-16)

Three subscriptions waited on in-stock books. Traced on production with the
inventory_logs trigger rows and the nginx log:
- Book 871 (subs 23, 25): back 0 → 1 on 2026-11-19 23:20 when the admin
  cancelled order 153. OrderService::adjustStock returns stock with a
  query-builder update: no observer, no notifyStockSubscribers().
- Bundle 904 (sub 22): back 0 → 5 on 2026-12-04 12:27:36 via
  POST /admin/bundles/904. AdminBundleController::update never notified.
Root cause: the notification was wired into two controller actions (product
edit, dashboard stock edit); every other path that raises stock (order
cancel/fail/return, bundle edit, accessory edit, shipment receive) skipped it.

- [x] BookAdminService::notifyStockSubscribersAfterCommit($bookId): runs
      notifyStockSubscribers() after the outer transaction commits (at once
      without one), guarded so a committed restock never becomes an error.
- [x] BookObserver::updated: quantity ≤0 → >0 on any loud save → the above.
      Covers bundles, accessories, shipments and future paths in one place.
- [x] OrderService::adjustStock: same call when a return takes a book ≤0 → >0.
- Product edit / stock edit unchanged (quiet saves + their own explicit call).

## Review (local)
Throwaway feature test (deleted), Mail faked, real routes/services:
| case                         | old code     | fixed        |
|------------------------------|--------------|--------------|
| order cancelled 0→1          | not notified | 1 mail+in-app|
| bundle edit 0→5 (HTTP)       | not notified | 1 mail+in-app|
| accessory edit 0→3 (HTTP)    | not notified | 1 mail+in-app|
| model save 0→7 (shipments)   | not notified | 1 mail+in-app|
| product edit 0→5 (HTTP)      | 1            | 1 (no double)|
| restock rolled back          | none         | none         |
| already in stock 2→5         | none         | none         |

## Flagged, not fixed
Wishlist "back in stock" notices (BookObserver::updating) have the same
blind spots: order cancellations and the product/stock edits (saveQuietly)
never send them.

## Deploy (2026-12-16, commit e04fc5c)
pull → config/route/view:cache → php8.2-fpm reload (no migration).
- Catch-up: notifyStockSubscribers() on books 871 and 904 e-mailed subs 23,
  25 and 22 and wrote in-app rows 88–90; both links answer 200.
- 0 subscriptions now waiting on an in-stock book; 0 failed notifications and
  0 production.ERROR since the deploy.

# Wishlist "back in stock" missed most restocks (2026-12-16)

The wishlist notice lived in BookObserver::updating, so it only fired on loud
model saves: the product edit and dashboard stock edit (saveQuietly) and order
cancellations (query-builder update) never sent it. On production: 7 wishlist
entries on books now in stock missed it (6 users, 6 books, June–November).
After the previous fix, a user on both lists would also have got two notices.

- [x] BookAdminService::notifyBackInStock($bookId) is now the one entry point:
      subscribers (e-mail + in-app) then wishlist users (in-app), skipping
      users the subscriber notice already covered. After commit, guarded.
      notifyStockSubscribers/notifyWishlistUsers are private behind it.
- [x] Product edit, dashboard stock edit, OrderService and BookObserver::updated
      all call it; the back_in_stock branch left BookObserver::updating.
      Price-drop notice unchanged (notifyWishlistPriceDrop).

## Review (local)
Throwaway feature test (deleted), subscriber + wishlist user per case:
| case                       | deployed e04fc5c        | fixed            |
|----------------------------|-------------------------|------------------|
| product edit 0→5           | wishlist missed         | both told        |
| dashboard stock edit 0→5   | wishlist missed         | both told        |
| order cancelled 0→1        | wishlist missed         | both told        |
| bundle edit / model save   | both told               | both told        |
| user on both lists         | 2 in-app notices        | 1                |
| rolled back / 2→5          | none                    | none             |
| price drop                 | wishlist told           | wishlist told    |

## Flagged, not fixed
The product edit's saveQuietly() also skips the wishlist price-drop notice.

## Deploy (2026-12-16, commit 79e9938)
pull → config/route/view:cache → php8.2-fpm reload (no migration).
- Catch-up: in-app back_in_stock rows 91–97 for the 7 missed wishlist entries
  (each re-checked first: still wishlisted, in stock, not yet notified).
  All 6 links answer 200. Re-running the gap scan: missed=0.
- 0 failed notifications and 0 production.ERROR since the deploy.

# Wishlist price-drop notice skipped the product edit (2026-12-16)

The price-drop notice lived in BookObserver::updating; the product edit, the
one screen the admin uses to change a book's price, saves quietly, so it
never sent it. Bundle/accessory edits and shipments (loud saves) did.

- [x] BookAdminService::notifyPriceDrop($bookId, $old, $new): wishlist users'
      in-app notice, after commit, guarded (as notifyBackInStock). Prices are
      passed in and shown as number_format(.., 2) like the storefront.
- [x] BookObserver::updated calls it on a price cut; updating() now only
      clears caches. Product edit captures the old price and calls it.

## Review (local)
Throwaway feature test (deleted), one wishlist user:
| case                          | deployed 79e9938 | fixed |
|-------------------------------|------------------|-------|
| product edit 50→40            | none             | 1     |
| product edit 0→4 and 50→45    | restock only     | both  |
| product edit 50→60, 60→60     | none             | none  |
| bundle / accessory / model save cut | 1          | 1     |
| rolled back, nobody wishlisted | none            | none  |
No catch-up: there is no price history to find the missed cuts, and an old
"price dropped" notice can be wrong by now.

## Deploy (2026-12-16, commit dc900e3)
pull → config/route/view:cache → php8.2-fpm reload (no migration).
Home and a book page 200, admin 302 to login, notifyPriceDrop() and
BookObserver::updated() loaded, 0 production.ERROR since the deploy.

# Scheduled tasks never ran on production (2026-12-17)

No crontab, /etc/cron.d entry or systemd timer ran `schedule:run` on the VPS,
so `interests:decay` (03:30 UTC) and `catalogue:prune-api-drafts` (04:00 UTC)
had never run there. Checked before enabling (production, read-only):
- prune --dry-run: nothing to delete. 5 unreviewed api: drafts, oldest
  2026-11-19, so the first real deletion is due 2026-12-19. No FK references
  catalogue_reference, so nothing cascades.
- decay: 340 of 343 interest rows get one day's 0.44% decay; 0 get zeroed.
  A first run does not catch up the missed months.
- CLI `php` is 8.2.35, same as php-fpm. App and server clocks are both UTC.
- `books:rewrite-descriptions` was never scheduled (manual runs / the admin AI
  button; it calls a paid API), so it stays out.

- [x] Kernel: each task appendOutputTo(storage/logs/scheduler.log), so a run
      or a missing run is visible (the silence is how this went unnoticed).
- [x] CLAUDE.md: documents the cron file and the queue worker (server-only state).
- [x] VPS: /etc/cron.d/library-fokara, schedule:run every minute as www-data.

## Deploy (2026-12-17, commit cc0052b)
pull → config/route/view:cache; then installed /etc/cron.d/library-fokara
(root:root 644). schedule:list shows both tasks due 2026-12-18 03:30/04:00 UTC.
- End to end: `schedule:test` ran catalogue:prune-api-drafts through the
  scheduler (nothing to prune); storage/logs/scheduler.log was written, owned
  by www-data.
- Cron fired at 12:14:01 as www-data (journalctl -u cron); a manual
  schedule:run exits 0. No root-owned files in storage/ or bootstrap/cache;
  0 production.ERROR since.
- To confirm the first real runs: after 04:00 UTC on 2026-12-18,
  storage/logs/scheduler.log should have a "Decay applied to N rows." line
  and a prune line.

# Homepage kept old book data after admin edits and sales (2026-12-17)

The homepage carousels are one cached blob (`home_carousels_resolved`, 30 min).
Only BookObserver cleared it, so every write that skips the observer left the
homepage showing the old title, price, cover or stock for up to 30 minutes:
the product edit and the dashboard stock edit (saveQuietly), the cover job
(saveQuietly), checkout (query-builder decrement) and order cancel/fail/return
(query-builder update). SeriesObserver only cleared two per-strip keys that
nothing has read since the blob replaced them, so series edits never reached
the homepage. The observer also cleared in `updating`, before the row was
written and before any transaction committed.

- [x] BookCache::forget(...$bookIds): drops the homepage blob and each book's
      (and its peers') related ids, after the transaction commits, guarded.
      Moved out of BookObserver's private methods (dead legacy keys dropped).
- [x] BookObserver: created/updated/deleted call it (`updated`, not `updating`).
- [x] Called by the product and stock edits, ProcessBookCoverJob, checkout
      (after the decrements) and OrderService::adjustStock.
- [x] SeriesObserver clears HomeCarouselService::CACHE_KEY.

## Review (local)
Throwaway feature test (deleted), array cache primed before each write:
| write                          | deployed 57ecdcd        | fixed   |
|--------------------------------|-------------------------|---------|
| product edit, stock edit       | kept                    | dropped |
| cover job                      | kept                    | dropped |
| checkout, order cancelled      | kept                    | dropped |
| series edit                    | kept                    | dropped |
| loud save                      | dropped                 | dropped |
| loud save in a rolled-back tx  | dropped mid-transaction | kept    |
End to end: rendered `/`, renamed a book shown there through the admin
endpoint, rendered `/` again: deployed code still shows the old title, fixed
code shows the new one. Dev rows restored, suite green.
Not covered (bounded by the 30-min expiry): author/publisher renames and
merges, category edits, new reviews.

## Deploy (2026-12-17, commit 641b3d9)
pull → config/route/view:cache → queue:restart (the cover job runs in the
worker) → php8.2-fpm reload (no migration).
- Home 200, /login 302; the queue worker restarted on the new code.
- As www-data: the homepage blob was cached, BookCache::forget() removed it,
  the next homepage view rebuilt it. BookObserver no longer has the old
  private methods. 0 root-owned files, 0 production.ERROR since the deploy.

# Cart page showed 320 for a 295 cart with free shipping (2026-12-17)

A customer reported (WhatsApp): subtotal 295, shipping "مجاني", total 320.
cart.js recomputed the summary after every quantity change or removal with a
hardcoded `shipping = 25.00` and no free-shipping threshold, while the
shipping row stayed as the server rendered it. Production's fee is 35
(threshold 270), so below the threshold the cart showed 10 less than checkout
charged. checkout.js had its own copy: the fee came from the computed
shipping (0 when the page loaded free), offers were left out of the subtotal,
and removing a coupon kept showing its discount. What orders were charged was
always right (computed server-side): 0 orders where total != subtotal +
shipping - discount; this customer had not ordered.

- [x] CartService::summary(): the summary as the pages show it (subtotal,
      shipping, free_shipping, free_shipping_remaining, total).
- [x] /cart/update-quantity and /remove-from-cart return it; both pages get
      it at load (cart: Blade flags; checkout: window.cartSummary, replacing
      window.shippingConfig).
- [x] public/js/order-summary.js draws it (no pricing in the browser; checkout
      subtracts only the applied coupon). cart.js and checkout.js call it.
- [x] Free-shipping badge and hint always in the page, toggled with `hidden`.
- [x] cart.js: a refused/failed quantity change puts the old value back.
- [x] ?v=filemtime on cart.js (5 views), checkout.js, order-summary.js: they
      were cached 30 days, so returning visitors would keep the old code.

## Review (local)
tests/js/order-summary.test.js (kept, 22 checks): deployed cart.js shows
"320.00 د.م" for the reported case; fixed shows 295.00. Deployed code fails 15
of 22 (35 fee, threshold hint, offers in the coupon subtotal, coupon removal);
fixed passes all. JS suites 189 passed. Throwaway feature test (deleted),
guest session cart, local fee 35 / threshold 250: endpoints return the same
totals as SystemSetting::calculateShipping (260 free; 130 + 35 = 165, 120 to
go), both pages render the matching badge/hint and versioned scripts.

## Deploy (2026-12-17, commit 62c4e37)
pull → config/route/view:cache → php8.2-fpm reload (no migration, no worker
code). Live guest cart (session only, emptied after), book 951 at 140:
- qty 2: summary 280, shipping 0, free; /cart renders total 280.00 with the
  badge shown and the hint hidden.
- qty 1: 140 + 35 = 175, 130 to go; /checkout carries the same
  window.cartSummary, no shippingConfig left.
- Removed: subtotal 0. cart.js, checkout.js and order-summary.js are served
  with ?v=; order-summary.js 200. 0 production.ERROR since the deploy.

# Hide empty categories from the storefront (2026-12-17)

From the SEO audit: 236 of 402 categories have no live book (151 in the
English/French trees, 85 Arabic). They show in the menu and on /categories,
return 200 with "(0 كتاب)", and are in the sitemap. Decision (owner): hide
them, don't delete them; admins keep managing them, and a category comes back
by itself once it gets a book.

"Has books" = it or one of its children has an active book in book_category
(same rule the category page uses to list books).

- [x] Category::scopeHasLiveBooks() (whereHas books active, or children.books
      active). One rule, used everywhere below.
- [x] Category page (BookController::byCategory): 404 when it has no live
      book. Admins get the same 404 (storefront = what customers and Google see).
- [x] Header mega menu (AppServiceProvider, header_nav_categories_v2),
      homepage search-bar list (nav_categories), /categories index
      (+ its count in the title/meta), search sidebar (search_sidebar_categories),
      category sidebar (Category::all() in byCategory, relatedCategories,
      popularCategories), homepage category strip (categoriesStrip), about-page
      count: all use the scope.
- [x] Sitemap: categories with the scope; while there, authors and publishers
      with no live book and the 12 merged author aliases (canonicalOnly) out too.
- [x] Cache: BookCache::forget also drops the category list caches, so a
      category reappears right after its first book is saved, not up to 1 h later.
- [x] Admin categories list: a "مخفية عن المتجر" badge on hidden ones; nothing
      else changes in the admin.
- [x] Verify: throwaway test (empty category → 404, gets a book → 200 and in
      menu + sitemap, back to empty → 404); count on production after deploy
      (expect 167 categories in the sitemap, 561 authors, 346 publishers).

Also: Category::saved/deleted drop the same menu caches (a rename showed up
to 1 h late before); the unused Category::all() in byCategory and the
now-unused scopeParentWithChildren are gone. Search sidebar needed nothing:
its facets already count only active standard books.

## Review (local)
Exact rule on production data (read-only): 167 of 402 categories visible,
235 hidden (151 English/French, 84 Arabic); the audit's 236 counted direct
books only, and one parent has books only through its children. Note the
header prints the first 7 parents: before, empty ones such as id 4 took
those slots.

Throwaway feature test (deleted after the run; dev rows restored: 377
categories, no temp category, 0 non-active books), 2 tests / 59 assertions:
- empty parent 4 + child: 404 for a guest and for an admin; not on
  /categories, not in the cached header tree, not in the sitemap;
- only a bundle in the child: still 404;
- an active book attached + BookCache::forget: child and parent 200, on the
  page, in the menu tree (cached in the step before) and in the sitemap;
  admin badges drop by 2;
- book set inactive: 404 again, badges back;
- a new category saved: header cache dropped;
- /, /about, /categories ("N قسم" = visible count), search no-results page
  render; sitemap category URLs = visible count; merged author alias absent.
Full phpunit run not done (blocked: it runs against the dev DB).

## Deploy (2026-12-17, commit 86cfb36)
- VPS: git pull, then as www-data config:cache, route:cache, view:cache,
  queue:restart; php8.2-fpm reloaded. No migration.
- Sitemap: 167 categories, 561 authors, 346 publishers (as expected),
  1,356 books, 73 series.
- Hidden parent /تصنيف/الفنون (id 59) and hidden child /تصنيف/poetry (id 16):
  404. Visible /تصنيف/novels: 200. /categories meta "167 قسم", no hidden
  slugs on it; homepage has no link to the two hidden ones.
- Header cache rebuilt: 13 parents (first 7: 1,2,3,4,5,9,60).
- /, /about, search results: 200. Queue worker restarted (RUNNING).
  0 production.ERROR since the deploy.

# robots.txt sitemap line (2026-12-17)
- [x] public/robots.txt pointed Google at https://maktabat-elfokara.com/sitemap.xml
      (dead domain, from the SEO audit). Now https://alfokara.com/sitemap.xml.
      Static file served by nginx: deploy is git pull only.

# www.alfokara.com → alfokara.com redirect (2026-12-17)
From the SEO audit: www served a full copy of the site with self-canonicals.
nginx only (not in git; recorded in CLAUDE.md "Server config on the VPS").
- [x] Backup: /root/nginx-backups/library_fokara.20261217T213352Z
- [x] Main HTTPS block: www removed from server_name.
- [x] New HTTPS block for www: 301 https://alfokara.com$request_uri.
- [x] Port 80: www → https://alfokara.com directly (was 2 hops via https://www).
- [x] nginx -t OK, reloaded.

## Review
- https://www/…, http://www/…, www/robots.txt, www/sitemap.xml: one 301 to the
  same path and query on alfokara.com (Arabic slugs and ?page= kept).
- alfokara.com pages 200, http://alfokara.com → https 301, /dbpanel still 401,
  bare IP unchanged. www certificate still valid.
- certbot renew --dry-run (nginx authenticator, staging): "all simulated
  renewals succeeded" for alfokara.com + www; nginx valid and active after.

# HTTP/2 (2026-12-17)
From the SEO audit: the site was served over HTTP/1.1 only (`listen 443 ssl`).
nginx only (not in git; noted in CLAUDE.md).
- [x] Backup: /root/nginx-backups/library_fokara.20261217T214401Z
- [x] Both 443 blocks: `listen 443 ssl http2;` (nginx 1.24 syntax). nginx -t
      OK, reloaded.

## Review
- From outside (this PC, ALPN): alfokara.com and www.alfokara.com → h2, TLS 1.3.
- Server curl --http2: /, /categories, robots.txt, sitemap.xml, homepage CSS
  and a cover image → HTTP/2 200; www → HTTP/2 301 to the apex.
- HTTP/1.1-only clients still get 200. No nginx errors after the reload
  besides one 404 from a mistyped test URL.

# SEO quick fixes: language code, share image, header email (2026-12-17)
From the SEO audit.
- [x] Book schema `inLanguage` was the internal word ("arabic"); now the ISO
      code via the existing APIService::isoLanguageCode() (ar / en / fr).
- [x] og:image / twitter:image on pages without their own image was
      logo.svg (SVG: Facebook, WhatsApp and X show nothing). New 1200x630
      share card public/images/og-default.jpg (65 KB; gradient, white logo,
      "كتب بأسعار مناسبة للجميع", alfokara.com), set as seo.default_image;
      the old meta-tags partial (search page) now uses the same config.
- [x] Organization schema logo (and BookStore image) was the same white
      logo.svg, invisible on white: now public/images/logo-512.png (white
      logo on the header gradient).
- [x] Header (top bar + mobile menu) and privacy page showed
      info@maktaba-fukara.com (domain does not exist). Owner's choice: hide
      it for now. They now show the admin setting `store_email` only when it
      is filled (empty on production), like the footer already did.

## Review (local)
Throwaway feature test, GET only (deleted), 2 tests / 30 assertions:
store_email empty → no fake address and no mailto on / and /privacy
(privacy offers the contact form); store_email set (array cache) → mailto
in both header spots and on privacy; og/twitter image = og-default.jpg on
/, /about, search; Organization logo = logo-512.png; no logo.svg left in
meta tags or JSON-LD; inLanguage ar / en / fr on books 1 / 12 / 33.

## Deploy (2026-12-17, commit a9e467f)
- VPS: git pull, config:cache, route:cache, view:cache as www-data;
  php8.2-fpm reloaded. No migration.
- Live: /, /about, /categories, /privacy, search → og:image and
  twitter:image = https://alfokara.com/images/og-default.jpg; no
  maktaba-fukara and no mailto anywhere; privacy reads "راسلنا عبر نموذج
  التواصل". Organization logo + BookStore image = logo-512.png. Both images
  200 (image/jpeg 64,634 B; image/png 122,681 B).
- Book pages: inLanguage "ar" and "en" seen across 60 sitemap books, no
  "arabic" left. 0 production.ERROR since the deploy.

# Header mega menu → real category pages (2026-12-17)
From the SEO audit (action plan row 4). The mega menu linked every parent
and child to /categories?category=N; CategoryController ignores the
parameter, so a click on "روايات" opened the generic all-categories page,
and the sitewide menu sent no links to the category pages themselves.
- [x] header.blade.php: route('by-category', $category / $child). The menu
      cache only holds categories with books, so no link can hit a 404.
## Review (local)
Throwaway GET test (deleted): homepage has no "?category=" left; all 14
menu links return 200 and equal their page's canonical URL.

# Heading outline: book pages and homepage (2026-12-17)
From the SEO audit (action plan row 10): book pages had no H2 (description
and details under no heading, outline jumped H1 → H3 "كتب ذات صلة"); the
homepage H1 "ابحث عن كتابك المفضل" named neither the store nor its topic.
- [x] Book page: H2 "نبذة عن الكتاب" (only when there is a description)
      and H2 "تفاصيل الكتاب" at the top of those tabs (.v2-pane-title).
- [x] Carousel titles (book-carousel, series-carousel) h3 → h2, CSS
      selectors moved with them (every size was explicit: same look).
- [x] Homepage H1 keeps the big "ابحث عن كتابك المفضل" and adds a second
      line: "في مكتبة الفقراء: كتب عربية ومترجمة بأسعار مناسبة، مع التوصيل
      داخل المغرب" (flat-rate, Morocco-only shipping). homepage.css now has
      ?v=filemtime (it had none: a 30-day nginx cache).
- [x] While there: the book page showed the language as the raw "arabic"
      (stats card + details); now Book::LANGUAGE_LABELS (العربية).
## Review (local)
- Book page outline: H1 title > H2 نبذة / تفاصيل > H2 كتب ذات صلة, عملاء
  آخرون اشتروا أيضاً. Book with no description: no empty نبذة heading.
- Homepage: 1 H1 with the full sentence, 10 H2, no h3. Screenshots at
  1366 px and 390 px (real viewport via a same-origin iframe; headless
  Chrome clips narrower windows, the live site clipped the same way):
  tagline on one line on desktop, two on phones, carousels unchanged.

# Homepage hero: tagline and lead removed (2026-12-17)
The owner disliked the H1 second line and the lead paragraph under it.
- [x] Removed the tagline span and "ابحث في مجموعتنا الكبيرة..." from
      Index-searchbar; the H1 is back to "ابحث عن كتابك المفضل". Their CSS
      rules (.hero-tagline, .search-container p) went too.
- Not hidden with CSS: visually hidden H1 text is hidden-text spam to
  Google. The brand and topic live in the homepage <title> and meta
  description; "التوصيل داخل المغرب" goes there with action plan row 8.
- [x] Same day, the owner's own wording back: H1 second line "كتب عربية،
      إنجليزية وفرنسية بأسعار مناسبة، مع التوصيل داخل المغرب" (inside the
      h1, .hero-tagline) and the lead paragraph restored, CSS rules too.

# Row 8: title and description templates (2026-12-18)
From the SEO audit (action plan row 8). Production data: 1,282 live books,
168 live categories (English Books and French trees named in English/French),
570 authors with books (46 with a biography), 334 publishers (9 with a
description), 13 titles shared by two live books.
- [x] ArabicCount helper: كتاب واحد / كتابان / 3–10 كتب / 11–99 كتابًا / 100 كتاب
      (rule on the last two digits); unit test.
- [x] Home: title and description name the three languages and المغرب.
- [x] Category title: natural label ("كتب" prefix only when the name is not
      already كتب/روايات/أدب/قصص/مذكرات/سيرة/مقالات...) + "في المغرب";
      English tree in English, French tree in French. Description: count with
      correct agreement + delivery in Morocco + the first book titles shown.
- [x] Book title: same-title editions get (بالإنجليزية/بالفرنسية/بالعربية) when
      the languages differ, else (publisher). Fallback description with المغرب.
- [x] Author / publisher description (no bio/description): count + titles +
      delivery in Morocco. Fix "دار دار ..." in the publisher fallback.
- [x] Titles cut at a word boundary, never mid-word.
- [x] Visible count badges (author, authors, publisher, publishers, categories,
      series) use the same helper.
- Admin overrides (meta_title / meta_description, bio, editorial text) still win.
- Wording approved by the owner before the build.
## Review (local)
- tests/Unit/ArabicCountTest (15 counts + volumes) and MetaBuilderTest (9:
  Arabic/English/French categories, all-listed and single-book wording, long
  titles dropped not cut, admin text wins, author/publisher, edition label,
  word-boundary titles) pass, on unsaved models: no DB rows read or written.
  Full suite 27/27.
- Before/after on 20 local pages: every title and description as approved;
  "كتب جورج أورويل  -" double space gone; "دار Unknown Publisher" gone;
  badges read 27 كتابًا, كتابان, كتاب واحد, 3 كتب.
- Production check (read-only): publisher badges equal the listed books for
  all 366 publishers (the 25 vs 6 gap is local test data only).
- Category names that read oddly in titles: "رومانسي" (كتب رومانسي) and
  "اصحة نفسية" (typo). Renaming keeps the URL (slug set only on create).
## Deploy (2026-12-18, commit 1ef544e) and follow-up fixes
- Live check of 37 production pages: titles and descriptions as approved,
  editions told apart (1984 بالعربية/بالإنجليزية, Ugly Love بالفرنسية,
  البؤساء and Caught Up by publisher), badges 22 كتابًا / 101 كتاب / كتابان.
- [x] Accessories category said "8 كتب": items that are all accessories are
      now counted as منتجات.
- [x] Series named "سلسلة ..." got "سلسلة سلسلة ...": no double prefix.
- [x] Categories index: "169 قسم يضم 1347 كتاب" → قسمًا تضم كتابًا (meta + hero).
- [x] 287 live descriptions carry Markdown from the rewrite job (# headings,
      **, ---); the meta description now drops it. Read-only check on all
      1,241: 288 change, none empty or under 100 chars, no marks left.
- Open (not in row 8): the book page prints that Markdown raw, and 9
  descriptions show the heading "… – Rewritten Description" to visitors.

# Book descriptions: show the rewrite job's Markdown properly (2026-12-18)
Production, read-only: 328 of 1,314 live descriptions carry Markdown, all
from the rewrite job (283 in June, 44 in July, 1 in December; the prompt has
asked for plain text since). The book page prints it raw ("# $100M LEADS",
"**...**", "---") and runs every paragraph together into one block. 12 start
with a leftover label heading ("# Caught Up – Rewritten Description",
"# Twisted Love – English Description", "# Rewritten Description").
Found: every heading is in the top block (title / "By author"), never mid-text;
*italic* marks book titles; single line breaks are deliberate ("·" lists,
quoted blurbs, subtitles), 17 descriptions, no hard-wrapped text.
- [x] One helper, App\Support\DescriptionText: html() for the page (blank
      line = paragraph, single break = <br>, "- " lines = list, **bold**,
      *italic*, "---" dropped, headings shown as a bold line, not h1/h2, so
      the outline stays H1 > H2; every piece of text escaped first) and
      plain() for meta, JSON-LD and list cards (headings dropped: they repeat
      the title and author; marks removed; one line).
- [x] Book page uses html(); CSS for paragraphs and the list.
- [x] List-view cards (category, search, accessories, recommendations) use
      plain(): they show "# $100M LEADS ## By..." today.
- [x] MetaBuilder uses plain() (now also drops *italic* marks); SchemaBuilder
      Book description uses plain() (it sends raw Markdown today).
- [x] Rewrite service: drop a heading line the model puts on top, so the
      label headings cannot come back.
- [x] Data: remove the 12 label headings on production, via Eloquent save()
      (observer clears the cache, Scout reindexes); back up the 12 rows first.
- [x] Tests for DescriptionText; full suite; local screenshots before/after;
      live check after deploy.
## Review (local + read-only production)
- tests/Unit/DescriptionTextTest (9: paragraphs and line breaks, headings as
  bold lines, lists, bold/italic, rules, escaping, plain(), direction, the
  rewrite service dropping a top heading) pass; full suite 39/39.
- New helper run over all 1,314 live descriptions (read-only): none empty,
  no "#", "**", "---" or *marks* left on the page or in plain(); direction
  852 Arabic rtl, 371 English + 89 French ltr; 2 books tagged English
  (1299, 1300) have Arabic descriptions and stay rtl.
- Screens: $100M LEADS reads left to right in paragraphs with a bullet list
  (was one right-aligned block with "**.today"); الجريمة والعقاب shows its
  title/author lines in bold above the paragraphs; God of Malice italic.
- The 12 label headings: removing the first line leaves prose in each.
## Deploy (2026-12-18, commit ca5be1d) and data fix
- Deployed (config/route/view cache, php8.2-fpm reload). The 12 label
  headings removed via Eloquent save(); backup of the 12 rows before the
  change: storage/app/backups/description-label-headings-2026-12-18.json on
  the VPS. None left; the search index has the new text (book 269 checked).
- Live check, 11 book pages: 200, paragraphs/lists/bold/italic, English and
  French left to right, no "#", "**", "---" or "Rewritten Description"
  visible; JSON-LD and meta descriptions plain. laravel.log not written.
- Data note: books 1299 (The Daisy Chain Flower Shop) and 1300 are tagged
  English but have Arabic descriptions; check their language in admin.

# SEO row 11: category page 2+ indexable, filters that match (2026-12-18)
Report row 11 (P2). Read-only production: 49 of 169 categories have page 2+
(221 URLs), today noindex with the canonical on page 1; ?page=99 is an empty
200; no ORDER BY (MySQL gives id order); every category page lists all 367
publishers (روايات 357 KB HTML) while a category has a median of 3; 158 of
169 categories hold one language. No category has meta_title/description.
- [x] Page 2+ with no filter/sort: index,follow; canonical = itself
      (route + ?page=N only: view and tracking params stay out).
- [x] Title gets the page before the site name: "... - صفحة 2 - مكتبة
      الفقراء" (Arabic tree), "... - Page 2 - ..." (English/French trees);
      the page number is never clipped. CollectionPage url = the canonical.
- [x] Filtered or sorted views stay noindex,follow, canonical page 1.
- [x] Page past the last one: 404.
- [x] Explicit order: default books.id (today's order, so every page lists
      the same books), and books.id as tiebreaker after every sort.
- [x] Publishers filter: only the category's publishers, with counts, most
      first (shared with the search page's facets); search box only when the
      list is longer than the 4 shown.
- [x] Language filter: only the category's languages, with counts; hidden
      when there is one (unless a language filter is active). Search page
      unchanged.
- [x] Drop the unused author list load; .facet-count moves to by-category.css
      (both pages load it); by-category.js gets ?v= and a null guard.
- [x] Tests (MetaBuilder page titles, facets); full suite; local pages:
      canonical/robots/title on page 1, 2, filtered, sorted; 404; HTML size.
- [x] Deploy; live check of the same; laravel.log.
## Review (local)
- Tests: MetaBuilderTest +2 (page 2/3 titles in the three trees, own
  canonical; page number kept when a long name is clipped and after an admin
  title), new BookFacetsTest (publisher and language counts equal a plain
  count of the same books, on a sorted query that stays unchanged). Full
  suite 42/42.
- Local pages: page 1 and ?page=1 canonical on the clean URL; page 2 indexable,
  "English Books in Morocco - Page 2 - مكتبة الفقراء" / "روايات في المغرب -
  صفحة 2 - مكتبة الفقراء", canonical and CollectionPage url ?page=2 (also
  with ?view=list&utm_source); ?sort=, ?language= noindex,follow + page 1;
  ?page=3 and a one-page category's ?page=2 → 404; ?page=abc → page 1.
- Filters: only the category's publishers with counts, no search box up to
  4; languages with counts, hidden for a one-language category, kept (with
  0) when ?language= picks one it doesn't have. Search page unchanged (all 5
  languages, search box with 14 publishers). No console errors.
## Deploy (2026-12-18, commit b08c566)
- Live: روايات page 2 and 38, French page 2, English Books page 17 indexable
  with their own canonical and "صفحة N" / "Page N" titles; ?sort= stays
  noindex + page 1; ?page=39 and ?page=99 of روايات → 404 (was an empty 200).
- Same books on روايات page 2 and 38, English Books page 17 and a price-sorted
  page as before the deploy.
- HTML: روايات 358 → 184 KB (91 publishers, Arabic 455 / English 1),
  الاندلس 335 → 91 KB (3 publishers, no language filter). Search page
  sidebar unchanged. by-category.js served with ?v=. laravel.log not written.

# SEO row 7: connect books to their author, publisher and series (2026-12-18)
No visible change: the structured data names, with their URL and an @id,
the same author, publisher and series pages the book page already links.
- [x] Author::publicPage() / PublishingHouse::publicPage(): the row whose
      page a link lands on, after each controller's publicShow rules
      (inactive 404s, alias 301s to an active root); null when none.
- [x] Book JSON-LD: author Person and publisher Organization get url + @id
      (url#person, url#organization) when they have a page, name only
      otherwise; new isPartOf BookSeries (url#series) for books in a series.
- [x] Author, publisher, series pages: the same @id on their Person /
      Organization / BookSeries; the series' author gets url + @id.
- [x] Author and publisher pages: their book ItemList gets a name
      ("كتب {author}" / "إصدارات {publisher}") and so its @context.
- [x] No eager load: the root is read only for a merged row (one query, 48
      books), where eager-loading would add a query to every book page.
- [x] Found while checking: the book JSON-LD fell back to the accessors'
      "Unknown Author" (11 items, 8 of them accessories) and "Unknown
      Publisher" (also as brand, 180 items). Now left out when there is no
      record.
- [x] Tests (unsaved models): links and @ids, merged author → root, inactive
      → name only, series; full suite; local JSON-LD on book, author,
      publisher, series pages.
- [x] Deploy; live JSON-LD check; laravel.log.
## Review (local)
- New SchemaBuilderTest (8): book → author/publisher/series url + @id; the
  same @id on each entity's own page; merged author keeps its credited name
  and links the root; inactive author / alias of an inactive root / inactive
  alias; publisher alias (active or not) → active root, inactive → name only;
  no record → no author, publisher, brand, no "Unknown"; a bundle is not
  isPartOf; named ItemList has @context. Full suite 50/50.
- Local pages: أرض زيكولا points at the @ids the author, publisher and
  series pages carry; author and publisher book lists now have @context and
  a name; series author linked; reading lamp no longer names "Unknown
  Author" / "Unknown Publisher". laravel.log not written.
- Not code: production has a publisher row literally named "Unknown
  Publisher" (id 256, active, 14 books), shown and linked on those book
  pages. Data cleanup (row 12): give the 14 books their real publisher.
## Deploy (2026-12-18, commit b197895)
- Live: أرض زيكولا links عمرو عبد الحميد, عصير الكتب and سلسلة أرض زيكولا
  with the @ids their pages carry; it-ends-with-us keeps "كولين هوفر" and
  links colleen-hoover (the root, no redirect); the bundle مخطوطة ابن إسحاق
  has no isPartOf; سلسلة الخادمة links its author's root page; author and
  publisher book lists named with @context; the-100-startup, قيامة الحشاشين
  and the reading lamp no longer say "Unknown Author" / "Unknown Publisher".
- All 272 distinct author/publisher/series URLs in the data (48 merged-author
  books, every series book, 60 random books) return 200 with no redirect;
  no author or publisher mention without its url across all books.
- laravel.log not written since 2026-12-17.

# SEO: accessories described as plain products (2026-12-18)
The 8 accessories (reading lamps, bookmarks, page holder) use the book page,
whose JSON-LD typed them ["Book", "Product"] with inLanguage "ar".
- [x] SchemaBuilder::forBook: type=accessory → @type Product, without the
      book properties (isbn, inLanguage, numberOfPages, author, publisher,
      isPartOf). Name, url, image, description, offers, reviews unchanged.
- [x] Tests: accessory is a Product with none of them; a book unchanged.
- [x] Local lamp page; deploy; live check on the 8 accessories and a book.
## Review (local)
- SchemaBuilderTest +1: an accessory with every book field filled in is a
  plain Product without them, keeps name, url, offers; a book keeps
  ["Book", "Product"], inLanguage, isbn, numberOfPages. Full suite 51/51.
- Local: reading lamp → "@type": "Product" with name, url, image,
  description, offers only; أرض زيكولا unchanged.
- Not changed (visible, separate): the book page shows "اللغة العربية" on
  accessories, and the page-count rows even when there is no page count.
## Deploy (2026-12-18, commit 3f36535)
- Live: all 8 accessories are "@type": "Product" with name, url, image,
  description, offers only; أرض زيكولا unchanged (Book + Product with its
  author, publisher, series links). laravel.log not written.

# Product page: no book-only or empty rows (2026-12-18)
- [x] moredetail2: language rows (stats + details) hidden on accessories;
      page-count rows hidden on accessories and when there is no page count
      (193 of 1,346 books on production showed an empty "الصفحات" box and
      "عدد الصفحات" row); the stats strip and its divider are skipped when
      nothing is left to show (the accessories).
## Review (local)
- Lamp: no stats strip or divider, details = date added only. A book with
  no page count: language + ISBN, no empty pages box. أرض زيكولا: every row
  as before. Screenshots checked; suite 51/51; laravel.log not written.
- Next to propose: the page shows "Unknown Author" (with a pen icon and an
  "عن الكاتب" tab) on the 11 items with no author, 8 of them accessories.
## Deploy (2026-12-18, commit 3c2d60b, view:cache)
- Live: the 8 accessories show no stats strip, details = date added only;
  the-power-of-habit (no page count): language, publisher, ISBN, no empty
  pages box or row; أرض زيكولا: every row. laravel.log not written.

# No "Unknown Author" on public pages (2026-12-18)
The author_name accessor returns "Unknown Author" when a book has no author
record (11 items on production: the 8 accessories and 3 books). Fixed in the
public templates; the accessor stays as is (it is also in $appends, the
search index, the enrichment service, admin and emails).
- [x] Product page: no author line and no "عن الكاتب" tab or pane without
      an author.
- [x] Grid card: the author line stays (min-height keeps a row aligned) but
      is empty without an author; dropped the placeholder-only branches
      (author_name, and "مؤلف غير محدد", which never ran). List card: no
      author line without an author.
## Review (local)
- Lamp page: 0 "Unknown Author", no author line/tab/pane; accessories grid:
  8 empty author lines, cards aligned; list view: no author line on the 8,
  12/12 on روايات; أرض زيكولا and things-we-left-behind keep line, tab and
  pane. Screenshots checked; suite 51/51; laravel.log not written.
- Left (not public or not in this change): search dropdown JSON
  (BookSearchService author_name), wishlist and account pages.
## Deploy (2026-12-18, commit 9069d14, view:cache)
- Live: 0 "Unknown Author" on the 8 accessories, the 3 books, /accessories
  (grid: 8 empty author lines; list) and two normal books; accessories have
  no author line, tab or pane; أرض زيكولا and it-ends-with-us keep them.
- Meanwhile the admin gave فقه السيرة النبوية (محمد سعيد رمضان البوطي) and
  قيامة الحشاشين (هادي التيمومي) their authors; أسرار التسويق الرقمي has
  none yet. laravel.log not written.

# Search suggestions: no "Unknown Author" (2026-12-18)
The header search box printed "Unknown Author" (and "Unknown Publisher")
under items without one: BookSearchService::formatForDropdown sent the
author_name / publishing_house_name accessors. header.js already skips an
empty author or publisher line.
- [x] formatForDropdown sends primaryAuthor?->name and
      publishingHouse?->name (null without a record). search() already
      eager-loads both, so no extra queries.
- [x] tests/Unit/SearchDropdownTest: unsaved models, no DB rows; fails on
      the old code ("'Unknown Author' is null"), passes on the new.
## Review (local)
- /search-books: مصباح, فواصل, حامل صفحات return the accessories with no
  author and no publisher; زيكولا keeps عمرو عبد الحميد. Suite 53/53;
  laravel.log not written.
- "Unknown Publisher" still shows on books linked to the real publisher
  record of that name (id 256): a data fix for row 12, not this change.
## Deploy (2026-12-18, commit 9859aa4, caches + php-fpm reload)
- Live /search-books: 0 "Unknown" for مصباح, فواصل, حامل صفحات, قطط,
  زيكولا, عصير الكتب, أسرار التسويق الرقمي; accessories have no author or
  publisher; books keep theirs (أرض زيكولا: عمرو عبد الحميد, عصير الكتب).
- The admin has meanwhile given أسرار التسويق الرقمي its author (إبراهيم
  العبود). laravel.log not written.

# SEO row 12, step 1: retire the "Unknown Publisher" placeholder (2026-12-18)
Root cause: the admin edit form prefills the author and publisher boxes from
the author_name / publishing_house_name accessors, which return "Unknown
Author" / "Unknown Publisher" without a record. Saving then runs
findOrCreatePublishingHouse("Unknown Publisher"): a real publisher of that
name (id 256 on production) now holds 14 books, with a public page and
"Unknown Publisher" as publisher and brand in their structured data. 98 live
books have no publisher, so every edit of one adds to it.
- [x] Book::UNKNOWN_AUTHOR / UNKNOWN_PUBLISHER constants, used by the accessors.
- [x] AdminBookController::getProductById (the JSON all three edit forms
      load) sends the real names, or null without a record.
- [x] BookAdminService::findOrCreatePublishingHouse: the placeholder is no
      publisher (null). UpdateBookRequest: "Unknown Author" is refused as an
      author (required field, so an error instead of a new author record).
- [x] View modal: author falls back to "-" (DashboardProduct.js, ?v= busted).
- [x] Tests: guard and request rule (no DB), endpoint JSON (reads dev DB).
- [x] Edit form: the publisher box is no longer `required` in the HTML (the
      server allows none); the placeholder used to fill it, so an empty box
      would now block saving the 112 books without a publisher. The create
      form keeps it.
- [x] Data (local rehearsal, then production, after deploy): unlink the
      books from the placeholder with Eloquent updates (observer clears
      BookCache, Scout reindexes), then soft-delete the record with the
      admin destroy rules (no books, no aliases), forget the sitemap cache.
## Review (local)
- tests/Unit/PlaceholderNamesTest: 3 tests, all fail on the old code (the
  guard found record 256, the rule passed "Unknown Author", the JSON sent
  "Unknown Author"), pass on the new. Suite 56/56; all views compile.
- Data rehearsal on the dev DB: 26 books unlinked from record 256 (one of
  them trashed), record soft-deleted, sitemap cache forgotten; no second
  "unknown" record. Book pages (أماريتا, أرض زيكولا, وادي الذئاب المنسية):
  "Unknown Publisher" x4 -> x0, JSON-LD publisher and brand gone;
  /ناشر/unknown-publisher 200 -> 404; sitemap: 0 mentions.
- Throwaway admin check (deleted): product page 200 with
  DashboardProduct.js?v=; /admin/products/api/733 sends publisher null and
  the real author, 906 both real names. laravel.log not written.
## Deploy (2026-12-18, commit 87dca21, caches + queue:restart + php-fpm reload)
- Production data, after the deploy: record 256 "Unknown Publisher" had no
  logo and no aliases; unlinked its 14 books (102 THROTTLED, 104 WRECKED,
  105 REDEEMED, 180 The Mindfuck Series, 208 HAUNTING ADELINE 1, 714
  الجريمة والعقاب, 723 معادلة المعجزات, 751 آرسس, 778 الزوج الأبدي, 804
  رونالدو, 818 فندق المقبرة, 832 ألعاب الميراث, 885 اكستاسي 65 يوم, 963
  Haunting Adeline 2), soft-deleted the record at 18:43:51 (restorable),
  forgot the sitemap cache. Nobody followed it.
- Live: the 14 book pages went from "Unknown Publisher" x6 and 4 links to
  its page, to x0 and 0 links; JSON-LD publisher and brand gone.
  /ناشر/unknown-publisher 404; sitemap 0 mentions. Suggestions: THROTTLED,
  Haunting Adeline, الزوج الأبدي show no publisher. Meilisearch: the 14
  docs have publisher null; jobs 0, failed 0; laravel.log not written.
- For the admin: give the 14 books their real publisher (from the cover).

# SEO row 12, step 2: merge duplicate categories, old address 301s (2026-12-18)
Merges (production ids; all children of English Books, none has children,
descriptions, SEO text or an image): Love 377 -> Romance 376 (74 of 75 rows
already there; The Forty Rules of Love moves), magic 382 -> Fantasy 100 (13
of 13), Political novels 389 -> Political 388 (2 of 3), Sports 301 ->
Sports Romance 405 (0 of 4).
Design: a merge moves everything to the kept category and deletes the merged
one, as the admin delete does; a category_redirects row keeps its old slug
and id. Hiding an alias row instead would touch ~15 category queries
(pickers, menus, import mappers).
- [x] Migration: category_redirects (old_slug unique, old_category_id,
      category_id FK cascade). Model CategoryRedirect::targetFor().
- [x] CategoryMergeService::merge($from, $into) in one transaction: pivot
      rows (a book already in the target keeps one row, primary if either
      was), books.category_id, user_category_interests and
      home_carousel_category (a duplicate row is dropped), reader staging
      ids; redirects to $from re-pointed to $into (one hop); then delete.
      Refuses itself and a category with subcategories. Clears BookCache for
      the books, the sitemap and the category name map.
- [x] Store route only: the category binder 301s an old slug or id
      (keeping the query string); admin routes still 404. Legacy
      /categories/{id} resolves a merged id too.
- [x] Admin: "merge into" button (rows without subcategories) and modal,
      POST /admin/categories/{category}/merge; data- attributes, not onclick
      strings.
- [x] Tests (DatabaseTransactions: rolled back, all tables InnoDB): moves,
      primary flags, duplicates, redirect + query string, chain, guards,
      admin route 404.
- [x] Production after deploy: back up the 4 categories' pivot rows, run
      the 4 merges with the service, check pages, 301s, sitemap.
## Review (local)
- tests/Feature/CategoryMergeTest: 5 tests (rows moved and primary flags,
  interest duplicates, redirect snapshot; 301 for old slug, slug + query,
  old id, legacy /categories/{id}; admin PUT on the old id 404s; one hop
  after a second merge; refuses itself and a parent; admin endpoint 422 and
  200). Rolled back: no rows left. With the old binder, the two redirect
  tests fail (404). Suite 61/61; views compile; inline script parses.
- The dev DB lacks magic, Political*, Sports Romance: the production script
  checks slug, name and the English Books parent and merged nothing. Love ->
  Romance alone (all 15 already there): /تصنيف/love (also ?sort=, /377,
  /categories/377) 301 -> /تصنيف/romance; Your Fault's pills lost Love;
  sitemap has no love. Admin page: 200, merge button on the 366 categories
  without subcategories, modal hides the category itself and enables the
  button once a target is picked (headless screenshot).
## Deploy (2026-12-18, commit d70a169, migrate + caches + php-fpm reload)
- Merged on production with the service, after the slug/name/parent check
  (backup of the links, * = primary; also kept in each redirect's snapshot):
  - Love 377 -> Romance 376: moved 1 (1445 The Forty Rules of Love, its
    primary and breadcrumb), 74 already there; Romance has 122 links.
  - magic 382 -> Fantasy 100: 13 already there; Fantasy has 81 links.
  - Political novels 389 -> Political 388: 1005*, 1006*, 1241* (2 already
    there); Political is now their primary category and breadcrumb.
  - Sports 301 -> Sports Romance 405: moved 1288, 1289, 1291, 1294.
- Live: /تصنيف/love, magic, political-novels, sports 301 to romance,
  fantasy, political, sports-romance (query string kept; /تصنيف/377 and
  /categories/377 too); kept pages, روايات 200; unknown slug 404. Animal
  Farm, Off-Campus 1 and The Forty Rules of Love show the kept category
  (breadcrumb and JSON-LD: English Books > Romance). Sitemap 166 categories
  (398 in all, 166 shown by the store), none merged; /categories and the
  homepage link none. laravel.log not written.

# SEO row 12, step 3: small category data fixes (2026-12-18)
Data only, no code. One tinker script on production that aborts unless each
category and book still has the name, parent and links read just before.
- [x] Fix three category names, slugs (so addresses) unchanged: 44 "اصحة
      نفسية" -> "الصحة النفسية"; 397 "Development personnelle" ->
      "Développement personnel"; 30 "رومانسي " -> "رومانسي" (trailing space).
      No code looks these names up (the suggester maps other names; the
      livremoi hint already says "Développement personnel"), and the search
      index holds no category names.
- [x] Book 1024 نامت الأعين واستيقظت الوحوش: category_id was 33 but it had no
      links, so it was on no category page (the only such book). Now linked
      to رعب وغموض (33, main) and روايات (1).
- [x] Book 14 IT ENDS WITH US, the Arabic edition (language arabic, Arabic
      description): out of English "Novels" (10), into رومانسي (30, main) and
      روايات (1); category_id 10 -> 30. Parent link added like most books in
      30 (62 of 66) and 33 (76 of 78).
## Done on production (2026-12-18 19:14)
- Before: 1024 no links, category_id 33; 14 links 10*, category_id 10. The
  three categories had no meta title, description or intro text.
- After: 1024 links 1, 33*; 14 links 1, 30*; no book has a category_id
  without the matching link (was 1). Sitemap and category caches dropped.
  The admin was moving catch-all books into روايات / رعب وغموض at the same
  time, so those counts rose by more than these two books.
- Live: the three category pages 200 at the same address and canonical,
  with the new name in the title and h1; the homepage menu shows "الصحة
  النفسية" and no old name. 1024 is on /تصنيف/رعب-وغموض (page 5) and
  روايات (page 16); 14 on /تصنيف/رومانسي (page 1) and no longer on novels.
  Breadcrumbs: روايات > رعب وغموض and روايات > رومانسي. Sitemap: 166
  categories incl. the three. laravel.log not written; queue empty (the 3
  failed jobs are August order e-mails refused by Gmail's daily limit).

# SEO row 13: category intro texts, first four (2026-12-18)
Report: 150-300 words for the 20 largest categories, starting with روايات,
فانتازيا, خيال ومغامرة and كتب دينية, in the existing editorial_content field.
Texts approved by the user; each names only books that are in the store and
in stock (checked on production), and claims come from the data (most
ordered = order_details, most searched = search_queries).
- [x] Page 1 only: page 2 onwards (indexed under its own canonical) shows
      just its books, so the text is not repeated across pages.
- [x] First paragraph above the books, the rest below them under «عن قسم
      ...»: 160 words at the top would push the books off a phone's first
      screen. All of it visible, nothing folded.
- [x] Meta description keeps the generated line (count, price, delivery,
      titles): today a filled intro replaces it with its first 155
      characters, as on أدب أسيوي (a one-sentence test text).
- [x] CollectionPage description = the first paragraph, page 1 only (where
      it is visible); an admin meta_description still wins.
- [x] Admin label says where the paragraphs show.
- [x] Production: save the four texts; clear the test sentence on أدب أسيوي.
## Review (local)
- Category::editorialParagraphs() (split on blank lines, trimmed, empties
  dropped) replaces the HTML accessor; BookController passes $intro (page 1
  only) to the view and to SchemaBuilder::forCategory; Blade escapes it.
- tests/Feature/CategoryIntroTest (4): order lead < books < «عن قسم» <
  paragraphs 2, 3 (CRLF and blank-with-space separators), markup escaped,
  CollectionPage description = lead, meta description generated; page 2: no
  intro, no description; one paragraph: no lower panel; blank intro: nothing;
  admin meta description wins. Unit: intro does not replace the generated
  description. On the old code 3 of the 4 feature tests and the unit test
  fail (the admin-override test already passed). Suite 56 unit + 10 feature.
- Dev DB: the four texts saved (روايات held a self-development placeholder).
  Headless Chrome, phone 390 px: no sideways scroll; lead 190 px tall above
  the subcategory and filter boxes (which come before the books on a phone
  anyway); the rest under the books with its heading. Desktop the same. The
  first-letter style keeps Arabic letters joined («كتب»).
## Deploy (2026-12-18, commit 2d1ea50, caches + php-fpm reload, no migration)
- Texts saved with Eloquent after checking slug, name and id and that the
  intro was empty: روايات 1, فانتازيا 99, خيال ومغامرة 32, كتب دينية 2 (5
  paragraphs each, 155-159 words). أدب أسيوي 401: the one-sentence test text
  ("الأدب الآسيوي هو الأدب الذي ينتجه الكتاب في آسيا", 2026-07-14) cleared.
  These four are now the only categories with an intro.
- Live: page 1 of each shows the first paragraph above the books and «عن قسم
  ...» with 4 paragraphs below them; CollectionPage description = the first
  paragraph; meta description still the generated line. ?page=2: no intro, no
  schema description. ?sort=newest (noindex) shows it. أدب أسيوي: generated
  meta again, no intro. Phone (390 px, live CSS): no sideways scroll, panels
  as local. laravel.log not written.

# SEO row 13: category intro texts, next eight (2026-12-18)
Data only, no code change: the page-1 intro from commit 2d1ea50. Texts
approved by the user: أدب عالمي 379, تطوير الذات 3, الصحة النفسية 44,
تطوير مهارات وتطوير الذات 45, رعب وغموض 33, رومانسي 30, إثارة نفسية 108,
جريمة وتشويق 31 (5 paragraphs each, 150-206 words).
- [x] Every «title» checked on production: an active, in-stock book in that
      category or its children, or a category/series name. One exception,
      kept as a series fact: «مئة وتسعة 109» (#1576) is not in إثارة نفسية.
- [x] Claims from the data (most ordered = order_details, most searched =
      search_queries) or from well-known facts about the book or author.
- [x] Books with 3+ copies preferred; the user was told which named books
      are down to 1-2 copies (edit the sentence in the admin when one sells
      out and is not restocked).
## Deploy (2026-12-18, tinker as www-data)
- Guard: 8 texts; slug, trimmed name and id match; intro empty; no CR.
  meta_description was null on all eight (printed before saving). Saved in one transaction with
  Eloquent; read back: 5 paragraphs each, text identical. 12 categories
  now have an intro.
- Live, all eight: lead above the books, «عن قسم ...» with 4 paragraphs
  below (order lead < grid < lower), all 5 paragraphs present in full;
  CollectionPage description = lead; meta description still the generated
  line. ?page=2: no intro, no schema description. laravel.log not written
  (164,966 lines, 2,520 production.ERROR before and after).
## Found, not fixed (the user's data)
- Duplicate products: «الجريمة والعقاب» #20 (0 copies) and #714, «البؤساء»
  #1223 (0) and #1346, «ينتهي معنا» (0) beside «IT ENDS WITH US» (Arabic
  edition); also الأمير, الغريب, فن الحرب, 1984 and some English titles.
- #1576 missing from إثارة نفسية and رعب وغموض, where volumes 1 and 2 are.
- Misfiled under أدب عالمي: أدب عربي holds Shafak, «كبرياء وهوى», «الشيخ
  والبحر», «عاصفة السيوف» and a self-help book; أدب يوناني «سبوتنيك
  الحبيبة»; أدب إنجليزي «البطء»; أدب ياباني a Korean novel.
- Typos: «كشف المغلاطات المنطقية»; «سٹوکھولم» in Urdu letters.
- Author variants: روبرت غرين/جرين, أنتوني هورويتز/هورويتس, أسامة
  المسلم/مسلم, توماس إريكسون/اريكسون.
- Agatha Christie (corrected in batch 3): her three English books are in
  stock since 2026-11-15 and "agatha christie" finds them; the 23 searches
  for «اجاثا كريستي» still find nothing (author name in Latin letters only).
## Next
- Batch 3: English/French categories, written in their own language.

# SEO row 13: category intro texts, English and French (2026-12-23)
English Books 9, Novels 10, Romance 376, Enemies To Lovers 378, Fantasy
100, Young Adult 130 in English; French 79 in French (5 paragraphs each,
200-276 words). Drama 112 skipped: 4 of its 36 books in stock. Next by
size: خيال علمي 93 (33 of 36 in stock), in Arabic.
- [x] Every “title” checked on production (in stock, in that category's
      tree), again on deploy day: no change. Two named books are at 2
      copies: «Divine Rivals» (Fantasy, Young Adult), «La mort heureuse».
- [x] Claims from the data (most ordered = order_details, searched =
      search_queries) or well-known facts about the book.
- [x] English or French intro marked lang="en"/"fr" dir="ltr": a text with
      no Arabic letters on a category under English Books or French
      (Category::introLanguage). Lower heading in that language ("About X";
      French: "À propos du rayon X", root "À propos de nos livres en
      français"). Arabic text in those trees stays right to left.
- [x] Accent bar on border-inline-start (left in an LTR box, still right
      in Arabic); LTR text not justified.
- [x] CollectionPage name of an English/French category = its name, not
      "كتب Romance".
- [x] The tree lookup moved from MetaBuilder to Category::languageTree().
## Review (local)
- Tests: unit CategoryIntroLanguageTest (tree from the root name, a
  format character in the name ignored; en/fr/null cases); feature
  CategoryIntroTest +3 (English child: lang/dir on both boxes, "About ..."
  heading, schema name; French child and French root headings; Arabic
  intro under English Books stays RTL) and the Arabic case now asserts no
  lang and the "كتب" schema name. Suite: 58 unit + 13 feature OK.
- Dev DB: the seven texts saved. Headless Chrome: English Books on a 390 px
  phone and French on desktop read left to right, bar on the left, no
  sideways scroll; روايات unchanged (bar right, justified).
## Deploy (2026-12-23, commit c6d2d8e, caches + php-fpm reload, no migration)
- Before the texts: روايات and رومانسي unchanged (no lang, «عن قسم»,
  "كتب" schema name); romance/french/english-books schema name plain.
- Texts saved by the guarded script (7 texts; slug, name, id; intro empty;
  one transaction); read back identical, lang en (fr for French). 19
  categories now have an intro.
- Live, all seven: both boxes lang/dir set, heading in the page's language,
  all 5 paragraphs, lead < grid < lower, CollectionPage name and
  description (= lead), meta description still the generated line;
  ?page=2: no intro. Phone (live CSS): no sideways scroll. laravel.log not
  written (164,966 lines, 2,520 production.ERROR).
## Found, not fixed (the user's data)
- Not in any genre category: 9 English Colleen Hoover and 12 English
  Freida McFadden books (9-10 copies each) are only under English Books.
- «The Hating Game» and «The Spanish Love Deception» (10 copies each) are
  not in Enemies To Lovers.
- Records: «IRON WIDOW» #261 has the ISBN of «Iron Flame»; «Fearful» #961
  is «Fearless»; #196 "Flehame" is "Elfhame".
- Misfiled: Young Adult holds Knockemout, «A Court of Silver Flames» and
  «Paper Princess»; Fantasy holds «Paper Princess», «Broken Prince» and
  «Dear Debbie».
- Duplicates: «Animal Farm» #1005 and #1241; Orwell and Colleen Hoover each
  have an Arabic and a Latin author record; «IT ENDS WITH US» #14 is the
  Arabic edition under an English title.
- Searched with no result: "soumaya naaman guessous" (14).
- The search log holds ~700 scanner probes (/etc/passwd 403 times): no
  results, but they skew the admin's search statistics.

# SEO row 13: category intro, خيال علمي (2026-12-23)
The 20th category: خيال علمي 93 (parent روايات), in Arabic, in place of
Drama. 5 paragraphs, 232 words. Most of its books are fantasy, so the text
introduces the science fiction and then says plainly that the section
shares many books with «فانتازيا» and «خيال ومغامرة».
- [x] Every «title» checked on production: in stock and in the category
      (الحصن الرقمي 10, حقيقة الخديعة 5, مينتو 5, مئة وتسعة 109 3, أبابيل 9,
      الزمهرير 10, دقات الشامو 10, أمواج أكما 9). Reference mentions:
      «أرض زيكولا» (the author's best known book), «متلازمة فريجولي» parts 1
      and 2 (in رعب وغموض, as the text says), «قواعد جارتين» as the series.
- [x] Premises checked: «مينتو» (a rented body; the author's turn from
      fantasy to science fiction) and «يوتوبيا» (2008, set in Egypt in 2023,
      a walled community of the rich, Germinal, hunting a human) on the web.
      A quote about «خوف» left out: not confirmed as the author's own words.
- [x] With the user's approval, «يوتوبيا» #823 (only in the catch-all كتب
      عربية) and the Arabic «1984» #5 (روايات كلاسيكية) were added to خيال
      علمي as an extra, non-primary category, so paragraph 4 names books on
      the page. Their category_id, breadcrumbs and canonical are unchanged.
## Done on production (2026-12-23, tinker as www-data, no code change)
- Guard: 1 text; slug, name, id; intro empty; no CR; books #5 and #823
  matched by title, author, active, in stock, not already in the category.
  One transaction: attach (is_primary false), save the intro,
  BookCache::forget(5, 823) after commit. Read back: 5 paragraphs, text
  identical; category 37 -> 39 books. 20 categories now have an intro.
- Live: lead above the books, «عن قسم خيال علمي» with 4 paragraphs below,
  all 5 present, CollectionPage description = lead, meta description still
  generated (now "39 كتابًا", names «1984»); pages 2-4 no intro. Both books
  on page 1; their own pages keep canonical and breadcrumb (روايات › روايات
  كلاسيكية; كتب عربية). laravel.log not written (164,966 lines, 2,520
  production.ERROR).
## Found, not fixed (the user's data)
- Not science fiction, filed here: «الأيام التي ستأتي» (Mélissa Da Costa,
  the shelf's best seller), «الأمير الصغير», «هيا نوقظ الشمس», «مستر
  مرسيدس», «قضية مخالب القط».
- The only Arabic series filed as science fiction, «الأبعاد المجهولة» 1-3, is
  out of stock.
- «مئة وتسعة 109» is at 3 copies; "109" was searched 52 times. Edit its
  sentence in the admin if it sells out and is not restocked.
## Next
- Row 13 done: the 20 largest categories have an intro. Next in the
  report: rows 14-17 (author and publisher bios first).

# SEO row 14: author bios, batch 1 (2026-12-24 to 12-28)
Row 14: biographies for the authors with 5 or more books (55 today). Of the
17 who had one: 11 Wikipedia extracts with no credit (Rowling 2,772 chars),
2 English publisher blurbs (McFadden, Hoover), 4 vague Arabic texts from
2025-06-27 (real titles, invented descriptions). 38 had none. Batch 1, eight
Arabic authors chosen by searches and stock, no merged spellings: نجيب محفوظ
423, أسامة المسلم 13, شهد قربان 366, مريم الحيسي 387, أدهم شرقاوي 352 (new);
عمرو عبد الحميد 16, أحمد آل حمدان 15, حسن أوريد 534 (one paragraph, 46-75
words; أسامة, عمرو and أحمد replaced).
- [x] Facts checked on the web (Akhbarona/Majalla for the May 2024 Rabat
      book fair signing; Al Jazeera for Aourid; El Watan for Abdelhamid;
      Abjjad for Al Hamdan and Qurban; Goodreads for Sharqawi; Diwan al Arab
      for «سيرة حمار»). مريم الحيسي: no reliable source, so only her books.
      A quote about «خوف» and «رواء مكة» left out: not confirmed.
- [x] Every «title» matches that author's books on production (checked
      12-24 and again 12-28: no change). No stock claims, so a sold-out book
      does not make a bio wrong. "Most searched"/"most ordered" from
      search_queries and order_details.
- [x] Author meta description stays the store line when a bio exists
      (MetaBuilder::forAuthor); admin meta_description still wins. The bio is
      on the page, in the book pages' "about the author" box and in the Person
      description. Before: a bio cut at ~155 chars (Camus's Wikipedia text,
      أسامة المسلم's ending at «من»).
## Review (local)
- MetaBuilderTest: a bio keeps the store line, an admin description wins.
  Suite: 58 unit + 13 feature OK. Dev server: أسامة المسلم and عمرو عبد
  الحميد pages give the store line, Person description = bio, bio box shown.
## Deploy (2026-12-28, commit 7af0344, caches + php-fpm reload, no migration)
- Live meta: أسامة المسلم, Camus, نجيب محفوظ all give the store line.
- Bios saved by the guarded script (8 texts; slug, name, id, canonical, active,
  no meta_description; old bio empty or the length seen on 12-24; one
  paragraph; one transaction). Old bios kept in the scratchpad output. Read
  back identical. 59 authors now have a bio.
- Live, all eight: page 200, bio box exact, meta the store line, Person
  description from the bio; one book page each shows the same bio.
  laravel.log 164,996 lines / 2,523 production.ERROR before and after (the 3
  since 12-23: a MySQL "gone away" on 12-25, two Telegram "message is not
  modified" on 12-28; none from this work).
## Found, not fixed (the user's data)
- Titles: «أولاد حاراتنا» #1078 should be «أولاد حارتنا»; «سٹوکھولم» #652 in
  Urdu letters (ستوكهولم).
- Series: «الياقوت» #1321 not linked to «005» as part 4; ملحمة الطين والنار
  has «جوّمانا» as v3 while the publisher's listing gives «السجيل» as part 3.
- Jeff Kinney #36 and جيف كيني #677 are two author records, not merged.
- Junk bios outside the 55: «الله» #3, رضا زيدان #2, عثمان عابد #17
  (same 2025-06-27 template).
## Next
- Batch 2 needs one fix first: a book page shows its own author row's bio,
  so the Arabic editions of merged authors (McFadden, Kafka, Martin, Dumas,
  Hoover, Orwell, Coelho) show no bio or a different one. Use the group
  root's bio there. Then replace the Wikipedia extracts and English blurbs.

# SEO row 14: merged authors' book pages show the main record's bio (2026-12-28)

Found on production: 9 alias rows have active books. A book page showed its
own row's bio, so the Arabic editions of McFadden (#626 -> #23) and Kafka
(#411 -> #140) showed none, and Hoover's Arabic books (#14, 353 chars) showed
another text than her English ones (#22, 477). In Coelho (#26 -> #511) and
Orwell (#5 -> #591) the bio is on the alias row only.

- [x] `Author::groupBiography()`: the root's bio, else the row's own. The book
  page eager-loads `primaryAuthor.canonical`; the about-the-author box uses it.
- [x] tests/Unit/AuthorBiographyTest.php (4 tests, unsaved models, no DB).
## Review (local)
- Unit 62 OK, Feature 13 OK. Dev server (local DB has no merges, so #14 was
  linked to #22 and #26 to #25, a root with no bio, then both put back to
  NULL): «It Ends with Us» shows #22's bio, «The Alchemist» keeps #26's own;
  unlinked, each book shows its own author's bio as before; a book whose
  author has no bio still shows the empty state.
## Deploy (2026-12-28, commit d175ea2, caches + php-fpm reload, no migration)
- Live, one book per alias group: McFadden, Kafka, Hoover show the root bio;
  Coelho and Orwell their own; Carnegie, Tolstoy, Martin, Dumas the empty
  state (no bio anywhere in the group). laravel.log 164,996 lines / 2,523
  production.ERROR before and after.

# SEO row 14: author bios, batch 2 (live 2026-12-28)

The 13 authors whose bio is a Wikipedia extract or an English blurb (Hoover's
gives her team's email address): McFadden #23, Hoover #22, Rowling #80 (2,772
chars), Kafka #140, Camus #106, Dostoevsky #12, Murakami #438, Musso #497,
Dan Brown #136, Sarah J. Maas #102, Ben Jelloun #493, Khawla Hamdi #422,
Manfaluti #20. All root rows, so the alias books show the same text.

- [x] Research (r14c.php: books, orders, searches, current bios), web checks
  for every fact; dropped what no source confirmed (Murakami's birthplace,
  the «Et après...» film, Ben Jelloun teaching philosophy, «الشاعر» from
  Cyrano).
- [x] Drafts (r14b2_drafts.txt), banned-phrase scan clean («سلس» hits are
  «سلسلة»), title check on production: all 13 rows match.
- [x] The user approves the texts
- [x] Guarded save: old bio lengths must still be 617, 477, 2772, 1397, 1420,
  292, 990, 732, 386, 157, 276, 630, 453; one transaction; BEFORE kept
- [x] Live check: author page bio box, store-line meta, Person description;
  one book page each (alias books for McFadden, Hoover, Kafka)

## Review (2026-12-28, saved on production, no code change)
- Guard passed for all 13 (slug, name, active, root, old length, no
  meta_description); one transaction; every AFTER text equals its draft
  (380 to 533 chars). The old texts are the BEFORE lines of
  r14b2_save_prod.out. Authors with a bio: 59.
- Live on alfokara.com: 13 author pages 200, bio box exact, meta still the
  store line, Person description taken from the new bio; the first book
  link of each shows the same text in «عن الكاتب».
- Alias books show the root's new bio: it-ends-with-us (#14 → #22),
  المستاجره (#626 → #23), رسائل-الي-ميلينيا (#411 → #140).
- laravel.log 165,023 lines / 2,524 production.ERROR before and after.

## Next
- Batch 3: authors with no bio. Write the roots, not the alias rows that
  hold the text today (Coelho #511, Orwell #591); merge Jeff Kinney #36 and
  #677 first. Out-of-stock authors last.
- Then the publisher descriptions (decide whether forPublisher's meta stays
  the store line, as forAuthor's does).

## Found, not fixed (the user's data)
- Person data: Kafka nationality «سيسليثانيا», Manfaluti «الدولة العثمانية»;
  Dostoevsky death_date 1881-01-28 is the Old Style date while his birth date
  is New Style (New Style death: 1881-02-09).
- Titles: «7 ans apés» #1067 (après); «La prof Freida McFadden» #1367 next to
  «La prof» #1177; «الجريمة والعقاب (جزئين)» twice, #20 (q0) and #714 (q5).
- Murakami: «تسوكورو تازاكي» #1210 publisher «دار الآدب الإسلامي»; one of his
  books is filed under «أدب يوناني»; #1209's description calls him an
  accountant (row 15).
- «IT ENDS WITH US» #14: language arabic, publisher Simon & Schuster.
- Out of stock with past orders: «يبدأ بنا» and «ينتهي معنا» (5 each), the
  Arabic Harry Potter books (#9: 4).

# SEO row 14: Jeff Kinney merge, author bios batch 3 (live 2027-01-01)

## Jeff Kinney merge (live 2026-12-28)
#677 «جيف كيني» (5 Arabic «مذكرات طالب» books) is now an alias of #36
«Jeff Kinney» (20 English books). #36 stays the root: older page, more books,
so fewer book links go through the alias 301. Neither row had a bio, image or
meta_description.
- [x] Guarded merge through AuthorController::linkCanonical (the admin path,
  which flattens and reindexes the group); sitemap cache cleared by hand,
  because the author merge does not clear it (the publisher merge does).
- [x] Meilisearch: #1452 has alias "Jeff Kinney", #54 has «جيف كيني»;
  «جيف كيني» now finds 25 books (5 before). Queue empty, no new failed jobs.
- [x] Live: /مؤلف/جيف-كيني 301 → /مؤلف/jeff-kinney; the root page shows
  «جيف كيني» as another name and all 25 books over 3 pages; sitemap lists
  only jeff-kinney. laravel.log 165,023 / 2,524 before and after.

## Batch 3 bios (13 roots, none had a bio; live 2027-01-01)
Kinney #36, Coelho #511 (alias #26 holds a Wikipedia text), Orwell #591
(alias #5 holds one), George R. R. Martin #674, Ana Huang #42, روبرت غرين
#25, حنان لاشين #414, أحمد خالد مصطفى #418, حسن الجندي #393, المسيري #629,
كونديرا #371, زافون #570, العتوم #409. Saving on the root makes every
spelling's books show the new text (groupBiography).
- [x] Research (r15c.php: books, orders, searches, alias bios), web checks
  for every fact; dropped what no source confirmed (Greene's degree and
  stroke, the 1993 prize's name, Hassan El Gendy's birth year and career,
  «أنا يوسف» and «رؤوس الشياطين» as Al-Atoum's, the series parts after
  «سقطرى»).
- [x] Drafts (r14b3_drafts.txt), banned-phrase scan clean («رحلة» is the
  title «رحلة الأحلام», «سلس» hits are «سلسلة»), title check on production:
  all 13 rows match, every "no book" is expected.
- [x] The user approves the texts (2027-01-01)
- [x] Guarded save: every bio must still be empty; one transaction
- [x] Live check: author pages, one book page each, alias books for Coelho
  (#26), Orwell (#5), Martin (#673), Kinney (#677), أحمد خالد مصطفى (#446)

## Review (2027-01-01, saved on production, no code change)
- Guard (r14b3_save_prod.php): all 13 rows active roots, slug and name as
  checked, bio NULL, no meta_description. BEFORE printed (all NULL), one
  transaction, every AFTER text equals its draft (426-582 chars). Authors
  with a bio: 72.
- Live (r14verify.py): all 13 author pages 200, bio box exact, meta still
  the store line, Person description from the bio (302-303 chars); one book
  page each, «عن الكاتب» exact.
- Alias books show the root's new bio: the-alchemist (#26→#511), 1984
  (#5→#591), لعبه-العروش-جزئين (#673→#674), مذكرات-طالب-الحظ-العاثر
  (#677→#36). #446 has no books, so nothing to show there.
- laravel.log 165,050 lines / 2,525 production.ERROR before and after. The
  one error since 2026-12-28 is a psysh HOME warning from a tinker run at
  22:56 without HOME=/tmp, not a site error.

## Next
- Batch 4 candidates: يوسف زيدان #499, Tahereh Mafi #48, Leïla Slimani #592,
  ميرنا المهدي #377, Dumas #772 (alias #604), فريد الأنصاري #350, أرسطو طاليس
  #612, منى سلامة #384, فاتن حمود #443, نجاح سلامة #379, عبد الوهاب السيد
  الرفاعي #630, Lucy Score #38, Chloe Walsh #50, Thomas Erikson #99.
  Out of stock, last: Garber #86, كواغوشي #491, Elle Kennedy #601, Rina Kent
  #39, Lauren Asher #63, Lauren Roberts #58.
- Then the publisher descriptions (59 with 5+ books).

## Found, not fixed
- Code: AuthorController::linkCanonical/unlinkCanonical do not forget
  PageController::SITEMAP_CACHE_KEY (AdminPublishingHouseController does).
- Descriptions for row 15: «33 استراتيجية للحرب» #671 describes a Saudi
  encyclopedia project; «نصف ميت» #696 describes Egyptian reading habits;
  the Ibn Ishaq trilogy #848/#849/#882 and «الجزار» #847 hold only a
  dedication or a tagline; «كتاب الضحك والنسيان» #857 has typos; the Wimpy
  Kid box set #1369 calls Greg "Greg Gregson".
- Titles: «ابتسم فانت ميت» #659 (فأنت); "DIARY of a WIMPY KID DIPER
  OVERLODE" #217 (Diper Överlöde).
- Series «مملكة البلاغة» #49 lists «سيروش» v6 and «أبادول» v7; Wikipedia has
  the series as five parts and Abadol as a character, so v6/v7 are unconfirmed.
- «موسوعة اليهود واليهودية والصهيونية 1/2» #1357: likely the two-volume
  abridged edition; the title could say so.

# SEO row 14: author bios batch 4 (live 2027-01-01)
13 roots, none has a bio or meta_description (r16f_b4.out): يوسف زيدان #499,
Tahereh Mafi #48, Leïla Slimani #592, ميرنا المهدي #377, ألكسندر دوماس #772
(alias #604 Alexandre Dumas, no bio), فريد الأنصاري #350, أرسطو طاليس #612,
منى سلامة #384, نجاح سلامة #379, عبد الوهاب السيد الرفاعي #630, Lucy Score
#38, Chloe Walsh #50, Thomas Erikson #99. Left out: فاتن حمود #443, because
no source says anything about her beyond one Goodreads listing.
- [x] Research (r16c.php: books, orders, searches), web checks for every
  fact. Dropped what no source confirmed: Ziedan's «الحصيد» Bahá'í/Druze
  plot, «أهل الحي» as his book, the year of «ظل الأفعى»; Slimani's parents'
  origins and Paris as the setting of «Chanson douce»; Mafi's regime name;
  the titles «غصون البندق», «بنسيون عجب هانم», «عناق برائحة الورق» (in our
  catalogue under منى سلامة, not tied to her online); «رجال ولا كأي رجال»
  as Al-Ansari's; «مخطوطات مدفونة» and «حكايات من العالم الآخر» as
  Al-Rifai's; that Al-Rifai is a psychiatrist (he is an engineer; the
  narrator of «حالات نادرة» is the psychiatrist); «قنبلة للاستخدام الشخصي»
  (Majalla spells it «قنبلة الاستخدام الشخصي»).
- [x] Drafts (r16b4_drafts.txt), banned-phrase scan clean (every hit is
  «سلسلة»), title check on production: all 13 rows match, every "no book"
  is a book we don't carry, a series name, a pen name or a subtitle.
  Order claim: «The Count of Monte Cristo» (English) 3 orders.
- [x] The user approves the texts
- [x] Guarded save: every bio must still be empty; one transaction
- [x] Live check: author pages, one book page each, a #604 book for Dumas

## Review (2027-01-01, saved on production, no code change)
- Guard (r16b4_save_prod.php): all 13 rows active roots, slug and name as
  checked, bio NULL, no meta_description. BEFORE printed (all NULL), one
  transaction, every AFTER text equals its draft (341-641 chars). Authors
  with a bio: 85.
- Live (r14verify.py): all 13 author pages 200, bio box exact, meta still
  the store line, Person description from the bio (303 chars); one book
  page each, «عن الكاتب» exact.
- Both Dumas books sit on the alias #604 and show the root's new bio:
  the-count-of-monte-cristo #1298, the-black-tulip #1619.
- laravel.log 165,050 lines / 2,525 production.ERROR before and after.
- The bios don't name the titles no source tied to these authors, but their
  book pages now show the bio: منى سلامة on «بنسيون عجب هانم» (the checked
  book page), «غصون البندق», «عناق برائحة الورق»; Al-Rifai on «مخطوطات
  مدفونة», «حكايات من العالم الآخر»; Al-Ansari on «رجال ولا كأي رجال». If
  any is another writer's, fix its author in the admin.

## Next
- Out of stock, last: Garber #86, كواغوشي #491, Elle Kennedy #601, Rina
  Kent #39, Lauren Asher #63, Lauren Roberts #58.
- Then the publisher descriptions (59 with 5+ books).

## Found, not fixed
- Titles: «ظل الأفعى صغير» #1212 (the novel is «ظل الأفعى»); «سفر العذاري»
  #1406 (العذارى); «الفطرة بعث التجديد المقبلة» #612 (the book is «الفطرية:
  بعثة التجديد المقبلة»); «لاراسيا» #636 lacks «أسطورة مندثرة»; «دمو أسرار
  الدجى» #642 (دمو: أسرار الدجى); «ادم تحت مجهر الانثى السوداء» #1580
  (hamzas).
- Descriptions for row 15: «أهل الحي» #1213 holds a bio of Ziedan, not the
  book; «Sexe et mensonges» #1245 starts with "Voici la réécriture :";
  «Chanson douce» #1264 has "Les parents la font confiance"; «حالات نادرة 7»
  #1487 writes as if the author were the psychiatrist; «غصون البندق» #651
  starts with markdown headings; «انتريستا» #641 opens with «يغوص القارئ»;
  فريد الأنصاري #588, #601, #603, #609, #612 have no description at all.
- Data: #119 THE DEAD GUY NEXT DOOR has the publisher "Riley Thorn" (the
  series name); #1250 carries the First edition's subtitle («Mieux cerner
  ses collègues et ses proches»), Pocket's is «Apprenez à communiquer avec
  ceux qui vous entourent»; three Lucy Score books are tagged Young Adult.

# SEO row 14: author bios batch 5 (live 2027-01-01)
The six out-of-stock authors, all roots with no bio or meta_description
(r17f_b5.out): Stephanie Garber #86, توشيكازو كواغوشي #491, Elle Kennedy
#601, Rina Kent #39, Lauren Asher #63, Lauren Roberts #58 (alias #828
لورين روبرتس). 57 books, none ever ordered, so no order claims. In stock:
#1288 The Deal q2, #91 and #98 (Lauren Asher) q10 each, #961 Fearful q3.
- [x] Research (r17c.php) and web checks. Dropped what the sources don't
  settle: Garber's birth year (Wikipedia gives 1987 and 1981), Rina Kent's
  home and nationality (London per Penguin, France and North Africa per
  FantasticFiction), Lauren Roberts's weeks on the NYT list (34 vs "nearly
  30"), Kawaguchi's Hon'ya Taishō nomination and sales (Wikipedia only), the
  Lakefront Billionaires book order (sources disagree).
- [x] Drafts (r17b5_drafts.txt), 609-662 chars, every sentence under 26
  words, banned-phrase scan clean (hits are «سلسلة» and «تختم»). Title check
  on production: all 6 rows OK; every "no book" is a series name or the
  «Off Campus» TV show.
- [x] The user approves the texts
- [x] Guarded save: every bio must still be empty; one transaction
- [x] Live check: author pages, one book page each, a #828 book if any

## Review (2027-01-01, saved on production, no code change)
- Guard (r17b5_save_prod.php): all 6 rows active roots, slug and name as
  checked, bio NULL, no meta_description. BEFORE printed (all NULL), one
  transaction, every AFTER text equals its draft (609-661 chars). Authors
  with a bio: 91.
- Live (r14verify.py): all 6 author pages 200, bio box exact, meta still
  the store line, Person description from the bio (302-303 chars); one book
  page each, «عن الكاتب» exact.
- The Arabic «بلا قوة» books sit on the alias #828 and show the root's new
  bio: بلا-قوه #1696, ثلاثيه-بلا-قوه-2-المتهوران #1698,
  ثلاثيه-بلا-قوه-3-القويه #1699.
- laravel.log 165,050 lines / 2,525 production.ERROR before and after.
- Row 14 authors done: 54 roots have 5+ books (56 before the merges), 53
  have a bio. The one left is فاتن حمود #443, no source to write from.

## Next
- Row 14 publishers: descriptions for the publishers with 5+ books (59 in
  the report; recount first, merges may have changed it).

## Found, not fixed
- Lauren Asher: #91 «LOVE RESHARED» is «Love Redesigned»; #91 and #98 (both
  q10) have no description; «Terms and Conditions» #260 is v1 and «Final
  Offer» #222 v2 (they are 2 and 3); four books have no publisher; three
  are tagged Young Adult.
- Elle Kennedy: #1288 «Off-Campus 1 :The Deal» and #1289 «The deal» are
  the same book; one book is tagged Littérature française.
- Rina Kent: publisher "Legacy of Gods" on #110 and "Paperback" on #892;
  two books tagged Young Adult.
- Lauren Roberts: #961 Fearful and #99 Powerful have no volume number;
  «ثلاثية بلا قوة 3 : القوية» #1699 describes Adena and Mak, the novella
  «Powerful», not book 3.
- Garber: «حكاية قلب محطم» #827 has no volume number; the English series is
  spelled "caraval triology".
- Row 15: most English descriptions for these six authors start with
  markdown ("# Caraval ## By Stephanie Garber", "**God of Malice by Rina
  Kent**"); «قبل أن تتلاشى ذاكرتك» #980 uses «نسيج روائي» and «أعماق».

# Dar Kitab (ketapstore.com) scraper (2026-12-28)

Found: ketapstore.com is the store of دار كتاب للنشر والتوزيع (Cairo), a custom
Laravel site with no JSON API. robots.txt is `Disallow:` (allows all). 336 books
on 17 listing pages (`/books?page=N`, 20 per page, newest first), product ids
103..462; every unlisted id in that range 404s, so the listing is the whole
catalogue. Product pages need their slug (`/product/134` 404s, `/product/134/x`
works). The page language is session-based (`/languageConvert/ar|en`); English
switches title and author to English, so the scraper sets Arabic first.
Fields: title (h1), author + translator (labelled h2 links), category
(breadcrumb), cover (img), description (div.description), price in EGP.
No ISBN, no page count. Production already has the publisher as
«دار كتاب للنشر والتوزيع» (#391), so that exact name goes in `edition`.

- [x] 1. `kt:scrape` command: listing walk → product pages, one Guzzle client with a cookie jar, --dry-run/--limit/--delay, upsert on dedup_key `kt:{id}`
- [x] 2. Controller: allow `source=kt`, filter, exclude from almouggar, sourceOf()
- [x] 3. Blade: source dropdown option + relax the quality filter for kt (max score is 6: no ISBN, no price)
- [x] 4. ImportCatalogueReference: add `kt:` to SCRAPED_SOURCES
- [x] 5. CSP img-src += https://ketapstore.com
- [x] 6. Verify: dry-run, real run into the local DB, check rows, the dashboard list JSON, and a cover through ImageService::downloadFromUrl()

## Review (2026-12-28, Dar Kitab scrape, local only)
Full run: 336 books, 0 failures, about 3 minutes at 400 ms between requests.
A second run updated the same 336 rows (upsert on dedup_key, no duplicates).
Local catalogue_reference now holds 336 `kt:` rows: 295 Arabic, 41 English.
314 score 6, 22 score 5 (18 have no named author). 104 name a translator,
which has no column, so it is counted and dropped.
Parser fixes the first runs exposed:
- `<br>` inside a paragraph ran sentences together ("دليل.في"); now a line break.
- 18 books link to a placeholder author called "...." → stored null.
- boxed sets carry "." or their own title as a description → stored null (8 rows).
- «1984» exists in Arabic (#150) and English (#311); a title with no letters
  now takes its language from the description.
Verified through the real code paths:
- dashboard list with source=kt: 336 (0 at the default quality 7, which is
  why the JS relaxes it); english filter 41; almouggar still exactly 81,782.
- "find this book" labels these rows `kt`.
- catalogue:import guard lists "Dar Kitab kt:… 336" and refuses (tested
  against an empty dump file, so nothing could be dropped).
- CSP img-src from the middleware includes https://ketapstore.com; the
  rendered dashboard has the dropdown option and the relaxed-quality list.
- ImageService::downloadFromUrl() on a kt cover wrote main 400x548, thumb and
  large webp; the three test files were deleted afterwards.
Data notes: four titles are listed more than once by the site itself
(«جرائم لم تحل» ×4 with different covers, «1984», «DRACULA», «daddy long legs»).
approve() rejects a duplicate title unless forced, so no double import.
Production sells 5 books of this publisher (#391) today.
NOT committed, NOT deployed. Deploy = commit the 6 files, pull + config/route/
view:cache on the VPS, then `runuser -u www-data -- php artisan kt:scrape`
there (336 rows is small enough to scrape on the server; no row transfer).
## Deploy (2026-12-28, commit 3044ce4, caches + php-fpm reload, no migration)
- Server pulled 38bfa4e (docs) + 3044ce4; config/route/view:cache as www-data;
  `kt:scrape` registered, route:list loads, nothing root-owned in storage or
  bootstrap/cache.
- Scraped ON the VPS (no row transfer): dry run of 2 first, then the full run,
  exit 0. catalogue_reference 221,560 → 221,896: 336 `kt:` rows, 336 distinct
  keys, 295 Arabic / 41 English, 8 without a description, 18 without an author,
  0 without a cover, one edition «دار كتاب للنشر والتوزيع».
- Dashboard via the controller: source=kt 336; almouggar still 81,782, equal to
  the rows with no source prefix; "find" labels the rows `kt`.
- ImageService::downloadFromUrl() on the server wrote main 400x548 + thumb +
  large webp as www-data; the three test files were deleted.
- Live CSP img-src on alfokara.com includes https://ketapstore.com.
- laravel.log 165,023 lines / 2,524 production.ERROR before and after.
- Re-run any time with `runuser -u www-data -- php artisan kt:scrape`: a full
  pass that updates the same rows.

# Admin: «أبلغني عند التوفر» requests (2026-12-28)
Customers' back-in-stock requests (`stock_notifications`) had no admin screen.
Plan: page + dashboard panel, counts + who asked, inline restock, and a "send
now" button for books back in stock whose waiters were never notified (book #1
locally: qty 4, request pending).
- [x] StockNotification::scopePending
- [x] DashboardReportService::requestedBooksQuery (Book joinSub, soft deletes respected)
- [x] BookAdminService::notifyStockSubscribers → public (no wishlist re-notify)
- [x] AdminStockRequestController (index + notify) + 2 routes, no closures
- [x] updateStock JSON carries `waiting`
- [x] shared public/js/admin-stock-editor.js + public/css/admin-stock-editor.css; dashboard uses it
- [x] stock_requests.blade.php page; dashboard «الأكثر طلباً» panel; sidebar item + badge
- [x] tests/js/admin-stock-editor.test.js
- [x] verify: lint, route:cache, query results, kernel render, notify (Mail::fake), updateStock, npm run test:js
## Review (2026-12-28, stock requests, local only)
- Page `/admin/stock-requests` (sidebar «طلبات التوفر», badge = books waiting)
  + dashboard «الكتب الأكثر طلباً» panel (top 5, links to the page).
- End-to-end through the HTTP kernel as admin #9 (CSRF bypassed, mail faked):
  pending view lists books 1, 6, 8; #1 (qty 4) flagged «متوفر — لم يُشعَروا»
  with the send-now button, #8 out of stock with it hidden; notified view lists
  9 and 48, read-only; `?status=bogus` rejected; dashboard 200 with the panel
  and the shared editor.
- Send now on #1 (transaction, rolled back): 1 StockAvailableMail, notified_at
  set, waiting 0. #8 (qty 0) → 422, unknown id → 404.
- updateStock #8 0 → 1: mail sent, reply `waiting: 0`; #1 4 → 4: `waiting: 1`
  (confirms the restock path can't reach those, hence the button). Restored
  #8 qty, its request and the in-app notices; final state = starting state.
- Inline editor moved to public/js/admin-stock-editor.js + css/admin-stock-editor.css
  (new file, not dashboard.css: that link has no version, so a cached copy
  would miss the moved rules). tests/js/admin-stock-editor.test.js: 25 checks;
  mutations (fetch captured at init, stepper floor removed) both fail it.
  `npm run test:js`: 214 passed.
- Laravel 8 has no `pagination::bootstrap-5` view (500 on first render) →
  bootstrap-4, like the other admin pages.
NOT committed, NOT deployed. Deploy = pull + config/route/view:cache as
www-data, restart php8.2-fpm, `route:list | grep stock-requests`. No migration.
