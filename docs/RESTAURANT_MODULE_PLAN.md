# Restaurant Module Plan

Status: **Planned — not started**
Scope: Core restaurant operations for InfoShop web POS (Phase 1)

## Confirmed decisions

- **First release scope:** Core restaurant module
- **Platform:** Web POS first (Flutter later)
- **Multi-terminal:** Single counter first (KDS may be opened on a second screen/tab on the same counter; multi-device live sharing later)
- **Kitchen output:** KDS screen + station printers
- **Modifiers/add-ons:** Included in first release

Assumption for Phase 1: tips/service charge, reservations/waitlist, QR table ordering and delivery/online ordering are deferred unless explicitly requested.

---

## 1. Foundation & configuration

### Module/permissions
- Add a **Restaurant mode** setting (store-level/module toggle).
- Add permissions: `restaurant` (floor/POS/orders) and `kitchen` (KDS access).
- Add navigation links for **Floor** and **Kitchen Display**.
- Existing roles get the new permissions via migration, following the payment methods/custom fields pattern.
- Master-only wrappers for setup screens; counters use synced configuration.

### New tables
- `restaurant_areas` — name, sort order, active.
- `restaurant_tables` — area, table name/number, seats, sort order, active.
- `kitchen_stations` — name, printer label, auto-print toggle, active.
- `kitchen_station_collection` — maps product categories to stations.
- `modifier_groups` — name, single/multiple selection, required, min/max selections, sort order.
- `modifiers` — group, name, price adjustment, sort order, active.
- `product_modifier_group` — assigns modifier groups to products.
- `kitchen_tickets` — one ticket per station/round, table/order snapshot, items snapshot, status, timestamps.
- `product_availability_blocks` — temporary 86/sold-out list per store.

### Extend existing models
- `held_carts` — extend into table orders with:
  - `order_type` (`dine_in`, `takeaway`, `counter`)
  - `restaurant_table_id`
  - `guests`
  - `bill_requested_at`
  - `sale_id` (link after checkout)
- Line items inside held carts carry:
  - modifiers snapshot
  - kitchen notes
  - sent round/timestamp
  - kitchen status
- `sale_items.meta_data` (already exists) stores modifiers/notes.
- `sales.meta_data` (already exists) stores table/area/guests/order type/restaurant order reference.

---

## 2. Setup screens

New **Restaurant Setup** area (master-managed):
- **Areas & tables** — add/edit/delete areas and tables, seat counts, order.
- **Kitchen stations** — configure stations, printer label, auto-print, map categories to stations.
- **Modifier groups** — configure groups and options with prices.
- **Product form** — add a "Modifiers / Add-ons" section to assign groups to a product.

Sync:
- Areas, tables, stations, category mappings and modifier definitions replicate **master → counter**.
- Table orders/held carts continue using the existing held-cart sync.
- Sale push payloads include item-level `meta_data` and restaurant sale meta so counters push modifiers/table details with the sale.
- Kitchen tickets stay local to the counter for the single-counter first release.

---

## 3. Modifiers & cart changes

- Adding a product with modifier groups opens a **modifier picker**.
- Required groups must be satisfied; multiple/min/max selections validated on both frontend and backend.
- Modifier price adjustments update the line price.
- Each cart line can have a **kitchen note** (e.g. "no onions").
- Cart shows selected modifiers and notes under the product name.
- Editing a cart line allows changing modifiers/notes.
- Checkout validates modifier IDs/prices against the database and persists:
  - selected modifiers in `sale_items.meta_data`
  - adjusted unit price
  - item notes
- Receipts show modifier lines/notes under the item name.

---

## 4. Floor & table orders

- **Floor view** grouped by dining area:
  - table cards with status: free / occupied / bill requested
  - guests, open total, time open
- **Open order flow:**
  - click free table → start order with guests and order type
  - add items/rounds, send to kitchen, save table order
  - click occupied table → load order into POS cart
- **Table actions:**
  - move table
  - merge tables
  - transfer table
  - request bill
  - clear/cancel order
- POS cart header shows active table/order type/guests.
- Checkout from a table:
  - completes sale using existing checkout/payment flow
  - links sale to held cart/table
  - marks table order completed and frees the table
  - keeps held carts working as before for non-table holds
- **86 / sold-out:**
  - quickly mark product/batch unavailable from POS or kitchen screen
  - blocked on POS and highlighted on KDS
  - optional expiry time (e.g. end of day)

---

## 5. Kitchen operations

### Send to kitchen
- "Send to Kitchen" sends only **new unsent lines**.
- Creates one `kitchen_ticket` per station/round based on category routing.
- Ticket snapshot includes table, order type, guests, ticket number, round, items, modifiers, notes.
- Removing/modifying an already-sent line creates a **void/change alert** on the KDS.
- Ticket numbering per counter/round.

### KDS screen (`/kitchen`)
- Touch-friendly full-screen layout.
- Station selector.
- Ticket cards with:
  - ticket number, table/order type, time waiting
  - item qty, modifiers, notes
  - aging colour/timer
- Status flow: **New → Preparing → Ready → Served**, plus recall.
- Auto-refresh with short polling (works on single counter; no websockets needed initially).
- Sound/new-ticket highlight optional.
- Reprint ticket action.

### Station printers
- Kitchen ticket print layout for 58mm/80mm thermal printers.
- Per-station printer label and auto-print setting.
- Printing uses a browser print window/ticket template in Phase 1.
- Silent automatic ESC/POS/network printing would need a local print bridge — later enhancement unless required immediately.

---

## 6. Code areas affected

Backend:
- New migrations, models, controllers, services:
  - `Restaurant\AreaController`, `TableController`, `StationController`, `ModifierGroupController`
  - `RestaurantOrderController`
  - `KitchenDisplayController`
  - `RestaurantOrderService`, `KitchenTicketService`, `RestaurantPrintService`
- `POSController` — restaurant props, modifier validation, table/order metadata, checkout integration.
- `HeldCartController` — extend for table orders and conversion.
- `SyncController` + `ClientSyncService` — replicate restaurant config and sale item metadata.
- `ReceiptDataService` — show modifiers/notes/table info.
- `CorePermissions`, `routes/web.php`, `config/pos.php`.

Frontend:
- New components/pages:
  - `Restaurant/Setup.jsx`
  - `Restaurant/Floor.jsx`
  - `Kitchen/Display.jsx`
  - modifier picker dialog
  - kitchen ticket print view
- Extend:
  - POS page / cart context / cart item / product item / cart footer
  - Product form with modifier-group assignment
  - Receipt renderer/template for item modifiers
  - Sidebar navigation / POS mode shortcut for Floor and Kitchen

---

## 7. Implementation order

1. **Foundation:** migrations, models, permissions, module setting, setup CRUD + UI.
2. **Modifiers:** product assignment, POS modifier picker, cart pricing, checkout validation/persistence, receipt display.
3. **Floor/table orders:** extend held carts, floor view, open/resume/move/merge/transfer, checkout closes table.
4. **Kitchen:** send-to-kitchen rounds, station routing, KDS screen, statuses, ticket printing, 86 list.
5. **Sync & hardening:** config replication, sale item meta sync, client-mode permissions, edge cases.
6. **Tests & browser verification:** backend feature tests, build, full browser flows (create floor → open table → modifiers → send kitchen → KDS → checkout → receipt).

---

## Decisions still to confirm before implementation

1. **Printer output:** browser print window per station acceptable for Phase 1, with silent ESC/POS/network printing later?
2. **Modifiers:** price-only add-ons for Phase 1 (no automatic ingredient/stock deduction)?
3. **Floor UI:** table-card grid grouped by area first; drag-and-drop visual floor plan later?
4. **Deferred:** tips/service charge, reservations/waitlist, QR ordering, delivery/online ordering — confirm they stay out of Phase 1.
5. **Order types:** include `dine_in`, `takeaway` and `counter` in Phase 1?
