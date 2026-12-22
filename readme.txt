=== WebMNS Inventory Bridge for Google Sheets and WooCommerce ===
Contributors: webmn
Tags: woocommerce, google sheets, stock sync, inventory management, bulk edit
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Update WooCommerce prices and stock from a shared Google Sheet by SKU, with a Dry-Run preview before any change is written.

== Description ==

WebMNS Inventory Bridge reads a Google Sheet that is shared with "Anyone with the link can view" and updates matching WooCommerce products by SKU. It does not need a Google Cloud project, service account or API key: the plugin downloads the sheet's public CSV export.

= Features =

* **Sheet connection and column mapping:** paste the sheet URL, optionally set the tab GID, and map your column headers for SKU, regular price, sale price, stock quantity and stock status. A connection test shows the first rows of the sheet.
* **Dry-Run preview:** see old and new prices and stock for every row before anything is saved.
* **Live sync:** apply the changes to simple products and product variations through the WooCommerce CRUD API. There is no limit on the number of rows.
* **Unchanged row skipping:** a hash of each row's values is stored on the product, so rows that have not changed since the last sync are skipped.
* **Sync log:** every run is recorded with its counts and duration.
* **HPOS compatible.**

= How to use =

1. In Google Sheets, click **Share** and set access to **Anyone with the link can view**.
2. Make sure the first row contains column headers, for example `sku`, `regular_price`, `sale_price`, `stock_qty`, `stock_status`.
3. Go to **WooCommerce > Inventory Bridge**, paste the sheet URL and click **Test Connection**.
4. Check the column mapping, save the settings and run a **Dry-Run**.
5. If the preview looks correct, click **Apply Live Synchronization Now**.

= Pro edition =

A separate, paid Pro edition adds scheduled background sync, price markup formulas with rounding, Price Guard, one-click rollback and custom meta field mapping. The free plugin hosted on WordPress.org works on its own and does not contain locked features.

== External services ==

This plugin connects to Google Sheets (`https://docs.google.com/spreadsheets/`) to download the CSV export of the spreadsheet URL configured by the store administrator.

* **What data is sent and when:** a standard HTTP GET request to the configured spreadsheet URL is sent when the administrator tests the connection, runs a Dry-Run or runs a sync. No customer or order data is sent to Google.
* **Terms and privacy:** provided by Google LLC — [Google Terms of Service](https://policies.google.com/terms), [Google Privacy Policy](https://policies.google.com/privacy).

The plugin includes the Freemius SDK for optional opt-in usage data and for offering the Pro edition. Data is sent to Freemius only if the administrator opts in, and includes site URL, WordPress and plugin versions and the administrator's email. [Freemius Terms](https://freemius.com/terms/), [Freemius Privacy Policy](https://freemius.com/privacy/).

== Installation ==

1. Upload the `webmns-inventory-bridge` folder to `/wp-content/plugins/`, or install the plugin from the Plugins screen.
2. Activate the plugin. WooCommerce must be active.
3. Go to **WooCommerce > Inventory Bridge** and follow the steps in "How to use".

== Frequently Asked Questions ==

= Do I need a Google Cloud service account or API key? =
No. The sheet only needs to be shared with "Anyone with the link can view".

= Is my sheet private? =
Anyone who has the link can view a sheet shared this way. Do not put confidential data in the sheet you connect.

= Which products are updated? =
Products and variations whose SKU matches a value in the SKU column. Rows with an unknown SKU are listed in the results and skipped. Variation updates can be turned off in the column mapping settings.

= Is there a limit on the number of products? =
No.

== Screenshots ==

1. Sheet connection and column preview.
2. Dry-Run results with old and new prices and stock.

== Changelog ==

= 1.3.0 =
* Renamed the plugin to WebMNS Inventory Bridge for Google Sheets and WooCommerce.
* Removed the row limit and enabled variation sync in the free plugin.
* Removed Pro-only code and settings from the free plugin.

= 1.2.1 =
* Fixed sale price protection, snapshot restoration, and CSV import of multiline cells.

= 1.2.0 =
* Added Dry-Run preview, unchanged row skipping and HPOS compatibility.
