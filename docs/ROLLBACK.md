# Rolling back Performant Checkout Fields for WooCommerce

For site owners and developers. Every claim here was checked against `uninstall.php`, `performant-checkout-fields-for-woocommerce.php`, `src/Plugin.php`, `src/Lifecycle.php` and the storage classes named in the table.

## Before you change anything

1. **Take a database backup.** The plugin stores its field definitions in one option and its values in order meta. A zip of an older version does not change data written by a newer one.
2. **If you want to keep the data, tick "Keep data" first.** It is on the WooCommerce → Checkout fields screen. Deleting the plugin with it unticked removes the plugin's settings and order meta (see below). The choice is made per site; on a multisite network each site decides for itself.

## Going back to a previous zip

- **Version 0.1.0 is the first release.** There is no earlier zip from us, so going back to "before the plugin" means deactivating it (below) or deleting it.
- **For a later release,** install the previous version's zip from your backup, or from WordPress.org if it still offers that version. Then check the Checkout fields screen and a test order. The plugin does not migrate data downwards: an older version reads the stored data as it was written and does not promise to understand a newer layout.

## What deactivating does

Deactivating stops the plugin's code from running. It deletes nothing.

- **Stops:** the added fields and the core-field changes on the classic and block checkouts (WooCommerce shows its own fields again); the Checkout fields screen; the "Checkout fields" box on the order screen; the values in order emails, on the thank-you page and in My Account; the Site Health test and the Diagnostics section; the personal data exporter and eraser.
- **Keeps:** every option and every order meta row listed below.
- **Creates nothing** that would need removing: the code schedules no events, creates no tables and sets no transients or user meta.

Because the personal data exporter and eraser are not registered while the plugin is inactive, answer a personal data request with the plugin active.

## What the plugin leaves in the database

| Where | What it holds | Removed by uninstall, with "Keep data" unticked |
| --- | --- | --- |
| Option `perfcf_fields` | The added fields (key, type, label, location, options, condition and cart rules) and the core-field settings | Yes |
| Option `perfcf_keep_data` | Your "Keep data" choice | Yes |
| Order meta `_perfcf_labels` | The label of each added field as it was when the order was placed | Yes, only if WooCommerce is active at uninstall |
| Order meta `_perfcf_<key>` and `_perfcf_shipping_<key>` | Classic checkout values | Yes, only if WooCommerce is active at uninstall |
| Order meta `_perfcf_not_collected` | Keys of required fields an express payment skipped | Yes, on orders that also have the `_perfcf_labels` row (uninstall finds orders by that row) |
| Order meta `_wc_other/perfcf/<key>`, `_wc_billing/perfcf/<key>`, `_wc_shipping/perfcf/<key>` | Block checkout values, written by WooCommerce | Yes, only if WooCommerce is active at uninstall |

Notes:

- Uninstall removes the order meta in batches of 500 orders, and only when WooCommerce is active at that moment. If WooCommerce is not active, the options are still removed and the order meta stays. Activate WooCommerce and delete the plugin again to clear it.
- Nothing else is written: no custom tables, no scheduled events, no transients, no user meta and no WooCommerce settings. The three block-checkout settings the Core fields tab changes (Company, Address line 2, Phone) are read through filters and stored nowhere.
- WooCommerce's own order data is never changed by deactivation or uninstall, only the keys above.

## Checking a rollback

- After deactivating: the checkout shows WooCommerce's default fields, and the order screen no longer shows the "Checkout fields" box. The order meta rows above are still there.
- After reinstalling the same version with "Keep data" ticked: the fields and the values come back as they were.
- After a delete with "Keep data" unticked and WooCommerce active: `perfcf_fields`, `perfcf_keep_data` and the order meta above are gone.
