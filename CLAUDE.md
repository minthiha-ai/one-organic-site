# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Layout

Monorepo, two independently deployed halves (see `README.md` for status and deploy history):

- `backend/` — Laravel 13 (PHP 8.3) + Filament v3 admin at `/admin` + REST API under `/api`. Sanctum bearer-token auth (not cookies). SQLite locally, MySQL in production.
- `frontend/` — React 19 + Vite storefront, plain JS (no TypeScript), prerendered to static HTML and hydrated. Deployed on Vercel with Root Directory `frontend`.

## Commands

Backend (`cd backend`; locally served by Laravel Herd at `http://one-organic-backend.test`):

```bash
composer install && php artisan migrate --seed   # CatalogSeeder loads the catalog
composer dev                                     # php artisan dev: serve + queue:listen + pail + backend Vite (not the storefront; Herd already serves the app)
composer test                                    # clears config, runs php artisan test
php artisan test --filter=ShopeeAdminAndApiTest  # single test class/method
php artisan shopee:import                        # dry run; add --commit to write
vendor/bin/pint                                  # code style
```

Tests use in-memory SQLite and fake service credentials (see `phpunit.xml`), so they must pass without a local `.env` beyond `APP_KEY`.

Frontend (`cd frontend`; needs Node ^20.19 or >=22.12, `cp .env.example .env` first):

```bash
npm run dev            # Vite on :5173
npm run build          # client build -> SSR build -> prerender (all three steps)
npm run lint           # oxlint
npm run sync:rewrites  # regenerate vercel.json rewrites after products/variants change
npm run icons -- <tabler-icon-name>   # add an icon to src/assets/icons.json
```

There is no frontend test suite.

## Architecture

### Backend

- `Http/Controllers/Api/*` → `Http/Requests/*` (validation) → `Http/Resources/*` (JSON shape). Public catalog GETs go through `PublicCatalogCache` middleware (CDN `s-maxage=300`), so admin price/stock edits can take ~5 min to appear.
- **On-site selling is dormant**: since 26.09.29 product pages link to Shopee (`shopee_url`) instead of adding to a cart. The cart, checkout, payment and shipping code below is kept. The order and payment-creation routes answer 403 unless `CHECKOUT_ENABLED=true` (`config/shop.php`; on in `phpunit.xml`).
- **Checkout** (`CheckoutController`): client sends only `{product_variant_id, quantity}`; prices are looked up server-side, variant rows are `lockForUpdate`d, and orders/order items **snapshot** customer, address, product and price data rather than referencing live rows.
- **Payments** (Xendit, Sessions/Components API — not the classic API; `XenditClient`): a `payments` table is separate from `orders` because attempts can be retried. Three paths confirm a payment — browser `session-complete`, webhook (`POST /api/webhooks/xendit`), and the scheduled `payments:reconcile` — and all funnel through the idempotent `PaymentStatusUpdater` (also handles refunds and stock restore). Keep that single entry point.
- **Shipping**: `ShippingQuoteService` / `ShippingBookingService` / `ShippopClient` (Shippop webhook updates orders); rates in `shipping_rates`, config in `config/shipping.php`. Variants carry weight/dimensions.
- **Shopee data**: `shopee:import` copies `database/data/shopee_catalog_*.json` onto products/variants (only "primary" listings, never blanks existing values, idempotent). The rules are documented in the command's docblock — read it before changing import behavior. Shopee fields are exposed in Filament (`ProductResource`) and the public API resources.
- Scheduler (`routes/console.php`) needs a cron running `php artisan schedule:run` in production. Production cron also runs `queue:work --stop-when-empty` every 16 minutes (`QUEUE_CONNECTION=database`), so queued mail and image conversions are delayed until then.
- Deploys: the backend runs on Bluehost cPanel (`api.one-organic.com`). **Pushing to `master` deploys the backend (including migrations) once CI passes**: `.github/workflows/ci.yml` runs the backend tests and frontend lint, then fast-forwards the `production` branch, and a cPanel cron job runs `bin/deploy.sh`, which pulls `production`. Never commit to `production` directly. The script runs composer only when `composer.json`/`composer.lock` changed, records the deployed commit in `~/deploy.last-deployed`, and retries a failed deploy on the next tick. This is the only deploy path: Bluehost has blocked inbound SSH from GitHub Actions, so CI cannot connect to the server.

### Frontend

- `src/lib/api.js` is the fetch wrapper (`VITE_API_URL`, bearer token from `localStorage`, throws `ApiError`). `CartContext` and `AuthContext` persist to `localStorage`; the cart never holds trusted prices.
- **Prerendering**: `scripts/prerender.mjs` renders indexable pages (home, `/shop`, `/contact`, legal, every product and variant) using `src/entry-server.jsx`. The client build fetches the live catalog into `src/data/homepageProducts.json` (snapshot used before the API responds). Pages in `src/pages` that are client-only are lazy-loaded.
- **Routing on Vercel has no catch-all** — unknown URLs return a real 404 (`dist/404.html`). Consequences:
  - Adding a route to `src/App.jsx` requires adding its path to `CLIENT_ONLY_PATHS` or `STATIC_PATHS` in `scripts/prerender-routes.mjs`, then `npm run sync:rewrites`; `npm run build` fails otherwise.
  - Adding/removing a product or variant in the admin requires `npm run sync:rewrites` and committing `vercel.json` (stale rewrites degrade to the client-only shell, never 404).
- `/catalog-api/*` and `/catalog-storage/*` are proxied to the API host and edge-cached; `.github/workflows/warm-cache.yml` + `api/warm.js` warm them after each production deploy.
- Styling: CSS custom properties in `src/theme.css` + inline style objects; fonts are self-hosted, icons are inline SVG via `<Icon name>`. Homepage marketing sections (`/`, `/v2`) still read static `src/data/products.js`; Shop/Product/Cart/Checkout/Account use the API.
- Local card-payment testing needs HTTPS tunnels (ngrok) for both frontend and backend — see README "Payments (Xendit)".
