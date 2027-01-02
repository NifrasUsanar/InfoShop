# InfoShop Future Features

Working notes for planned POS application features and developer/extensibility features. This file is meant to prevent re-suggesting existing functionality and to keep future work grounded in the current codebase.

Last reviewed: 2027-01-01

---

## Already implemented (do not re-add as new features)

- Returns/refunds with proportional charge reversal (`POSController::returnIndex`, return checkout flow)
- Held carts with deposit, note, expiry and resume (`HeldCart`, `HeldCartController`)
- Split payments: Cash, Card, Cheque, Credit, Account
- Purchases with vendors, batches, expiry dates, payments and stock updates (`PurchaseController`)
- Customer/vendor ledgers, balances, payments and pending reports
- Loyalty points earn/redeem and manual adjustment (`LoyaltyService`, `LoyaltyController`)
- Quotations with printing (`QuotationController`, quote template)
- Group items / saved sale templates (`SaleTemplate`)
- Reload and commission product types (`product_type`: simple/reload/commission)
- Shifts, registers, cash logs and shift reports
- Expenses, payroll, employee balances
- Reports: daily cash, sales/profit, summary P&L, customer/vendor ledgers
- Dashboard overview cards, sales chart, summaries
- Activity log, roles/permissions, backup automation, public receipt links
- Offline master/counter sync (`SyncController`, `ClientSyncService`, `docs/REPLICATION.md`)
- Email + Telegram notifications and shareable WhatsApp receipts
- Receipt, barcode label and sale-receipt email template designers
- Custom CSS setting, configurable charges, currency settings, module toggles
- Registers with per-register invoice series
- Configurable payment methods and custom fields builder (master-managed, synced to counters)

---

## POS application feature gaps

These are verified gaps or partial areas found by auditing routes, controllers, models and main React pages.

### 1. Product variants
- Current products only have batches; there is no structured variant/attribute system.
- Batches hold batch number, expiry, price, discount and supplier, not size/colour/etc.
- Needed:
  - Variant attributes (size, colour, material, etc.)
  - Variant matrix with separate price, cost, barcode, stock
  - POS variant picker
  - Batch/variant compatibility

### 2. Serial / IMEI / warranty tracking
- No serial-number, IMEI or warranty model/fields exist.
- Needed for electronics, appliances and high-value items:
  - Unique serial/IMEI per stock unit
  - Scan/select serial at sale and return
  - Warranty start/end and claim notes
  - Serial lookup and history

### 3. Stocktake and proper stock transfers
- Quantity adjustments exist with reasons including "Transfer In/Out", but there is no transfer document or approval trail.
- No stocktake/cycle-count session with expected vs counted quantities.
- Needed:
  - Stocktake session, freeze expected counts, enter counted quantities
  - Variance report and approval
  - Multi-store stock transfer document with in-transit/received states
  - Transfer history and audit trail

### 4. Coupons / promotions engine
- Existing: per-product/batch discount, manual line discount, flat discount, free quantity, free line, group items.
- Missing:
  - Coupon/promo codes
  - Buy X get Y (BOGO)
  - Scheduled/time-based campaigns
  - Tiered/wholesale pricing and quantity breaks
  - Customer-group pricing
  - Minimum spend / minimum quantity rules
  - Usage limits and reporting

### 5. Gift cards, vouchers and store credit
- Customer balance works as a ledger, but there are no gift-card/voucher codes or store credit issuance from returns.
- Needed:
  - Sell/reload gift cards
  - Redeem by code as a payment method
  - Track balance, expiry, issuing sale and redemption history
  - Store credit issuance as a return refund option

### 6. Quotation workflow
- `Quotation` has `status` and `valid_until`, and printing exists.
- Controller currently supports only store/index/show/destroy.
- Missing:
  - Edit/update quotation
  - Status follow-up (draft/sent/accepted/expired/rejected)
  - Expiry reminders and validity checks
  - Convert quotation to sale or held cart
  - Duplicate quotation
  - Email/WhatsApp sending workflow

### 7. Purchase workflow gaps
- Purchases can be created and deleted only when dated today.
- Missing:
  - Edit purchase
  - Draft / ordered / partially received / received states (GRN)
  - Purchase returns and supplier credit notes
  - Purchase invoice/GRN print view
  - Better supplier payment tracking UI where needed

### 8. Inventory and product reporting gaps
- Current reports cover sales/profit, expenses, daily cash, summary P&L and contact ledgers.
- Missing dedicated reports:
  - Product and category performance
  - Dead stock / slow movers
  - Stock valuation and stock ageing
  - Expiry report and expiring-soon report
  - Tax summary
  - Cashier/register comparison across periods
  - Export to CSV/Excel/PDF
  - Saved report filters/views

### 9. Credit control
- Customer credit balances and pending reports exist.
- Missing:
  - Customer credit limits and blocked sales over limit
  - Aging buckets (current / 30 / 60 / 90+)
  - Customer statement print/email
  - Automated overdue reminders
  - Credit hold/release controls

### 10. Customer-facing display
- `resources/js/Pages/POS/CustomerDisplay.jsx` exists, but it is not wired to a route or referenced from the POS.
- Decision needed: finish and expose as a second-screen route, or remove.

### 11. Stock alerts and reorder suggestions
- `alert_quantity` and `expiry_date` fields exist, but no automated low-stock/expiry notifications or reorder suggestions were found.
- Needed:
  - Low-stock thresholds and reorder quantities
  - Expiring-soon alerts
  - Reorder suggestion list
  - Notification channels (email/Telegram/webhook)

### 12. Other enhancements worth considering
- Guided exchange flow that combines return + new sale and settles the price difference
- Product bundles/combos beyond saved sale templates
- Bulk barcode label printing (multiple products/copies per sheet)
- Layaway/instalment schedules on top of held-cart deposits
- Multi-label and batch label printing improvements

---

## Developer / extensibility features (avoid hardcoding)

Goal: let developers and advanced shops extend InfoShop through settings, events and APIs instead of editing core source files.

### 1. Custom fields builder (implemented)
- Managed master-side under **System → Custom Fields** (`CustomFieldController`, `CustomFieldService`).
- Define extra fields for Products, Customers, Suppliers, Sales, Purchases, Expenses and Employees.
- Implemented field types: text, long text, number, date, dropdown, checkbox, email.
- Field options: label, immutable key, placeholder, help text, default value, required/active toggles, sort order.
- Values are stored inside the existing `meta_data` JSON column under `custom_fields` (no new column per field).
- Implemented in forms: product create/edit, customer/supplier dialog, POS sale checkout (cash and split payments), purchase checkout, expense dialog and employee dialog.
- Server-side validation and type sanitising on every save; required fields are enforced on the server.
- Synced to counters: definitions are pulled from the master, and custom field values travel with pushed customers and sales.
- Still open: exposing custom fields as filters, report columns, exports and receipt/email template variables.

### 2. Configurable payment methods (implemented)
- Payment methods are managed master-side under **Finance → Payment Methods** and synced to counters.
- Implemented:
  - Name, immutable key, behaviour (`cash`, `standard`, `credit`, `account`)
  - Icon, colour, sort order, active toggle, show-in-POS toggle
  - Optional reference requirement with custom reference label
  - POS split-payment buttons generated from active methods
  - Cash-drawer methods create cash logs; credit/account methods update customer/vendor balances
  - Legacy labels (`Cash`, `Card`, `Cheque`, `Credit`, `Account`, `Account Balance`, `Bank`) remain supported for old data and offline counters
  - Reports, shift reports, payment list, receipts and sync understand configured methods
- Still optional later: per-store availability and method fees/rounding.

### 3. Configurable product types
- Product types are currently hardcoded as `simple`, `reload`, `commission`.
- Add no-code product type definitions:
  - Stock-managed or not
  - Commission enabled / fixed commission
  - Requires account number
  - Custom fields
  - Service / bundle / non-stock behaviour

### 4. Webhooks and business events
- Expose events such as:
  - `sale.created`, `sale.updated`, `sale.returned`
  - `payment.recorded`
  - `purchase.received`
  - `stock.adjusted`, `stock.low`, `stock.expiring`
  - `shift.opened`, `shift.closed`
  - `quotation.created`, `quotation.converted`
- Each webhook: URL, secret/signature, retry policy, delivery log
- Enables accounting, delivery, loyalty, WhatsApp/SMS and custom dashboard integrations without modifying InfoShop.

### 5. Developer API tokens and API documentation
- Sanctum already exists for counter sync tokens.
- Add separate developer API tokens with scopes.
- Endpoints for products, stock, sales, purchases, customers, payments and reports.
- OpenAPI/Swagger documentation, sandbox/test mode and token management UI.

### 6. Configurable numbering and formatting (sale invoice format implemented)
- Implemented for sale invoices in **Settings → NUMBERING**:
  - Configurable format with `{year}`, `{month}`, `{day}`, `{store}`, `{register}`, `{serial}`
  - Configurable serial padding (1–10 digits)
  - Stored in `invoice_number_settings`
  - Legacy `{year}/{register}/{serial}` numbers still parse correctly for sync and register advancement
- Still pending:
  - Numbering templates for returns, quotations, purchases and receipts
  - Configurable date/time/number format per shop locale

### 7. Template variable registry
- Receipt/email/barcode draft designer bindings are currently hardcoded in JS and PHP.
- Add a shared variable registry:
  - Built-in variables
  - Custom fields automatically available as variables
  - Computed values such as profit, tax breakdown, loyalty points, receipt link, item counts
- Expose to template designers with autocomplete so new fields work in receipts/emails without code changes.

### 8. Notification/automation builder
- Trigger → condition → channel automation:
  - Email, Telegram, webhook, WhatsApp/SMS integration
- Examples:
  - Low stock → Telegram
  - Credit balance overdue → email/webhook
  - Sale created → accounting webhook
  - Shift closed → daily summary
- Editable templates in settings instead of hardcoded notification classes.

### 9. Report builder and exports
- Saved report views with selectable columns, date filters, grouping by store/category/cashier/product
- CSV/Excel/PDF export
- Configurable report access per role
- Reduces custom report coding for each shop.

### 10. Import / export centre
- CSV/Excel import for products, batches, customers, vendors, opening stock and prices
- Validation preview / dry run before import
- Export centre for products, customers, stock, sales and ledgers
- Avoid direct database edits for bulk operations.

### 11. Plugin / add-on hooks
- Current module setting is mostly a feature flag, not a plugin system.
- Add a lightweight add-on structure:
  - Folder/manifest
  - Routes, migrations, settings, permissions, menu entries
  - Hooks/events around checkout, receipt rendering, stock adjustment and payment recording
- Allows custom shop features to live as add-ons instead of modifying core controllers.

### 12. Developer / System settings tab
- Feature flags
- API tokens and webhooks
- Scheduler/queue status
- Webhook delivery log
- Environment health checks
- Log viewer access (log viewer package already exists)
- Safe test-mode toggles for integrations

### 13. Configurable POS rules
- Quick cash buttons
- Default payment method
- Max cashier discount before manager approval
- Manager PIN for refunds/discounts/price edits
- Held-cart expiry and deposit rules
- Receipt auto-print
- Low-stock/reorder thresholds
- Session timeout
- Configurable keyboard shortcuts / quick buttons

---

## Template / design editor roadmap (parked for later)

Discussed earlier but intentionally deferred until the POS feature work is prioritised.

- Template management: save custom presets, reset to default, duplicate template, import/export JSON
- Preview sample data switcher: walk-in vs customer, discount/tax/free items, long product names, paid vs unpaid
- Copy/paste style between blocks
- Lock / hide blocks
- Per-column custom widths / ratios
- Responsive controls for email: mobile padding/font sizes, hide on mobile, per-block stacking
- Canvas tools: zoom-to-fit, grid snapping, alignment guides, multi-select
- More blocks: image upload, QR code, notes/footer, badge/highlight, social links, customer address/phone, tax breakdown, signature/stamp, promo/offer box
- Email-specific: subject line and preheader editor, test send button, conditional blocks, dark-mode preview, mobile preview toggle
- Receipt-specific: paper width presets with printer margin guides, test print, customer/shop copy selector, return policy block, QR/online view block
- Barcode-specific: multi-label sheet layout, QR code labels, batch preview, label size presets
- Workflow: autosave drafts, version history/restore, unsaved changes warning, undo history list, template change summary

---

## Suggested priority order

### POS application
1. Quotation → sale conversion and editable quotations
2. Product variants
3. Stocktake and real stock transfer documents
4. Coupons / promotions
5. Purchase edit and purchase returns
6. Inventory/product analytics and exports
7. Serial / IMEI tracking
8. Gift cards / store credit
9. Credit limits, aging and reminders
10. Stock alerts and reorder suggestions

### Developer extensibility
1. ~~Custom fields builder~~ — implemented; template variable registry still open
2. ~~Payment methods manager~~ — implemented
3. Webhooks and business events
4. ~~Configurable invoice numbering~~ — implemented for sale invoices
5. Import/export centre
6. Developer API tokens + API docs
7. Plugin/add-on hooks
8. Notification automation builder
9. Report builder
10. Developer/system settings tab
