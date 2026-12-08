# Boutique POS & Inventory — project guide

A Windows desktop app (WinForms, .NET Framework 4.8) for a clothing boutique:
inventory, point of sale, sales history/refunds, Code 128 barcode labels,
receipts, and Bluetooth barcode scanner support (HID keyboard mode and SPP serial mode).

## Hard constraints (read before changing code)
- **No SDK install required.** The app is compiled with the C# compiler built into Windows:
  `C:\Windows\Microsoft.NET\Framework64\v4.0.30319\csc.exe`. Build with `.\build.ps1`.
- That compiler only supports **C# 5**. Do NOT use: string interpolation `$"..."`, `?.`, `??=`,
  `nameof`, expression-bodied members `=>` on members, auto-property initializers, `out var`,
  tuples, pattern matching, local functions. Lambdas, LINQ, generics and optional params are fine.
- **No NuGet packages.** Only framework assemblies (System, System.Core, System.Data, System.Drawing,
  System.Security, System.Web.Extensions, System.Windows.Forms, System.Xml). Barcode encoding (Code 128B) is hand-written in `src/Code128.cs`.
  MySQL is reached through **System.Data.Odbc + MySQL Connector/ODBC**, which the installer installs. The web API is reached
  with `HttpWebRequest` + `JavaScriptSerializer` (`src/ApiStore.cs`).
- UI is built in code (no designer files). Use `Ui.S(px)` for any fixed pixel size so it scales with DPI.
- **Data goes through the `DataStore` facade only** (`SaveProduct`, `ChangeQuantity`, `RecordSale`, `RefundSale`,
  `SalesBetween`, `SaveSettings`...). Never mutate `DataStore.Data` and persist it by hand. The back-end is
  `XmlStore` (offline file), `MySqlStore` (local or other MySQL) or `ApiStore` (our Laravel web server), chosen by `db.config`.
  With `ApiStore`, the server assigns sale numbers and totals, and `InsertSale` copies them back onto the `Sale`.
- Data folder: `%ProgramData%\BoutiquePOS` when installed; `bin\Data` for dev builds (`bin\portable.txt`).
- Money is `decimal`; round with `SaleMath.R()` (2 dp, away from zero).
- **RBAC everywhere** (`src/Security.cs`): staff sign in at start (`LoginForm`); `Session.Current` holds the permissions.
  Every `DataStore` write calls `Session.Require(...)`, and screens call `ApplyPermissions()`. Permission keys, default roles
  and the password hash format (`pbkdf2-sha256$100000$salt$hash`) MUST match `web/app/Services/Pos/Permissions.php` and
  `PasswordHasher.php`. Accounts are in the `staff` / `staff_roles` tables (POS schema v2), or in the XML file when offline.
  Built-in Admin role id 1 = "*". Rules: at least one active Admin, and nobody can disable or delete themselves.
- **POS schema v3/v4**: `sales.channel` (web POS sales channel; blank = register sale, reported as "In store") and
  `sale_lines.unit_cost` (item cost captured when the sale is recorded, NULL = not recorded). Never backfill
  `unit_cost` from current product costs: reports treat missing costs as incomplete on purpose.

## Layout
- `src/Program.cs` — entry point, DPI awareness, `--selftest <outdir>` mode used by QA.
- `src/Models.cs` — Product, Sale, SaleLine, StoreSettings, AppData, SaleMath.
- `src/DataStore.cs` — the data facade used by all screens (store first, then cache).
- `src/Storage.cs` — `IStore`, `XmlStore`, `MySqlStore` (schema migrations, ODBC queries), sample data.
- `src/DbConfig.cs` — `AppPaths`, `db.config` (DPAPI-encrypted password), ODBC driver detection.
- `src/DatabaseSetupForm.cs` — first-run wizard: this PC / cloud (Forge) / other server / offline.
- `installer/` — Inno Setup script, prerequisite downloader, local MySQL setup/removal scripts.
- `src/Code128.cs` — Code 128B encoder and pixel-exact bar drawing.
- `src/ScannerService.cs` — keyboard-wedge burst detection (IMessageFilter) + SerialPort (SPP).
- `src/Printing.cs` — label layouts (Avery 5160 sheet, roll labels) and receipt printing.
- `src/MainForm.cs` and `src/*Panel.cs` — the tabs: Sell, Inventory, Sales, Labels, Settings.
- `src/Dialogs.cs` — product editor, item picker, prompt.

## Build / run / test
```powershell
.\build.ps1                 # -> bin\BoutiquePOS.exe
.\bin\BoutiquePOS.exe
.\bin\BoutiquePOS.exe --selftest .\selftest-out   # writes report.txt + PNG screenshots, exit code 0 = pass
.\bin\BoutiquePOS.exe --dbtest localhost 3306 boutique_test user pass   # MySQL store tests (throwaway DB!)
.\bin\BoutiquePOS.exe --apitest http://127.0.0.1:8123 <adminUser> <adminPassword> # web API tests (test server!)
.\build-installer.ps1       # -> dist\BoutiquePOS-Setup-<ver>.exe (needs Inno Setup 6; downloads prerequisites once)
```
Version number lives in `src/AssemblyInfo.cs` and `installer/BoutiquePOS.iss` (keep both in sync).

## Web server project (`web/`)
A Laravel 13 app (PHP 8.5 via Laravel Herd) for our web servers, deployed with Forge. It is separate from the
Windows app, and none of the C# 5 rules above apply to it. Run commands from inside `web/`:
```powershell
php artisan serve      # http://127.0.0.1:8000  (or use Herd: http://web.test after `herd link`)
php artisan test
```
It hosts the **POS API v1** (`web/routes/api.php`, reference in `web/docs/API.md`): staff sign-in (`POST /auth/login`, expiring
Sanctum sessions, first admin via `php artisan pos:admin`), role checks on every route (`pos.can:` middleware), products, sales with server-side totals and retry protection (`client_ref`), refunds,
shared settings, and reports. Business logic is in `web/app/Services/Pos/` (report maths in `Services/Pos/Reports/`, formulas documented there), and tests are in `web/tests/Feature/Pos/` and `web/tests/Feature/Web/`.
Money math (`Money::saleTotals`) must stay identical to `SaleMath.Compute` in the Windows app.

The same app serves the **public storefront** (`/`, `/shop`, live stock grouped by `App\Services\Pos\Catalog`) and the
**staff back office** (`/login`, `/admin`: dashboard, browser POS, online inventory). Back-office pages use the session guard
`staff` (the `Staff` model is Authenticatable, but passwords are checked with `PasswordHasher`) plus `staff.session` and the
`pos.can:` middleware. Item writes go through `ProductService` and sales through `SaleService`, shared with the API. Views are
Blade, with plain CSS/JS in `web/public` (no npm build). Demo stock: `php artisan pos:demo-data`.
**Parcel tracking** (Laravel-owned `pos_sellers`, `pos_parcels`, `pos_parcel_lines`): stock sent to external sellers on
consignment, without a price. `ParcelService` moves stock through `Inventory::change` (reasons `parcel`, `parcel return`,
`parcel cancelled`, reference = parcel code `PCL-00001`). Seller dashboards: `Reports/SellerInsights`; per-item reports
(Reports → Product reports, linked from Inventory): `Reports/ProductInsights`. Reuses existing permissions: viewing needs
inventory access, sending/returns/cancel need `stock.adjust` (no new permission keys, so the Windows app is unchanged). Deleting a parcel or seller needs `settings.manage` and a reason: pieces still with the seller go back into stock (reason `parcel deleted`), and a snapshot goes to `pos_fin_audit` (subject `parcel` / `seller`).
**Financials** (`/admin/financials`: Summary | Ledger | Performance; Reports → Financial recap). The ledger is derived, not
stored: sales (+total on sale_date) and cancelled/refunded sales (−total on refund_date) from the POS tables, plus the
Laravel-owned `pos_fin_adjustments` (manual income/expense; cancelling adds a reversal row; active ones can be edited, and delete removes an adjustment together with its reversal). Every create/edit/cancel/delete writes a before/after JSON snapshot to `pos_fin_audit` (Financials → Change history), which the app never edits or deletes. Web "Cancel order"
(`Finance\Cancellations`) marks the sale refunded through `SaleService::refund` and records `pos_sale_cancellations`. A cancelled order can then be deleted (`settings.manage`, reason required): sale, lines, cancellation and retry key are removed after a snapshot goes to `pos_fin_audit` (subject `sale`); stock_movements are kept.
Every write is idempotent via `client_ref`. Accounting period start day (`Finance.periodStartDay`, default 1) and tender
details with QR codes (`Checkout.tenderDetails`, files on the public disk under `tender-qr/`) live in `settings`.
Code: `app/Services/Pos/Finance/`. Permissions: view `sales.view`, adjustments `settings.manage`, cancel order `refund`.
**Discounts** (web POS). Besides `discount_percent`, a sale can carry a peso discount (`discount_fixed`, optional reason). It goes into
`Money::saleTotals` as `$fixedDiscountCents` (default 0, so totals for register sales are unchanged) and is added to `sales.discount_amount`.
When an off-store channel (anything other than blank / "In store") pays less than the total, the POS asks whether to record the gap as a
discount ("Short payment from <channel>"). Laravel-owned tables keep the detail for reports: `pos_sale_discounts` (peso discount, reason, channel)
and `pos_sale_line_discounts` (catalogue price vs price charged per line). Both are snapshotted and removed when a cancelled order is deleted.
Reports → Discounts (`Reports/DiscountInsights`, `sales.view`) shows discounts by channel, product, reason and order. The Windows app is not
changed; a price lowered at a register has no list price, so it is not broken out per item.
**Colour swatches**: the exact shade of each colour name is picked with a colour picker (item editor, Settings → Colour swatches)
and stored as JSON in `settings` (`Catalogue.colorHex`, `App\Services\Pos\ColorPalette`). An item can list several colours in
`products.color` ("Black, Red"; split on `,` `&` `+`), so the Windows app is unchanged. `Look::hex` / `Look::swatch` read the palette first,
so Inventory, reports and the storefront show the same colour. The storefront removes plain white/black photo backdrops in the
browser (`storefront.js`), but skips it when the item itself is that tone (`data-tones`), so a white shirt is never erased.

Local dev uses SQLite (`web/.env`). On Forge, point `.env` at the server's MySQL. The POS tables (`products`, `sales`,
`sale_lines`, `stock_movements`, `counters`, `settings`, `schema_info`) are owned by `MySqlStore` migrations (see the
`database-engineer` agent). Laravel's `create_pos_tables` migration only creates them if they're missing and must never
alter or drop them. Schema changes start in `MySqlStore` and are then mirrored there.
If `artisan` says a directory "must be present and writable", OneDrive set the read-only flag:
`attrib -R storage /S /D` and `attrib -R bootstrap\cache /S /D`.

## Agents
Project agents live in `.claude/agents/`: `pos-architect`, `pos-developer`, `database-engineer`,
`hardware-integrator`, `qa-tester`. Use them for future feature work.
