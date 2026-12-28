#### README.md

# InfoShop Point of Sale

A shop's point of sale that keeps working when the internet doesn't: one
installation owns the data, and any number of counters mirror it and keep selling
while the master is unreachable.

**Laravel 11** · **Inertia + React** · **MUI** · **Tailwind CSS** · **SQLite or MySQL/MariaDB**

<h2><a href="https://demo.infomaxcloud.com/" target="_blank" rel="noopener noreferrer">Try the demo</a></h2>

**Username:** `admin`
**Password:** `infomax12345`

## Table of Contents

- [What's new](#whats-new)
- [Requirements](#requirements)
- [Installation](#installation)
- [Logging in](#logging-in)
- [The POS](#the-pos)
- [Modules](#modules)
- [Master and counter](#master-and-counter)
- [Artisan commands](#artisan-commands)
- [Attribution](#attribution)
- [License](#license)

## What's new

- **Two POS layouts.** The **grid** (product tiles with a cart beside them) and
  the **table** (an invoice-style cart, one line per product). The choice is
  remembered per device; the table layout takes over from 900px up.
- **Held carts, group items, quotations.** Park a cart with **HOLD** and come
  back to it later, add a saved bundle with **GROUP ITEMS**, turn the cart into
  a **QUOTATION**, or mark a line **free** or **duplicate** it from the row menu.
- **Offline counters.** The master owns the data; each counter keeps a copy, keeps
  selling when the master is unreachable, and pushes what it sold. Counters are
  registered, renamed, rotated and revoked from the master's Counters page.
- **SQLite or MySQL/MariaDB.** SQLite is the default - one file, no server to
  run. `php artisan db:convert` moves an existing shop between the two.
- **Automated backups.** `php artisan backup:database`, a scheduler-friendly URL
  (`/automation/backup/run?token=…`, generated in Maintenance → Backup Files on
  the master), and a Maintenance tab to download and delete old ones.
- **An accessible POS.** 44px touch targets, visible focus rings, named
  controls for screen readers and AA contrast.

## Requirements

- **PHP**: 8.2 or higher
- **Extensions**: `pdo_sqlite` or `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `gd`, `zip`, `curl`
- **Laravel**: 11
- **Node.js**: 20.19 or higher (Vite 8 does not run on Node 18)
- **Database**: SQLite 3.8+ **or** MySQL 5.7+ / MariaDB 10.3+

## Installation

1. **Clone the repository**:
   ```bash
   git clone https://github.com/NifrasUsanar/InfoShop.git
   cd InfoShop
   ```

2. **Install the PHP dependencies**:
   ```bash
   composer install
   ```

3. **Install the Node.js dependencies**:
   ```bash
   npm install
   ```

4. **Set up your environment file**:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Then fill in the database block - see the next step.

5. **Choose your database.** Both are first-class; pick one before you migrate.

   **MySQL / MariaDB** - create the database first:
   ```sql
   CREATE DATABASE db_infoshop CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
   then in `.env`:
   ```env
   DB_CONNECTION=mysql          # or mariadb
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=db_infoshop
   DB_USERNAME=root
   DB_PASSWORD=
   DB_ENGINE=InnoDB
   ```

   **SQLite** - no server, the whole shop is one file:
   ```env
   DB_CONNECTION=sqlite
   DB_DATABASE=database/database.sqlite
   ```
   `.env.example` ships `DB_CONNECTION=mysql`, so change **both** lines. Leave
   `DB_DATABASE=laravelreact` in place and the app creates a file called
   `laravelreact` instead of a database.

   Changed your mind later? `php artisan db:convert --to=sqlite` (or
   `--to=mysql`) copies the data across. It empties and rebuilds the target, so
   take a backup first.

6. **Run the migrations and seed the demo data**:
   ```bash
   php artisan migrate --seed
   ```

7. **Link the storage**:
   ```bash
   php artisan storage:link
   ```

8. **Copy the print templates** into `storage/app/public/templates` by copying
   them from `resources/views/templates`. Receipts, quotations and barcode labels
   are rendered from them.

9. **Compile the assets**:
   ```bash
   npm run dev
   ```

10. **Start the application**:
    ```bash
    php artisan serve
    ```

## Logging in

The seeder creates the first accounts and prints them when it finishes:

| Role | Email | Password |
|---|---|---|
| Super Admin | `superadmin@demo.com` | `superadmin` |
| Admin | `admin@demo.com` | `admin123` |
| Cashier | `cashier@demo.com` | `cashier123` |

Change these before you open the shop to the public - a counter that has not yet
reached its master can also make its own admin with
`php artisan pos:bootstrap-admin --name="Local Admin" --password="secret"`.

## The POS

Everything a cashier needs, in one screen:

- **Find a product fast.** Search by name, barcode or SKU - an exact code match
  is added to the cart straight away - or pick it from the category tabs
  (featured, group items, reloads, and the shop's own collections).
- **Build the cart.** Set quantities, give a line its own discount, add charges
  (taxes and fees) that land on the total, and mark a line free or duplicate
  it.
- **Park and reuse.** **HOLD** keeps the cart and **HOLD ITEMS** brings it back.
  **GROUP ITEMS** drops in a saved bundle, **QUOTATION** turns the cart into a
  quote for a customer.
- **Take the money.** Pay in cash (with the change worked out), or combine
  **Cash**, **Card**, **Cheque** and **Credit** in one sale. Print the receipt
  or send it to the customer by message.
- **Sell in several registers.** Switch the register from the header; each one
  keeps its own invoice counter.
- **Fix a mistake.** Edit a sale, or take it back as a return - the whole POS
  turns into a return screen.

## Modules

**Selling** — POS · Sales · Sold items · Quotations · Payments · Cheques

**Stock** — Products (with batches) · Inventory · Collections · Purchases · Reloads

**Money** — Expenses · Charges · Reports · Payroll · Employee balances

**People** — Customers · Vendors · Employees · Stores

**System** — Users and roles · Settings (templates, barcode, custom CSS) ·
Media · Activity log · Clients · Sync

## Master and counter

The same application is either the **master** (the shop's server, it owns the
data) or a **counter** (a client that keeps a copy of the data and keeps selling
when the master cannot be reached). The switch is one line in the `.env`:

```env
POS_MODE=master   # or client
```

A counter is told where its master is and which token it has:

```env
POS_MASTER_URL=http://192.168.1.10:8080
POS_API_TOKEN=31|...
POS_CLIENT_ID=b3f8e2a0-67c2-4e2e-83b2-eba8ff651c71
POS_STORE_ID=1
POS_REGISTER_NO=3
```

`php artisan pos:sync` pulls the master's data and pushes what the counter created;
`--force` does it without waiting for the interval. The command is scheduled
every minute and only acts when the interval is due
(`POS_SYNC_INTERVAL_MINUTES`, default 5), so a counter keeps itself in step
without anyone touching it. The master registers a counter
on its **Clients** page - it names it and picks the store, the master gives it a
register of its own and a token - and the counter sees what is still waiting, what
the master refused, and what the rounds did on its own **Sync** page.

How it works under the hood - the change journal, the ids, the invoice counter
- is in **[docs/REPLICATION.md](docs/REPLICATION.md)**.

## Artisan commands

| Command | What it does |
|---|---|
| `php artisan pos:sync` | Sync this counter with its master (`--pull`, `--push`, `--contacts`, `--force`). Runs from the scheduler every minute; acts when the interval is due |
| `php artisan pos:prune-journal --days=30` | Drop the master's journal entries older than the given number of days |
| `php artisan pos:bootstrap-admin --name= --password= --force` | Give a counter that has not reached its master a local admin |
| `php artisan db:convert --to=sqlite\|mysql` | Copy the shop from one database engine to the other |
| `php artisan backup:database` | Write a backup of the database into `storage/app/backups` |

## Attribution

If you use this project or any of its contents, please provide proper attribution. You can mention:

"This project is based on Infoshop by Infomax / Nifras Usanar."

## License

This project is licensed under the MIT License. See the [LICENSE](LICENSE) file for more details.

---

Feel free to contribute to this project or reach out with any questions. Happy coding! 🚀
