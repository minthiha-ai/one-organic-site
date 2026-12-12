# One Organic — Platform

Production website for One Organic (Thailand) Co., Ltd. Monorepo with two independently deployable halves.

```
one-organic-platform/
├── backend/     Laravel + Filament — REST API and admin dashboard
├── frontend/    React (Vite) — storefront, wired to the backend API
└── README.md
```

## Backend (`backend/`)

Laravel API + Filament admin panel (products, categories, orders, customers). Served locally via [Laravel Herd](https://herd.laravel.com/). See [backend/README.md](backend/README.md).

## Frontend (`frontend/`)

React + Vite storefront, prerendered to static HTML. Shop, product, cart, checkout and account pages use the API; the `/` and `/v2` marketing sections still read static data in `src/data/products.js`. See [frontend/README.md](frontend/README.md).

Deployed on Vercel with **Root Directory** set to `frontend` (project settings, since this repo moved to a monorepo layout — see note below if reconnecting).

## Status

_As of 2026-12-12. "Live" means checked against the public site or API that day; anything else says how it is known. Operations status: `../../01-One-Organic-Ops/Status_26.12.12.md`._

**Live**

- **Domain:** `https://one-organic.com` serves this React storefront, not the old Wix site. `www` redirects to it.
- **Hosting:** frontend on Vercel (for now); backend (Laravel 13 + Filament v3, `/admin`) on Bluehost cPanel at `api.one-organic.com`, deployed by cron from `production` after CI passes (see Backend CI/CD).
- **Prerendering:** home, shop, contact, legal and product pages are served as static HTML; unknown URLs return a real 404.
- **Shopee import:** the production catalog carries the imported Shopee data (brand, listing links). Live retail prices: oil ฿180 / ฿390 / ฿650, syrup ฿290, soaps ฿150 and ฿180.
- **GA4:** loads on the live site after cookie consent, with an admin Analytics page.
- **Selling is on Shopee:** product pages show **Buy on Shopee**; there is no add-to-cart on the site (since 26.09.29).
- **Product photo gallery:** Shopee photos imported on the server and showing on product pages.
- **Also live:** customer accounts, admin sales dashboard, contact form (to `hello@one-organic.com` by default).

**Dormant (code and API kept, not offered to buyers)**

- Cart, checkout, Xendit card / PromptPay payments and SHIPPOP shipping. Xendit was verified in its sandbox only; live keys and KYC are not confirmed. The order and payment-creation API routes answer 403 unless `CHECKOUT_ENABLED=true` in the server's `.env` (then `php artisan optimize`).

**Server cron**

- Deploy every 17 minutes, queue worker every 16 (emails and photo resizing wait for it), `schedule:run` every 24. With that last one `payments:reconcile` runs only hourly.

**Open**

- `/` and `/v2` homepage marketing sections still use static data; no final pick between the two.
- Privacy policy needs PDPA / legal review (GA4 is already on).

## Vercel note

This repo was restructured from a single-app layout (frontend files at repo root) into this monorepo (frontend files under `frontend/`). The existing Vercel project is linked to this repo — its **Root Directory** setting needs to be `frontend` for deploys to keep working. Set via Vercel dashboard → Project Settings → General → Root Directory.

## Backend CI/CD

**CI on GitHub, deploy by cron.** `.github/workflows/ci.yml` runs on every push to `master` and every pull request: backend tests (PHP 8.3) and frontend lint. When both pass on `master`, it fast-forwards the `production` branch to that commit. The server pulls `production`, so a failing commit is not deployed. The frontend is separate: Vercel builds it from `master` whether or not CI passes.

GitHub cannot connect to the server: Bluehost blocks inbound SSH from GitHub Actions' runner IPs (first seen 2026-09-17: connections reset during the key exchange, before authentication). The workflow therefore needs no server credentials.

- **Nothing deployed?** Check the CI run for that commit on the Actions tab, then `~/deploy.log` on the server.
- **CI passed but `production` did not move:** run `git push origin <sha>:refs/heads/production` from your machine. GitHub can refuse the workflow's own token when the commit changes a workflow file.
- **CI itself is broken and a fix must go out:** run `git pull origin master` in the server's repo; the next cron run deploys it.

`backend/bin/deploy.sh`, run every few minutes by a Bluehost cron job (`cPanel → Cron Jobs`). It `git pull`s from GitHub itself — outbound only, using the server's own existing `~/.ssh/github_deploy_key` — and deploys whenever `HEAD` differs from the last commit that deployed *successfully* (recorded in `~/deploy.last-deployed`, written only after every step finishes). So a deploy that fails part-way is retried on the next run rather than skipped; before 26.11.19 it only compared `HEAD` before and after the pull, and a failure after the pull was silently never retried. A lockfile (`~/deploy.lock`) prevents overlapping runs. Deploy history lives in whatever log file the cron entry redirects to (e.g. `~/deploy.log`). Nothing notifies you if a deploy fails, so check the log.

The server uses one SSH key for this: **`~/.ssh/github_deploy_key`** (lives only on the Bluehost server, configured in its `~/.ssh/config` for `Host github.com`), a read-only GitHub deploy key that lets it `git pull` this private repo non-interactively. The server's `origin` remote is SSH for this reason. If it is ever compromised, revoke that key alone.

`bin/deploy.sh` steps, in order: `git pull --ff-only origin production` → `composer install --no-dev --optimize-autoloader` (only when `composer.json`/`composer.lock` changed; the script looks for composer in `PATH`, `/opt/cpanel/composer/bin`, `~/bin` and `~/composer.phar`, and stops with an error if it is needed but missing) → `php artisan migrate --force` → `php artisan filament:clear-cached-components` → `php artisan optimize`. Because config is cached, a later `.env` edit needs `php artisan optimize` again. The deployed commit is recorded in `~/deploy.last-deployed` only after every step succeeds, so a failed deploy is retried on the next tick.

## Payments (Xendit)

Card and PromptPay QR, both built against Xendit's Sessions/Components API (`app/Services/XenditClient.php`) rather than their classic API — this account's keys reject the classic tokenization flow outright, confirmed by calling it directly and bypassing all app code. Cards use `xendit-components-web` (npm) to mount Xendit's own hosted card fields client-side; PromptPay renders a QR client-side from the raw `qr_string` Xendit returns (via the `qrcode` npm package).

A `payments` table tracks each attempt (`app/Models/Payment.php`) separately from `orders`, since either method can be retried after expiry. Three things confirm a payment, in order of preference: the customer's browser event (`session-complete`), Xendit's webhook (`POST /api/webhooks/xendit`, verified via `x-callback-token`), and a scheduled reconciliation command (`payments:reconcile`, needs a Bluehost cron entry for `php artisan schedule:run` to actually fire) that re-checks anything still `pending` past its own expiry directly against Xendit, in case the webhook never arrived. All three funnel through the same idempotent `app/Services/PaymentStatusUpdater.php`, so whichever one lands first wins and the others are safe no-ops.

**Local testing needs an HTTPS tunnel** — Xendit's card Components reject `http://localhost` outright. Run `ngrok http 5173` (frontend) and `ngrok http 8001` (backend, since an HTTPS page can't call a plain-HTTP API), then set `FRONTEND_URL` and `VITE_API_URL`/`CORS_ALLOWED_ORIGINS` to the tunnel URLs. `vite.config.js` already has `server.allowedHosts: true` for this.
