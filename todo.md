# Supermarket Management System: TODO

**Stack:** Laravel + React (Inertia) Starter Kit (already installed)
**Scope (v1):** Multi-shop (teams), inventory, customer wallet and credit sales, **offline/admin POS sales only** (no online storefront yet)

---

> **Status (2026-12-12):** Phases 0–7 and 8.1/8.4 implemented, plus 8.2 messaging (Termii SMS live-tested — sender-ID approval pending in Termii; WhatsApp Meta Cloud channel implemented — credentials pending; webhooks + retry + balance done) and 8.3 (browser labels 40/A4 with true EAN-13/Code128 via JsBarcode + ESC/POS receipt/drawer via WebUSB/Web Serial with browser-print fallback). Report CSV + Excel + PDF exports, queued imports/notifications, backups, Sentry (inactive without DSN) and accessibility pass done. Still unchecked: physical printer/scanner verification, Meta template approval, and the Later epics. Decisions settled: integer kobo money, VAT-inclusive 7.5%, negative stock blocked by default, customers per-shop, base currency per shop. See README.md.
>

## Key Decisions (settle these first)

- [x] **Team = Shop.** Each team is one supermarket branch. A user can belong to many shops and switch between them.
- [x] **Money as integers** (minor units, e.g. kobo) in every column. Never use floats.
- [x] **Multi-tenancy approach:** single database, `shop_id` (team_id) column on every tenant table, enforced by a global scope.
- [x] **Ledger approach:** stock and wallet balances are derived from or reconciled against append-only ledger tables (`stock_movements`, `wallet_transactions`). Never edit balances directly.
- [x] **Roles:** Owner, Manager, Cashier, Stock Keeper (permissions scoped per shop).
- [x] Decide tax handling (VAT inclusive vs exclusive) and rounding rules.
- [x] Multi-currency is planned (Phase 8.4): keep a base currency per shop and design money columns with this in mind from the start.
- [x] Decide negative stock policy (block vs allow with warning).
- [x] Decide whether customers are global (shared across shops) or per shop. The wallet should be **per shop** either way.

---

## Phase 0: Project Setup

- [x] Confirm the starter kit runs (`composer run dev`), auth works, and the DB is configured
- [x] Set app timezone, currency, and locale in config
- [x] Install testing tooling (Pest or PHPUnit) and set up CI
- [x] Install Laravel Pint and ESLint/Prettier and agree on code style
- [x] Add a `config/shop.php` for currency symbol, decimals, tax defaults, receipt footer
- [x] Set up seeders and factories pattern for demo data
- [x] Install a permissions package (e.g. `spatie/laravel-permission` with teams enabled) or build a simple membership role system
- [x] Install Laravel Wayfinder / Ziggy (whichever the kit uses) and confirm typed routes work
- [x] Add activity logging (e.g. `spatie/laravel-activitylog`) for audit trail

---

## Phase 1: Teams (Multi-Shop)

> First check whether your starter kit version already ships team support. If it does, extend it instead of rebuilding.

**Database**
- [x] `teams` (shop): name, slug, address, phone, email, logo, currency, tax settings, receipt header/footer
- [x] `team_user` (membership): team_id, user_id, role
- [x] `team_invitations`: email, role, token, expires_at
- [x] Add `current_team_id` to `users`

**Backend**
- [x] `BelongsToShop` trait with a global scope and auto-fill of `shop_id` on create
- [x] Middleware to resolve and set the current shop for each request
- [x] Team switcher endpoint (updates `current_team_id`)
- [x] Create / update / delete shop actions with policies
- [x] Invite member, accept invite, change role, remove member
- [x] Policies and gates for every model, checking role within the current shop
- [x] Block access to data from other shops (write tests that try to cross shops)

**Frontend**
- [x] Shop switcher in the sidebar/header
- [x] Shop settings page (profile, tax, receipt)
- [x] Members page (list, invite, change role, remove)
- [x] Pending invitations list
- [x] Hide nav items and actions the role isn't allowed to use (share permissions via Inertia shared props)

**Tests**
- [x] Tenant isolation tests for every model
- [x] Role permission tests

---

## Phase 2: Catalog (Products)

**Database**
- [x] `categories` (nested optional): shop_id, name, parent_id
- [x] `brands` (optional)
- [x] `units` (piece, kg, litre, carton) and unit conversions (e.g. 1 carton = 24 pieces)
- [x] `products`: shop_id, name, sku, barcode, category_id, brand_id, unit_id, cost_price, selling_price, tax_rate, reorder_level, is_active, image, track_stock flag
- [x] `product_barcodes` (multiple barcodes per product)
- [x] Optional: `product_variants` (size/flavour) and `price_tiers` (wholesale/retail)
- [x] Unique indexes scoped per shop (`shop_id + sku`, `shop_id + barcode`)

**Backend**
- [x] CRUD actions, form requests, policies
- [x] Search by name / SKU / barcode (fast, indexed)
- [x] Bulk import products from CSV/Excel (with validation report)
- [x] Bulk export
- [x] Product image upload (storage + resizing)
- [x] Barcode / SKU generator

**Frontend**
- [x] Products index (table with search, filters, pagination, sorting)
- [x] Create / edit product form
- [x] Category and unit management pages
- [x] Import CSV UI with preview and errors
- [x] Printable barcode labels

---

## Phase 3: Inventory System

**Database**
- [x] `suppliers`: shop_id, name, phone, email, address, notes
- [x] `stock_levels` (or compute from movements): shop_id, product_id, quantity
- [x] `stock_movements` (append-only ledger): shop_id, product_id, type, quantity (+/-), unit_cost, reference (polymorphic), user_id, note
  - Types: `purchase`, `sale`, `sale_return`, `purchase_return`, `adjustment`, `transfer_in`, `transfer_out`, `opening`, `damage`, `expiry`
- [x] `purchase_orders` and `purchase_order_items` (draft, ordered, received, cancelled)
- [x] `goods_receipts` (receive full or partial against a PO)
- [x] `stock_adjustments` and items (with reason: damage, theft, count correction)
- [x] `stock_transfers` and items (shop to shop: pending, in transit, received)
- [x] `stock_takes` (physical counts) and items
- [x] Optional: `batches` with expiry dates (important for groceries and perishables)

**Backend**
- [x] `StockService` as the single entry point to change stock (uses DB transactions and row locking)
- [x] Receive stock from purchase order (updates stock, optionally updates cost price)
- [x] Weighted-average cost (or FIFO) calculation
- [x] Manual adjustments with required reason
- [x] Inter-shop transfers (deduct at source, add at destination on receipt)
- [x] Stock take: create count sheet, enter counts, review variances, approve to post adjustments
- [x] Low-stock detection and (optional) notifications
- [x] Expiry tracking and near-expiry report (if batches enabled)
- [x] Prevent overselling according to the negative stock policy

**Frontend**
- [x] Stock overview page (current qty, value, low-stock badge)
- [x] Product stock history (movement ledger view)
- [x] Suppliers CRUD
- [x] Purchase orders: create, receive, print
- [x] Adjustment form
- [x] Transfer request / receive screens
- [x] Stock take screen (works well on tablet/phone)
- [x] Low-stock and expiry dashboard widgets

**Tests**
- [x] Concurrency test: two sales of the last item cannot both succeed
- [x] Stock ledger sum equals `stock_levels`
- [x] Transfer correctness across shops

---

## Phase 4: Customers and Wallet (Credit Sales)

**Database**
- [x] `customers`: shop_id (or global + pivot), name, phone (unique per shop), email, address, credit_limit, is_active, notes
- [x] `wallets`: shop_id, customer_id, balance (integer; **negative = customer owes**, positive = prepaid credit)
- [x] `wallet_transactions` (append-only): wallet_id, type, amount, balance_after, reference (polymorphic), user_id, note
  - Types: `top_up`, `sale_payment`, `credit_sale` (debt), `repayment`, `refund`, `adjustment`, `reversal`
- [x] Optional: `credit_terms` (due days) and `due_date` on credit sales

**Backend**
- [x] `WalletService`: `credit()`, `debit()`, `reverse()` using DB transactions and row locks
- [x] Top-up wallet (cash / transfer / POS recorded as payment method)
- [x] Pay for a sale from wallet balance
- [x] **Credit sale:** allow balance to go negative up to `credit_limit`; block beyond that (manager override optional)
- [x] Record repayments (partial or full) and allocate against outstanding credit sales
- [x] Refund to wallet on returns
- [x] Customer statement (date range, running balance)
- [x] Outstanding debts / aging report (0-30, 31-60, 60+ days)
- [x] Wallet adjustment (manager only, requires reason)
- [x] Verify `wallets.balance` equals the sum of `wallet_transactions` (scheduled integrity check)

**Frontend**
- [x] Customers index and profile (balance, credit limit, history)
- [x] Quick-add customer inside POS
- [x] Top-up modal
- [x] Repayment modal
- [x] Customer statement view (printable / PDF)
- [x] Debtors list with aging

**Tests**
- [x] Credit limit enforcement
- [x] Balance integrity after concurrent transactions
- [x] Reversal / refund correctness

---

## Phase 5: Sales (Offline / Admin POS Only)

**Database**
- [x] `sales`: shop_id, invoice_no (sequential per shop), customer_id (nullable for walk-in), cashier_id, subtotal, discount, tax, total, paid_amount, due_amount, status (`draft`, `held`, `completed`, `void`, `refunded`), sold_at
- [x] `sale_items`: sale_id, product_id, name snapshot, qty, unit_price, cost_price snapshot, discount, tax, line_total
- [x] `sale_payments`: sale_id, method (`cash`, `card`, `transfer`, `wallet`, `credit`), amount, reference
- [x] `sale_returns` and `sale_return_items`
- [x] `cash_registers` / `shifts`: opening float, closing count, expected vs actual, per cashier
- [x] `expenses` (optional, for end-of-day reconciliation)

**Backend**
- [x] `CreateSale` action (single DB transaction): validate, deduct stock, record payments, update wallet, finalize
- [x] Split payments (e.g. part cash, part wallet, remainder on credit)
- [x] Discounts (line and cart level) with permission limits per role
- [x] Hold and resume carts
- [x] Sequential, gap-free invoice numbers per shop
- [x] Void sale (manager only; reverses stock and wallet entries)
- [x] Returns / refunds (restock optional, refund to cash or wallet)
- [x] Shift open / close with cash reconciliation
- [x] Price snapshots so later price changes do not alter past sales
- [x] Idempotency key on checkout to prevent double submission

**Frontend (POS screen)**
- [x] Full-screen POS layout optimised for speed
- [x] Barcode scanner support (keyboard-wedge scanners: focus the input, Enter to add)
- [x] Product search with keyboard shortcuts
- [x] Cart with qty edit, line discounts, remove
- [x] Customer picker (with wallet balance and credit available shown)
- [x] Payment dialog (split payments, change due calculation)
- [x] Hold / resume list
- [x] Receipt: thermal print (58/80mm) and A4 invoice (print CSS and/or PDF)
- [x] Sales history with filters, view / reprint / void / return
- [x] Shift open / close screens

**Tests**
- [x] Full checkout feature tests (cash, wallet, credit, split)
- [x] Stock and wallet rollback if any step fails
- [x] Void and return reversals

---

## Phase 6: Reports and Dashboard

- [x] Dashboard: today's sales, profit, top products, low stock, outstanding credit, per shop
- [x] Sales report (by day / product / category / cashier / payment method)
- [x] Profit report (using cost snapshots)
- [x] Inventory valuation report
- [x] Stock movement report
- [x] Low-stock and reorder report
- [x] Debtors report and customer statements
- [x] Wallet liability report (total prepaid balances)
- [x] Shift / cash reconciliation report
- [x] Export to CSV / Excel / PDF
- [x] Optional: all-shops summary for owners

---

## Phase 7: Settings, Security and Quality

- [x] Receipt template settings (logo, header, footer, paper size)
- [x] Tax settings
- [x] Payment methods enable/disable per shop
- [x] Audit log viewer (who changed price, stock, wallet)
- [x] Rate limiting and secure cookie settings
- [x] Backups (DB) scheduled and tested (`shop:backup`, daily 02:30, retention pruning)
- [x] Soft deletes where history matters (products, customers); never hard delete ledger rows
- [x] Queue worker for imports and notifications, with React polling everywhere (import progress, receipt/reminder/wallet-message status by log id, Messages live log, and a `/queues` monitor page polling pending/failed jobs)
- [x] Error monitoring (Sentry installed; set `SENTRY_DSN` to activate)
- [x] Feature test coverage on all money and stock flows
- [x] Seed realistic demo data (2 shops, 200 products, customers)
- [x] Performance: indexes on `shop_id`, barcode, sku, `sold_at`; eager loading to avoid N+1
- [x] Accessibility and mobile/tablet responsiveness check (skip link, focus rings, dialog ARIA, contrast pass)
- [x] Deployment guide and `.env.example` update

---

## Phase 8: Extended Features

### 8.1 Supplier Payments and Accounts Payable

**Database**
- [x] `supplier_bills` (or reuse received purchase orders): shop_id, supplier_id, purchase_order_id, bill_no, total, paid_amount, due_amount, due_date, status (`unpaid`, `partial`, `paid`, `overdue`)
- [x] `supplier_payments`: shop_id, supplier_id, amount, method, reference, paid_at, user_id, note
- [x] `supplier_payment_allocations`: payment_id, bill_id, amount (one payment can settle several bills)
- [x] `supplier_ledger` (append-only): running balance of what you owe each supplier
- [x] `supplier_returns` and credit notes (reduce the amount owed)

**Backend**
- [x] Create a bill automatically when a purchase order is received (full or partial)
- [x] Record payments (partial, full, or advance) and allocate to oldest bills first, with manual override
- [x] Credit notes from purchase returns applied against bills
- [x] Payment terms per supplier (net 7 / 14 / 30) and due-date calculation
- [x] Overdue detection (scheduled command) and optional notifications
- [x] Permission limits (e.g. only Owner/Manager can pay suppliers)

**Frontend**
- [x] Supplier profile with balance owed, bills, and payment history
- [x] Record payment modal with allocation preview
- [x] Payables dashboard widget (due this week, overdue)
- [x] Supplier statement (printable / PDF)
- [x] Accounts payable aging report (0-30, 31-60, 60+ days)

**Tests**
- [x] Allocation correctness across multiple bills
- [x] Supplier ledger sum equals outstanding balance
- [x] Credit note and return handling

### 8.2 SMS / WhatsApp Receipts and Debt Reminders

**Database**
- [x] `notification_templates`: shop_id, channel, event, body with placeholders
- [x] `message_logs`: shop_id, customer_id, channel, to, body, status, provider_id, error, sent_at
- [x] Customer fields: `phone` (E.164 format), `whatsapp_opt_in`, `sms_opt_in`
- [x] Shop settings: provider credentials (stored encrypted), sender ID, enable/disable per channel

**Backend**
- [x] Choose providers (e.g. Termii / Africa's Talking / Twilio for SMS; WhatsApp Business Cloud API or Twilio for WhatsApp) and wrap them behind a `MessageChannel` interface
- [x] Send receipt after a completed sale (queued, so it never slows checkout)
- [x] Wallet top-up and repayment confirmations
- [x] Debt reminders: scheduled command for balances nearing or past due, with configurable frequency
- [x] Respect opt-in/opt-out, with a daily send cap per customer
- [x] Phone number normalisation and validation
- [x] Delivery status webhooks and retry with backoff (Termii + WhatsApp endpoints, `shop:retry-failed-messages` hourly)
- [ ] WhatsApp template pre-approval (required for business-initiated messages) — code supports templates; approval happens in the Meta dashboard
- [x] Track provider balance / cost per message (Termii balance via `shop:check-provider-balance` + Messages page; Meta exposes no balance API)

**Frontend**
- [x] Notification settings page (provider keys, templates, enable toggles)
- [x] Template editor with placeholder preview (`{customer}`, `{balance}`, `{invoice}`)
- [x] "Send receipt" checkbox/button in POS and sales history
- [x] "Send reminder" button on debtors list (single and bulk)
- [x] Message log viewer with status and retry

**Tests**
- [x] Fake provider tests for queued sending and failure handling
- [x] Opt-out is always respected

### 8.3 Barcode Label Printer and Cash Drawer Integration

**Barcode labels**
- [x] Label designer / templates (size, fields: name, price, barcode, SKU)
- [x] Generate barcodes (Code128 / EAN-13) in the browser or server side
- [x] Print queue: select products and quantity per label, then print
- [x] Support common label printers (Zebra ZPL, TSC, Brother, or generic via browser print with exact page sizes)
- [x] Bulk print for newly received stock (from a goods receipt)
- [x] Shelf-price label mode (for price changes)

**Receipt printer and cash drawer**
- [x] Decide connection method: browser print dialog, WebUSB / Web Serial, or a local print agent (e.g. QZ Tray / a small local service) — WebUSB + Web Serial, browser-print fallback
- [x] ESC/POS thermal receipt output (58mm and 80mm)
- [x] Cash drawer kick command sent via the receipt printer (RJ11 drawer) on cash payments
- [x] Open drawer manually (permission required, logged to audit trail as "no sale")
- [x] Auto-print receipt after checkout (toggle per shop / per device)
- [x] Per-device settings (printer name, paper width, auto-open drawer) saved locally
- [x] Fallback to normal browser print if no device is available
- [x] Hardware test page ("print test receipt", "open drawer")

**Tests / checks**
- [ ] Test with at least one real thermal printer and one label printer before release
- [ ] Verify barcode scannability at the smallest label size — barcodes generated with JsBarcode (true EAN-13/Code128) with quiet zones fitted to the 47mm label, and UPC-A/EAN-13 check digits validated on save/import; physical scan still to confirm

### 8.4 Multi-Currency

**Decisions**
- [x] Define a **base currency per shop** (all reports, stock cost, and wallet balances in this currency)
- [x] Decide where foreign currency applies: supplier purchases, customer payments, or both
- [x] Choose exchange rate source: manual entry per day, API feed, or both (with manual override)
- [x] Rounding rules per currency (decimal places differ)

**Database**
- [x] `currencies`: code, name, symbol, decimals
- [x] `exchange_rates`: shop_id, from, to, rate, effective_date, source
- [x] Add `currency`, `exchange_rate`, and `base_amount` columns on purchase orders, supplier bills and payments, and sale payments
- [x] Keep wallets in the shop base currency (or one wallet per currency if you need it, so decide early)

**Backend**
- [x] `CurrencyService` for conversion and rounding (integer minor units only)
- [x] Store the rate used at transaction time so history never changes
- [x] Accept payments in a foreign currency at POS, with change given in base currency
- [x] Purchase orders and supplier bills in the supplier's currency, with realised gain/loss recorded on payment
- [x] Scheduled rate update command (if using an API)
- [x] Reports always show base currency, with an optional original currency column

**Frontend**
- [x] Currency and exchange rate management page
- [x] Currency selector on purchase orders and supplier payments
- [x] POS payment dialog with currency choice and live conversion preview
- [x] Currency formatting helper shared across all pages (uses currency decimals and symbol)

**Tests**
- [x] Conversion and rounding edge cases
- [x] Historical records unchanged when rates change
- [x] Gain/loss calculation on supplier payments

---

## Suggested Build Order

1. Phase 0, then Phase 1 (teams and tenant isolation, since everything depends on it)
2. Phase 2 (products)
3. Phase 3 (inventory core: movements, purchases, adjustments; transfers and stock takes can come later)
4. Phase 4 (customers and wallet)
5. Phase 5 (POS sales)
6. Phase 6 and 7
7. Phase 8 in this order: 8.3 (hardware), 8.2 (messaging), 8.1 (payables), 8.4 (multi-currency)

> **Tip:** Even if you build multi-currency last, add `currency` columns and the integer money convention from Phase 0, so you do not need risky migrations on live data later.

## Later (out of scope for now)

- [ ] Online store / customer-facing orders
- [ ] Offline-capable PWA POS (local queue, sync)
- [ ] Loyalty points and promotions / coupons
