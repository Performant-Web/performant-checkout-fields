=== Performant Checkout Fields for WooCommerce ===
Contributors: performantweb
Tags: woocommerce, checkout, checkout fields, custom fields, block checkout
Tested up to: 7.2
Requires at least: 6.8
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add, remove, require and reorder checkout fields. Works in the classic checkout and, where WooCommerce allows, the block checkout.

== Description ==

Performant Checkout Fields for WooCommerce adds, removes, requires and reorders checkout fields, without extra screens or notices on your shop.

* Classic checkout: add text, select, checkbox and date fields in billing, shipping or order notes; remove, require, relabel and reorder the removable core fields.
* Block checkout: add fields in Contact, Address or Order information, and hide or require Company, Address line 2 and Phone. The other core fields and their order can't be changed there, because WooCommerce does not allow it.
* Values are stored as order meta and shown on the order screen, in order emails, on the thank-you page and in My Account → Orders.
* Protected fields (the ones WooCommerce, payment gateways and tax calculation need) are locked.
* No notice, banner or pop-up. None of the plugin's scripts or styles load outside the checkout, the order screen and its own settings screen. Nothing is sent anywhere.
* Textarea and radio fields are available too; on the block checkout a radio is drawn as a select and a textarea as a one-line text field.
* Classic checkout: show an added field only when another added field has a given value, or only when the cart holds chosen products or categories (up to 20). The server applies the rule too, so a hidden field is never required and its value is never stored.
* Block checkout: such a rule is applied where WooCommerce's checkout gives the plugin what the rule reads (another added field's value, products in the cart). Any other rule leaves the field always shown and never required, and the form says so under the rule.

== Privacy ==

The fields you add can ask shoppers for personal data, such as a tax ID or a birth date; you decide which fields to ask for. The answers are stored with each order, as order data on your own site, and kept as long as the order is kept. The plugin sends nothing anywhere: no field values, no telemetry.

The answers are included in WordPress's personal data export (Tools → Export Personal Data) and removed by its personal data erasure (Tools → Erase Personal Data), for the orders placed with that email address or by the user with that email. Erasure removes only the answers; the rest of the order, and the field labels you wrote, stay. The plugin adds suggested text for your privacy policy under Settings → Privacy.

== Frequently Asked Questions ==

= Which fields can I change on the block checkout? =

Company, Address line 2 and Phone can be hidden, required or made optional, using the same setting as the classic checkout. Fields you add can go in Contact, Address or Order information. WooCommerce does not let a plugin reorder or change the other core fields on the block checkout, so the Core fields tab shows them as not changeable there.

= Why can't I remove the country or postcode field? =

WooCommerce, payment gateways and tax calculation need first name, last name, email, country, state, postcode, town / city and address line 1. They are shown locked on the Core fields tab; you can still change their label and placeholder.

= What happens to required fields with Apple Pay, Google Pay or PayPal express buttons? =

Express buttons take the payment without showing the checkout form, so the fields you added are never asked for. When a field you added is required and an express payment method is active, the Added fields tab says: "Express payment buttons (Apple Pay, Google Pay, PayPal) don't show added fields. Required fields: <labels>. On the classic checkout those orders are placed with the fields empty and marked "Not collected"; on the block checkout WooCommerce refuses the payment, and the shopper has to use the checkout form." Optional fields change nothing for express buttons.

= Can a field show only for some answers or some products? =

Yes, on the classic checkout. Under "Show this field", choose "Only when…" and then either another added field with a test and a value, or products or categories the cart must hold (up to 20). Each field has one condition, with no chains: a field whose condition is another conditional field can't be the source of a condition. Both parts must hold when you use both. A variation counts as its product.

= Why is my conditional field always shown on the block checkout? =

On the block checkout a rule is applied where WooCommerce's checkout gives the plugin what the rule reads: another added field's value and products in the cart. For any other rule, such as one on product categories, the field is always shown and never required, and the form says so under the rule. A rule naming a variable product is not applied there either: the block checkout lists the chosen variation, not its product. The classic checkout applies every rule.

= What do the Checkout fields messages in Site Health mean? =

Site Health → Status shows a "Checkout fields" test. It says "Checkout fields are working" when nothing is wrong. Otherwise it lists:

* "Checkout fields are off: WooCommerce <version> is older than <minimum>." Update WooCommerce.
* "Your checkout page doesn't show WooCommerce's checkout, so added fields can't appear." Set a page with the Checkout block or the [woocommerce_checkout] shortcode as the checkout page in WooCommerce → Settings → Advanced.
* "<Plugin> also changes <field>; our setting may not apply." Change the field in one plugin only.

Each comes with a Learn more link.

= What do the messages on the Checkout fields screen and the checkout mean? =

On the Checkout fields screen, when you add or edit a field:

* "Add a label." Type the label shoppers see.
* "Choose a field type." Pick text, select, checkbox or date.
* "Choose where the field goes." Pick billing, shipping, order notes, or a block checkout section.
* "Add at least one option" Add the choices for a select field.
* "Use lower-case letters, numbers and underscores for the key, starting with a letter." Change the key.
* "The key <key> is already used by the field <field>." Pick another key, or edit the other field.
* "WooCommerce uses the key <key>." Pick another key; WooCommerce owns that name.
* "Another plugin uses the key <key>." Pick another key; that name belongs to another plugin.
* "You have <number> fields, the limit. Delete one to add another." Delete a field before adding one.
* "WooCommerce, payment gateways or tax calculation need this field." That core field can't be removed or hidden; you can still change its label.
* "Choose a field that is always shown" Pick a field that has no condition or cart rule of its own.
* "Add another field first" Add another added field before you choose it as the condition.
* "Its condition's field was deleted" The field is always shown until you pick a new condition; the list marks the row.
* "Choose a field, or products or categories, or pick Always." Choose the field, the products or the categories, or pick Always.
* "Other fields are shown only when this one has a value, so it must always be shown." Make this field Always before other fields depend on it.
* "Choose at least one product or category." Choose one, or pick another way to show the field.
* "You can choose up to 20 products and categories. Remove one to add another." Remove one to add another.
* "All products and categories of its rule were deleted, so it is always shown." Add a product or category, or pick Always.

At checkout, when a shopper's answer is not accepted:

* "<label> is a required field."  Fill in the field.
* "<label> is too long. Use 1,000 characters or fewer." Shorten the answer.
* "<label>: choose one of the options." Pick one of the choices shown.
* "<label>: enter a date as YYYY-MM-DD." Enter the date in that format.

= Where do I get help? =

Open WooCommerce → Checkout fields, scroll to Diagnostics, choose "Copy diagnostics" and paste the text into your support request. It lists versions, your field settings and any problems found; it has no field labels, order data or emails, and nothing is sent anywhere. The same facts are in Tools → Site Health → Info under "Performant Checkout Fields".

== For developers ==

`perfcf_get_order_values( $order )` returns the added-field values of an order, from the classic or the block checkout, as a list of `array( 'key' => string, 'label' => string, 'value' => string )`, in the order the fields had when the order was placed. `$order` is a `WC_Order` or an order id; anything else gives an empty array. A checkbox's value is "Yes"; an address field with a shipping value adds a second entry keyed `shipping_<key>`.

The `perfcf_order_values` filter receives that list and the order (or null) and may add, change or remove entries. A result that is not an array is replaced by an empty array.

The `perfcf_protected_fields` filter receives the list of protected core field keys. It can add keys; a default that is removed is put back, so a protected field can't be unprotected.

The `perfcf_field_args` filter receives the array passed to `woocommerce_register_additional_checkout_field()` for each added field on the block checkout, and the stored definition as the second argument.

The `perfcf_field_applies` filter receives `true` for an added field whose condition and cart rule hold, the field definition and the submitted values, and returns the decision. It is not called for a field already hidden, so it can hide a field but never show one that doesn't apply, and it never touches a protected core field.

The `perfcf_express_methods` filter receives the ids of the payment gateways that count as express methods (the Added fields tab warning and the classic checkout's express handling use them); it can add ids.

== Screenshots ==

1. The Added fields tab, with three added fields: PO number, Gift note and Tax ID.
2. The Core fields tab: change the label and placeholder of the core fields, and hide or require the ones WooCommerce allows.
3. The classic checkout, with a "PO number" field in the order notes section.
4. The order screen's "Checkout fields" box, showing the PO number a shopper entered.

== Changelog ==

= 0.1.0 =
* Block checkout: conditions and cart rules on another added field's value or on products are applied; other rules keep the field always shown and optional.
* Block checkout: a cart rule naming a variable product keeps the field always shown and optional, so a variation in the cart no longer hides it.
* Add text, select, checkbox, date, textarea and radio fields to the classic checkout, in billing, shipping or order notes.
* Add text, select, checkbox, date, textarea and radio fields to the block checkout, in Contact, Address or Order information. A radio shows as a select and a textarea as a one-line text field there.
* Hide, require, relabel and reorder the removable core fields on the classic checkout. On the block checkout, hide or require Company, Address line 2 and Phone.
* Protected fields that WooCommerce, payment gateways and tax calculation need stay locked.
* Show an added field only when another added field has a given value, or when the cart holds chosen products or categories (classic checkout only).
* Added field values appear on the order screen, in order emails, on the thank-you page and in My Account → Orders.
* Privacy: added field values are included in WordPress's personal data export and removed by its erasure, and the plugin suggests privacy policy text under Settings → Privacy.
* Express buttons (Apple Pay, Google Pay, PayPal): the Added fields tab warns when a required added field would not be asked for.
* Site Health → Status has a Checkout fields test, and Copy diagnostics on the Checkout fields screen gives text to paste into a support request.
* Deleting the plugin removes its settings and the values it saved on orders, unless you tick Keep data.
