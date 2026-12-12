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
- **Hosting:** frontend on Vercel (for now); backend (Laravel 12 + Filament v3, `/admin`) on Bluehost cPanel at `api.one-organic.com`, deployed by cron from `master` (see Backend CI/CD).
- **Prerendering:** home, shop, contact, legal and product pages are served as static HTML; unknown URLs return a real 404.
- **Shopee import:** the production catalog carries the imported Shopee data (brand, listing links). Live retail prices: oil ฿180 / ฿390 / ฿650, syrup ฿290, soaps ฿150 and ฿180.
- **GA4:** loads on the live site after cookie consent, with an admin Analytics page.
- **Shop features:** guest checkout with server-side pricing and stock locking, customer accounts, saved addresses, order history, admin sales dashboard, contact form (to `hello@one-organic.com` by default).

**Merged into `master`, not live yet**

- Product photo gallery. After the backend deploys, run `php artisan shopee:import-photos --commit` on the server, then redeploy the frontend.
- GA4 fix: each landing page is currently counted twice.

**Unconfirmed**

- **Xendit:** card and PromptPay are built and were verified in Xendit's sandbox (see **Payments (Xendit)**). Whether production uses live keys, and whether Xendit KYC has cleared, is not confirmed.
- **Production cron for `php artisan schedule:run`** (runs `payments:reconcile`): not checked.
- **SHIPPOP** shipping: code exists; production credentials and fees not checked.

**Open**

- `/` and `/v2` homepage marketing sections still use static data; no final pick between the two.
- Privacy policy needs PDPA / legal review (GA4 is already on).

## Vercel note

This repo was restructured from a single-app layout (frontend files at repo root) into this monorepo (frontend files under `frontend/`). The existing Vercel project is linked to this repo — its **Root Directory** setting needs to be `frontend` for deploys to keep working. Set via Vercel dashboard → Project Settings → General → Root Directory.

## Backend CI/CD

**Current status (2026-09-17): deploys are pull-based via cron, not push-triggered.** Bluehost is blocking inbound SSH from GitHub Actions' runner IPs at the network edge — connections reset during the SSH key exchange itself, before authentication is even attempted. Confirmed it isn't cPanel's own IP Blocker (empty) and CSF isn't exposed on this shared-hosting plan, so it's happening upstream of anything visible in cPanel. Open with Bluehost support; unresolved as of this writing.

**Routine deploys:** `backend/bin/deploy.sh`, run every few minutes by a Bluehost cron job (`cPanel → Cron Jobs`). It `git pull`s from GitHub itself — outbound only, using the server's own existing `~/.ssh/github_deploy_key` — and deploys whenever `HEAD` differs from the last commit that deployed *successfully* (recorded in `~/deploy.last-deployed`, written only after every step finishes). So a deploy that fails part-way is retried on the next run rather than skipped; before 26.11.19 it only compared `HEAD` before and after the pull, and a failure after the pull was silently never retried. A lockfile (`~/deploy.lock`) prevents overlapping runs. Deploy history lives in whatever log file the cron entry redirects to (e.g. `~/deploy.log`) — there's no more per-push GitHub Actions run to check, so nothing pings you if a deploy fails; check the log directly.

**Manual/fallback deploy:** `.github/workflows/deploy-backend.yml` still exists but is `workflow_dispatch`-only now (no more auto-trigger on push, since it can't reach the server). Trigger it by hand from the Actions tab — useful once the firewall issue clears, or to force an inbound-SSH deploy attempt without waiting for cron.

Two separate, narrowly-scoped SSH keys, deliberately kept apart from any personal key:

- **`BLUEHOST_DEPLOY_KEY`** (GitHub Actions secret) — lets the manual workflow SSH *into* Bluehost as `iyzcoomy@box2414.bluehost.com`. Uses the runner's native OpenSSH client via `webfactory/ssh-agent`, not `appleboy/ssh-action` — that action's bundled Go SSH client doesn't share a key-exchange algorithm with Bluehost's sshd. This is the direction currently blocked.
- **`~/.ssh/github_deploy_key`** (lives only on the Bluehost server, configured in the server's `~/.ssh/config` for `Host github.com`) — a read-only GitHub deploy key that lets the server itself `git pull` from this private repo over SSH non-interactively (the repo's `origin` remote on the server is SSH, not HTTPS, for this reason). This is the direction both deploy paths actually rely on now, and it isn't affected by the inbound block.

If either key is ever compromised, only that one narrow capability needs revoking — not a personal credential.

`bin/deploy.sh` steps, in order: `git pull origin master` → `composer install --no-dev --optimize-autoloader` (only when `composer.json`/`composer.lock` changed; the script looks for composer in `PATH`, `/opt/cpanel/composer/bin`, `~/bin` and `~/composer.phar`, and stops with an error if it is needed but missing) → `php artisan migrate --force` → `php artisan filament:clear-cached-components` → `php artisan optimize`. Because config is cached, a later `.env` edit needs `php artisan optimize` again. The deployed commit is recorded in `~/deploy.last-deployed` only after every step succeeds, so a failed deploy is retried on the next tick. The manual workflow differs: it always runs composer and ends with `optimize:clear`.

## Payments (Xendit)

Card and PromptPay QR, both built against Xendit's Sessions/Components API (`app/Services/XenditClient.php`) rather than their classic API — this account's keys reject the classic tokenization flow outright, confirmed by calling it directly and bypassing all app code. Cards use `xendit-components-web` (npm) to mount Xendit's own hosted card fields client-side; PromptPay renders a QR client-side from the raw `qr_string` Xendit returns (via the `qrcode` npm package).

A `payments` table tracks each attempt (`app/Models/Payment.php`) separately from `orders`, since either method can be retried after expiry. Three things confirm a payment, in order of preference: the customer's browser event (`session-complete`), Xendit's webhook (`POST /api/webhooks/xendit`, verified via `x-callback-token`), and a scheduled reconciliation command (`payments:reconcile`, needs a Bluehost cron entry for `php artisan schedule:run` to actually fire) that re-checks anything still `pending` past its own expiry directly against Xendit, in case the webhook never arrived. All three funnel through the same idempotent `app/Services/PaymentStatusUpdater.php`, so whichever one lands first wins and the others are safe no-ops.

**Local testing needs an HTTPS tunnel** — Xendit's card Components reject `http://localhost` outright. Run `ngrok http 5173` (frontend) and `ngrok http 8001` (backend, since an HTTPS page can't call a plain-HTTP API), then set `FRONTEND_URL` and `VITE_API_URL`/`CORS_ALLOWED_ORIGINS` to the tunnel URLs. `vite.config.js` already has `server.allowedHosts: true` for this.
