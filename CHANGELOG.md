# Changelog

## [1.6.4] - 2026-12-30

### Important changes
- **Per-register invoice numbering**: each register/counter now keeps its own invoice series, and checkout is safe to retry — a repeated sale request returns the same sale instead of booking it twice.
- **Receipt security**: sale receipts now require authentication; public receipt links use random tokens instead of numeric IDs (thanks @p-w for the report). Pending-sale receipts work the same way.
- **Offline counter sync**: registration, receipts and permissions hardened; sync behaviour covered by new feature tests.
- **Activity log**: changes to products, sales, contacts, purchases, registers and more are recorded, with a new Activity Log page and `activity-log` permission.
- **Free quantity** support in the catalog and cart.
- **New installer flow** with clearer steps and validation (`.env.install`).
- **Maintenance**: removed the older update-upload and SQL-execution endpoints.

### Fixes
- Sale data includes `payment_status`; sale endpoints return JSON consistently.
- Image URLs respect the public path prefix configuration.
- User deactivation and role lookup fixed.
- Component import path casing and layout consistency fixed.
- Regression tests added for cheque filtering, contact balances, purchase handling, receipt templates and sales sync.

### Upgrade notes
- Replace the application files and run `php artisan migrate --force`; rebuild assets if you build from source (`npm ci && npm run build`).
- Old receipt links that used a numeric sale id will now require a signed-in staff login; use the new public token link from the sale/contact.
- Grant the new `activity-log` permission to the roles that should see the log.

**Full Changelog**: https://github.com/NifrasUsanar/InfoShop/compare/1.6.1...1.6.4
