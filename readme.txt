=== Performant Checkout Fields for WooCommerce ===
Tags: woocommerce, checkout, checkout fields, custom fields, block checkout
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add, remove, require and reorder checkout fields. Works in the classic checkout and, where WooCommerce allows, the block checkout.

== Description ==

Performant Checkout Fields for WooCommerce is in development and not yet released.

= Privacy =

The fields you add can ask shoppers for personal data, such as a tax ID or a birth date; you decide which fields to ask for. The answers are stored with each order, as order data on your own site, and kept as long as the order is kept. The plugin sends nothing anywhere: no field values, no telemetry.

The answers are included in WordPress's personal data export (Tools → Export Personal Data) and removed by its personal data erasure (Tools → Erase Personal Data), for the orders placed with that email address or by the user with that email. Erasure removes only the answers; the rest of the order, and the field labels you wrote, stay. The plugin adds suggested text for your privacy policy under Settings → Privacy.

== Frequently Asked Questions ==

= Which fields can I change on the block checkout? =

Company, Address line 2 and Phone can be hidden, required or made optional, using the same setting as the classic checkout. Fields you add can go in Contact, Address or Order information. WooCommerce does not let a plugin reorder or change the other core fields on the block checkout, so the Core fields tab shows them as not changeable there.

= Why can't I remove the country or postcode field? =

WooCommerce, payment gateways and tax calculation need first name, last name, email, country, state, postcode, town / city and address line 1. They are shown locked on the Core fields tab; you can still change their label and placeholder.

= What happens to required fields with Apple Pay, Google Pay or PayPal express buttons? =

Express buttons take the payment without showing the checkout form, so the fields you added are never asked for. When a field you added is required and an express payment method is active, the Added fields tab says: "Express payment buttons (Apple Pay, Google Pay, PayPal) don't show added fields. Required fields: <labels>. On the classic checkout those orders are placed with the fields empty and marked "Not collected"; on the block checkout WooCommerce refuses the payment, and the shopper has to use the checkout form." Optional fields change nothing for express buttons.

= What do the Checkout fields messages in Site Health mean? =

Site Health → Status shows a "Checkout fields" test. It says "Checkout fields are working" when nothing is wrong. Otherwise it lists:

* "Checkout fields are off: WooCommerce <version> is older than <minimum>." Update WooCommerce.
* "Your checkout page doesn't show WooCommerce's checkout, so added fields can't appear." Set a page with the Checkout block or the [woocommerce_checkout] shortcode as the checkout page in WooCommerce → Settings → Advanced.
* "<Plugin> also changes <field>; our setting may not apply." Change the field in one plugin only.

Each comes with a Learn more link.

= Where do I get help? =

Open WooCommerce → Checkout fields, scroll to Diagnostics, choose "Copy diagnostics" and paste the text into your support request. It lists versions, your field settings and any problems found; it has no field labels, order data or emails, and nothing is sent anywhere. The same facts are in Tools → Site Health → Info under "Performant Checkout Fields".

== For developers ==

`perfcf_get_order_values( $order )` returns the added-field values of an order, from the classic or the block checkout, as a list of `array( 'key' => string, 'label' => string, 'value' => string )`, in the order the fields had when the order was placed. `$order` is a `WC_Order` or an order id; anything else gives an empty array. A checkbox's value is "Yes"; an address field with a shipping value adds a second entry keyed `shipping_<key>`.

The `perfcf_order_values` filter receives that list and the order (or null) and may add, change or remove entries. A result that is not an array is replaced by an empty array.

== Changelog ==

= 0.1.0 =
* In development.
* Uninstall also removes the plugin's order meta (field values, labels, not-collected notes) from every order, 500 orders at a time, unless "Keep data" is ticked. WooCommerce must be active at uninstall for this; otherwise the order meta stays.
* Copy diagnostics: a plain-text block on the plugin's screen and in Site Health → Info, to paste into a support request.
* Privacy: added-field values are in WordPress's personal data export, removed by its erasure, and the plugin suggests privacy policy text.
* Order values: a "Checkout fields" box on the order screen, and the values in order emails, on the thank-you page and in My Account → Orders → View.
* Textarea values keep their line breaks in those HTML views, and stay escaped.
* Added fields: a "Show this field" section on the add and edit form: show a field only when another field has a value, or when the cart has chosen products or categories. On the block checkout the field is always shown and never required.
* Classic checkout: a field with a cart rule is left out when the cart doesn't match, and a field whose condition or cart rule doesn't apply at the order is neither required nor stored (express payments don't mark it "Not collected"). A deleted product or category is removed from the rules.
* Express buttons: the Added fields tab warns when a required added field exists and an express method is active; on the classic checkout an express order is placed and the missing fields are recorded and shown as "Not collected" in the order screen's Checkout fields box.
* Runs only with WooCommerce 11.2 or newer; otherwise stays inert.
* Classic checkout: added fields, removed or required core fields and the field order apply to the checkout.
* Core fields tab: hide, require, relabel core fields; protected fields locked; block checkout limits stated.
* Classic checkout: added fields' values are checked on the server and saved on the order, with their labels as placed.
* Core fields tab: drag and drop, or Move up / Move down buttons, to reorder the classic checkout fields in each section.
* Block checkout: added fields are registered with WooCommerce and Company, Address line 2 and Phone follow the Core fields tab; labels as placed are saved on the order.
* Uninstall removes the plugin's settings, unless "Keep data" is ticked (each site decides for itself on a network).
* Adds WooCommerce → Checkout fields, with an "Added fields" tab to add, edit and delete text, select, checkbox and date fields.
