# Protech POS

A standalone, touch-first Point-of-Sale system for **bars, restaurants and butcheries**, built by
**[Protech Concepts Limited](https://protechconcepts.co.ke)** — *Innovative Smart Solutions*.

Production URL (planned): **https://pos.protechconcepts.co.ke**

---

## What's inside

| Module | What it does |
|---|---|
| 🏠 **Home** | Landing dashboard — sales KPIs, daily-trend line chart, pay-mode doughnut, category pie, sales by staff, top items, low stock, credit outstanding, month-end projection |
| 🧾 **Point of Sale** | Touch till: product tiles with category filter & QR/barcode scan, cart, Cash / M-Pesa (STK push) / Visa payments, pay-later orders, thermal receipts with QR |
| 📋 **Orders** | Open (pay-later) orders, receive payments (partial supported), all bills, M-Pesa Daraja message log |
| 🤝 **Customers** | Credit customers linked to service people, credit limits, statements |
| 🍔 **Products** | Catalog CRUD with categories, units, pricing |
| 📦 **Inventory** | Stock levels, store→counter transfer requests & approvals, admin-only audited adjustments, movement ledger |
| 🛍️ **Purchases** | Purchase orders, goods receiving (stock + ledger updated) |
| 🚚 **Suppliers** | Vendor CRUD, transactions, aging |
| 💵 **Cashbook** | Bank accounts, period transactions |
| 📊 **Accounting** | Chart of accounts, double-entry journals, trial balance, P&L, balance sheet, GL ledger, supplier aging, setup data |
| 📈 **Reports** | Sales dashboard, shift Z-reports, per-session reports (filter by service person & pay mode), collections by method/category/brand, single-item statement, stock valuation |
| ⚙️ **Admin** | Login users, 4-digit PIN users, shifts & sessions (force close) |
| 📱 **Mobile** | Installable PWA sales dashboard at `/m/` for phones |

### Daily operating flow

1. **Cashier opens the shift** at the counter (with an opening cash float).
2. **Service staff start sessions** with their 4-digit PIN.
3. Bills are entered as normal; **Lock** the till when idle, **Resume Session** by PIN.
4. Service person **ends their session** when leaving (gets a session summary).
5. **Cashier closes the shift** — all sessions close, Z-report produced.

---

## Tech stack

- **Front-end:** Sencha ExtJS 7.7 (classic) + custom colorful theme, Chart.js (local), vanilla-JS mobile PWA
- **Back-end:** PHP 8 (mysqli + ADOdb for the legacy product library), bundled `phpqrcode` for receipt QR codes
- **Database:** MySQL 8 — `protech_pos`
- **Integrations:** Safaricom Daraja (M-Pesa STK push + callback)

## Repository layout

```
pos/
├── index.html, app.js        # app entry (classic dev mode)
├── app/                      # ExtJS views/controllers/stores (ProtechPos.*)
├── api/                      # PHP endpoints (auth, pos, products, purchases,
│   │                         #   customers, orders, sessions, inventory,
│   │                         #   accounting, dashboard, receipt, qr, mpesa)
│   └── config/               # app.php (identity/URLs), mpesa.php (Daraja keys)
├── m/                        # mobile PWA (sales viewing)
├── classes/                  # adodb, phpqrcode libraries
├── resources/                # css, images, fonts, chart.js
├── sql/                      # schema helpers
├── build-dist.sh             # production build → ./dist
└── DEPLOYMENT.md             # full deployment guide
```

## Development

- Dev URL: `http://localhost/pos/` (Apache serves the folder; `../ext-7.7.0` must be reachable at `/ext-7.7.0`)
- Default admin: `admin / admin123` — **change before production**
- Seeded PINs: mary `1111`, john `2222`, grace `3333`, admin `1234`
- Bump the `?v=` asset version in `index.html` on every release (cache busting)

## Build & deploy

```bash
bash /mnt/c/apps/pos/build-dist.sh
```

Produces a self-contained `dist/` (bundles the Ext runtime — no external framework needed).
Then follow **[DEPLOYMENT.md](DEPLOYMENT.md)**.

---

© 2026 Protech Concepts Limited · Pride Tower, Woodvale Groove, Westlands, Nairobi ·
P.O. Box 50728-00100 GPO · +254 722 361 118 · info@protechconcepts.co.ke
