# SPEC: Performant Checkout Fields for WooCommerce

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-checkout-fields-for-woocommerce` (free on WordPress.org when checked 2026-12-25; recheck before submission). The repository is `performant-checkout-fields` |
| Status | draft |
| Category | store-operations |
| Last updated | 2026-12-30 |
| Minimum versions | WordPress 6.8, PHP 8.0, WooCommerce: the current release and the one before it (factory `research/PRODUCTION_PROFILE.md`); the block checkout part needs the WooCommerce version that has `woocommerce_register_additional_checkout_field` (§15 item 1) |
| Research | factory `research/performant-checkout-fields.md` (figures of 2026-12-25) |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfcf_` (options, meta, hooks); namespace `Performant\CheckoutFields`; text domain `performant-checkout-fields-for-woocommerce` |

## 1. One-liner

Add, remove, require and reorder checkout fields. Works in the classic checkout and, where WooCommerce allows, the block checkout.

(122 characters.)

## 2. The problem and who has it

WooCommerce's checkout asks for fields many stores don't need (company, phone, a second address line) and has none that some stores do (a PO number, a tax ID, a delivery note, "how did you hear about us"). Two checkouts now exist, and the block one is stricter about what a plugin may change. Store owners want one screen that does the job without slowing the checkout or nagging.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Store owner | Remove fields they don't need, make some required, add a PO number or tax ID | It works on the checkout their theme uses; the values appear on the order, in emails and on invoices |
| B2B store owner | Collect a PO number or tax ID on every order | The value is on the order screen and the email without extra work |
| Shopper | Check out quickly | Fewer fields, clear errors, no pop-ups |
| Developer or agency | Hand over a store that stays working after WooCommerce updates | Documented hooks, plain order meta, no private tables |

## 3. Evidence: the pains we fix

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | "does not work", "plugin does not work due to Errors" | [does not work](https://wordpress.org/support/topic/does-not-work-1639/), [Terrible Support – Plugin does not work due to Errors](https://wordpress.org/support/topic/terrible-support-plugin-does-not-work-due-to-errors/), [Bad support, plugin errors](https://wordpress.org/support/topic/bad-support-plugin-errors/) | Tests on both checkouts, nightly against the latest WooCommerce (§12); Site Health test that says what is wrong (F10) |
| P2 | A nagging banner and pop-ups in the admin | [Popup Junk](https://wordpress.org/support/topic/popup-junk/) | No notice, banner or pop-up outside our screen (§6) |
| P3 | Removing a field breaks checkout (country, postcode) | Research: WooCommerce's own documentation says the checkout and tax need the address ([Removing checkout fields](https://github.com/woocommerce/woocommerce/blob/trunk/docs/block-development/extensible-blocks/cart-and-checkout-blocks/removing-checkout-fields.md), read 2026-12-25) | Protected fields cannot be removed or made optional (F2) |
| P4 | The block checkout is thinly supported (the only plugin with "Block" in its name has 2,000+ installs) | [Checkout Field Editor for WooCommerce – Block, Classic](https://wordpress.org/plugins/woo-checkout-regsiter-field-editor/) | Block checkout is in v0.1, with its limits stated in the screen and the readme (F3, F4) |
| P5 | Support absent | Many of the 30 one-star topics of [Checkout Field Manager](https://wordpress.org/plugins/woocommerce-checkout-manager/reviews/?filter=1) | The Copy diagnostics block (CORE C8) and a forum answer in the plugin's FAQ for each error message we show |

## 4. Competitors and our angle

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Checkout Field Editor (ThemeHigh)](https://wordpress.org/plugins/woo-checkout-field-editor-pro/) | 400,000+ | 2026-12-24 | 4.9 (1,057) | The most installs and a high rating | Its 1–2★ titles include a banner and pop-ups |
| [Checkout Field Manager](https://wordpress.org/plugins/woocommerce-checkout-manager/) | 80,000+ | 2026-12-14 | 4.5 (785) | Wide use | 89 of 785 ratings are 1–2★; many titles are about support and errors |
| [Flexible Checkout Fields](https://wordpress.org/plugins/flexible-checkout-fields/) | 70,000+ | 2026-12-07 | 4.7 (297) | Wide use | 21 ratings of 1–2★ |
| [Checkout Field Editor and Manager](https://wordpress.org/plugins/checkout-field-editor-and-manager-for-woocommerce/) | 20,000+ | 2026-11-18 | 4.9 (166) | High rating | Small |
| [Checkout Field Editor for WooCommerce – Block, Classic](https://wordpress.org/plugins/woo-checkout-regsiter-field-editor/) | 2,000+ | 2026-11-24 | 4.7 (40) | Names the block checkout | Small |

**Our angle in one sentence:** the four verbs on both checkouts for free, with the block checkout's limits stated plainly, nothing loaded outside the checkout and our one screen, and no nags.

**Parity with the closest competitor's free version.** Each row is a capability the leading plugins offer; the leader's free tier was not read line by line (§15 item 6), so a row may move before the build starts.

| Their free version | Ours (v0.1 / later / not doing) | Where (§ or F-number) |
| --- | --- | --- |
| Add a text, select or checkbox field to the classic checkout | v0.1 (text, select, checkbox, date) | F1 |
| Remove, require or make optional the standard classic fields | v0.1, with protected fields | F2 |
| Reorder fields on the classic checkout | v0.1 | F4 |
| Fields on the block checkout | v0.1: add fields in three places; hide and require three core fields | F1, F3 |
| Show values on the order screen and in emails | v0.1 | F8 |
| Conditional logic, file upload, more field types, per-product fields | later (not in v0.1) | §7 |
| Conditional logic (show a field when another has a value) | **v0.2**, classic checkout; **v0.3**, block checkout (where WooCommerce's document exposes the value) | F12, F15 |
| More field types | **v0.2**: textarea and radio (not multi-select) | F14 |
| Per-product and per-category fields | **v0.2**, classic checkout; **v0.3**, block checkout (same proof rule as F15) | F13, F15 |
| File upload | not doing (Mike, 2027-01-02) | §7 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | checkout fields for WooCommerce |
| Tags (up to 5) | woocommerce, checkout, checkout fields, custom fields, block checkout |
| Other phrases for the readme | WooCommerce checkout field editor; remove billing company field; add PO number to checkout; WooCommerce block checkout custom field |

How these were chosen: the leading plugins' names and the phrases in the 1★ topics (§3). Search volume was not measured.

## 6. Must never

Each has a test in §12.

1. **Never remove or make optional a field WooCommerce, a payment gateway or tax calculation needs:** country, state, postcode, city, address line 1, email, first and last name. The screen shows them locked, with the reason. (F2)
2. **Never load our scripts or styles outside the checkout, the order edit screen and our own settings screen.** On the classic checkout we load none at all. (§10)
3. **Never show a notice, banner or pop-up** outside our screen, and none on it except the result of the owner's own action. (STANDARDS N1)
4. **Never send field values anywhere.** They are stored as order meta on the store's own site. (§13)
5. **Never block an order the shopper can't fix.** A required field the shopper cannot fill on an express payment button is reported to the owner, not turned into a failed payment we caused (F7).
6. **Never print a stored value unescaped** on the order screen, in an email or on the checkout. (§13)
7. **Never promise a block-checkout reorder WooCommerce doesn't allow:** the screen says which things can't be reordered (F4).

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Classic checkout: add a field (text, select, checkbox, date) in billing, shipping or order notes | Yes |
| Classic checkout: remove, require or make optional the removable core fields; change label and placeholder | Yes |
| Classic checkout: reorder fields within a section by drag and drop (stored as WooCommerce `priority`) | Yes |
| Block checkout: add a field (text, select, checkbox, date) in Contact, Address or Order information | Yes |
| Block checkout: hide or require Company, Address line 2 and Phone | Yes |
| Block checkout: move the Order information block | Not ours: WooCommerce's editor does it; the screen says so |
| Values stored as order meta; shown on the order screen, in emails, on the thank-you page and in My Account | Yes |
| Developer function and filter to read values (for invoices and exports) | Yes |
| Privacy exporter and eraser | Yes |
| Express checkout (Apple Pay, Google Pay, PayPal buttons) not broken by our fields | Yes (F7) |
| Site Health test and Copy diagnostics | Yes |

**Not doing (v1), and why:** file upload (needs legal and storage rules); multi-select type (§15 item 9); field conditions on the block checkout (§15 item 8; classic checkout in v0.2; block checkout in v0.3 where proven, F15); price-changing fields; reordering core fields in the block checkout (WooCommerce does not allow it, §15 item 1); removing country, postcode and the other protected fields; separate shipping and billing values for one added field on the block checkout (WooCommerce stores one definition in both address forms); fields for the My Account address form beyond what WooCommerce does with them.

**v0.2 scope.** Written from the "later" items above; no outside connection, no new dependency, no new personal data (a textarea can hold longer text, but it is the same kind of value, kept under the same rules and the same 1,000-character limit).

| Capability | In v0.2 |
| --- | --- |
| Classic checkout: show an added field only when another added field has a given value (**v0.2**) | Yes (F12) |
| Classic checkout: show an added field only when the cart holds a chosen product or product category (**v0.2**) | Yes (F13) |
| Field types textarea and radio (**v0.2**); on the block checkout a radio is drawn as a select and a textarea as a text field, because the block API has only text, select, checkbox and date (§9 hooks line) | Yes (F14) |
| Block checkout: conditions and cart rules (**v0.3**, F15) | Not in v0.2: the field is shown and not required there. In v0.3, in two steps: a rule is enforced on the block checkout only for the values the step 1 contract test proves WooCommerce's checkout document exposes (§15 item 8); any rule not proven stays shown and optional |
| Multi-select type (**v0.2** candidate) | Not in v0.2: no block type, and a value that is a list needs its own storage shape (§15 item 9) |

**Decided by Mike, 2027-01-02** (issue #152): file upload is not in the free plugin and stays not doing (it stores files and new personal data; legal and storage rules). Price-changing fields are a Pro candidate: nothing is built in this repo. Multi-select waits until a user asks for it (§15 item 9). Nothing below is written as a feature: making any protected field removable or optional (conflicts with §6 item 1; §15 item 4 waits for feedback). **Still not doing:** reordering core fields on the block checkout; separate shipping and billing values for one added field on the block checkout (both are WooCommerce's limits, §15 item 1).

## 8. User flows and acceptance criteria

1. **F1. Add a field.** Owner opens WooCommerce → Checkout fields → Add field → picks type, label, where, required → saves.
   - [ ] Given a text field "PO number" set to Order information and required, when the shopper opens the classic checkout, then it shows in the order notes section with the label "PO number".
   - [ ] Given the same field, when the shopper opens the block checkout, then it is in the Order information block, and `woocommerce_register_additional_checkout_field` was called on `woocommerce_init` with id `perfcf/<key>`.
   - [ ] Given a select field with no options, when the owner saves, then the screen shows "Add at least one option" and nothing is stored.
   - [ ] Given a label of 200 characters of HTML, when saved, then it is stored as plain text, trimmed to 100 characters.
   - [ ] Given 30 fields already exist, when the owner adds another, then the screen says the limit is reached.
   - [ ] Given a key that collides with a core or other plugin's field, when saved, then it is refused with the reason.
2. **F2. Change core fields on the classic checkout.** Owner opens the Core fields tab → hides, requires or relabels.
   - [ ] Given Company hidden, when the classic checkout loads, then `billing_company` and `shipping_company` are absent.
   - [ ] Given Phone required, when a shopper submits without it, then WooCommerce shows its normal required-field error and no order is created.
   - [ ] Given country, state, postcode, city, address line 1, email, first name, last name, then their remove and optional controls are disabled and a direct POST to save them hidden returns an error and changes nothing.
   - [ ] Given a store that sells only virtual products, when the owner reads the screen, then it says WooCommerce itself already skips shipping fields for those orders.
3. **F3. Change core fields on the block checkout.** Same tab; applies to the three fields WooCommerce lets a plugin change: Company, Address line 2, Phone.
   - [ ] Given Phone set to "hidden", when the block checkout loads, then the phone field is absent (WooCommerce option `woocommerce_checkout_phone_field` reads "hidden" through our filter and the stored value is unchanged).
   - [ ] Given Company set to "required", when the shopper submits without it, then the Store API returns its normal validation error.
   - [ ] Given any other core field on the block checkout, then the screen shows it as "Not changeable on the block checkout" with a link to the WooCommerce explanation; no code touches it.
4. **F4. Reorder.** Owner drags fields within a section on the classic tab.
   - [ ] Given fields A, B, C reordered to C, A, B, when the classic checkout loads, then they render in that order (priority values 10, 20, 30 within the section).
   - [ ] Given the block checkout, then the screen has no drag handles, and says: fields added in Address appear at the end of the address forms, fields in Contact after the email, and the order of fields inside one place follows registration order; the Order information block can be moved with the block editor.
5. **F5. Place an order on the classic checkout.**
   - [ ] Given a required "PO number", when the shopper submits it empty, then the error reads "PO number is a required field." and the checkout stays on the page.
   - [ ] Given a value `<b>x</b>`, when the order is placed, then the stored value is `x` and the order screen shows it escaped.
   - [ ] Given a select field, when the posted value isn't one of its options, then the order is refused with the field's error.
   - [ ] Given a checkbox field required, when unchecked, then the order is refused.
6. **F6. Place an order on the block checkout.**
   - [ ] Given a required field, when the Store API checkout request omits it, then the response is WooCommerce's field error with the field named, and no order is created.
   - [ ] Given a valid value, when the order is placed, then the order has the value in the meta WooCommerce uses for block fields, and `perfcf_get_order_values()` returns it.
7. **F7. Express checkout.** Apple Pay, Google Pay or PayPal buttons on the product, cart or checkout page.
   - [ ] Given a required added field and a payment started from an express button (the field's key absent from the request, the payment method an enabled express method), then (§15 item 2): on the classic checkout, where our required flag is what refuses it, `Express\Guard` lets the order through with the field empty and stores the field's key in the order meta `_perfcf_not_collected` (an array of keys), shown as "Not collected" in the order screen's "Checkout fields" box (provisional, #29); a normal checkout, or the key present and empty, is still refused with WooCommerce's required-field error. On the block checkout WooCommerce refuses it (`rest_invalid_param`) and `Express\Guard` changes nothing. In both cases the Added fields tab warns the owner when a required added field exists and an express method is active: "Express payment buttons (Apple Pay, Google Pay, PayPal) don't show added fields. Required fields: <labels>." followed by what happens on each checkout. Express methods detected: the test express method only; real gateways' settings were not checked (§15 item 2), and the filter `perfcf_express_methods` can add gateway ids.
   - [ ] Given only optional added fields, then express checkout behaves exactly as without our plugin.
8. **F8. See the values.**
   - [ ] Given an order with values, then the order edit screen shows them in a box titled "Checkout fields", with the label as it was when the order was placed.
   - [ ] Given the new-order and customer emails, then the values appear under the order details, for added fields only, plain text in the plain-text email.
   - [ ] Given the thank-you page and My Account → Orders → View, then the values appear.
   - [ ] Given `perfcf_get_order_values( $order )`, then it returns a list of `label`, `value`, `key` for both checkout systems; the filter `perfcf_order_values` can change it. PDF Invoices and Order Export read it.
   - [ ] Given a field later deleted, then old orders keep their value and label.
9. **F9. Privacy.**
   - [ ] Given a customer email, when the owner runs WordPress's personal data export, then the added-field values of that customer's orders are in the export, labelled.
   - [ ] Given an erasure request, when run, then those values are removed from those orders, and the order itself is not changed otherwise.
10. **F10. Health.** 
   - [ ] Given a removed or renamed field still used by an active `woocommerce_checkout_fields` filter of another plugin, or the block checkout absent from the checkout page, then a Site Health test says what and how to fix it. Given nothing wrong, the test passes.
11. **F11. Lifecycle.**
   - [ ] Given uninstall with "Keep data" off, then our option and nothing else of ours remains; order meta is removed in batches. Given "Keep data" on, then nothing is removed. (§14)
12. **F12. Show a field only when another has a value (v0.2).** In the add and edit form, a section "Show this field" has the choices "Always" (default) and "Only when…", then a field (any other added field that has no condition of its own), a test (`is`, `is not`, `has any value`, `is empty`; for a checkbox `is checked`, `is not checked`) and a value (a select's or radio's option, or free text). One condition per field; no chains, so no loops.
   - [ ] Given "Tax ID" shown only when "Customer type" is "Business", when the classic checkout loads with "Customer type" empty, then "Tax ID" is not shown, and when the shopper picks "Business", then it appears without a page reload (a script of ours, loaded on the classic checkout only when at least one condition exists).
   - [ ] Given the same, when an order is placed with "Customer type" = "Private" and "Tax ID" required, then the order is placed, the required error for "Tax ID" does not appear, and no value is stored for it even if one was posted (the server decides, not the script).
   - [ ] Given the same, when an order is placed with "Customer type" = "Business" and "Tax ID" empty, then WooCommerce's required-field error for "Tax ID" shows.
   - [ ] Given a condition whose field was deleted, then the field is shown always, and the list marks the row "Its condition's field was deleted". Nothing is written.
   - [ ] Given a condition on a field that has a condition itself, or on itself, when the owner saves, then it is refused with "Choose a field that is always shown".
   - [ ] Given the block checkout, then the field is shown and is not required, and the form says so under the condition ("On the block checkout this field is always shown and never required"), unless F15 applies to it.
   - [ ] Given a user without `manage_woocommerce`, or no nonce, then a save is refused and nothing is stored. Given only one added field exists, then the condition's field list is empty and reads "Add another field first".
13. **F13. Show a field only for certain products or categories (v0.2).** The same section offers "Only when the cart has…" with product search or a category list (stored as ids, up to 20).
   - [ ] Given "Gift message" shown only for category "Gifts", when the cart holds a product in "Gifts", then the classic checkout shows it, and when it does not, then it is absent and a required flag does not apply.
   - [ ] Given the cart changes between the page load and the order (another tab), when the order is placed, then the server reads the cart at that moment: a posted value for a field whose rule no longer matches is not stored, and one that now matches and is required is refused with the normal required error.
   - [ ] Given a product or category that was deleted, then the rule counts it as not in the cart; if every item of the rule is gone, the field is shown always and the row says so. (When a product is deleted for good, or a category deleted, its id is removed from the stored rules then, so checkout never checks whether an id still exists: SPEC §10. Provisional, #83.)
   - [ ] Given more than 20 items, when saved, then the screen says the limit is reached. Given the block checkout, then the same as F12: shown, not required, and the form says so, unless F15 applies to it.
   - [ ] Given a cart condition and a field condition on the same field, then both must hold (and).
14. **F14. Textarea and radio fields (v0.2).** Add field offers two more types.
   - [ ] Given a textarea "Delivery note", when the shopper types text with line breaks, then the order stores it as plain text with line breaks kept, sanitised as other text fields, refused above 1,000 characters (F5 rules), and the order screen, emails, thank-you and My Account show it escaped with line breaks kept.
   - [ ] Given a radio with options "Email" and "Phone", when the classic checkout loads, then it shows both as radio buttons; when required and none is chosen, then the required error shows; when the posted value is not an option, then the order is refused with the field's error.
   - [ ] Given a radio with no options, when saved, then "Add at least one option" shows (as F1).
   - [ ] Given the block checkout, then a radio is registered as a select with the same options and a textarea as a text field, and the form says so under the type; their values are stored and shown like any block value.
   - [ ] Given the privacy exporter and eraser, then radio and textarea values are exported and erased like other added values.
15. **F15. Conditions and cart rules on the block checkout (v0.3).** Built in two steps (§15 item 8). Step 1 is a contract test that records which keys the block checkout document exposes in the installed WooCommerce: the added-field values a condition reads, the cart item product ids and the category ids a cart rule reads. Step 2: `Blocks\Register` turns a field's F12 condition and F13 cart rule into the block API's `hidden` and `required` rules, only for the keys step 1 pins. The shopper then sees the field only when its rule applies, and it is required only then. A rule that uses any key step 1 does not pin keeps v0.2's behaviour: shown, not required, with the form's note under it. A cart rule naming a variable product is not enforced on the block checkout, as the document lists a variation by its own id and never its parent's (§15 item 8); `cart.variable` records those products when the field is saved, and again when a named product's type changes. The server still decides through `Fields\Rules` at the order (F12, F13), so a value posted for a hidden field is not stored.
   - [ ] Given "Tax ID" shown and required only when "Customer type" is "Business", when the block checkout loads with "Customer type" empty, then "Tax ID" is not shown; when the shopper picks "Business", then it appears and is required.
   - [ ] Given the same, when "Customer type" is "Private" and the order is placed with "Tax ID" empty, then the order is placed: a hidden field is never required.
   - [ ] Given "Gift message" required only when the cart holds a product in category "Gifts", when the cart holds no such product, then the field is hidden and an order is placed without it.
   - [ ] Given a rule that uses a key step 1 does not pin, then the field is shown, not required, and the form says so under the condition ("On the block checkout this field is always shown and never required").

## 9. Design

**Components** (one job each):

| # | Component | Responsibility | Depends on |
| --- | --- | --- | --- |
| 1 | `Fields\Store` | Reads and writes the field definitions and core-field settings (one option) | WordPress |
| 2 | `Fields\Definition` | Validates and sanitises one field: key, type, label, location, options, required | 1 |
| 3 | `Fields\ProtectedFields` | The list of fields that cannot be removed or made optional; filterable only to add | WordPress |
| 4 | `Classic\Filter` | `woocommerce_checkout_fields`: add, remove, require, relabel, priority; `Classic\AddedFields` builds and places the added fields' arguments for it | 1, 3 |
| 5 | `Classic\Save` | Validates and saves values on `woocommerce_after_checkout_validation` and `woocommerce_checkout_create_order` | 1, 2 |
| 6 | `Blocks\Register` | Registers added fields with the Additional Checkout Fields API on `woocommerce_init`; sets the three core-field options through filters | 1, 3 |
| 7 | `Orders\Values` | `perfcf_get_order_values()`: reads values from either system | WooCommerce |
| 8 | `Orders\Display` | The order screen box, emails, thank-you and My Account | 7 |
| 9 | `Admin\Screen` | The one screen: field list, add and edit form, core tab; assets only here | 1, 2 |
| 10 | `Admin\Sorter` | Drag and drop reorder (classic tab) | 9 |
| 11 | `Admin\CoreFields` | The Core fields tab's list of changeable core fields, their names and the block checkout limits | 9 |
| 12 | `Express\Guard` | Detects an express method with a required added field; the screen warning and the F7 behaviour | 1 |
| 13 | `Privacy` | Exporter and eraser | 7 |
| 14 | `Health` | Site Health test and Copy diagnostics block | 1 |
| 15 | `Api` | `perfcf_get_order_values()`, the filters below | 7 |
| 16 | `Lifecycle` | Requirement check, HPOS and block checkout declarations, activation, upgrade, uninstall | WordPress |
| 17 | `Fields\Rules` (**v0.2**) | Pure logic: given a field's condition and cart rule, the posted values and the cart's product and category ids, says whether the field applies; the one place the rule is decided, for the server and for the data the script reads | 1, 2 |
| 18 | `Classic\Conditions` (**v0.2**) | On the classic checkout, only when a condition exists: loads one small script and prints each conditioned field's rule as data attributes; shows and hides fields on the page; decides nothing the server doesn't re-check | 17 |

**Data:**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Field definitions (up to 30) and core-field settings | option `perfcf_fields`, autoload on (the block checkout registers fields on every request that loads WooCommerce, so it must be in the preloaded options to add 0 queries) | empty | Yes, unless "Keep data" is ticked |
| Added-field values, classic | one order meta row per value: `_perfcf_<key>`, and `_perfcf_shipping_<key>` for an address field's shipping value (HPOS-safe, via the order object) | none | Yes, unless "Keep data" (batched) |
| Added-field values, block | WooCommerce's own order meta for additional fields, read through its helper | none | Same |
| Labels as placed | one order meta row `_perfcf_labels`: an array of field key to label | none | Same |
| Keep data on uninstall | option `perfcf_keep_data` | off | Yes |
| Rules (**v0.2**) | inside each field's definition in `perfcf_fields`: optional keys `condition` (field key, test, value) and `cart` (product ids, category ids, and `variable`: the named products that are variable, F15, added by the version 2 upgrade). A definition without them has no rule, so no migration and no new row; uninstall is unchanged | none | Yes, with the option |
| Radio and textarea values (**v0.2**) | the same order meta as any added value | none | Same |

No custom tables, no transients, no cron.

**Hooks and REST:** no REST routes of ours. WooCommerce hooks to verify against the current release (§15 item 1): `woocommerce_checkout_fields`, `woocommerce_after_checkout_validation`, `woocommerce_checkout_create_order`, `woocommerce_register_additional_checkout_field`, `woocommerce_init`, `woocommerce_get_country_locale`, and the options `woocommerce_checkout_phone_field`, `woocommerce_checkout_company_field`, `woocommerce_checkout_address_2_field` (value `required`, `optional` or `hidden`; a filter on `default_option_<name>` is what applies when the row is absent, §15 item 1). The other hook names in this line are not checked by §15 item 1. Read from WooCommerce's documentation of 2026-12-25: the block API supports field types `text`, `select`, `checkbox` and `date`; locations `contact`, `address` (shipping and billing both) and `order`; a field can't be in two locations.

For developers: function `perfcf_get_order_values( $order )`; filters `perfcf_order_values`, `perfcf_protected_fields` (can add, never remove), `perfcf_field_args` (the array passed to WooCommerce before registration).

**v0.2 additions.** Types `textarea` and `radio` are classic types; for the block API (types `text`, `select`, `checkbox`, `date` only) `Blocks\Register` maps radio to `select` and textarea to `text`. A field with a condition or cart rule is registered on the block checkout as optional (rules are classic-only), except where v0.3 applies (below). Filter `perfcf_field_applies` ( bool, field, values ) lets a developer change whether a field applies; it can only hide, never make a protected field absent. Admin: the add and edit form gets the "Show this field" section (F12, F13) and two types; no new tab and no new screen.

**v0.3 additions.** `Blocks\Register` maps a field's `Fields\Rules` condition and cart rule to the block API's `hidden` and `required` JSON Schema rules, only for the keys the §15 item 8 contract test pins; every other rule keeps the v0.2 registration. No new component, no new stored data, no new hook. The block checkout still evaluates the rule from WooCommerce's own cart and checkout data, and `Fields\Rules` still decides at the order.

**States (v0.2).** *Empty:* no other field to depend on reads "Add another field first"; a search with no products reads "No products found". *Error:* each refused save names the field and the fix (F12 to F14 lines). *Permission:* the same as the screen, `manage_woocommerce` and a nonce; a shopper never reaches rule data other than the attributes printed on the page, which hold only field keys, tests and option values the form already shows.

**Admin UI:** one submenu, WooCommerce → Checkout fields. Two tabs: "Added fields" (list, add, edit, delete) and "Core fields" (classic: remove, require, relabel, reorder; block: the three changeable ones, the rest shown as not changeable). Empty state: "No added fields yet" with the add button. Errors name the field and the fix. No notice outside this screen.

**Component → flows map** (QUALITY.md §8, item 6):

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Fields/Store`, `src/Fields/Definition` | F1, F2, F3 | administrator, shop_manager |
| `src/Fields/ProtectedFields` | F2, F3 | administrator, shop_manager |
| `src/Classic/Filter` | F1, F2, F4 | guest, customer |
| `src/Classic/Save` | F5 | guest, customer |
| `src/Blocks/Register` | F1, F3, F6 | guest, customer |
| `src/Orders/Values`, `src/Api` | F6, F8 | shop_manager, developer |
| `src/Orders/Display` | F8 | shop_manager, customer |
| `src/Admin/Screen`, `src/Admin/Sorter`, `src/Admin/CoreFields` | F1, F2, F3, F4 | administrator, shop_manager |
| `src/Express/Guard` | F7 | guest, administrator |
| `src/Privacy` | F9 | administrator |
| `src/Health` | F10 | administrator |
| `src/Lifecycle` | F11, §14 | administrator |
| `src/Fields/Rules` (**v0.2**) | F12, F13 | guest, customer |
| `src/Classic/Conditions` (**v0.2**) | F12, F13 | guest, customer |
| `src/Admin/Screen` and `src/Fields/Definition` (**v0.2** form section and types) | F12, F13, F14 | administrator, shop_manager |
| `src/Classic/AddedFields`, `src/Classic/Save`, `src/Blocks/Register`, `src/Orders/Display` (**v0.2** types and rules) | F12, F13, F14 | guest, customer, shop_manager |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page that is not the checkout (active vs inactive) | +0 queries, 0 bytes of our code (PR gate); time recorded, judged nightly | QUALITY.md §5 |
| Classic checkout page load | +0 queries (the option is preloaded), 0 bytes of our JS and CSS; time recorded | QUALITY.md §5 |
| Block checkout page load | +0 queries, 0 bytes of our JS and CSS (fields are registered in PHP and drawn by WooCommerce) | QUALITY.md §5 |
| The request where an order is placed (classic and Store API) | One extra query per added field that has a value, plus one for the labels (saving values with the order's own save; WooCommerce writes each meta row with its own query), ≤ 20 ms on the large fixture | a test on that request |
| Our admin screen | ≤ 25 queries (the Diagnostics block at its foot reads the theme, the checkout page and the core-field settings); opens in ≤ 500 ms on a store with 30 fields | measured at release |
| Background work | none; uninstall deletion runs in batches of 500 orders, 20 s per batch | QUALITY.md large fixture |
| Classic checkout with at least one condition (**v0.2**) | +0 queries; one script of ≤ 2 KB (gzip) and no stylesheet, enqueued only on the checkout and only when a condition exists; none otherwise | byte count in the budget test |
| Classic checkout with a cart rule (**v0.2**) | ≤ 1 extra query per distinct cart product, only when a category rule exists and the terms are not cached; none without a cart rule | budget test with a 10-line cart |
| Order placed with rules (**v0.2**) | the same extra queries as the row above, ≤ 20 ms more on the large fixture | a test on that request |
| Block checkout with a rule that v0.3 enforces (**v0.3**) | +0 queries and 0 bytes of our JS and CSS beyond the block checkout row; the rule is evaluated by WooCommerce | budget test with a 10-line cart on the block checkout |

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside: the conflict set; one-page-checkout plugins and other checkout-field plugins (if another plugin also changes the same field, the screen's Health test says which); caching plugins (checkout is not cached by WooCommerce); the classic checkout shortcode and the block checkout; Apple Pay, Google Pay and PayPal express buttons; PDF Invoices and Order Export through `perfcf_get_order_values()`.
- Multisite: supported per site; network activation creates the option per site when needed; nothing is shared between sites.
- Block editor, classic editor, shortcodes, widgets: the classic checkout shortcode and the Checkout block. No blocks of our own.
- WooCommerce: declares HPOS and block checkout compatibility; all order access through the order object.

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1 | nightly e2e on latest WooCommerce, both checkouts | Place an order with a required and an optional added field on each |
| P2, §6 item 3 | e2e: scan admin and front pages | No notice, banner or pop-up of ours outside our screen |
| P3, F2 | unit: `Fields\ProtectedFields`; e2e: POST hiding country | Refused; field present |
| P4, F3, F4 | e2e on block checkout | Fields appear; the three core fields hide and require; no drag handles |
| P5 | e2e: Copy diagnostics | The block includes versions, the field list and the checkout type |
| F1 | unit: `Definition` (types, 200-character label, duplicate key, 31st field, empty select) | Each refused or sanitised as written |
| F5 | e2e classic + unit on `Classic\Save` | Required, select and checkbox rules; sanitised value stored |
| F6 | PHPUnit with the Store API | Error naming the field; order meta saved |
| F7 | e2e with a test express method (§15 item 2) | Behaviour matches what §8 F7 says once written |
| F8 | e2e: order screen, email text, thank-you | Value shown, escaped; label as placed |
| F9 | PHPUnit: exporter and eraser | Values in the export; removed after erase; other order data intact |
| §10 | budget tests | Query and byte counts as stated |
| §14, F11 | leftover scan after uninstall; upgrade suite | No row of ours remains; values survive upgrade |
| F12 (**v0.2**) | unit: `Fields\Rules` (every test, deleted source, chained, self); PHPUnit: `Classic\Save` with a posted value for a hidden field; e2e: pick "Business" and see the field appear | Rule decided as written; hidden value not stored and no required error; field appears without reload; a form with a condition and a block checkout shows the field optional, unless F15 applies |
| F13 (**v0.2**) | unit: `Fields\Rules` with cart ids (product, category, deleted, 21 items, and with a condition); PHPUnit: cart changed between load and order | Applies or not as written; the server reads the cart at the order |
| F14 (**v0.2**) | unit: `Definition` (radio without options, textarea over 1,000 characters); PHPUnit: `Classic\Save`, `Blocks\Register` mapping, `Privacy` export and erase; e2e: both types on both checkouts | Each as written; escaped with line breaks kept |
| §6 items 1, 3, 5, 6 with v0.2 | e2e and unit: a rule on a field next to protected fields; no notice from the new form; an order never blocked by a hidden required field; a value with `<b>` in a textarea | Protected fields unaffected by any rule; no notice; escaped |
| §10 (**v0.2**) | budget tests for the three new rows | Counts as stated |
| F15 (**v0.3**) step 1 | PHPUnit contract test in `tests/phpunit/WooCommerceContractTest.php`: the checkout document's keys for added-field values, cart item product ids and category ids | Each key recorded; a key missing from the document fails the test |
| F15 (**v0.3**) step 2 | unit: `Blocks\Register` mapping (pinned keys become rules; others stay optional); e2e on the block checkout: "Business" shows and requires "Tax ID", "Private" does not block the order | Rules as F15 says; a hidden field never required |

Edge cases to test: no fields defined; 30 fields; a guest and a logged-in customer; a virtual-only cart; a store with only the block checkout and one with only the classic one; two shipping packages; a select option with HTML; Unicode labels (Arabic, Japanese); a value of 10,000 characters (refused above 1,000); a field deleted after orders exist; multisite; WooCommerce deactivated (our code stays inert, the screen is absent).

**v0.3 edge cases:** a block rule on a key step 1 does not pin (stays shown and optional); a cart rule on a variation of a product (the parent counts, §15 item 7); a value already posted for a field that a block rule hides (not stored); the cart changes between the page load and the order (the server reads the cart at the order, F13).

**v0.2 edge cases:** a condition on a checkbox; a condition whose option was later edited out of the select; a hidden required field when JavaScript is off or fails (the server still applies the rule, so the order is never blocked by a field the shopper could not see); a cart with a variation of a product in the rule (the parent counts: to be proven by a test, §15 item 7); a radio option with HTML; a textarea of Arabic text with line breaks; a field with a condition and a cart rule; a guest and a logged-in customer; a one-page-checkout plugin that re-renders the form.

## 13. Privacy, security and outside connections

- **External requests:** none. No telemetry.
- **Personal data:** values of added fields can be personal (a tax ID, a birth date); they are stored as order meta on the store's own site and kept as long as the order. Exporter and eraser are registered (F9); the readme's privacy section and `wp_add_privacy_policy_content` text say what fields can hold and that the owner decides which to ask for. The settings screen has one line next to "Add field": "A field that asks for personal data needs a reason in your privacy policy."
- **Security:** screen requires `manage_woocommerce` and a nonce on every save; field definitions sanitised on write and escaped on output; values validated on the server on both checkouts (a select's value must be one of its options); no value is ever used in a query without `prepare`; no value is ever output with `echo` unescaped.

## 14. Install, upgrade, deactivate, uninstall

- **Install:** requirement check (WooCommerce active, versions); no data is created until a field is saved; no notice.
- **Upgrade:** versioned, idempotent migrations tested from every released version; stored fields and order values survive. A field key is never reused or renamed.
- **Deactivate:** nothing is changed. Added fields stop appearing at checkout; values on orders remain and the order screen box is gone with the plugin.
- **Uninstall:** removes the option, our order meta (batched) and nothing else, unless "Keep data" is ticked. Core fields we hid come back at once because we never changed WooCommerce's stored settings (we filter them).

## 15. Open questions

1. **Block checkout limits in current WooCommerce.** Settled (WooCommerce 11.4.1, the version `bin/dev up` installs, checked 2026-12-25; the `date` type is first accepted in WooCommerce 11.2.0, per the `@since 11.2.0` tag on `DateFieldType` in the installed source, not re-run on an 11.2 install; the other facts were not re-read at 11.2, and the plugin header's 11.3 was not checked). Each fact is pinned by a test in `tests/phpunit/WooCommerceContractTest.php`:
   - Registration: `woocommerce_register_additional_checkout_field()` (`src/Blocks/Domain/Services/functions.php`) works from `woocommerce_init`; it warns when called before `after_setup_theme` (since 11.0.0). Test: `test_each_type_registers_in_each_location_without_notice`.
   - Types: `text`, `select`, `checkbox` and `date` (`CheckoutFields::__construct`). Test: the same method, all four types.
   - Locations: `contact` (email only), `address` (core address fields without email, so one field appears in both billing and shipping forms) and `order`. An id in a second location is refused as "already registered". Tests: `test_one_id_cannot_be_registered_in_two_locations`, and `test_an_address_field_is_in_both_address_forms` (listed for the address location; stores under `_wc_billing/` and `_wc_shipping/` on one order).
   - Order: no API reorders core fields; the core order is fixed in `CheckoutFields::__construct`. Added fields in one location keep registration order. Test: `test_fields_in_one_location_follow_registration_order`. Where added fields sit relative to core fields in each location was not checked.
   - Options: `woocommerce_checkout_phone_field`, `woocommerce_checkout_company_field` and `woocommerce_checkout_address_2_field` (`required`, `optional`, `hidden`) are read by `CartCheckoutUtils::get_*_field_visibility()`. A filter on `option_<name>` applies only when a row is stored; when the row is absent WordPress applies only `default_option_<name>`. Either filter changes the reader and writes nothing. Without a filter, a missing row on the block default checkout is migrated by `CartCheckoutUtils` (lines 187–240), which writes the rows. Test: `test_filtering_the_three_options_to_hidden_changes_the_block_checkout_only`.
   - Classic checkout: yes, all three, through `WC_Countries::get_default_address_fields()` (company, address line 2, phone) and `get_address_fields()` (`billing_phone`), each calling the same `CartCheckoutUtils` getters (`includes/class-wc-countries.php`). Test: `test_classic_checkout_hides_the_three_fields_when_the_options_are_hidden`.
   - Storage: a value is saved under the group prefix plus the full field id: `_wc_billing/`, `_wc_shipping/` or `_wc_other/` (constants in `CheckoutFields.php`). The Store API saves order and contact values with group `other` (`StoreApi/Utilities/CheckoutTrait.php`, line 387) and address values per address type (`StoreApi/Routes/V1/Checkout.php`, line 989). Write with `persist_field_for_order()` (fires `woocommerce_set_additional_field_value`); read with `CheckoutFields::get_field_from_object( $id, $object, $group )`. Test: `test_order_values_are_stored_under_the_group_meta_key`.
   - Save hook: `woocommerce_store_api_checkout_update_order_from_request` with arguments `( WC_Order $order, WP_REST_Request $request )`, fired in `update_order_from_request()` (`StoreApi/Utilities/CheckoutTrait.php`, line 353; since 7.2.0). Not tested: it needs a Store API request.
   - Select: `options` is required and must be an array of `value` and `label` pairs, or registration is refused. Test: `test_select_without_options_is_refused`. `placeholder` is text and shows as an empty first option. `sanitize_callback` and `validate_callback` must be callable, or registration is refused; the defaults are the type's `sanitize` and `default_validate`. The JSON Schema `validation` rules stay out of scope (§7).
2. **Express checkout and required added fields.** Settled (WooCommerce 11.4.1, the version `bin/dev up` installs, checked 2026-12-26). Each fact is pinned by a test in `tests/phpunit/ExpressContractTest.php`:
   - Block checkout: a Store API `POST /wc/store/v1/checkout` that omits a required added field is refused with HTTP 400, `rest_invalid_param`; the field's entry in `data.details.additional_fields` has the code `rest_invalid_type` (the request schema, before any cart or nonce check). Test: `test_store_api_refuses_a_request_without_the_required_field`. So an express payment that skips the field is refused by WooCommerce, not taken.
   - Classic checkout: `WC_Checkout::validate_posted_data()` (`includes/class-wc-checkout.php`, line 1349) adds a `<field key>_required` error for a required field that is empty or absent; `process_checkout()` turns it into an error notice and creates no order. Test: `test_classic_validation_refuses_a_post_without_the_required_field` (calls the validation step, not the whole `process_checkout()`, which needs a nonce and a cart).
   - Telling an express request apart: the field's key is absent from the request. Block: absent is refused by the schema; an empty string passes the schema (a test shows it reaches the nonce check) and is refused later by `Checkout.php` line 332 (read from source, not tested: it needs a cart). Classic: `get_posted_data()` returns `''` for both absent and empty, so only `$_POST` shows the difference. Also read from source, not tested: `get_posted_data()` (line 1146) gives an absent field its `default` when `woocommerce-process-checkout-nonce` is not posted (the form was not shown), so a classic field with a default is filled for an express request. Test: `test_an_express_request_is_told_apart_by_the_field_key_being_absent`. This holds for the test gateway (`tests/e2e/fixtures/test-express-gateway.php`, used by `tests/e2e/express.spec.ts`); it is not claimed for a real gateway, whose source was not read.
   - Which setting turns express buttons on in WooPayments, WooCommerce Stripe Gateway and WooCommerce PayPal Payments: not checked (the sandbox has only WooCommerce, and no option names are guessed).
   - What the product and cart page buttons do on a refusal is up to each gateway; not checked.
3. **Classic field priority.** Settled: priority 1000 on `woocommerce_checkout_fields` (`Classic\Filter::PRIORITY`), so it runs after other plugins' filters at the default 10; WooCommerce validates later, from the filtered array, so validation sees our result. `woocommerce_default_address_fields` and `woocommerce_get_country_locale` use the same priority, so WooCommerce's address script does not undo a change when the shopper picks a country. Test: `ClassicFilterTest::test_the_filter_runs_at_priority_1000`.
4. **Removable core fields.** v0.1 protects the address fields (F2); whether stores that sell only digital goods need to remove billing address fields is for after v0.1 feedback.
5. **Order screen on HPOS and legacy storage.** The order edit box must work on both; the developer confirms with the HPOS compatibility test.

v0.2 questions (item 6 is skipped on purpose: §4 refers to an "item 6" that this list never had):

7. **How the cart is read for variations and for rules at the order.** Settled (WooCommerce 11.4.1, the version `bin/dev up` installs, checked 2026-12-27):
   - A variation counts as its parent. A cart item for a variation has `product_id` = the parent id and `variation_id` = the variation id (`WC_Cart::add_to_cart()`, `includes/class-wc-cart.php`, lines 1501–1502). Test: `CartContractTest::test_a_variation_in_the_cart_carries_its_parent_id`.
   - Categories include ancestors: `wc_get_product_cat_ids( $parent_id )` returns the product's categories and their parents, so a product in "Gifts › Christmas" counts for a rule on "Gifts". Test: `CartContractTest::test_product_category_ids_include_ancestors`. WooCommerce's coupon category restriction reads categories the same way: `WC_Coupon::is_valid_for_product()` calls `wc_get_product_cat_ids()` on the parent id for a variation (`includes/class-wc-coupon.php`, line 1027).
   - The cart at the order: read from source, not tested (it needs a full `process_checkout()` with nonce and session). `process_checkout()` (`includes/class-wc-checkout.php`, line 1871) calls `validate_checkout()` (line 1937; fires `woocommerce_after_checkout_validation`, line 1456) and then `create_order()` (line 1962; fires `woocommerce_checkout_create_order`, line 585) before `process_order_payment()` (line 2017); nothing empties the cart in between. So the classic code reads the cart from `WC()->cart` in both hooks.
8. **Conditions on the block checkout.** Settled (WooCommerce 11.4.2, checked 2026-12-31): yes, the API can. `woocommerce_register_additional_checkout_field()` accepts an array of JSON Schema rules for `required` and for `hidden` (`src/Blocks/Domain/Services/CheckoutFields.php`: `is_required_field()` line 261, `is_hidden_field()` line 289, `is_conditional_field()` line 305; rules are evaluated against the cart and checkout document by `Validation::validate_document_object()`; a hidden field is never required). Test: `WooCommerceContractTest::test_required_and_hidden_accept_rules_and_mark_the_field_conditional`.
   - **Decided 2026-12-30** (Mike accepted the recommendation; the lead confirmed it item by item): yes, as **v0.3** (F15), in two steps. Step 1: a contract test records which keys the checkout document exposes in the installed WooCommerce (added-field values, cart item product ids, category ids). Step 2: `Blocks\Register` maps only the pinned keys to `hidden` and `required` rules; anything not pinned stays shown and optional, with the form's note. The server keeps deciding through `Fields\Rules` at the order. Until step 1 is merged, v0.2's behaviour stands.
   - **Step 1 result (WooCommerce 11.4.2, 2026-12-31):** the document is `DocumentObject::get_data()` (`src/Blocks/Domain/Services/CheckoutFieldsSchema/DocumentObject.php`), built from the request by `CheckoutTrait::get_document_object_from_rest_request()` (`src/StoreApi/Utilities/CheckoutTrait.php`, line 492). The test builds the document through that mapping.
     - Added-field value, contact location: `customer.additional_fields["<id>"]`. Order location: `checkout.additional_fields["<id>"]`. Address location: `customer.billing_address["<id>"]` and `customer.shipping_address["<id>"]`. Test: `WooCommerceContractTest::test_document_holds_added_field_values_at_pinned_paths`.
     - Cart item product ids: `cart.items`, an array of ids with one entry per unit. A variation appears as its own variation id; its parent id is **not** in the list, so a cart rule on a product must also match a variation's parent through a second step the document cannot do: **not pinned for variations** (simple products are pinned). Test: `WooCommerceContractTest::test_document_lists_cart_product_ids_in_cart_items`.
     - Category ids: **not pinned.** The document has no category key; the test asserts the cart part has exactly the keys `coupons, extensions, items, items_count, items_type, items_weight, needs_shipping, prefers_collection, shipping_rates, totals`. Test: `WooCommerceContractTest::test_document_has_no_category_ids`.
9. **Multi-select.** Needs a stored shape for a list and has no block type. Left out of v0.2. Decided by Mike, 2027-01-02: wait until a user asks for it.
10. **How the required error is lifted on the classic checkout.** Settled (WooCommerce 11.4.1, the version `bin/dev up` installs, checked 2026-12-27): remove WooCommerce's error after validation; the field array is not changed from the posted values. `validate_posted_data()` adds `<field key>_required` (item 2) before `woocommerce_after_checkout_validation`, and `WP_Error::remove( '<field key>_required' )` in that action leaves no error. `Classic\Save::validate()` removes `perfcf_<key>_required` (and `perfcf_shipping_<key>_required` for the shipping copy) for a field that does not apply, as `Express\Guard::release()` already does. Test: `CartContractTest::test_removing_the_required_code_leaves_no_error`.

## 16. Sources

- WooCommerce, [Additional checkout fields](https://github.com/woocommerce/woocommerce/blob/trunk/docs/block-development/extensible-blocks/cart-and-checkout-blocks/additional-checkout-fields.md) (trunk, read 2026-12-25): locations, types, options, validation.
- WooCommerce, [Removing checkout fields](https://github.com/woocommerce/woocommerce/blob/trunk/docs/block-development/extensible-blocks/cart-and-checkout-blocks/removing-checkout-fields.md) (trunk, read 2026-12-25): the three field options, locale filter, why removal is discouraged.
- The competitor pages in §4 and the review topics in §3, via the WordPress.org API, checked 2026-12-25.
