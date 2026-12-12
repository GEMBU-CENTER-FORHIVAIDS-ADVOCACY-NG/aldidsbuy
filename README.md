# AldidsBuy — Supermarket Management System

Multi-shop supermarket management: inventory with an append-only stock ledger,
customer wallets & credit sales, an offline/admin POS, suppliers & payables,
reports, barcode labels, SMS/WhatsApp messaging hooks, and multi-currency support.

**Stack:** Laravel 13 · official **React starter kit** foundation ([laravel/react-starter-kit](https://laravel.com/php/docs/starter-kits#react): Inertia 3, React 19, TypeScript, Tailwind 4, shadcn/ui components, **Fortify** auth incl. 2FA/passkeys/email verification, **Wayfinder** typed routes) · MySQL (dev) / SQLite (tests) · PHPUnit · Pint · ESLint + Prettier

> The repo started as a bare Laravel skeleton, so the starter kit was adopted onto it:
> its Fortify actions/provider, account-settings screens, auth layout/pages, sidebar
> layout shell (customized with our shop switcher + permission-filtered nav), typed
> routes, and TypeScript project structure (`resources/js/{components,hooks,layouts,lib,pages,types}`).
> Deliberate deviations, documented in code: standard Vite instead of the kit's
> vite-plus wrapper, Inertia SSR disabled by default (enable with
> `INERTIA_SSR_ENABLED=true`), ESLint/Prettier instead of `vp check`, and our own
> per-shop tenancy instead of the kit's optional team-URL scoping. Domain pages are
> TypeScript (`any`-typed props) rather than fully modeled.

## Settled decisions (see `config/shop.php`)

| Area | Decision |
|---|---|
| Team = Shop | Each `teams` row is one branch; tenant column is `shop_id`, enforced by the `BelongsToShop` global scope |
| Money | Integer minor units (kobo) everywhere — never floats. `App\Support\Money` for formatting/hal-up integer math |
| Tax | VAT **inclusive** by default, 7.5% (750 bps), per-shop override (`tax_inclusive`, per-product `tax_rate_bps`) |
| Negative stock | **Blocked** by default, per-shop override |
| Customers | **Per shop**; one wallet per customer+shop. Negative balance (to `-credit_limit`) = owes; positive = prepaid |
| Currency | Base currency per shop (default NGN); foreign-currency columns + `exchange_rates` exist from day one (Phase 8.4) |
| Roles | Owner / Manager / Cashier / Stock Keeper, scoped per shop (simple membership system, permission matrix in `config/shop.php`) |
| Ledgers | `stock_movements` & `wallet_transactions` are append-only; balances reconcile to them (`php artisan shop:verify-balances`) |

## Architecture highlights

- `App\Services\StockService` — the *only* way stock changes (transaction + row lock + negative-stock policy + weighted-average cost).
- `App\Services\WalletService` — `topUp / debitForSale / repay / refund / reverse` with credit-limit enforcement.
- `App\Services\SaleService` — checkout in one transaction: price/tax snapshots → stock deduction → split payments (cash/card/transfer/wallet/credit, incl. foreign currency) → wallet → gap-free per-shop invoice number. Idempotency keys, hold/resume, void & returns reverse stock + wallet.
- `App\Services\PurchaseService` / `PayableService` — PO receiving raises supplier bills; payments allocate oldest-first; credit notes for purchase returns.
- `App\Services\MessageService` behind a `MessageChannel` interface (default log provider; swap the binding for Termii/Twilio/WhatsApp). Opt-outs + daily caps always respected.
- Tenant isolation everywhere: global scope + `shop_id`-scoped unique indexes + controller shop checks; covered by tests.

## Running it

Prerequisites: PHP 8.5, Composer, Node 20+, and a MySQL database (the project is
configured for [lerd](https://github.com/gehrisandro/lerd) — see `.lerd.yaml`).

```bash
cp .env.example .env        # point DB_* at your MySQL
composer install
npm install
php artisan key:generate
php artisan migrate --seed  # demo data: demo@aldidsbuy.test / password, 2 shops, 250 products
npm run build
composer run dev            # or: php artisan serve + npm run dev for HMR
```

Then log in at `/login` with the demo account and open the POS.

Scheduled jobs (`routes/console.php`): nightly `shop:verify-balances`,
`shop:refresh-overdue-bills`, weekday `shop:remind-debtors`, daily
`shop:update-exchange-rates` (needs `EXCHANGE_RATE_API_URL`).

## Tests & quality

```bash
php artisan test                       # PHPUnit, SQLite in-memory (48 tests)
php vendor/bin/pint --test             # PHP style
npm run lint && npm run format         # ESLint + Prettier
npm run types:check                    # tsc --noEmit (after a build, which generates Wayfinder routes)
npm run build
```

CI lives in `.github/workflows/tests.yml`.

## Accessibility

Desktop and mobile/tablet layouts were audited in the browser across all pages (POS tested at phone/tablet widths via its responsive grid, sidebar collapses to a sheet). Applied: skip-to-content link, visible brass focus rings, dialog `role`/`aria-modal` + labelled close buttons, icon-only buttons labelled, product/logo imagery alt text, and muted text tokens darkened for contrast on paper/dark surfaces. This is an in-house pass, not a certified WCAG audit.

## Known limitations / next steps (honest list)

- **POS receipts** print via browser print CSS (58/80mm/A4) with an ESC/POS path over WebUSB/Web Serial (cash-drawer kick included) from the printer settings page (`/pos/hardware`); browser print remains the fallback. Physical printer testing is still to do.
- **Barcode label printing** uses browser print at 47×26mm (40 per A4 sheet) with true EAN-13/Code128 bars via JsBarcode; verify scannability with your scanner and prefer your label printer's driver for production.
- **SMS/WhatsApp** — Termii SMS and Meta WhatsApp Cloud channels are implemented behind `MessageChannel` (set `MESSAGE_PROVIDER=termii|whatsapp` + credentials in `.env`). Termii sender ID must be approved in Termii first; WhatsApp business-initiated sends need an approved template (`WHATSAPP_TEMPLATE_NAME`). Delivery webhooks + retry-with-backoff are in place. Run `php artisan shop:check-messaging` (or see the Go-live checklist on the Messages page) for the exact remaining steps: Termii — approve the sender ID in the dashboard, set `TERMII_API_KEY`, register the `/webhooks/termii` callback URL; WhatsApp — create+approve a utility template with one `{{1}}` body parameter in Meta Business Settings, set `WHATSAPP_TEMPLATE_NAME` to it, and point the Meta webhook at `/webhooks/whatsapp` with `WHATSAPP_VERIFY_TOKEN`.
- **Backups** run daily via `shop:backup` (gzip dump to `BACKUP_PATH`, retention-pruned; scheduling in `routes/console.php`). Error monitoring via Sentry is installed but inactive until `SENTRY_DSN` is set.
- Shop invitations are emailed to the invitee (branded template, 7-day expiry); the raw link is only shown to the inviter as a fallback when mail delivery fails.
- Online storefront & offline PWA sync remain out of scope as planned.
