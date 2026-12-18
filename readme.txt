=== Two - BNPL for businesses ===
Tags: payment request, woocommerce
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 7.6
Stable tag: 4.2.0
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html
Two - BNPL for businesses is a WooCommerce plugin that simplifies B2B shopping, allowing merchants to safely offer invoices as a payment method.

== Description ==

**Making it easy for businesses to sell & buy online.**

Two - BNPL for businesses is a WooCommerce plugin that simplifies B2B shopping, allowing merchants to safely offer invoices as a payment method. This standalone add-on complements your checkout, catering to business customers' preferred payment methods, increasing conversion rates, and boosting sales.

= Benefits for Merchants =

Two provides a seamless **Buy Now, Pay Later** option, enhancing the buyer journey and reducing manual tasks in B2B transactions. It offers instant payment terms without credit approval delays, reducing the risk of losing customers.

Simply put, Two is customer-centric, with less friction and higher conversion rates.

= Why use the Two plugin? =

-   70% of business customers prefer to pay by invoice.
-   Automated customer credit check and verification.
-   Real-time credit approval.
-   Full control over checkout adjustments.
-   Customizable payment terms for business customers.
-   Integrated with PEPPOL e-invoicing network.
-   Guaranteed payment regardless of when the buyer pays.

= Benefits for Customers =

**Two Buy Now, Pay Later** offers a frictionless invoice solution, sending invoices directly to accountants through electronic invoicing.

= Compatibility with WooCommerce =

Every change to the plugin is tested on the current and previous release series of
WordPress and WooCommerce, and on WooCommerce 7.6, on every PHP version that still receives
updates. Tests cover both the classic shortcode checkout and the
[block-based checkout](https://woocommerce.com/checkout-blocks/), with
[HPOS](https://woocommerce.com/document/high-performance-order-storage/) enabled on every
WooCommerce release that turns it on by default.
It requires WooCommerce 7.6 or later.

== Installation ==

Install the plugin via:

-   WordPress built-in installer
-   WordPress Admin
-   Manual upload via SFTP

Find the WordPress installation guide [here](https://wordpress.org/support/article/managing-plugins/#installing-plugins).

= How to Get Your Two Keys =

1.  Sign up at [two.inc](https://two.inc/).
2.  Log in to your Two [merchant portal account](https://portal.two.inc/merchant/integration).
3.  Click "Manage sandbox API keys" to obtain your test keys.
4.  After successful testing, request your production keys to start offering Two to your B2B customers.

Feel free to reach out to [integration@two.inc](mailto:integration@two.inc) for any assistance related to the plugin.

== Changelog ==

= 4.2.0 =

* The version jumps from 2.25.1 to 4.2.0 to align with the other Two plugins.
* Block checkout on WooCommerce 11.3.1 and later: WooCommerce now refuses a checkout request when another request saved the buyer's session while it ran. Two's availability check, which waits on Two, no longer saves the session, so it neither trips that refusal nor puts back an address the buyer has since changed. Its verdict is kept for the buyer for up to two days, as before, including when they log in or create an account at checkout. The checkout records Two as the chosen payment method only when the choice changes, not on every page load.
* Picking a payment term or a company at checkout no longer saves the buyer's session. Either save could put back an address the buyer had just changed, so Two's availability check could price the order at the previous country's tax. The chosen term and company are still kept for as long as WooCommerce keeps the buyer's session, follow them when they log in or create an account at checkout, and are cleared when they log out.
* Every fulfil and cancel outcome is written to the order notes: a cancel Two accepted, an order that was already fulfilled or cancelled, Two's own reason when it refused, and a separate note when Two could not be reached. Cancelling an order Two holds as fulfilled is not sent to Two: the note says a fulfilled order is refunded, not cancelled.
* The payment method title is no longer stored at install. An empty title shows "Business invoice" in the shop's language (Spanish, Norwegian, Dutch and Swedish are included). On update, a title that is exactly one of the English titles earlier versions stored at install ("Pay with Tillit", "Pay in 15 days with invoice", "Business invoice 30 days", "Business invoice %s days", "Business invoice - %s days" or "Business invoice") is cleared once, so the shop shows the default in its own language. A title you edited is kept, and the subtitle is never changed. A title you typed yourself that is exactly one of those English titles is cleared too, as the update cannot tell it from the install default, and a title of exactly "Business invoice" is now shown translated in a shop in another language. To keep an English title there, word it differently.
* The checkout subtitle is plain text: a link or other markup is refused on save, and the subtitle is shown escaped, exactly as typed. A subtitle saved with a link before this release keeps saving unchanged and is shown as its words, without the link.
* The vendor name must be at most 255 characters of unaccented letters, digits, spaces and punctuation, with no line breaks. Any other name is refused on save with a message, the saved name is kept, and the other settings still save. A name saved before this release keeps working until it is changed.
* For developers: the host overrides are now `TWO_API_BASE_URL`, `TWO_CHECKOUT_BASE_URL` and `TWO_PORTAL_BASE_URL`, as on Two's other plugins, and apply only when the WordPress environment type is `local` or `development`. The old `TWOINC_DEV_API_HOST`, `TWOINC_DEV_CHECKOUT_HOST` and `TWOINC_DEV_PORTAL_HOST` are still read for this release and log a deprecation warning.
* If Two cannot be reached to check a new API key or Environment, the key and environment Two last accepted are kept until it can, where before the new ones were saved unchecked. The API key field no longer shows the saved key: it stays empty with a note that a key is saved, and leaving it empty keeps that key.
* The check beside the API key field now tests the key against the Environment selected on the page, before you save. Before, it tested the key against the saved environment, so a production key typed after switching to Production showed as rejected until the settings were saved. Changing the Environment checks the key again.
* Two is offered only when the basket is in a currency Two invoices in: NOK, GBP, SEK, USD, DKK or EUR. An order placed in any other currency, for example after the buyer switched currency, is refused with a message naming the currency.
* An order placed while no payment term is offered is refused at checkout with a message asking the buyer to choose another payment method, as on Two's other plugins. It was previously booked on your account's default term, which nobody chose. A shop that has never saved a payment term selection keeps that term: on update, or on the first read of your Two account, your account's default term is ticked under Payment terms, and checkout shows it to the buyer. A saved selection is never changed. If your account's default term is not one Two offers you, nothing is ticked, the log says so, and orders are refused until you tick a term.
* Checkout company search, sole traders: closing the sole-trader sign-up window without signing up no longer clears the company, its number or the address the buyer already had. Sole-trader details from Two fill only the fields they have a value for, so they never blank what the buyer typed or replace a state or county the buyer chose, and they are applied without the sign-up window only when the registration is under the email entered at checkout. Where a browser blocks the sign-up window, the company search shows a "Sign up or log in as a sole trader" button that opens it.
* Checkout company search, sole traders: clicking back on the checkout page now closes the sole-trader sign-up window wherever the click lands, including on text or a button, as moving to another field already did.
* Turning the payment method off under WooCommerce > Settings > Payments now turns checkout company search off too, including where it is shown in the address fields for other payment methods. The company field is then plain text and no company lookups are sent to Two, and it follows your store's own company field setting: a store that hides it no longer shows it. Turning the payment method back on restores the search.
* Checkout company search with no country selected now says "Select your country above to search for your company." instead of searching, and shows that in Spanish, Norwegian, Dutch and Swedish too. Where you sell only to some countries, the company search also stays on screen until the buyer picks one.
* Fixed: choosing a second sole trader whose details have no state or county, or one the checkout's state list does not have, no longer leaves the first sole trader's state in the address. A state the buyer chose themselves is kept.
* Checkout company search, "Enter manually": the company name the buyer picked stays in the field, ready to edit, and so does the address. The company number is removed, and it is no longer sent with the order, including after a page reload or from the shipping address.
* Checkout company search: choosing a company also fills the phone of the address it fills (billing or shipping) with the company's registered phone, when the register has one, and writes the postcode the way its country does ("1234AB" becomes "1234 AB"). Choosing another company with no registered phone, or changing country, removes a registered phone the buyer has not changed. A phone the buyer typed or edited is kept.
* Fixed: a "Billing company ID" on a user's profile that holds the company name, or any value with no digit in it, is no longer filled in at checkout or sent to Two, which refused the order. The buyer picks their company in the company search instead. A company number starting with "TWO:" is still used.
* Fixed: on WooCommerce 7.6 with the Checkout block, a buyer who entered their phone after their address on an order that ships could not pay with Two. WooCommerce saved that phone on the shipping address only, and Two refuses an order without one. When the billing phone is empty, the shipping phone is now sent to Two.
* Fixed: on the Checkout block with "Use same address for billing" ticked, a buyer who chose one company and then another placed the order with the second company's shipping address but the first company's billing name and address. The billing address now follows each company the buyer chooses.

* WooCommerce > Settings > Payments > Two > Environment offers Production and Sandbox, with a note on which API key to use. On update every shop keeps the environment it was already using: Production stays Production, Sandbox stays Sandbox, a shop that never saved an environment stays on Sandbox, and an empty or unrecognised saved value becomes Production. From now on, a value the plugin does not recognise uses Sandbox, never Production, and the install health summary says so.
* A buyer who completes Two's checkout but closes the tab before returning to your shop no longer leaves the order stuck in Pending payment. Every 15 minutes the plugin checks Two orders that have waited over 30 minutes: one Two has verified is confirmed and moves to Processing as if the buyer had returned, and one Two has cancelled or declined is marked Failed in your shop without a second cancel sent to Two. An order note says what was found. To check one order straight away, open it and choose "Check status with Two" under Order actions. WooCommerce's unpaid-order time limit (WooCommerce > Settings > Products > Inventory > Hold stock) now asks Two first too, so it no longer cancels an order the buyer has verified. The check runs through WooCommerce's scheduled actions, which run when your site has visitors; on a quiet shop, have your host run WP-Cron from a system cron.
* A buyer Two does not approve, or who leaves Two's checkout, now comes back to choose another payment method for the same basket instead of finding the order cancelled. They see "Two could not approve this purchase. Please choose another payment method." at the top of the checkout page (or the pay-for-order page, if they paid from there), with their basket as it was and Two still offered but not chosen. The message shows on that page only, on classic and block checkouts alike. The plugin checks with Two first and marks the order Failed (cancelling it with Two if the buyer left before verifying), so WooCommerce sends its admin Failed order email to you if that email is turned on (WooCommerce > Settings > Emails). The customer Failed order email is not sent for these orders, as the buyer has already been told on screen. A buyer who opens the link on another device or browser sees the same message on the cart page. A cancelled or declined order found when WooCommerce's unpaid-order time limit is reached is still cancelled, as before.
* Breaking: the "Default shipping tax class" setting has been removed and there is no migration. Its stored value is not carried over anywhere.
* A shipping line is sent at the tax rate WooCommerce recorded for it, including a 0% rate, and Two checks it. A shipping line with no recorded rate is sent as charged at 0%, unless the shop runs `wp option update twoinc_shipping_tax_from_shop_rates yes`: then its rate is taken from WooCommerce's own shipping tax class (WooCommerce > Settings > Tax, including "based on cart items"), and an order whose shipping tax does not match that rate is refused at checkout with a named error.
* Compound tax rates are declared at their true combined rate.
* A refund declares the tax rates the order was charged at, not the shop's current rates. A refund line of the tax alone is refused with a named error: to correct a tax rate, refund the whole order and rebook it with the correct rates. A refund line of the net alone is refused with a named error asking for the tax refunded on it as well, unless its tax due at its rate, rounded to cents, is within the 0.02 Two allows, as on a 0% line. The plugin never fills in the tax itself. WooCommerce leaves the tax empty when a refund total is typed, as it always is for shipping and fees.
* Refunds and order edits of an order whose shipping rate came from the shop's rates use the rate recorded at checkout. A shipping line with no rate recorded at checkout is sent as charged, whatever the shop's settings are later.
* Order lines at 0% tax can now carry the tax code Two needs for them, taken from your own tax setup: the plugin sends the code you choose and decides nothing about how a line is taxed. Under WooCommerce > Settings > Payments > Two, "Tax codes for 0% lines" has rows for each tax class: a buyer billed and taxed in another EU country (the 27 member states, Monaco and Northern Ireland) with a VAT number, one row per 0% tax rate of the class, labelled as your tax rate table shows it, and an address none of the class's rates covers, such as an export. A 0% line takes the row of the case it falls in, and a row left on (none) sends no code. Shipping with no tax class of its own takes the code the other 0% lines being sent share, and none when they disagree; on an edit or refund, only the lines it carries count. The code each line was placed with is kept on the order, so edits and refunds send the same codes even after your settings change; on an order placed before this release, shipping with no tax class of its own takes the code all the other 0% lines in the request being sent carry, and none when they disagree or one has none. A mapping saved per tax class by a pre-release build is copied to all of that class's rows. The plugin never picks a code itself: a 0% line with no row set gets no code, and Two refuses it for a Spanish merchant, so Spanish merchants should set the rows their 0% lines fall on before taking such orders. The buyer's VAT number is read from the order fields the common EU VAT plugins store, or supplied through the `twoinc_buyer_vat_number` filter, and sent to Two with the order as entered, with only leading and trailing spaces trimmed. Two checks every code.
* Requires WooCommerce 7.6 or later.
* Every request that changes something at Two (creating, editing, confirming, fulfilling, cancelling or refunding an order, and the checkout's price and availability checks) now carries an Idempotency-Key, so a request sent twice can be recognised as one. Every order create, edit, confirm, fulfil, cancel and refund is logged in the WooCommerce log with the key it sent and its outcome, whether or not debug logging is on. A Diagnostics custom header can no longer be named Idempotency-Key or X-Idempotency-Key.
* Brand overlay plugins built on this plugin can list which settings the settings page shows. A setting left off the list is hidden and not saved from the page, but keeps the value it already had, or its default. Settings added by your own code through the `wc_two_form_fields` filter always show. Nothing changes for a shop running this plugin on its own.
* The payment terms fee is sent to Two with type BUYER_FEE instead of SERVICE, as on the other Two plugins. Other fees, and the fee on orders placed before this release, are still sent as SERVICE.
* A payment term the merchant does not offer is refused, not replaced by the default. Choosing one at checkout records nothing and the term list is reloaded, and placing the order with a recorded term that is no longer offered stops with "The selected payment term is no longer available. Please review the payment options and place the order again." before anything is sent to Two, and the stale choice is dropped so the next attempt books the default. A buyer who never chose a term still gets the default.
* With "Validate tax subtotals" on, refunds now send tax subtotals too: the refunded lines summed per tax rate, a rate whose lines refund nothing (a quantity-only refund) included at zero. With it off, no order, edit or refund sends them.
* A line placed at 0% with no tax code is resolved again on each order edit, against your tax code settings at the time; only the codes lines were placed with are kept on the order.
* If the stored "Tax codes for 0% lines" setting cannot be read, Two is withheld from checkout until it is replaced: saving the table does that while its rows show; otherwise use "Clear saved tax codes".
* "Tax codes for 0% lines" now shows only where Two requires codes for your country, as a full-width table under a new "Tax" section, after the fulfilment statuses in "Order management": one row per tax class, the cases as columns, and only the codes valid on a 0% line, as "CODE - name". A saved code no longer offered is marked. The settings page reads your merchant country from Two itself, with no fallback to the shop's base country. Where the table is hidden, saved codes, an unreadable mapping or a lookup failure each show a notice, and "Clear saved tax codes" empties the mapping. "Refresh merchant profile" also refreshes the tax code section and reloads the page on Diagnostics.
* Unless a `twoinc_order_postprocessing` handler is registered, an order whose lines do not add up to its total (within 0.02, or half a unit of the price decimals per line plus half for the order, where that is more) is refused at checkout and on edit.
* Gift cards and other tenders (anything that has already paid part of the order without being an order line) are read from the order and given to the `twoinc_order_postprocessing` filter as `order_tenders`; developers declare others with the new `twoinc_order_tenders` filter. The check that the order lines add up to the order total counts them, so an order part-paid by a gift card is no longer refused. Two is still sent only what is left to pay.
* A shop whose stored merchant id is missing or out of date resolves it from the API key the next time the merchant profile is read.
* Developers can change anything the plugin sends to Two, such as treating untaxed shipping as VAT-inclusive, through the new `twoinc_order_postprocessing` filter. It is documented as a permanent contract in the plugin's README. The older order filters still work but are deprecated.
* The confirmation and cancellation requests, which take no body, are always sent with none. The `twoinc_order_postprocessing` filter still runs for them; a body it returns is dropped and logged, and a filter failure is logged and no longer stops the confirmation or cancellation reaching Two.
* The filter's context also carries the order's lines and refunds as Two holds them (`order_lines`, `order_refunds`) and the shipping fallback's tax code (`fallback_shipping_tax_code`). It also runs on an admin edit Two would refuse, which is not sent. A filter failure is logged with the code `TWO_ORDER_POSTPROCESSING_HOOK_FAILED` and never with the filter's own message, and the debug log of its changes leaves out buyer data.
* The buyer surcharge is priced on the order as WooCommerce built it, before that filter runs. Code on the filter that adds a line or changes the order total does not change the surcharge: any fee consequence of the amounts it declares is up to that code. The README now says so.
* Whatever that filter returns is sent to Two as it is, and Two checks it. If Two refuses an order, its reason is written to the WooCommerce log and to an order note. Orders your shop sends without the filter go out as before, except that an order whose total discount comes out negative is no longer refused (see below).
* The check that a shipping line's tax matches the shop's shipping tax setting now runs after that filter, in the plugin's own handler on it, and only while no other code is registered on the filter. Code that is registered takes over responsibility for whether the figures match the shop, and can run the same check itself with `WC_Twoinc_Helper::check_shop_match()`. Shops with no code registered on the filter see no change, including shops still using the older order filters.
* The availability check at checkout is now worked out on your server from the basket, so it sees the same order lines the order itself will carry.
* Two does not accept edits to an order once it is fulfilled. If you change such an order's lines, amounts or addresses, the order now shows that the changes were not sent to Two and adds one order note saying so. Adding a tracking number, or renaming a product in your catalogue, is not counted as a change. On an order placed with this version, a change Two has not yet received when the order reaches the status you fulfil on (Completed by default) is sent to Two before the fulfilment, so the invoice includes it. That holds wherever the status is set: on the order screen, in the same Update as the change, from the orders list, or by another plugin.
* Fixed: an address entered at the Checkout block with an "&" in it, for example "Smith & Sons Ltd", was sent to Two as "&amp;" and could show that way on the invoice. A shipping method or fee name with an "&", such as "Click & Collect", was sent the same way. Two is now sent the "&" as typed.
* An order is no longer refused because its total discount comes out negative. The order's total discount is sent to Two for information only, and a negative total is sent as 0. A negative discount on an order line is still refused.
* Fixed: after a buyer changed country at checkout, the availability check could be priced with the previous country's tax.
* Fixed: on the Checkout block, a buyer who chose a company and then changed country could keep that company, so the availability check failed with an error instead of an answer. Changing country now clears the chosen company, as it already did on the classic checkout, and the buyer picks one from the new country. On WooCommerce versions before 9.5, such as 7.6, the new country and anything the buyer types while the checkout updates now stay as the buyer entered them, instead of reverting to the previous address. Where the company search filled in the delivery address, that address is cleared with it. A company remembered from an earlier visit is offered again only while the billing country is the one it was chosen under, so after this update a returning buyer may be asked to pick their company once more. A company you set on a customer's user profile is likewise offered only while the checkout's billing country matches the billing country saved on their account. The availability check on the Checkout block also now includes the buyer's name, email and phone number.
* Choosing a Spanish company from the company search now fills in its province, so checkout no longer stops with "Province is a required field".
* On shops using WooCommerce's High-Performance Order Storage, a change to an order's addresses or details saved from the order screen is now sent to Two. Before, only changes to the order's items were sent.
* Fixed: changing an order's status to completed or cancelled from the order screen, an order list action or a bulk action could send the fulfilment or cancellation to Two twice, leaving duplicate order notes. Each status change is now sent once. The bulk action notices report the result of that one send. The legacy bulk action "Change status to completed" now sends the fulfilment only when Completed is one of your configured fulfilment trigger statuses, as every other path already did, and marking an already completed order completed again no longer resends it.
* Fixed: on the Checkout block, a buyer could still place an order with Two after the availability check said Two was not available, leaving a pending order. The order is now refused with that message, as the classic checkout already does by switching Two off.
* The plugin now declares that it supports WooCommerce's High-Performance Order Storage and the cart and checkout blocks, so WooCommerce no longer lists it as incompatible with them.
* Fixed: on older WooCommerce versions such as 7.6, the plugin no longer writes a "get_cart was called incorrectly" notice to the PHP log on each page load. Which payment methods checkout offers is unchanged.
* Fixed: on WordPress 6.9.1 and later, the plugin no longer writes a notice that the "twoinc-blocks-checkout" style "was enqueued with dependencies that are not registered" to the PHP log. The checkout looks the same.
* Fixed: on WooCommerce 7.6 with the Checkout block, the checkout address form now shows the Company field when company search sits in the address, as it already does on newer WooCommerce. Before, the field stayed hidden, so company search never appeared and buyers could not choose their company to pay with Two.
* Fixed: saving a Two order from the order screen without changing it could send Two an edit and add the note "The order edit request has been accepted by Two.", because the order's cancel link differs for each person who builds it. That link is no longer compared.
* Fixed: Dutch, Norwegian and Swedish messages and order notes that end with the payment method's name had a space before the full stop, question mark, exclamation mark or colon.
* Fixed: on the Checkout block, a company chosen in the delivery address while "Use same address for billing" is ticked is now remembered for the buyer's next checkout page, as a company chosen in the billing address already was, so its payment terms show without choosing it again.
* Fixed: a company name containing "&" showed it as "&amp;" in the checkout company search results, and an apostrophe showed as a code. On the Checkout block, after the page reloaded, the "&amp;" also showed in the availability notice, and an order paid with Two could save it like that as the billing or shipping company. The search results and the notice now show "&", and an order paid with Two saves the company with "&".
* Fixed: under WooCommerce > Settings > Payments > Two, the "Tax codes for 0% lines" table was squeezed into the narrow label column. It now uses the full width of the settings page.
* Fixed: the "Download Two invoice" button on the order screen showed as soon as the order was completed, even when Two had refused the fulfilment and held no invoice. It now shows whenever Two has fulfilled the order, including an order fulfilled in the Two merchant portal or through the Two API while it still shows as processing in WooCommerce. When Two cannot be reached, the button follows the order status as before.
* Fixed: at checkout, after a buyer changed to a company taken from the delivery address, the "not available" message could name the company chosen before.

= 2.25.1 =

* Saving your API key now checks it against the environment you choose in the same save. Before, a production key saved as your first key, or together with a switch from Sandbox to Production, was checked against Sandbox and rejected, and the key was not saved. When Two does reject a key, your saved key and environment are now both kept, where before the new environment was saved beside the old key. This applies under WooCommerce > Settings > Payments > Two.

= 2.25.0 =

* You can now show a short line about paying by invoice on your product pages, under the add to cart button, so a buyer sees the option before filling a basket. It is off until you switch it on under WooCommerce > Settings > Payments > Two, where you can also replace the wording with your own. Where exactly the line lands on the page depends on your theme.
* You can also add a buy button beside Add to cart. It adds the item to the basket and opens the checkout with Two already chosen, so a buyer who has decided does not have to find the payment method later. It does not place the order, and the basket they already had is kept. Off until you switch it on in the same place.

= 2.24.0 =

* Block-based checkout: the payment method, company capture and terms consent now work on the WooCommerce Checkout block as well as the classic shortcode checkout.
* Sole traders can check out with Two: autofill from a previous visit first, sign-up only when needed, and the option to pay as a different sole trader.
* Company search is offered only for countries with a supported business registry; buyers elsewhere get the plain company field.
* Payment-term choices are shown as chips on the payment tile, honouring the merchant's default term and preferring 30 days. Any surcharge for a term is shown with it.
* Surcharge pricing requires a merchant tax rule, and amounts are consistent across WooCommerce tax settings.
* The merchant record is refreshed on activation, nightly and on demand. Two is withheld at checkout for a buyer country the merchant's account does not cover, and the admin explains why.
* If the account's payment terms cannot be read, the payment method is still offered: no term choices are shown and the account default applies.
* Settings can be saved even when the Two API cannot be reached.
* Custom request headers can be configured for merchants whose firewall requires them.
* Order-intent notices are unified with Two's other platform plugins and can be switched off.
* Checkout tagline translated into Norwegian and Swedish.

= 2.23.9 =

* Maintenance release: compatibility information updated.

= 2.23.8 =

* Documented how to override the API key.

= 2.23.7 =

* Fixed the payment method icon markup so themes can style it.

= 2.23.6 =

* Fixed product image URLs being sent as a boolean.

= 2.23.5 =

* Maintenance release.

= 2.23.4 =

* Maintenance release.

= 2.23.3 =

* Translation updates.

= 2.23.2 =

* Request logging now goes through WooCommerce's own logger.
* Translation updates.

= 2.23.1 =

* Fixed an error when a cart line item was not an object.

= 2.23.0 =

* Added API key validity status and improved response logging.

= 2.22.0 =

* Removed the personal and sole-trader checkout options. (Sole-trader checkout returns in 2.24.0.)
* Removed the buyer invoice fee and the payment description from checkout.
* Order intents now carry net and tax amounts.
* Fewer notification emails.

= 2.21.1 =

* Maintenance release.

= 2.21.0 =

* Two's checkout fields are shown only when Two is the selected payment method.
* The business account type is always visible.

= 2.20.3 =

* Fall back to the displayed company name when no company is set on the order.

= 2.20.2 =

* Maintenance release.

= 2.20.1 =

* A credit note can be downloaded once an order has refunded payments.

= 2.20.0 =

* Compatible with WooCommerce High-Performance Order Storage (HPOS).
* Refunding an order in WooCommerce now refunds it with Two.
* The API key is validated at checkout, and the Merchant ID setting is no longer needed.
* Rejection reasons are recorded on the order notes.

Older releases are listed at https://github.com/two-inc/woocommerce-plugin/releases

== Upgrade Notice ==

= 4.2.0 =
Removes the "Default shipping tax class" setting, with no migration. See the changelog for the WP-CLI option that takes the shipping tax rate from WooCommerce's shipping tax class. Spanish merchants: set "Tax codes for 0% lines" under WooCommerce > Settings > Payments > Two, or Two refuses your 0% order lines.

= 2.25.1 =
Fixes saving a production API key, which could be rejected because it was checked against Sandbox. If a key was refused when you moved to Production, save it again after updating.

= 2.25.0 =
Adds an optional line about paying by invoice on your product pages, and an optional buy button beside Add to cart. Nothing changes until you switch them on under WooCommerce > Settings > Payments > Two.

= 2.24.0 =
Adds block-based checkout support and sole-trader checkout. Review the payment-term and surcharge settings after updating.
