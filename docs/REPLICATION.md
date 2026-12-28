# Replication: the master and the counters

How InfoShop keeps several counters in step with one shop's data. The short
version is in the [README](../README.md); this page is the detail.

---

## The two roles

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

`php artisan pos:sync` pulls the master's data and pushes what the counter
created. `php artisan pos:sync --force` does it without waiting for the interval.

The command is scheduled every minute (`Schedule::command('pos:sync')
->everyMinute()->withoutOverlapping()`), but it does not act on every tick: it
looks at when the last round happened and only runs when the interval is due -
`POS_SYNC_INTERVAL_MINUTES` in the `.env`, five minutes by default. `--force`
skips that wait. `php artisan pos:prune-journal --days=30` is scheduled daily
at 03:00, so the master's journal does not grow forever.

The master keeps the tables a counter mirrors. A counter may **show** and **use**
that data, but it may not change it - the master owns it, and the next pull
would overwrite whatever the counter wrote. Sales are the one thing a counter
creates, so they are not in that group. The sections a counter does not show in
its navigation are the ones listed in `config/pos.php` under
`pos.master_only_sections`; the pages it does show - the products, for one -
are read-only there.

## What the master serves

| Endpoint | What it is for |
|---|---|
| `GET /api/sync?table=products` | the whole table (the first pull, and the way back when the counter fell behind) |
| `GET /api/sync/changes?since={id}` | the **change feed**: what changed since the entry the counter last applied |
| `GET /api/sync/files` | the **file manifest**: the pictures the master keeps |
| `GET /api/sync/file?path=...` | one picture, as a stream |
| `POST /api/sync/sales` | the sales the counter made |
| `POST /api/sync/contacts` | the customers the counter created |
| `POST /api/sync/cash-logs` | the cash movements the counter made |
| `GET /api/sync/health` | is the master there |
| `POST /api/clients/register` | a counter that is starting up registers itself with the master |
| `GET /api/sync/verify` | is this token still good, and which counter is it |

Every request carries the token (`Authorization: Bearer ...`) and the id of the
counter (`X-Client-Id`). The master refuses a token that claims to be another
counter, and refuses a counter that was taken off the books.

## The journal

The master writes down every change to a row a counter mirrors, in the table
`sync_changes`: the table, the id of the row, what happened (`upsert` or
`delete`), the row itself and when it happened. The change feed serves those
entries, so a counter learns about a change without pulling the whole table
again - and a row the master deleted **disappears** on the counter.

The journal keeps a month of history (`php artisan pos:prune-journal`); a
counter that stood before the oldest entry that is left pulls everything again
instead of missing half of it.

## The ids

A pulled row is known by the id the master gave it - the same id the counter
knows the row by. The rows the counter writes carry a `sync_id` of their own:
the master uses it to book a sale once and only once, however often the counter
pushes.

## The invoice series

Each counter invoices under its own register, and the number carries it:
`2026/03/0042` is the forty-second invoice of the counter with register 3, in
2026. The register is the counter's own - a number it has handed out is gone for
good, so a pull never counts it back.

The master keeps a shadow of the same sequence, so a counter that was
**reinstalled** (wiped disk, lost register) picks the count up where the
sequence actually stands instead of starting over and handing out a number the
master already holds. The counter takes the **higher** of the two numbers, so it
keeps its own when it is ahead and takes the master's when it is behind.

---

## Running it day to day

### On the master

The **Counters** page (`/clients`) is the master's page of its counters. From
there a counter is:

- **registered** - it is named and put in a store; the master gives it a
  register of its own (the number its invoices carry) and issues a token,
- **renamed** - the counter keeps working, the master only changes the label,
- **rotated** - the old token is thrown away and a new one is issued (use this
  when a token may have leaked),
- **revoked** - the counter is taken off the books and its token stops working,
- **restored** - a revoked counter is put back on the books.

Only a master with counter-admin rights sees that page; a counter has no
counters of its own.

### The setup code

When a counter is added or its token is rotated, the master hands out a **setup
code** - once, like the token (only the token's hash is stored):

```
infoshop://setup?m=<master_address>&c=<client_id>&t=<token>&r=<register_no>&s=<store_id>&n=<label>
```

The shop owner either copies the code or scans its QR into the counter's setup
window (`infoshop-pos.exe --setup`, or the tray's **Setup...**). The code carries
everything the counter needs - the address, its id, its token, its invoice series
and store - so the counter needs **no administrator password of the master**.
The launcher checks the token against the master (`/api/sync/verify`) before it
saves anything. The administrator-account path stays available as an alternative.

The address in the code is the shop's **public address**, edited at the top of
the Counters page. It defaults to `POS_SHOP_URL`, the local address the launcher
writes into the `.env` of the master (`http://<lan-ip>:<port>`); a shop that runs
online puts its domain (`https://shop.example.com`) there instead. Counters
already running are re-pointed from the setup window: the launcher tries the
counter's existing token against the new address first, so a counter that stays
with its master keeps its id, token and invoice series.

### On the counter

The **Sync** page (`/sync`) is the counter's own page on the replication: what
is still waiting to be pushed, what the master refused, and what the rounds did.
Refused rows can be retried from the same page.

The **status bar** in the header shows the counter's sync state wherever the
cashier is, and `/pos-sync/status` and `/pos-sync/sync` let the POS start a
round by hand - useful when the shop knows the master is back but the interval
has not come round yet.

### Before the master is reachable

A counter that has not yet reached its master still needs somebody to log in to
it. `php artisan pos:bootstrap-admin --name="Local Admin" --password="secret"`
gives that installation its own admin (add `--force` to reset the password of
an admin that is already there). Once the counter reaches the master, that
local admin is still there - the master's own accounts come down with the sync.

### Fresh resync

A counter can download the master's data from scratch again (the launcher's
Setup window has a **Fresh resync** button, behind a confirmation):

- What the counter made goes up to the master first. If a sale, customer or
  cash movement still cannot be sent, the resync stops before touching a row.
- The local database is backed up to `storage/app/private/backups/`
  (`pre-resync-<time>.sqlite` for SQLite, `.sql` for MariaDB).
- Every table the counter mirrors is pulled whole and the rows the master no
  longer has are removed the way the change feed removes them (soft deleted
  where the table keeps `deleted_at`).
- The counter's own sales, receipts, register and invoice series, local staff
  and its own customers stay.

## Commands

| Command | What it does |
|---|---|
| `php artisan pos:sync` | Pull the master's data and push what the counter created |
| `php artisan pos:sync --pull` | Only pull |
| `php artisan pos:sync --push` | Only push |
| `php artisan pos:sync --contacts` | Only push the customers that are waiting |
| `php artisan pos:sync --force` | Do it now, without waiting for the interval |
| `php artisan pos:resync` | Send waiting work, back up, and download every master table again (asks first) |
| `php artisan pos:resync --force` | The same without the prompt (the launcher confirms first) |
| `php artisan pos:prune-journal --days=30` | Drop the master's journal entries older than the given number of days |
| `php artisan pos:bootstrap-admin --name= --password= --force` | Give a counter that has not reached its master a local admin |

The interval between the rounds is `POS_SYNC_INTERVAL_MINUTES` in the `.env`
(default: 5).
