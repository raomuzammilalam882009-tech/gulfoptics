# Gulf Optics — Order & Billing Portal

A PHP + MySQL portal for XAMPP: new orders, pending/delivered records with receipts, and sales reports.

## Setup on XAMPP

1. **Copy the folder.** Put the whole `gulf-optics-portal` folder inside your XAMPP `htdocs` directory, e.g.
   `C:\xampp\htdocs\gulf-optics-portal` (Windows) or `/Applications/XAMPP/htdocs/gulf-optics-portal` (Mac).

2. **Start Apache and MySQL** from the XAMPP control panel.

3. **Create the database.** Open `http://localhost/phpmyadmin`, click **Import**, choose `schema.sql` from this
   folder, and run it. This creates the `gulf_optics` database, the `orders` table, and the new
   `list_items` table used by Settings. **Already have the app installed?** Re-importing this same
   `schema.sql` is safe — it only adds the new columns/table and won't touch your existing orders.

4. **Check `config.php`.** The defaults (`DB_HOST = localhost`, `DB_USER = root`, `DB_PASS = ''`) match a
   standard XAMPP install. Only change these if your MySQL setup is different.

5. **Set your staff password.** Open `config.php` and change:
   ```php
   define('APP_PASSWORD', 'gulfoptics@2026');
   ```
   to whatever password you want staff to use.

6. **Open the site.** Go to `http://localhost/gulf-optics-portal/` in your browser. It will send you to
   the sign-in page first.

## What's inside

- **New order** — full order form: customer details, brand, frame, lens, size/material/quality,
  accessories, case details, prescription (both eyes), cost price, selling price, and status.
- **Customer purchase history** — type a contact number in New order and, if that customer has
  ordered before, a panel appears instantly showing their past orders, total spend, and last
  purchase date. Click any past order to open its receipt.
- **Records** — Pending / Delivered sub-tabs, a search bar (name, order number, contact, or email), and
  click any row to open the full receipt with price. From the receipt you can toggle status, mark the
  order **returned**, print, or delete it.
- **Reports** — switch between Today / This month / This year to see revenue, cost, profit, order count,
  and returns, plus a revenue trend chart and best/low selling frame models.
- **Settings** — manage every dropdown list (Brands, Frame Types, Lens Types, Colors, Sizes, Materials,
  Accessories, Product Quality) yourself. Everything you add is stored permanently in the database;
  removing an option only hides it from future orders, past orders keep their saved value.

## How the numbers work

- **Revenue** = sum of selling prices for non-returned orders in the selected period.
- **Cost** = sum of cost prices for the same orders (what you paid your supplier).
- **Profit** = Revenue − Cost.
- **Returned orders** are excluded from revenue, cost, and profit automatically, and are shown separately
  as a returns count and refunded amount so you can see their impact.

## Security note

The sign-in is a single shared password stored in `config.php` — good enough for one shop with trusted
staff, but it does not give you separate accounts per staff member or audit logs. If you eventually want
per-user logins (e.g. to track who created or edited each order), that's a straightforward next step —
just ask.

## Going live on the internet

Everything here works unchanged on a real hosting provider that supports PHP + MySQL (most shared hosting
does). Just upload the folder, import `schema.sql` into your host's MySQL, and update `config.php` with
the database credentials your host gives you.

## Karachi time (PKT)

The whole portal runs on **Asia/Karachi** time (UTC+5). The server stamps every new order with the exact
Karachi time, the receipt/invoice/prescription card show it, the clock in the top-right corner is synced
to the server (so a wrong computer clock or time zone can't throw it off), and Today / This month / This year
reports are calculated with Karachi's date. Orders saved before this update get their time filled in
automatically from when they were created. The update adds two columns on first load; re-importing
`schema.sql` is also safe.
