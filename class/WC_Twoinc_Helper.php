<?php

/**
 * Twoinc Helper utilities
 *
 * @class WC_Twoinc_Helper
 * @author Two
 */

if (!class_exists('WC_Twoinc_Helper')) {
    class WC_Twoinc_Helper
    {
        private const TAX_RECONCILE_TOLERANCE = 0.02;

        // How far Two's refund validation lets a refund line's tax differ from its net at the line's rate, the
        // difference rounded to cents first, so tax due up to about 0.025 is accepted (TWO-26638).
        private const REFUND_LINE_TAX_TOLERANCE = 0.02;

        private const SHIPPING_TAX_RATE_META = 'shipping_tax_rate';

        public const ORDER_POSTPROCESSING_CONTRACT_VERSION = 1;

        public const ORDER_POSTPROCESSING_HOOK = 'twoinc_order_postprocessing';

        /** The requests the API defines with no body (TWO-26340): sent empty whatever a subscriber returns. */
        private const BODYLESS_REQUEST_TYPES = ['order_confirm', 'cancel'];

        /** The line types of a product line, whose name is the catalogue's (TWO-27374). */
        private const PRODUCT_LINE_TYPES = ['PHYSICAL', 'DIGITAL'];

        /** Logged when a subscriber returns a body for a request with none. */
        public const BODY_NOT_ACCEPTED_CODE = 'TWO_ORDER_POSTPROCESSING_BODY_NOT_ACCEPTED';

        /** check_shop_match() scopes (TWO-26275): every shop-match check, or only those made for single lines. */
        public const SHOP_MATCH_ALL = 'all';
        public const SHOP_MATCH_PER_LINE = 'per_line';

        /** The plugin's own handler on the hook, as describe_callback() names it. */
        private const DEFAULT_ORDER_POSTPROCESSING_HANDLER = 'WC_Twoinc_Helper::default_order_postprocessing';

        /**
         * The shop-match refusals the last line build found, keyed by line_fingerprint() of the line each was made
         * for (TWO-26275). get_line_items() resets them, default_order_postprocessing() consumes them after the hook,
         * and check_shop_match() applies them to lines left as built.
         *
         * @var array<string, array{log: string, message: string}>
         */
        private static $shop_match_refusals = [];

        /**
         * The whole-order shop-match check the last order build made (TWO-26309): the order's own totals, which the
         * payload's lines must sum to within 0.02 each, and whether a drift refuses (create, update) or is only
         * logged (the intent). Null for a build with no such check (a refund) and after the default handler ran.
         *
         * @var array{label: string, gross: float, net: float, tax: float, strict: bool}|null
         */
        private static $whole_order_check = null;

        /** The filter a merchant or an adapter declares a tender with (TWO-26309): `($tenders, $order)`. */
        public const ORDER_TENDERS_FILTER = 'twoinc_order_tenders';

        /** The tender types order_tenders() reports; anything else is reported as `other`. */
        private const TENDER_TYPES = ['gift_card', 'store_credit', 'other'];

        /**
         * The order item types gift card plugins record a redemption as, outside the order lines, each reducing the
         * order total by the item's amount (checked against each plugin's source). By item type: the tender type and
         * the filter, if any, that converts the item's amount into the order's currency.
         */
        private const TENDER_ITEM_TYPES = [
            'gift_card' => ['type' => 'gift_card', 'currency_filter' => null],
            'pw_gift_card' => ['type' => 'gift_card', 'currency_filter' => 'pwgc_to_order_currency'],
        ];

        /**
         * Before the order exists (the intent), the cart total already has the gift cards off but the order built
         * from the cart has no gift card items: the plugins keep them in the session until they add the items at
         * checkout. By session key: the order item type the plugin adds, and the list of cards in the session value,
         * each an amount in the cart's currency (checked against each plugin's source).
         */
        private const TENDER_SESSION_KEYS = [
            '_wc_gc_giftcards' => ['source' => 'gift_card', 'list' => null, 'amount' => 'amount'],
            'pw-gift-card-data' => ['source' => 'pw_gift_card', 'list' => 'gift_cards', 'amount' => null],
        ];

        /** The whole-order check's least tolerance per figure (TWO-26309). */
        private const WHOLE_ORDER_TOLERANCE = 0.02;

        /** The diff log (TWO-26309): at most this many entries, and each string cut to MAX_DIFF_STRING bytes. */
        private const MAX_DIFF_ENTRIES = 40;
        private const MAX_DIFF_STRING = 120;

        /** Diff values outside these paths can carry buyer data, so only their path is logged. */
        private const DIFF_VALUE_PATHS = '#^/(line_items|tax_subtotals)(/|$)|^/(gross_amount|net_amount|tax_amount|discount_amount|discount_rate|amount|invoice_amount|payable_amount|prepaid_amount|currency)$#';

        /** The EU VAT area by ISO code, with Monaco, which counts as France for VAT (TWO-24877). */
        private const EU_VAT_COUNTRIES = [
            'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'IE', 'IT', 'LV', 'LT',
            'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'HU', 'MC',
        ];

        /** Northern Ireland, which shops hold as GB with a BT postcode, is in the EU VAT area (TWO-26153). */
        private const NI_COUNTRY = 'GB';
        private const NI_POSTCODE_PREFIX = 'BT';

        /**
         * Order meta (TWO-26153): the tax code each 0% line was placed with, by order item id, as
         * ['code' => string|null, 'step' => one of the TAX_CODE_STEP_* values]. Written when the order is created
         * with Two; edits and refunds send the recorded code rather than resolving again.
         */
        private const TAX_CODES_META = 'tax_codes';

        /** The prepaid amount an order was placed with Two with (TWO-26309), absent on one placed before it was sent. */
        private const PREPAID_META = 'prepaid_amount';

        /** How a recorded code was reached: steps 1 to 3 (the merchant's rows) or step 4. */
        private const TAX_CODE_STEP_ROW = 'row';
        private const TAX_CODE_STEP_KEYLESS = 'keyless';

        /**
         * Order meta keys holding the buyer's VAT number, first non-empty wins (TWO-26153). The plugin collects no VAT
         * number of its own, so these are the keys the common EU VAT plugins store: `_billing_vat_number` (and its
         * older `_vat_number`) from WooCommerce EU VAT Number, `vat_number` from Aelia EU VAT Assistant, `VAT Number`
         * from EU/UK VAT Compliance and `_billing_eu_vat_number` from EU VAT for WooCommerce. Any other source, such
         * as a block checkout additional field, comes in through the `twoinc_buyer_vat_number` filter.
         */
        private const BUYER_VAT_NUMBER_META_KEYS = [
            '_billing_vat_number', '_vat_number', 'vat_number', 'VAT Number', '_billing_eu_vat_number',
        ];

        /**
         * A VAT plugin's record that its check got an answer and the answer was "invalid", by the meta key holding the
         * number it checked: [meta key of the result, value meaning invalid]. Aelia EU VAT Assistant stores
         * `_vat_number_validated` as `not-valid` for that, and `could-not-be-validated` when the check itself failed,
         * which keeps the number. A plugin is listed only once its source confirms it tells the two apart.
         */
        private const BUYER_VAT_NUMBER_REFUSED = [
            'vat_number' => ['_vat_number_validated', 'not-valid'],
        ];

        /**
         * Reduces buyer-facing copy to text plus links: an `<a>` with an
         * http(s) href survives, every other tag is dropped and its text kept,
         * and all other markup is escaped.
         *
         * Surviving anchors are rebuilt from their allowed attributes, so no
         * attribute this plugin does not itself emit can reach the page. The
         * href itself is only checked for scheme and userinfo, not vouched for
         * - whoever writes the copy chooses where an http(s) link points.
         * `target` and `rel` are matched case-insensitively, as browsers treat
         * those keywords; `rel` is read as a token set, and a kept
         * `target="_blank"` always carries `rel="noopener"`.
         *
         * @return string
         */
        public static function escape_anchor_only_html($html)
        {
            // Only a name-like tag opens markup; a stray '<' stays text rather
            // than swallowing the copy up to the next '>'.
            $parts = preg_split(
                '/(<\/?[a-zA-Z][^>]*>)/',
                self::strip_control_characters((string) $html),
                -1,
                PREG_SPLIT_DELIM_CAPTURE
            );
            if ($parts === false) {
                return '';
            }

            $result = '';
            $open_anchors = 0;
            foreach ($parts as $index => $part) {
                if ($index % 2 === 0) {
                    // ENT_SUBSTITUTE: without it one malformed byte blanks the whole run.
                    $result .= htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
                    continue;
                }

                if (preg_match('/^<\/a\s*>$/i', $part)) {
                    if ($open_anchors > 0) {
                        $result .= '</a>';
                        $open_anchors--;
                    }
                    continue;
                }

                // A nested anchor is invalid HTML the browser would unnest
                // anyway; its text is kept, its tag is not.
                if ($open_anchors === 0 && preg_match('/^<a\s[^>]*>$/i', $part)) {
                    $anchor = self::rebuild_allowed_anchor($part);
                    if ($anchor !== '') {
                        $result .= $anchor;
                        $open_anchors++;
                    }
                }
            }

            return $result . str_repeat('</a>', $open_anchors);
        }

        /**
         * Whether escaping leaves the value's content alone - the admin
         * accept/reject boundary, so it is the render boundary.
         * Entity encoding is not a change; only markup this escaper drops or
         * rewrites fails.
         *
         * @return bool
         */
        public static function renders_unchanged($html)
        {
            $html = (string) $html;

            return html_entity_decode(self::escape_anchor_only_html($html), ENT_QUOTES, 'UTF-8')
                === html_entity_decode($html, ENT_QUOTES, 'UTF-8');
        }

        /**
         * @return string
         */
        private static function strip_control_characters($text)
        {
            $stripped = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);

            return $stripped === null ? '' : $stripped;
        }

        /**
         * @return string the anchor rebuilt from its allowed attributes, or ''
         *                when the href is not a plain http(s) URL
         */
        private static function rebuild_allowed_anchor($tag)
        {
            preg_match_all(
                '/([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/',
                $tag,
                $matches,
                PREG_SET_ORDER
            );

            $attributes = [];
            foreach ($matches as $match) {
                $name = strtolower($match[1]);
                if (!isset($attributes[$name])) {
                    // PREG_SET_ORDER truncates each set at the last participating
                    // group, so an empty quoted value leaves later groups absent.
                    $attributes[$name] = $match[2] !== ''
                        ? $match[2]
                        : ((isset($match[3]) && $match[3] !== '') ? $match[3] : (isset($match[4]) ? $match[4] : ''));
                }
            }

            $href = html_entity_decode(trim(isset($attributes['href']) ? $attributes['href'] : ''), ENT_QUOTES, 'UTF-8');
            if (!preg_match('/^https?:\/\//i', $href)) {
                return '';
            }
            // Userinfo is the classic spoof: everything before the '@' reads as the host.
            if (preg_match('/^https?:\/\/[^\/?#]*@/i', $href)) {
                return '';
            }

            $opens_new_tab = isset($attributes['target']) && strtolower(trim($attributes['target'])) === '_blank';
            $rel_tokens = preg_split('/\s+/', isset($attributes['rel']) ? strtolower(trim($attributes['rel'])) : '', -1, PREG_SPLIT_NO_EMPTY);

            $anchor = '<a href="' . htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
            if ($opens_new_tab) {
                $anchor .= ' target="_blank"';
            }
            // A new tab without noopener hands the opener over, so the pair is not the copy's to split.
            if ($opens_new_tab || in_array('noopener', $rel_tokens, true)) {
                $anchor .= ' rel="noopener"';
            }

            return $anchor . '>';
        }

        /**
         * @return string
         */
        public static function round_amt($amt)
        {
            return number_format($amt, wc_get_price_decimals(), '.', '');
        }

        /**
         * 6dp precision.
         *
         * @return string
         */
        public static function round_rate($rate)
        {
            return number_format($rate, 6, '.', '');
        }

        /**
         * The order-level discount_amount, which is informational and never
         * refused on (TWO-26285). WooCommerce stores the order discount as a
         * positive amount, so a negative one is a markup, not a discount: the
         * total is rounded once, then floored at a plain "0.00". Line-level
         * discounts keep their guard.
         *
         * @param WC_Order $order
         *
         * @return string
         */
        public static function order_discount_amount($order)
        {
            $rounded = WC_Twoinc_Helper::round_amt((float) $order->get_total_discount());
            // Floor at 0, which also strips a negative zero ("-0.00").
            return (float) $rounded > 0 ? $rounded : WC_Twoinc_Helper::round_amt(0);
        }

        /**
         * Round a computed discount once at the payload boundary and fail
         * loud if it is genuinely negative (TWO-25097).
         *
         * The discount must be derived at native precision and rounded
         * exactly once, here — rounding the operands first manufactures
         * phantom +/-0.01 discounts when they round in opposite directions.
         * The sign check runs on the once-rounded value so sub-cent float
         * residue doesn't fail an otherwise healthy checkout.
         *
         * A genuinely negative discount is a data inconsistency from an
         * upstream cart-rule/coupon bug — surfaced, never silently clamped
         * to zero.
         *
         * @param float  $discount_amount discount at native precision
         * @param string $subject         short surface identifier for the
         *                                exception (safe to surface to the
         *                                shopper as a checkout notice)
         * @param string $log_context     full diagnostic for the log only:
         *                                ids and raw operands
         *
         * @return string the once-rounded, non-negative discount amount
         * @throws Exception when the rounded discount is negative
         */
        public static function guard_negative_discount($discount_amount, $subject, $log_context)
        {
            $rounded = WC_Twoinc_Helper::round_amt($discount_amount);
            if ((float) $rounded < 0) {
                if (function_exists('wc_get_logger')) {
                    wc_get_logger()->error(
                        'Negative discount amount calculated for ' . $subject
                            . ': ' . $log_context
                            . ' (native ' . var_export($discount_amount, true)
                            . ', rounded ' . $rounded . ')',
                        ['source' => 'twoinc-payment-gateway']
                    );
                }
                throw new Exception(
                    sprintf(
                        __('Negative discount amount calculated for %s.', 'twoinc-payment-gateway'),
                        $subject
                    )
                );
            }
            // Strip negative zero ("-0.00") left by sub-cent float residue
            // so the payload always carries a plain non-negative amount.
            if ((float) $rounded == 0.0) {
                $rounded = WC_Twoinc_Helper::round_amt(0);
            }
            return $rounded;
        }

        /**
         * @return string|void
         */
        public static function get_twoinc_error_msg($response)
        {
            if (!$response) {
                return sprintf(__('Empty response from %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
            }

            if ($response['response'] && $response['response']['code'] && $response['response']['code'] >= 400) {
                return sprintf(__('Response code from %s: %d', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'), $response['response']['code'])
                    . ' (' . self::get_api_rejection_reason($response) . ')';
            }

            if ($response['body']) {
                $body = json_decode($response['body'], true);
                if (is_string($body)) {
                    return __($body, 'twoinc-payment-gateway');
                } elseif (isset($body['error_details']) && is_string($body['error_details'])) {
                    return __($body['error_details'], 'twoinc-payment-gateway');
                } elseif (isset($body['error_code']) && is_string($body['error_code'])) {
                    return __($body['error_code'], 'twoinc-payment-gateway');
                }
            }
        }

        /** Two's limit on an Idempotency-Key (TWO-26658). */
        public const IDEMPOTENCY_KEY_MAX_LENGTH = 100;

        /**
         * The Idempotency-Key for one logical write (TWO-26658): `<operation>_<ids>[_<hash>]`, lowercase ASCII.
         * It is built only from durable ids and, for an operation with no record of its own, a hash of what it
         * sends, so a retry of the same operation sends the same key and any other operation a different one.
         *
         * @param array             $ids    the durable ids naming the thing written, in order
         * @param array|string|null $hashed hashed onto the end when given: the payload, or an id too long or too
         *                                  private to send as it is
         */
        public static function idempotency_key(string $operation, array $ids = [], $hashed = null): string
        {
            $parts = array_merge([$operation], array_map('strval', $ids));
            if ($hashed !== null) {
                $parts[] = self::idempotency_hash($hashed);
            }
            $key = preg_replace('/[^a-z0-9_-]+/', '-', strtolower(implode('_', $parts)));
            if (strlen($key) > self::IDEMPOTENCY_KEY_MAX_LENGTH) {
                // Still unique per input: the hash covers the whole key, not only the part kept.
                $key = substr($key, 0, self::IDEMPOTENCY_KEY_MAX_LENGTH - 17) . '_' . self::idempotency_hash($key);
            }
            return $key;
        }

        /** @param array|string $value */
        private static function idempotency_hash($value): string
        {
            return substr(hash('sha256', is_string($value) ? $value : (string) json_encode(self::utf8ize($value))), 0, 16);
        }

        /**
         * The API's own reason for refusing a request, as it sent it (TWO-26092).
         *
         * @return string
         */
        public static function get_api_rejection_reason($response)
        {
            $raw = (string) wp_remote_retrieve_body($response);
            $body = json_decode($raw, true);
            if (!is_array($body)) {
                return $raw === '' ? 'no response body' : substr($raw, 0, 500);
            }
            $parts = [];
            foreach (['error_code', 'error_message', 'error_details'] as $key) {
                if (isset($body[$key]) && is_string($body[$key]) && $body[$key] !== '') {
                    $parts[] = $body[$key];
                }
            }
            foreach (is_array($body['error_json'] ?? null) ? $body['error_json'] : [] as $error) {
                if (is_array($error) && isset($error['msg']) && is_string($error['msg'])) {
                    $parts[] = (is_array($error['loc'] ?? null) ? implode('.', $error['loc']) . ': ' : '') . $error['msg'];
                }
            }
            return $parts === [] ? substr($raw, 0, 500) : implode('; ', array_unique($parts));
        }

        /**
         * @return string|void
         */
        public static function get_twoinc_validation_msg($response)
        {
            $err_msg = sprintf(__('Invoice purchase with %s is not available for this order.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
            if (!$response) {
                return $err_msg;
            }

            if ($response['response'] && $response['response']['code'] && $response['response']['code'] >= 400) {
                if ($response['body']) {
                    $body = json_decode($response['body'], true);
                    if (!is_string($body) && isset($body['error_json']) && is_array($body['error_json'])) {
                        $errs = array();
                        foreach ($body['error_json'] as $err) {
                            if ($err) {
                                $display_msg = WC_Twoinc_Helper::get_msg_from_err($err);
                                if ($display_msg) {
                                    array_push($errs, $display_msg);
                                }
                            }
                        }
                        if (count($errs) > 0) {
                            return $errs;
                        }
                    }
                    if (isset($body['error_code']) && $body['error_code'] == 'SAME_BUYER_SELLER_ERROR') {
                        return __('Buyer and merchant may not be the same company', 'twoinc-payment-gateway');
                    }
                }

                return $err_msg;
            }
        }

        /**
         * @return string|void
         */
        public static function get_msg_from_err($err)
        {
            if (!isset($err['loc']) || !isset($err['msg'])) {
                return null;
            }

            $loc_str = json_encode(WC_Twoinc_Helper::utf8ize($err['loc']));
            $msg_str = $err['msg'];
            $generic_err_template = __('Please enter a valid %s to pay on invoice', 'twoinc-payment-gateway');
            $loc_str = preg_replace('/\s+/', '', $loc_str);

            if ($loc_str === '["buyer","representative","phone_number"]') {
                return sprintf($generic_err_template, __('Phone number', 'twoinc-payment-gateway'));
            }
            if ($loc_str === '["buyer"]' && strpos($msg_str, 'Invalid phone number') !== false) {
                return sprintf($generic_err_template, __('Phone number', 'twoinc-payment-gateway'));
            }
            if ($loc_str === '["buyer","company","organization_number"]') {
                return sprintf($generic_err_template, __('Organization number', 'twoinc-payment-gateway'));
            }
            if ($loc_str === '["buyer","company","company_name"]') {
                return sprintf($generic_err_template, __('Company name', 'twoinc-payment-gateway'));
            }
            if ($loc_str === '["buyer","representative","first_name"]') {
                return sprintf($generic_err_template, __('First name', 'twoinc-payment-gateway'));
            }
            if ($loc_str === '["buyer","representative","last_name"]') {
                return sprintf($generic_err_template, __('Last name', 'twoinc-payment-gateway'));
            }
            if ($loc_str === '["buyer","representative","email"]') {
                return sprintf($generic_err_template, __('Email', 'twoinc-payment-gateway'));
            }
            if ($loc_str === '["billing_address","street_address"]') {
                return sprintf($generic_err_template, __('Address', 'twoinc-payment-gateway'));
            }
            if ($loc_str === '["billing_address","city"]') {
                return sprintf($generic_err_template, __('City', 'twoinc-payment-gateway'));
            }
            if ($loc_str === '["billing_address","country"]') {
                return sprintf($generic_err_template, __('Country', 'twoinc-payment-gateway'));
            }
            if ($loc_str === '["billing_address","postal_code"]') {
                return sprintf($generic_err_template, __('Postal code', 'twoinc-payment-gateway'));
            }
            if (strpos($loc_str, '["invoice_details","invoice_emails"') === 0) {
                return sprintf($generic_err_template, __('Invoice email address', 'twoinc-payment-gateway'));
            }
        }

        /**
         * The Blocks checkout's Store API, whose payment route reads a
         * gateway's RETURN and never the notice queue.
         *
         * @return bool
         */
        public static function is_store_api_request()
        {
            if (!defined('REST_REQUEST') || !REST_REQUEST) {
                return false;
            }
            $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');

            // The cart and checkout routes only — not products, not batch.
            return strpos($uri, '/wc/store/v1/cart') !== false
                || strpos($uri, '/wc/store/v1/checkout') !== false;
        }

        /**
         * @return void
         */
        public static function display_ajax_error($message)
        {
            if (is_string($message)) {
                wc_add_notice($message, 'error');
            } elseif (is_array($message)) {
                foreach ($message as $msg) {
                    wc_add_notice($msg, 'error');
                }
            } else {
                return;
            }
            global $wp_version;
            if ($wp_version > '5.0.0' && !wp_is_json_request()) {
                wc_print_notices();
            }
        }

        /**
         * @return bool
         */
        /**
         * Where Two's checkout sends a buyer it did not approve, or who left it (TWO-27388): the plugin's own
         * route, handled by WC_Twoinc::process_decline_return(). It names the order, carries the order key so it
         * works from any browser, and names the checkout attempt by the order reference that attempt minted,
         * since the Two order id is not known until Two answers. Detected by its parameters; the path is cosmetic,
         * as for the confirmation URL.
         */
        public static function decline_return_url($order, string $order_reference): string
        {
            return add_query_arg(
                [
                    'order_id' => $order->get_id(),
                    WC_Twoinc_Brand::prefixed_name('order_key') => $order->get_order_key(),
                    WC_Twoinc_Brand::prefixed_name('order_reference') => $order_reference,
                    WC_Twoinc_Brand::prefixed_name('decline_return') => '1',
                ],
                get_home_url() . '/twoinc-payment-gateway/decline'
            );
        }

        public static function is_twoinc_order($order)
        {
            return $order && $order->get_payment_method() && $order->get_payment_method() === WC_Twoinc_Brand::get('gateway_id');
        }

        /**
         * @return bool
         */
        public static function is_twoinc_address_empty($twoinc_address)
        {

            $is_empty = true;

            if ($twoinc_address) {
                $is_empty = WC_Twoinc_Helper::is_str_no_word($twoinc_address['city'])
                    && WC_Twoinc_Helper::is_str_no_word($twoinc_address['region'])
                    && WC_Twoinc_Helper::is_str_no_word($twoinc_address['country'])
                    && WC_Twoinc_Helper::is_str_no_word($twoinc_address['postal_code'])
                    && WC_Twoinc_Helper::is_str_no_word($twoinc_address['street_address']);
            }

            return $is_empty;
        }

        /**
         * @return bool
         */
        public static function is_str_no_word($s)
        {

            return !$s || !preg_replace('/[\s,.-]/', '', $s);
        }

        /**
         * Whether a company id from a free-text source, such as the "Billing company
         * ID" profile field, can be sent as an organisation number (TWO-27751). A
         * merchant can type the company name there, and Two refuses it.
         *
         * Usable only when it starts with `TWO:` (in any case), or holds a digit and is
         * not the company name. Anything else counts as no number, so the buyer is
         * asked to pick their company. The checkout script applies the same rule
         * (`twoincUtilHelper.isUsableOrgNumberCandidate()`).
         *
         * @param mixed $candidate
         * @param mixed $company_name the company name beside it
         * @return bool
         */
        public static function is_usable_org_number_candidate($candidate, $company_name)
        {
            $candidate = trim((string) $candidate);
            if ($candidate === '') {
                return false;
            }
            if (stripos($candidate, 'TWO:') === 0) {
                return true;
            }

            // Unicode-aware like the script's toLowerCase() where mbstring is loaded.
            $lower = function_exists('mb_strtolower') ? 'mb_strtolower' : 'strtolower';

            return preg_match('/\d/', $candidate) === 1
                && $lower($candidate) !== $lower(trim((string) $company_name));
        }

        /**
         * @param bool $is_refund refund line items carry negated amounts, so
         *                        the negative-discount guard below does not
         *                        apply to them.
         * @param mixed $rate_order order whose tax rows declare the rates; a refund passes its parent,
         *                          because core restamps the refund's own rows from the live rate table.
         * @param array|null $shipping_rates receives each shipping line's resolved rate, keyed as $shippings.
         * @param bool $record_tax_codes whether an order not yet placed with Two records its lines' tax codes; false
         *                               for a partial build, such as the shipping-only one for tax subtotals.
         *
         * @return array
         */
        public static function get_line_items(
            $line_items,
            $shippings,
            $fees,
            $order,
            $is_refund = false,
            $rate_order = null,
            &$shipping_rates = null,
            $record_tax_codes = true
        ) {
            $rate_order = $rate_order ?? $order;
            self::$shop_match_refusals = [];
            self::$whole_order_check = null;

            $items = [];
            // Per line, what the tax code resolver needs: the tax class it was charged under, the shop's tax rates on
            // it, whether it is taxable and the order item id the placement record keys it by.
            $sources = [];

            /** @var WC_Order_Item_Product $line_item */
            foreach ($line_items as $line_item_key => $line_item) {
                $product_simple = WC_Twoinc_Helper::get_product($line_item);

                $tax_rate = WC_Twoinc_Helper::get_item_tax_rate(
                    self::get_rate_line($line_item, $rate_order, $is_refund),
                    $rate_order
                );

                if (! is_object($product_simple)) {
                    $name = self::order_text(method_exists($line_item, 'get_name') ? $line_item->get_name() : 'Item');
                    $description = '';
                    $image_url = '';
                    $product_page_url = '';
                    $sku = '';
                    $categories = [];
                } else {
                    $name = self::order_text($product_simple->get_name());
                    $description = substr($product_simple->get_description(), 0, 255);
                    $image_url = '';
                    if ($product_simple->get_id()) {
                        $thumbnail = get_the_post_thumbnail_url($product_simple->get_id());
                        $image_url = $thumbnail ? $thumbnail : '';
                    }
                    $product_page_url = $product_simple->get_permalink();
                    $sku = $product_simple->get_sku();
                    $categories = wp_get_post_terms($product_simple->get_id(), 'product_cat');
                }
                if ($is_refund) {
                    // The order line's name, as the shop admin sees it on the refund, not the catalogue name.
                    self::refuse_unpaired_refund_line(
                        'product',
                        method_exists($line_item, 'get_name') ? $line_item->get_name() : $name,
                        $line_item['line_total'],
                        $line_item['line_tax'],
                        $tax_rate['rate'],
                        $rate_order
                    );
                }

                // Guard rounds once at the payload boundary and fails loud on
                // a genuinely negative discount (TWO-25097); skipped for
                // refunds, whose negated line amounts make that check invalid.
                if ($is_refund) {
                    $discount_amount = WC_Twoinc_Helper::round_amt($line_item['line_subtotal'] - $line_item['line_total']);
                } else {
                    $discount_amount = WC_Twoinc_Helper::guard_negative_discount(
                        $line_item['line_subtotal'] - $line_item['line_total'],
                        sprintf('product "%s"', $name),
                        sprintf(
                            'order %s, line_subtotal %s - line_total %s',
                            $order->get_id(),
                            var_export($line_item['line_subtotal'], true),
                            var_export($line_item['line_total'], true)
                        )
                    );
                }

                $product = [
                    'name' => $name,
                    'description' => $description,
                    'gross_amount' => strval(WC_Twoinc_Helper::round_amt($line_item['line_total'] + $line_item['line_tax'])),
                    'net_amount' => strval(WC_Twoinc_Helper::round_amt($line_item['line_total'])),
                    'discount_amount' => $discount_amount,
                    'tax_amount' => strval(WC_Twoinc_Helper::round_amt($line_item['line_tax'])),
                    'tax_class_name' => $tax_rate['name'],
                    'tax_rate' => strval(WC_Twoinc_Helper::round_rate($tax_rate['rate'])),
                    'unit_price' => strval($order->get_item_subtotal($line_item, false, true)),
                    'quantity' => $line_item['quantity'],
                    'quantity_unit' => 'item',
                    'image_url' => $image_url,
                    'product_page_url' => $product_page_url,
                    'type' => 'PHYSICAL',
                    'details' => [
                        'barcodes' => [
                            [
                                'type' => 'SKU',
                                'value' => $sku
                            ]
                        ],
                        'categories' => []
                    ]
                ];

                if (! empty($categories) && is_array($categories)) {
                    foreach ($categories as $category) {
                        $product['details']['categories'][] = $category->name;
                    }
                }

                $items[] = $product;
                $rate_line = self::get_rate_line($line_item, $rate_order, $is_refund);
                $sources[] = [
                    'tax_class' => self::get_line_tax_class($rate_line),
                    'rate_ids' => self::get_line_rate_ids($rate_line),
                    'taxable' => self::is_taxable_line($rate_line),
                    'record_key' => self::tax_code_record_key($line_item, $line_item_key, $is_refund),
                ];
            }

            $shipping_rates = [];
            foreach ($shippings as $key => $shipping) {
                if (self::is_zero_line($shipping)) {
                    continue;
                }
                $tax_rate = WC_Twoinc_Helper::get_shipping_tax_rate($shipping, $rate_order, $is_refund, $refusal);
                if ($is_refund) {
                    self::refuse_unpaired_refund_line(
                        'shipping',
                        $shipping->get_name(),
                        $shipping->get_total(),
                        $shipping->get_total_tax(),
                        $tax_rate['rate'],
                        $rate_order
                    );
                }
                $shipping_rates[$key] = $tax_rate;
                $shipping_line = [
                    'name' => 'Shipping - ' . self::order_text($shipping->get_name()),
                    'description' => '',
                    'gross_amount' => strval(WC_Twoinc_Helper::round_amt($shipping->get_total() + $shipping->get_total_tax())),
                    'net_amount' => strval(WC_Twoinc_Helper::round_amt($shipping->get_total())),
                    'discount_amount' => '0',
                    'tax_amount' => strval(WC_Twoinc_Helper::round_amt($shipping->get_total_tax())),
                    'tax_class_name' => $tax_rate['name'],
                    'tax_rate' => strval(WC_Twoinc_Helper::round_rate($tax_rate['rate'])),
                    'unit_price' => strval(WC_Twoinc_Helper::round_amt($shipping->get_total())),
                    'quantity' => 1,
                    'quantity_unit' => 'sc', // shipment charge
                    'image_url' => '',
                    'product_page_url' => '',
                    'type' => 'SHIPPING_FEE'
                ];
                // A shop-match check: applied after the hook by the default handler, not here (TWO-26275).
                if ($refusal) {
                    self::$shop_match_refusals[self::line_fingerprint($shipping_line)] = $refusal;
                }

                $items[] = $shipping_line;
                $sources[] = [
                    'tax_class' => 'shipping',
                    'rate_ids' => self::get_line_rate_ids(self::get_rate_line($shipping, $rate_order, $is_refund)),
                    'taxable' => self::is_taxable_line(self::get_rate_line($shipping, $rate_order, $is_refund)),
                    'record_key' => self::tax_code_record_key($shipping, $key, $is_refund),
                ];
            }

            foreach ($fees as $fee_key => $fee) {
                if (self::is_zero_line($fee)) {
                    continue;
                }
                $tax_rate = WC_Twoinc_Helper::get_item_tax_rate(
                    self::get_rate_line($fee, $rate_order, $is_refund),
                    $rate_order
                );
                if ($is_refund) {
                    self::refuse_unpaired_refund_line(
                        'fee',
                        $fee->get_name(),
                        $fee->get_total(),
                        $fee->get_total_tax(),
                        $tax_rate['rate'],
                        $rate_order
                    );
                }
                $fee_line = [
                    // Already the resolved, translated, brand-correct label;
                    // no hardcoded prefix: 'type' below carries the semantic
                    // instead, BUYER_FEE for the plugin's own payment terms fee.
                    'name' => self::order_text($fee->get_name()),
                    'description' => '',
                    'gross_amount' => strval(WC_Twoinc_Helper::round_amt($fee->get_total() + $fee->get_total_tax())),
                    'net_amount' => strval(WC_Twoinc_Helper::round_amt($fee->get_total())),
                    'discount_amount' => '0',
                    'tax_amount' => strval(WC_Twoinc_Helper::round_amt($fee->get_total_tax())),
                    'tax_class_name' => $tax_rate['name'],
                    'tax_rate' => strval(WC_Twoinc_Helper::round_rate($tax_rate['rate'])),
                    'unit_price' => strval(WC_Twoinc_Helper::round_amt($fee->get_total())),
                    'quantity' => 1,
                    'quantity_unit' => 'fee',
                    'image_url' => '',
                    'product_page_url' => '',
                    'type' => WC_Twoinc_Payment_Terms::is_buyer_fee_item(self::get_rate_line($fee, $rate_order, $is_refund)) ? 'BUYER_FEE' : 'SERVICE'
                ];

                $items[] = $fee_line;
                $rate_line = self::get_rate_line($fee, $rate_order, $is_refund);
                $sources[] = [
                    'tax_class' => self::get_line_tax_class($rate_line),
                    'rate_ids' => self::get_line_rate_ids($rate_line),
                    'taxable' => self::is_taxable_line($rate_line),
                    'record_key' => self::tax_code_record_key($fee, $fee_key, $is_refund),
                ];
            }

            return self::apply_tax_codes($items, $sources, $rate_order, $record_tax_codes && !$is_refund, $is_refund);
        }

        /**
         * Adds `tax_code` to each line sent at 0% (TWO-24877, TWO-26153), from the merchant's rows in "Tax codes for
         * 0% lines". The merchant decides how their shop levies tax; the plugin only reads which of their rows a line
         * falls under. For each 0% line the first match wins:
         *
         * 1. Exempt buyer: the billing address and the tax address (the address WooCommerce taxes the order on) are
         *    both in the EU VAT area and neither is in the Two merchant's country, and the buyer VAT number is not
         *    empty. The line's tax class's exempt row. A tax address outside the EU VAT area (an export) skips this
         *    step, and so does every line while the merchant record has not given the merchant's country.
         * 2. The shop's 0% tax rate on the line (the first, when it carries several): that rate's row. A line whose
         *    rates are not all 0% gets no code.
         * 3. No rate: the tax class's no-rule row, also for a line whose tax status is not taxable. A taxable line
         *    left untaxed by a VAT-exempt order is looked up in the shop's rates at the tax address, as WooCommerce
         *    would have applied them.
         * 4. A line with no tax class (shipping that follows the items and finds none) takes the one code the 0%
         *    lines in the request being sent that steps 1 to 3 coded share; none if they disagree.
         * 5. Otherwise no code. The plugin never refuses an order over a missing code: Two's API validates it.
         *
         * A matched row left on (none) gives no code; it never falls through to a later step. The plugin never picks a
         * code itself: a line no step codes gets none.
         *
         * An order not yet placed with Two records each 0% line's code in TAX_CODES_META, only where it has one
         * (TWO-26309). Once placed, a recorded line is sent with its recorded code, so a changed address, mapping or
         * tax rate never moves a coded line. A line the record does not cover (a line placed with no code, or added
         * by an edit) is resolved as at placement against the mapping then, step 4 sharing only the codes steps 1
         * to 3 gave the lines in this request: those the record holds for them and those resolved now (TWO-26340).
         * An order with no code recorded (placed with none, with no row mapped, or before the record existed) has its
         * lines resolved again, and a line with no tax class takes the one code all the other 0% lines in the request
         * being sent get, none when they disagree or one has none. A non-zero line is never touched. Runs inside the
         * builder, so every hook after it sees the code.
         *
         * @param array $items   the built lines
         * @param array $sources per line: its tax class key ('shipping' for a shipping line), its tax rate ids, whether
         *                       it is taxable and its placement record key
         * @param mixed $order   the order (a refund's parent) whose addresses, taxes and record decide the codes
         * @param bool  $record  whether to record the codes on an order not yet placed with Two
         * @param bool  $lenient a refund: never refused over the mapping (TWO-26309)
         *
         * @return array
         */
        private static function apply_tax_codes(array $items, array $sources, $order, $record = false, $lenient = false)
        {
            $zero = [];
            foreach ($items as $i => $item) {
                if (0.0 === (float) $item['tax_rate']) {
                    $zero[] = $i;
                }
            }
            $placed = self::is_placed_with_two($order);
            $record = $record && !$placed && is_object($order) && method_exists($order, 'update_meta_data');
            $stored = $placed ? self::stored_tax_codes($order) : null;
            // Read only once a 0% line the placement record does not cover needs it, so an order with none, or a
            // re-sent line already placed, never depends on the stored mapping. An unreadable mapping throws
            // (TWO-26309): an order is never built on a mapping nobody chose. A refund is never refused over it: its
            // recorded lines are sent as placed, a line with no tax class takes the one step 1 to 3 code they share
            // (TWO-26340), and the rest go uncoded, the error logged by the read.
            $unrecorded = array_filter($zero, static function ($i) use ($sources, $stored) {
                $key = $sources[$i]['record_key'] ?? null;
                return null === $key || !isset($stored[$key]);
            });
            $map = [];
            if ($unrecorded) {
                try {
                    $map = WC_Twoinc::get_tax_code_map();
                } catch (Exception $e) {
                    if (!$lenient) {
                        throw $e;
                    }
                }
            }
            // With no row mapped nothing can code the lines, so the order keeps no record (sparing the meta row). A
            // record an earlier attempt left is cleared.
            if (!$zero || (!$map && null === $stored)) {
                if ($record && self::has_tax_code_record($order)) {
                    $order->update_meta_data(WC_Twoinc_Brand::meta_key(self::TAX_CODES_META), []);
                }
                return $items;
            }

            $context = [
                'map' => $map,
                // With no row mapped nothing reads them, so neither the buyer nor the order is looked at.
                'exempt' => $map && self::is_exempt_buyer($order),
                'vat_exempt_order' => $map && self::is_vat_exempt_order($order),
            ];
            // Step 4's pool: the codes steps 1 to 3 gave the 0% lines in this request, those the record holds for them
            // and those resolved now (TWO-26340). A recorded line the request does not carry shares nothing.
            $shared = [];
            $recorded = [];
            $keyless = [];
            $others = [];
            foreach ($zero as $i) {
                $source = $sources[$i];
                $key = $source['record_key'] ?? null;
                if (null !== $key && isset($stored[$key])) {
                    $items[$i] = self::with_tax_code($items[$i], $stored[$key]['code']);
                    if (self::TAX_CODE_STEP_ROW === $stored[$key]['step']) {
                        $shared[$stored[$key]['code']] = true;
                    }
                    continue;
                }
                $tax_class = 'shipping' === $source['tax_class'] ? self::get_shipping_tax_class_key($order) : $source['tax_class'];
                if (null === $tax_class) {
                    $keyless[] = $i;
                    continue;
                }
                $code = self::resolve_tax_code($tax_class, $source, $order, $context);
                if (null !== $code) {
                    $shared[$code] = true;
                }
                $others[] = (string) $code;
                $items[$i] = self::with_tax_code($items[$i], $code);
                if (null !== $key && null !== $code) {
                    $recorded[$key] = ['code' => $code, 'step' => self::TAX_CODE_STEP_ROW];
                }
            }
            $code = 1 === count($shared) ? (string) key($shared) : null;
            if ($placed && null === $stored) {
                // Placed before the record existed: the one code all the other 0% lines in the request being sent
                // get, none when they disagree or one has none.
                $others = array_values(array_unique($others));
                $code = 1 === count($others) && '' !== $others[0] ? $others[0] : null;
            }
            foreach ($keyless as $i) {
                $items[$i] = self::with_tax_code($items[$i], $code);
                if (null !== ($sources[$i]['record_key'] ?? null) && null !== $code) {
                    $recorded[$sources[$i]['record_key']] = ['code' => $code, 'step' => self::TAX_CODE_STEP_KEYLESS];
                }
            }
            // Only the codes resolved are recorded, so a line placed with no code is resolved again on an update,
            // against the mapping then (TWO-26309). This replaces any record an earlier attempt left.
            if ($record && ($recorded !== [] || self::has_tax_code_record($order))) {
                $order->update_meta_data(WC_Twoinc_Brand::meta_key(self::TAX_CODES_META), $recorded);
            }
            return $items;
        }

        /**
         * Steps 1 to 3 for a line with a tax class: the code of the merchant's row it falls under, or null.
         *
         * @return string|null
         */
        private static function resolve_tax_code($tax_class, array $source, $order, array $context)
        {
            $map = $context['map'];
            $row = $map ? self::matched_tax_code_row($tax_class, $source, $order, $context) : null;
            return null !== $row && isset($map[$row]) ? $map[$row] : null;
        }

        /**
         * The key of the merchant's row a 0% line falls under (steps 1 to 3), or null when the shop's rate for it is
         * not 0% (or taxes are off shop-wide), which no row covers.
         *
         * A line with no rate is in step 3, no rule, when it is not taxable or no rate of its class covers the
         * address. Only a VAT-exempt order leaves a taxable line untaxed while a rate covers it, so only then are the
         * shop's rates looked up at the tax address, as WooCommerce would have applied them.
         *
         * @return string|null
         */
        private static function matched_tax_code_row($tax_class, array $source, $order, array $context)
        {
            if ($context['exempt']) {
                return WC_Twoinc::tax_code_exempt_key($tax_class);
            }
            if ($source['rate_ids']) {
                $percents = self::order_rate_percents($order, $source['rate_ids']);
            } else {
                if (!wc_tax_enabled()) {
                    return null;
                }
                if (!$source['taxable'] || !$context['vat_exempt_order'] || !class_exists('WC_Tax')) {
                    return WC_Twoinc::tax_code_no_rule_key($tax_class);
                }
                $args = self::tax_location($order) + ['tax_class' => 'standard' === $tax_class ? '' : $tax_class];
                $rates = 'shipping' === $source['tax_class'] ? WC_Tax::find_shipping_rates($args) : WC_Tax::find_rates($args);
                if (!$rates) {
                    return WC_Twoinc::tax_code_no_rule_key($tax_class);
                }
                $percents = array_map(static function ($rate) {
                    return (float) ($rate['rate'] ?? 0);
                }, $rates);
            }
            foreach ($percents as $percent) {
                if (0.0 !== (float) $percent) {
                    return null;
                }
            }
            return WC_Twoinc::tax_code_rate_key(array_key_first($percents));
        }

        /**
         * Whether WooCommerce taxes the line at all: its tax status is `taxable` (a line that does not say is).
         *
         * @return bool
         */
        private static function is_taxable_line($line)
        {
            return !is_object($line) || !method_exists($line, 'get_tax_status') || 'taxable' === $line->get_tax_status();
        }

        /**
         * Whether the order is VAT-exempt, as WooCommerce decides it when it calculates the order's taxes.
         *
         * @return bool
         */
        private static function is_vat_exempt_order($order)
        {
            return is_object($order) && method_exists($order, 'get_meta')
                && (bool) apply_filters('woocommerce_order_is_vat_exempt', 'yes' === $order->get_meta('is_vat_exempt'), $order);
        }

        /**
         * Each tax rate id's percentage, as the order's tax rows record it. A rate the order has no row for is taken
         * as charged at 0, which is what the line charged on it.
         *
         * @param array $rate_ids
         *
         * @return array<int|string, float>
         */
        private static function order_rate_percents($order, array $rate_ids)
        {
            $known = [];
            if (is_object($order) && method_exists($order, 'get_taxes')) {
                foreach ($order->get_taxes() as $order_tax) {
                    $known[(string) $order_tax->get_rate_id()] = (float) $order_tax->get_rate_percent();
                }
            }
            $percents = [];
            foreach ($rate_ids as $rate_id) {
                $percents[$rate_id] = $known[(string) $rate_id] ?? 0.0;
            }
            return $percents;
        }

        /**
         * Step 1's buyer test: a buyer VAT number, a known merchant country, and the billing address and the tax
         * address both in the EU VAT area and neither in the merchant's country.
         *
         * @return bool
         */
        private static function is_exempt_buyer($order)
        {
            $merchant = WC_Twoinc::get_recorded_merchant_country();
            $readable = is_object($order) && method_exists($order, 'get_billing_country');
            if ('' === $merchant || !$readable || null === self::get_buyer_vat_number($order)) {
                return false;
            }
            $tax_address = self::tax_location($order);
            return self::in_eu_vat_area_abroad($order->get_billing_country(), $order->get_billing_postcode(), $merchant)
                && self::in_eu_vat_area_abroad($tax_address['country'], $tax_address['postcode'], $merchant);
        }

        /**
         * In the EU VAT area (the 27 member states, Monaco, and Northern Ireland as GB with a postcode starting BT)
         * and not the merchant's country.
         *
         * @return bool
         */
        private static function in_eu_vat_area_abroad($country, $postcode, $merchant_country)
        {
            $country = strtoupper(trim((string) $country));
            $in_area = in_array($country, self::EU_VAT_COUNTRIES, true) || (self::NI_COUNTRY === $country
                && 0 === strpos(strtoupper(trim((string) $postcode)), self::NI_POSTCODE_PREFIX));
            return $in_area && $country !== strtoupper(trim((string) $merchant_country));
        }

        /**
         * The address WooCommerce taxes the order on, as its tax rate lookup takes it.
         *
         * @return array{country: string, state: string, postcode: string, city: string}
         */
        private static function tax_location($order)
        {
            $location = is_object($order) && method_exists($order, 'get_taxable_location') ? (array) $order->get_taxable_location() : [];
            return [
                'country' => (string) ($location['country'] ?? ''),
                'state' => (string) ($location['state'] ?? ''),
                'postcode' => (string) ($location['postcode'] ?? ''),
                'city' => (string) ($location['city'] ?? ''),
            ];
        }

        /**
         * The tax rate ids on a line's own taxes, 0% rates included: WooCommerce keeps a rate that charged nothing.
         *
         * @return array<int, int|string>
         */
        private static function get_line_rate_ids($line)
        {
            if (!is_object($line) || !method_exists($line, 'get_taxes')) {
                return [];
            }
            $taxes = $line->get_taxes();
            return is_array($taxes['total'] ?? null) ? array_keys($taxes['total']) : [];
        }

        /**
         * The placement record's key for a line: its order item id, or for a refund line the id of the line it
         * refunds. Null when there is none.
         *
         * @param int|string $list_key the line's key in the order's item list, which WooCommerce keys by item id
         *
         * @return string|null
         */
        private static function tax_code_record_key($line, $list_key, $is_refund)
        {
            if ($is_refund) {
                $id = is_object($line) && method_exists($line, 'get_meta') ? (int) $line->get_meta('_refunded_item_id') : 0;
            } else {
                $id = is_object($line) && method_exists($line, 'get_id') ? (int) $line->get_id() : 0;
                $id = $id ?: (is_int($list_key) ? $list_key : 0);
            }
            return $id > 0 ? (string) $id : null;
        }

        /**
         * Whether the order was placed with Two before its tenders were declared as prepaid (TWO-26309): Two holds no
         * prepaid amount for it, so its update and refund are sent with none, as they were then.
         *
         * @return bool
         */
        private static function placed_without_prepaid($order)
        {
            return self::is_placed_with_two($order) && '' === (string) $order->get_meta(WC_Twoinc_Brand::meta_key(self::PREPAID_META));
        }

        /**
         * Whether the order has been created with Two.
         *
         * @return bool
         */
        private static function is_placed_with_two($order)
        {
            return is_object($order) && method_exists($order, 'get_meta')
                && ($order->get_meta(WC_Twoinc_Brand::prefixed_name('order_id')) || $order->get_meta('tillit_order_id'));
        }

        /**
         * The placement record, or null when the order has none.
         *
         * @return array<string, array{code: string|null, step: string}>|null
         */
        private static function stored_tax_codes($order)
        {
            $raw = is_object($order) && method_exists($order, 'get_meta') ? $order->get_meta(WC_Twoinc_Brand::meta_key(self::TAX_CODES_META)) : null;
            if (!is_array($raw)) {
                return null;
            }
            $stored = [];
            foreach ($raw as $key => $entry) {
                // A line recorded with no code (by a release before TWO-26309) is resolved again, as if unrecorded.
                if (is_array($entry) && is_string($entry['code'] ?? null) && '' !== $entry['code']) {
                    $stored[(string) $key] = ['code' => $entry['code'], 'step' => (string) ($entry['step'] ?? '')];
                }
            }
            // No code recorded is no record: the order's lines are resolved again.
            return $stored === [] ? null : $stored;
        }

        /** Whether the order holds a placement record of any kind, for clearing one an earlier attempt left. */
        private static function has_tax_code_record($order)
        {
            $raw = is_object($order) && method_exists($order, 'get_meta') ? $order->get_meta(WC_Twoinc_Brand::meta_key(self::TAX_CODES_META)) : null;
            return is_array($raw) && $raw !== [];
        }

        private static function with_tax_code(array $line, $code)
        {
            if (null !== $code) {
                $line['tax_code'] = $code;
            }
            return $line;
        }

        /**
         * The buyer's VAT number as entered, trimmed of leading and trailing whitespace and nothing else, or null
         * (TWO-26153). The first of BUYER_VAT_NUMBER_META_KEYS that holds anything once trimmed, read through the order
         * API so it works with HPOS, unless BUYER_VAT_NUMBER_REFUSED says its VAT plugin found it invalid: then no
         * number, without trying the later keys, which often hold the same one. The result passes through the
         * `twoinc_buyer_vat_number` filter ('' for none) before it is trimmed, so a shop can supply a number from any
         * other source. The filter runs before step 1 reads the number, which `twoinc_order_postprocessing` cannot.
         *
         * @return string|null
         */
        public static function get_buyer_vat_number($order)
        {
            if (!is_object($order) || !method_exists($order, 'get_meta')) {
                return null;
            }
            $raw = '';
            foreach (self::BUYER_VAT_NUMBER_META_KEYS as $key) {
                $value = $order->get_meta($key);
                if (is_scalar($value) && '' !== trim((string) $value)) {
                    [$result_key, $invalid] = self::BUYER_VAT_NUMBER_REFUSED[$key] ?? [null, null];
                    $refused = null !== $result_key && $invalid === $order->get_meta($result_key);
                    $raw = $refused ? '' : (string) $value;
                    break;
                }
            }
            $raw = apply_filters('twoinc_buyer_vat_number', $raw, $order);
            $vat = is_scalar($raw) ? trim((string) $raw) : '';
            return '' === $vat ? null : $vat;
        }

        /**
         * The buyer VAT number an order create sends (TWO-26153): only for a Spanish merchant, and never for a buyer
         * company in Spain, whose VAT number Two requires to equal its organisation number. Null leaves the key out,
         * so every other payload stays as it was. It reads the merchant record's country only, without the shop base
         * country standing in, so nothing is sent while the record has not been read.
         *
         * @return string|null
         */
        private static function buyer_vat_number_to_send($order)
        {
            if ('ES' !== WC_Twoinc::get_recorded_merchant_country() || 'ES' === strtoupper(trim((string) $order->get_billing_country()))) {
                return null;
            }
            return self::get_buyer_vat_number($order);
        }

        /**
         * The mapping key of a product or fee line's tax class: its slug, with the standard class ('') as `standard`.
         *
         * @return string
         */
        private static function get_line_tax_class($line)
        {
            if (is_object($line) && method_exists($line, 'get_tax_class')) {
                $tax_class = $line->get_tax_class();
            } elseif (is_array($line) || $line instanceof ArrayAccess) {
                $tax_class = $line['tax_class'] ?? '';
            } else {
                $tax_class = '';
            }
            return self::tax_class_key($tax_class);
        }

        /**
         * The mapping key of the class WooCommerce's shipping tax class setting resolves to for this order, or null
         * when it follows the cart items and finds none.
         *
         * @return string|null
         */
        private static function get_shipping_tax_class_key($order)
        {
            if (!is_object($order) || !method_exists($order, 'get_items_tax_classes')) {
                return null;
            }
            $tax_class = self::get_shop_shipping_tax_class($order);
            return null === $tax_class ? null : self::tax_class_key($tax_class);
        }

        /**
         * @return string
         */
        public static function tax_class_key($tax_class)
        {
            $tax_class = (string) $tax_class;
            return '' === $tax_class ? 'standard' : $tax_class;
        }

        /**
         * @return array
         */
        private static function get_internal_tax_key($tax_rate)
        {
            return strval(WC_Twoinc_Helper::round_rate($tax_rate['rate'])) . '|' . $tax_rate['name'];
        }

        /**
         * A refund can return the net alone, and a line returning the tax alone is refused (TWO-26541), so only a
         * line with neither is left out.
         */
        private static function is_zero_line($line)
        {
            return !round((float) $line->get_total(), 2) && !round((float) $line->get_total_tax(), 2);
        }

        /**
         * @param array|null $shipping_rates the rates get_line_items() resolved, so shipping is not resolved twice.
         *
         * @return array
         */
        public static function get_tax_subtotals($line_items, $shippings, $fees, $order, $shipping_rates = null)
        {
            if ($shipping_rates === null) {
                self::get_line_items([], $shippings, [], $order, false, null, $shipping_rates, false);
            }

            $tax_subtotal_dict = array();
            $tax_subtotals = [];

            /** @var WC_Order_Item_Product $line_item */
            foreach ($line_items as $line_item) {
                $tax_rate = WC_Twoinc_Helper::get_item_tax_rate($line_item, $order);
                $tax_single_line = [
                    'tax_amount' => $line_item['line_tax'],
                    'tax_rate' => $tax_rate['rate'],
                    'net_amount' => $line_item['line_total']
                ];
                $tax_key = WC_Twoinc_Helper::get_internal_tax_key($tax_rate);
                if (!array_key_exists($tax_key, $tax_subtotal_dict)) {
                    $tax_subtotal_dict[$tax_key] = [];
                }
                $tax_subtotal_dict[$tax_key][] = $tax_single_line;
            }

            foreach ($shipping_rates as $key => $tax_rate) {
                $shipping = $shippings[$key];
                $tax_single_line = [
                    'tax_amount' => $shipping->get_total_tax(),
                    'tax_rate' => $tax_rate['rate'],
                    'net_amount' => $shipping->get_total()
                ];
                $tax_key = WC_Twoinc_Helper::get_internal_tax_key($tax_rate);
                if (!array_key_exists($tax_key, $tax_subtotal_dict)) {
                    $tax_subtotal_dict[$tax_key] = [];
                }
                $tax_subtotal_dict[$tax_key][] = $tax_single_line;
            }

            foreach ($fees as $fee) {
                if (self::is_zero_line($fee)) {
                    continue;
                }
                $tax_rate = WC_Twoinc_Helper::get_item_tax_rate($fee, $order);
                $tax_single_line = [
                    'tax_amount' => $fee->get_total_tax(),
                    'tax_rate' => $tax_rate['rate'],
                    'net_amount' => $fee->get_total()
                ];
                $tax_key = WC_Twoinc_Helper::get_internal_tax_key($tax_rate);
                if (!array_key_exists($tax_key, $tax_subtotal_dict)) {
                    $tax_subtotal_dict[$tax_key] = [];
                }
                $tax_subtotal_dict[$tax_key][] = $tax_single_line;
            }

            foreach ($tax_subtotal_dict as $tax_single_line_list) {
                $tax_subtotal = [
                    'tax_amount' => 0,
                    'tax_rate' => strval(WC_Twoinc_Helper::round_rate($tax_single_line_list[0]['tax_rate'])),
                    'taxable_amount' => 0
                ];
                foreach ($tax_single_line_list as $tax_single_line) {
                    $tax_subtotal['tax_amount'] += $tax_single_line['tax_amount'];
                    $tax_subtotal['taxable_amount'] += $tax_single_line['net_amount'];
                }
                $tax_subtotal['tax_amount'] = strval(WC_Twoinc_Helper::round_amt($tax_subtotal['tax_amount']));
                $tax_subtotal['taxable_amount'] = strval(WC_Twoinc_Helper::round_amt($tax_subtotal['taxable_amount']));
                $tax_subtotals[] = $tax_subtotal;
            }

            return $tax_subtotals;
        }

        /**
         * WooCommerce core has no stable tracking-number storage (Fulfillments
         * is still behind a beta flag), so tracking is sourced from the
         * `_wc_shipment_tracking_items` order meta shared by the official
         * WooCommerce Shipment Tracking extension and the zorem Advanced
         * Shipment Tracking plugin. Predefined carriers keep their tracking
         * URL in the plugin's carrier list, not in meta, so
         * `carrier_tracking_url` is only sent for custom entries. The most
         * recent entry wins.
         *
         * @param WC_Order $order
         *
         * @return array
         */
        public static function get_shipping_details($order)
        {
            $shipping_details = [
                'expected_delivery_date' => date('Y-m-d', strtotime('+ 7 days'))
            ];

            $tracking_items = $order->get_meta('_wc_shipment_tracking_items', true);
            if (is_array($tracking_items) && count($tracking_items) > 0) {
                $latest = end($tracking_items);
                // The meta key is world-writable, so every field is treated
                // as untrusted: non-scalar or whitespace-only values are
                // dropped rather than coerced into garbage.
                $tracking_number = is_array($latest) ? self::clean_tracking_field($latest, 'tracking_number') : '';
                if ($tracking_number !== '') {
                    $shipping_details['tracking_number'] = $tracking_number;
                    $carrier_name = self::clean_tracking_field($latest, 'custom_tracking_provider');
                    if ($carrier_name !== '') {
                        $carrier_tracking_url = self::clean_tracking_field($latest, 'custom_tracking_link');
                        if ($carrier_tracking_url !== '') {
                            $shipping_details['carrier_tracking_url'] = $carrier_tracking_url;
                        }
                    } else {
                        $carrier_name = self::clean_tracking_field($latest, 'tracking_provider');
                    }
                    if ($carrier_name !== '') {
                        $shipping_details['carrier_name'] = $carrier_name;
                    }
                }
            }

            /**
             * Escape hatch for merchants whose tracking data lives outside
             * the `_wc_shipment_tracking_items` meta convention (TWO-24762).
             *
             * Fires up to 3x per fulfilment (presence gate, change-detection
             * hash, edit body) plus on every checkout/edit body composition,
             * so callbacks must be fast, pure and deterministic — a
             * non-deterministic one churns the change hash and can make the
             * gate and the shipped body disagree. Non-array return discarded.
             *
             * @param array    $shipping_details Composed shipping details.
             * @param WC_Order $order            WooCommerce order.
             */
            $filtered = apply_filters('twoinc_shipping_details', $shipping_details, $order);
            return is_array($filtered) ? $filtered : $shipping_details;
        }

        /**
         * Trimmed string field from a shipment-tracking meta entry, or '' when
         * absent, non-scalar or whitespace-only.
         *
         * @param array  $entry
         * @param string $key
         *
         * @return string
         */
        private static function clean_tracking_field($entry, $key)
        {
            if (!isset($entry[$key])) {
                return '';
            }
            $value = $entry[$key];
            // Booleans are excluded from the scalar family on purpose:
            // strval(true) is '1', which would be kept as a "tracking
            // number" rather than dropped as the garbage it is.
            if (!is_string($value) && !is_int($value) && !is_float($value)) {
                return '';
            }
            return trim(strval($value));
        }

        /**
         * The buyer's phone sent to Two: the billing phone, else the shipping phone (TWO-27209). When the cart
         * ships, the WooCommerce 7.6 Checkout block shows one address form and copies its phone to billing only
         * when an address field changes afterwards or the same-address box is re-ticked, so a buyer who types the
         * phone last leaves billing without one.
         *
         * @param WC_Order $order
         */
        private static function buyer_phone($order): string
        {
            return (string) ($order->get_billing_phone() ?: $order->get_shipping_phone());
        }

        /**
         * The order's billing and shipping address as Two receives them, shipping falling back to billing when it
         * is empty. The Checkout block stores an address through wp_kses, which writes "&" as "&amp;", and the
         * order screen saves it back as "&" (TWO-27374): decoded, the text is the same either way, the invoice
         * prints what the buyer typed, and the change hash does not read the order screen's save as an edit.
         *
         * @param WC_Order $order
         *
         * @return array[] [billing address, shipping address]
         */
        private static function order_addresses($order): array
        {
            $addresses = [];
            foreach (['billing', 'shipping'] as $role) {
                $address_2 = $order->{"get_{$role}_address_2"}();
                $addresses[] = [
                    'organization_name' => self::order_text($order->{"get_{$role}_company"}()),
                    'street_address' => self::order_text($order->{"get_{$role}_address_1"}() . ($address_2 ? (', ' . $address_2) : '')),
                    'postal_code' => self::order_text($order->{"get_{$role}_postcode"}()),
                    'city' => self::order_text($order->{"get_{$role}_city"}()),
                    'region' => self::order_text($order->{"get_{$role}_state"}()),
                    'country' => $order->{"get_{$role}_country"}()
                ];
            }
            if (self::is_twoinc_address_empty($addresses[1])) {
                $addresses[1] = $addresses[0];
            }
            return $addresses;
        }

        /**
         * Text the shop may hold HTML-encoded (see order_addresses), as plain text.
         *
         * @param mixed $value
         */
        private static function order_text($value): string
        {
            return html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        /**
         * Brand extension hooks fire in this order, each seeing the
         * previous one's result (the same hooks fire in
         * compose_twoinc_edit_order so create and edit stay symmetric):
         *
         * 1. `twoinc_payment_terms_line` — filters the full line_items
         *    array (receive and return ALL line items, not a single
         *    line); second arg is the body draft BEFORE the payload
         *    filters below run.
         * 2. `two_order_create` — legacy body filter, kept for existing
         *    integrations.
         * 3. `twoinc_order_payload` — filters the final body; second
         *    arg is the WC_Order.
         *
         * @param WC_Order $order
         *
         * @return array
         */
        public static function compose_twoinc_order(
            $order,
            $order_reference,
            $company_id,
            $department,
            $project,
            $purchase_order_number,
            $invoice_emails,
            $payment_reference_message = '',
            $payment_reference_ocr = '',
            $payment_reference = '',
            $payment_reference_type = '',
            $vendor_name = '',
            $tracking_id = '',
            $skip_csrf_token = false,
            $payment_terms = null
        ) {

            [$billing_address, $shipping_address] = self::order_addresses($order);

            $invoice_details = [
                'payment_reference_message' => $payment_reference_message,
                'payment_reference_ocr' => $payment_reference_ocr
            ];
            if ($payment_reference) {
                $invoice_details['payment_reference'] = $payment_reference;
            }
            if ($payment_reference_type) {
                $invoice_details['payment_reference_type'] = $payment_reference_type;
            }
            if ($invoice_emails && count($invoice_emails)) {
                $invoice_details['invoice_emails'] = $invoice_emails;
            }

            $line_items = self::expect_order_totals($order, 'order_create', true, WC_Twoinc_Helper::get_line_items($order->get_items(), $order->get_items('shipping'), $order->get_items('fee'), $order, false, null, $shipping_rates));
            // An order placed before tenders were declared is recomposed as it was placed, so the change hash sees no
            // change it never had (TWO-26309).
            $totals = self::order_totals($order, self::placed_without_prepaid($order) ? [] : self::$whole_order_check['tenders']);
            // What the order is placed with, so its later requests know Two holds it (TWO-26309).
            if (!self::is_placed_with_two($order) && is_object($order) && method_exists($order, 'update_meta_data')) {
                $order->update_meta_data(WC_Twoinc_Brand::meta_key(self::PREPAID_META), $totals['prepaid_amount'] ?? '0.00');
            }
            $req_body = ['currency' => $order->get_currency()] + $totals + [
                'discount_amount' => WC_Twoinc_Helper::order_discount_amount($order),
                'discount_rate' => '0',
                'invoice_details' => $invoice_details,
                'buyer' => [
                    'company' => [
                        'organization_number' => $company_id,
                        'country_prefix' => $order->get_billing_country(),
                        // The captured company, not the address's — the two may differ.
                        'company_name' => self::order_text($order->get_meta('company_name') ?: $order->get_billing_company())
                    ],
                    'representative' => [
                        'email' => $order->get_billing_email(),
                        'first_name' => self::order_text($order->get_billing_first_name()),
                        'last_name' => self::order_text($order->get_billing_last_name()),
                        'phone_number' => self::buyer_phone($order)
                    ],
                ],
                'buyer_department' => $department,
                'buyer_project' => $project,
                'order_note' => $order->get_customer_note(),
                'line_items' => $line_items,
                'recurring' => false,
                'merchant_additional_info' => '',
                'merchant_order_id' => strval($order->get_id()),
                'merchant_reference' => '',
                'merchant_urls' => [
                    // Both send a buyer Two did not approve back to choose another payment method (TWO-27388).
                    'merchant_cancel_order_url' => self::decline_return_url($order, (string) $order_reference),
                    'merchant_edit_order_url' => wp_specialchars_decode($order->get_edit_order_url()),
                    'merchant_order_verification_failed_url' => self::decline_return_url($order, (string) $order_reference),
                    'merchant_invoice_url' => '',
                    'merchant_shipping_document_url' => ''
                ],
                'billing_address' => $billing_address,
                'shipping_address' => $shipping_address,
                'shipping_details' => WC_Twoinc_Helper::get_shipping_details($order)
            ];

            if ($vendor_name) {
                $req_body['vendor_name'] = $vendor_name;
            }

            // Shape from WC_Twoinc_Payment_Terms::get_order_payload_terms (TWO-24751).
            if ($payment_terms) {
                $req_body['terms'] = $payment_terms['terms'];
            }

            if (!$skip_csrf_token) {
                // Param names and token action derive from the brand's
                // meta_prefix so process_confirmation matches what live
                // branded stores expect. Path segment is cosmetic —
                // confirmation detection is by param presence, not path.
                $confirmation_url = sprintf(
                    '%s/twoinc-payment-gateway/confirm?order_id=%s&%s=%s&%s=%s',
                    get_home_url(),
                    $order->get_id(),
                    WC_Twoinc_Brand::prefixed_name('order_reference'),
                    $order_reference,
                    WC_Twoinc_Brand::prefixed_name('csrf_token'),
                    wp_create_nonce(WC_Twoinc_Brand::prefixed_name('confirm_' . $order->get_id()))
                );
                // Brand overlays use their own confirmation route; without
                // this hook an overlay would have to duplicate process_payment().
                $req_body['merchant_urls']['merchant_confirmation_url'] =
                    apply_filters('twoinc_confirmation_url', $confirmation_url, $order->get_id());
            }

            if ($purchase_order_number) {
                $req_body['buyer_purchase_order_number'] = $purchase_order_number;
            }

            if (WC_Twoinc_Helper::is_tax_subtotals_required_by_twoinc()) {
                $req_body['tax_subtotals'] = WC_Twoinc_Helper::get_tax_subtotals($order->get_items(), $order->get_items('shipping'), $order->get_items('fee'), $order, $shipping_rates);
            }

            if ($tracking_id) {
                $req_body['tracking_id'] = $tracking_id;
            }

            // Create only: an edit that leaves the key out keeps the stored number, and refunds read the stored one.
            $buyer_vat_number = self::buyer_vat_number_to_send($order);
            if (null !== $buyer_vat_number) {
                $req_body['buyer_vat_number'] = $buyer_vat_number;
            }

            // Must receive and return the FULL line_items array — append or
            // adjust entries, never return a single line.
            $req_body['line_items'] = apply_filters('twoinc_payment_terms_line', $req_body['line_items'], $req_body);

            // Legacy body filter, kept for existing integrations; runs before
            // twoinc_order_payload, which sees its result.
            if (has_filter('two_order_create')) {
                $req_body = apply_filters('two_order_create', $req_body);
            }

            $req_body = apply_filters('twoinc_order_payload', $req_body, $order);

            return $req_body;
        }

        /**
         * @param WC_Order $order
         * @param string   $department
         * @param string   $project
         * @param string   $purchase_order_number
         *
         * @return array
         */
        public static function compose_twoinc_edit_order(
            $order,
            $department,
            $project,
            $purchase_order_number
        ) {

            [$billing_address, $shipping_address] = self::order_addresses($order);

            $line_items = self::expect_order_totals($order, 'order_update', true, WC_Twoinc_Helper::get_line_items($order->get_items(), $order->get_items('shipping'), $order->get_items('fee'), $order, false, null, $shipping_rates));
            $req_body = ['currency' => $order->get_currency()] + self::order_totals($order, self::placed_without_prepaid($order) ? [] : self::$whole_order_check['tenders']) + [
                'discount_amount' => WC_Twoinc_Helper::order_discount_amount($order),
                'discount_rate' => '0',
                'buyer_department' => $department,
                'buyer_project' => $project,
                'order_note' => $order->get_customer_note(),
                'line_items' => $line_items,
                'recurring' => false,
                'merchant_additional_info' => '',
                'merchant_reference' => '',
                'billing_address' => $billing_address,
                'shipping_address' => $shipping_address,
                'shipping_details' => WC_Twoinc_Helper::get_shipping_details($order)
            ];

            if ($purchase_order_number) {
                $req_body['buyer_purchase_order_number'] = $purchase_order_number;
            }

            if (WC_Twoinc_Helper::is_tax_subtotals_required_by_twoinc()) {
                $req_body['tax_subtotals'] = WC_Twoinc_Helper::get_tax_subtotals($order->get_items(), $order->get_items('shipping'), $order->get_items('fee'), $order, $shipping_rates);
            }

            // Same brand hooks as compose_twoinc_order, in the same order, so
            // a mutation applied at creation isn't dropped from the edit PUT
            // body — which would also break the change-detection hash both
            // composers feed.
            $req_body['line_items'] = apply_filters('twoinc_payment_terms_line', $req_body['line_items'], $req_body);

            if (has_filter('two_order_edit')) {
                $req_body = apply_filters('two_order_edit', $req_body);
            }

            $req_body = apply_filters('twoinc_order_payload', $req_body, $order);

            return $req_body;
        }

        /**
         * @param mixed $order the parent order; a currency string (the pre-4.2.0 form) is still accepted.
         *
         * @return array
         */
        public static function compose_twoinc_refund($order_refund, $amount, $order)
        {
            $currency = is_string($order) ? $order : $order->get_currency();
            if (is_string($order)) {
                $order = wc_get_order($order_refund->get_parent_id()) ?: null;
            }

            $req_body = [
                'amount' => strval(WC_Twoinc_Helper::round_amt($amount)),
                'currency' => $currency,
                'line_items' => WC_Twoinc_Helper::get_line_items(
                    $order_refund->get_items(),
                    $order_refund->get_items('shipping'),
                    $order_refund->get_items('fee'),
                    $order_refund,
                    true,
                    $order
                )
            ];

            // TWO-26309: on an order with tenders, the refunded lines can exceed what WooCommerce refunds, as the
            // order total it caps refunds at is after tenders. `amount` stays what is refunded through Two and the
            // rest of the lines, up to the tenders earlier refunds through Two left, is declared as the prepaid part.
            // An order placed before tenders were declared holds no prepaid amount at Two: refunded as it was then.
            $tendered = $order && !self::placed_without_prepaid($order) ? self::tender_total(self::order_tenders($order)) : 0.0;
            if ($tendered > 0) {
                $earlier = array_filter(method_exists($order, 'get_refunds') ? $order->get_refunds() : [], static function ($refund) use ($order_refund) {
                    return $refund->get_id() !== $order_refund->get_id() && $refund->get_refunded_payment();
                });
                usort($earlier, static function ($a, $b) {
                    return $a->get_id() <=> $b->get_id();
                });
                $left = $tendered;
                foreach ($earlier as $refund) {
                    $left -= self::refund_split(self::refund_gross($refund), abs((float) $refund->get_amount()), $left)[1];
                }
                [$refunded, $prepaid] = self::refund_split(abs(self::sum_lines($req_body['line_items'])['gross']), abs((float) $amount), $left);
                $req_body['amount'] = strval(WC_Twoinc_Helper::round_amt($refunded));
                $req_body['prepaid_amount'] = strval(WC_Twoinc_Helper::round_amt($prepaid));
            }

            if (WC_Twoinc_Helper::is_tax_subtotals_required_by_twoinc()) {
                $req_body['tax_subtotals'] = self::refund_tax_subtotals($req_body['line_items']);
            }

            return $req_body;
        }

        /**
         * A refund's tax_subtotals: its lines summed per rate, so each rate's subtotal is exactly what its lines
         * refund. Two matches the lines' rates against the subtotals', so a rate whose lines refund nothing (a
         * quantity-only refund) keeps its subtotal, at zero, as recompute_totals_from_lines() does.
         *
         * @return array
         */
        private static function refund_tax_subtotals(array $lines)
        {
            $tax_subtotals = [];
            foreach (self::sum_lines_by_rate($lines) as $rate => $bucket) {
                $tax_subtotals[] = [
                    'tax_amount' => self::format_amount($bucket['tax']),
                    'tax_rate' => (string) $rate,
                    'taxable_amount' => self::format_amount($bucket['net']),
                ];
            }
            return $tax_subtotals;
        }

        /**
         * A refund's split on an order with tenders (TWO-26309). `amount` is always the refund WooCommerce recorded:
         * Two takes on only the receivable the merchant defined. Two's API wants the amount and the prepaid part to
         * sum exactly to the refunded lines, so the lines beyond the amount, rounding included, are the prepaid
         * part, up to the tenders left. A gap beyond them, or lines below the amount, is sent as is for Two to judge.
         *
         * @return float[] [amount, prepaid]
         */
        private static function refund_split(float $lines, float $amount, float $left)
        {
            $gap = round($lines - $amount, 2);
            return [round($amount, 2), round($gap > 0 ? min(max($left, 0.0), $gap) : 0.0, 2)];
        }

        /**
         * @return float what a WooCommerce refund's lines credit, positive
         */
        private static function refund_gross($refund)
        {
            $gross = 0.0;
            foreach (['line_item', 'shipping', 'fee'] as $type) {
                foreach ($refund->get_items($type) as $item) {
                    $gross += (float) $item->get_total() + (float) $item->get_total_tax();
                }
            }
            return abs($gross);
        }

        /**
         * The order-intent body, from the same line builder as the order so intent and create declare the same
         * lines. `$order` is the unsaved order build_intent_order_from_cart() assembles from the cart.
         *
         * Its lines carry no tax code (TWO-26226): the buyer's details, such as the VAT number and the final
         * address, may still be partial when the intent is checked, so a code chosen now could be wrong. Codes are
         * chosen, and checked by Two, at order create.
         *
         * @param WC_Order $order
         * @param array    $buyer
         *
         * @return array
         */
        public static function compose_twoinc_intent($order, $buyer)
        {
            $line_items = array_map(static function ($line) {
                unset($line['tax_code'], $line['tax_exemption_reason_code']);
                return $line;
            }, self::expect_order_totals($order, 'order_intent', false, WC_Twoinc_Helper::get_line_items($order->get_items(), $order->get_items('shipping'), $order->get_items('fee'), $order, false, null, $shipping_rates, false)));
            $req_body = self::order_totals($order) + [
                'buyer' => $buyer,
                'currency' => $order->get_currency(),
                'line_items' => $line_items,
            ];
            $req_body['line_items'] = apply_filters('twoinc_payment_terms_line', $req_body['line_items'], $req_body);
            return $req_body;
        }

        /**
         * The whole-order shop-match check for the request being built (TWO-26309): its lines, as the builder made
         * them, less the order's tenders, must sum to the order's own totals. Judged here, before the deprecated filters run, as the shipping
         * line check is: a drift is recorded for the default handler to refuse on a create or an update, and only
         * logged on the intent, which the create that follows checks again.
         *
         * @param array $lines the lines just built
         *
         * @return array the lines, unchanged
         */
        private static function expect_order_totals($order, $label, $strict, array $lines)
        {
            // A tender paid part of the order outside its lines: the lines carry it, the order total does not. It is
            // a payment, so the tax stays on the full lines and only gross and net carry it.
            $tenders = self::order_tenders($order);
            $tendered = self::tender_total($tenders);
            $tax = round((float) $order->get_total_tax(), 2);
            $gross = round((float) $order->get_total() + $tendered, 2);
            $check = [
                'label' => $label,
                'gross' => $gross,
                'net' => round($gross - $tax, 2),
                'tax' => $tax,
                'tendered' => $tendered,
                'strict' => $strict,
                // Read once per request: the hook's context reuses them for the order just built.
                'tenders' => $tenders,
                // The object and its id: PHP reuses a freed object's id for another order.
                'order' => is_object($order) ? spl_object_id($order) : null,
                'order_id' => is_object($order) && method_exists($order, 'get_id') ? $order->get_id() : null,
            ];
            $check['refusal'] = self::whole_order_refusal($lines, $check);
            if ($check['refusal'] && !$strict && function_exists('wc_get_logger')) {
                wc_get_logger()->warning($check['refusal']['log'] . ' Logged only: the order create checks it again.', ['source' => 'twoinc-payment-gateway']);
            }
            self::$whole_order_check = $check;
            return $lines;
        }

        /**
         * The order-level amounts every order body declares, copied from the order's own totals.
         *
         * With tenders (TWO-26309) the invoice covers the full lines and the tenders are declared as already paid:
         * net and tax are the lines' (the order's total plus its tenders), invoice_amount is net plus tax,
         * prepaid_amount the tenders and payable_amount what is left to pay, the order total. gross_amount stays the
         * order total, equal to payable_amount. Without tenders the body is unchanged.
         *
         * @param WC_Order $order
         * @param array    $tenders order_tenders() for this order
         *
         * @return array
         */
        private static function order_totals($order, array $tenders = [])
        {
            $tendered = self::tender_total($tenders);
            $totals = [
                'gross_amount' => strval(WC_Twoinc_Helper::round_amt($order->get_total())),
                'net_amount' => strval(WC_Twoinc_Helper::round_amt($order->get_total() + $tendered - $order->get_total_tax())),
                'tax_amount' => strval(WC_Twoinc_Helper::round_amt($order->get_total_tax())),
            ];
            if ($tendered > 0) {
                $totals += [
                    'invoice_amount' => strval(WC_Twoinc_Helper::round_amt($order->get_total() + $tendered)),
                    'payable_amount' => $totals['gross_amount'],
                    'prepaid_amount' => strval(WC_Twoinc_Helper::round_amt($tendered)),
                ];
            }
            return $totals;
        }

        /**
         * An unsaved order carrying the live cart's lines, totals and tax rows, so the intent reuses the order's
         * line builder. Nothing is persisted.
         *
         * @return WC_Order|null null when there is no cart to build from
         */
        public static function build_intent_order_from_cart()
        {
            if (!WC()->cart || WC()->cart->is_empty()) {
                return null;
            }
            // Fees and shipping packages are not held in the session, only recomputed.
            WC()->cart->calculate_totals();
            $order = new WC_Order();
            $order->set_currency(get_woocommerce_currency());
            $order->set_prices_include_tax('yes' === get_option('woocommerce_prices_include_tax'));
            $customer = WC()->customer;
            if ($customer) {
                foreach (['billing', 'shipping'] as $role) {
                    foreach (['company', 'address_1', 'address_2', 'postcode', 'city', 'state', 'country'] as $field) {
                        $order->{"set_{$role}_{$field}"}($customer->{"get_{$role}_{$field}"}());
                    }
                }
            }
            WC()->checkout()->set_data_from_cart($order);
            return $order;
        }

        /**
         * The context `twoinc_order_postprocessing` subscribers receive (TWO-26092). Keys are part of the stable
         * contract documented in the README: add, never remove or rename.
         *
         * @param string                    $request_type
         * @param string                    $trigger
         * @param string                    $endpoint
         * @param WC_Order                  $order
         * @param WC_Order_Refund|null      $refund
         * @param array|null                $two_order the order as Two's GET /v1/order/{id} returned it, when the
         *                                             caller read it (TWO-26309)
         *
         * @return array
         */
        public static function order_postprocessing_context($request_type, $trigger, $endpoint, $order, $refund = null, $two_order = null)
        {
            $rate = self::get_configured_shipping_tax_rate($order);
            $fallback = 'yes' === get_option(WC_Twoinc_Brand::prefixed_name(WC_Twoinc::SHIPPING_TAX_FROM_SHOP_RATES_OPTION));

            return [
                'request_type' => $request_type,
                'trigger' => $trigger,
                'endpoint' => $endpoint,
                'order' => $order,
                'refund' => $refund,
                'shipping_tax_rate' => $rate,
                'fallback_shipping_tax_rate' => $fallback ? $rate : null,
                'fallback_shipping_tax_code' => $fallback ? self::fallback_shipping_tax_code($order) : null,
                'contract_version' => self::ORDER_POSTPROCESSING_CONTRACT_VERSION,
                'order_lines' => self::two_order_list($two_order, 'line_items'),
                'order_refunds' => null === self::two_order_list($two_order, 'refunds') ? null : self::refunds_with_parent_lines($two_order),
                'order_tenders' => self::built_order_tenders($order),
            ];
        }

        /**
         * The context's fallback_shipping_tax_code (TWO-26309): the code steps 1 to 3 of apply_tax_codes() give a 0%
         * shipping line taxed by WooCommerce's shipping tax class at the order's addresses. Null when the class
         * follows the items and finds none, when the shop's rate there is not 0%, when the matched row is on (none),
         * or when the mapping cannot be read.
         *
         * @return string|null
         */
        private static function fallback_shipping_tax_code($order)
        {
            try {
                $tax_class = self::get_shipping_tax_class_key($order);
                $map = WC_Twoinc::get_tax_code_map();
                if (null === $tax_class || !$map) {
                    return null;
                }
                if (self::is_exempt_buyer($order)) {
                    $row = WC_Twoinc::tax_code_exempt_key($tax_class);
                } elseif (!wc_tax_enabled() || !class_exists('WC_Tax')) {
                    return null;
                } else {
                    $rates = WC_Tax::find_shipping_rates(self::tax_location($order) + ['tax_class' => 'standard' === $tax_class ? '' : $tax_class]);
                    $row = WC_Twoinc::tax_code_no_rule_key($tax_class);
                    if ($rates) {
                        foreach ($rates as $found) {
                            if (0.0 !== (float) ($found['rate'] ?? 0)) {
                                return null;
                            }
                        }
                        $row = WC_Twoinc::tax_code_rate_key(array_key_first($rates));
                    }
                }
                return isset($map[$row]) ? $map[$row] : null;
            } catch (Throwable $e) {
                return null;
            }
        }

        /**
         * A list from Two's GET /v1/order/{id} response, re-indexed; null without a successful response carrying it.
         *
         * @return array|null
         */
        private static function two_order_list($two_order, $key)
        {
            if (!is_array($two_order) || !isset($two_order[$key]) || !is_array($two_order[$key])) {
                return null;
            }
            return array_values($two_order[$key]);
        }

        /**
         * The context's order_refunds (TWO-26309): Two's refunds on the order, each refund line's prototype_id naming
         * the order line it credited. Two leaves a refund line's prototype_id empty, so an empty one is filled with
         * the order line that matches on name, description, type, tax code and rate. Within one refund each order
         * line is credited by at most one line, so where several order lines match, the refund's matching lines go to
         * distinct order lines, the largest to the one with the most left to refund; only when a refund has more
         * matching lines than there are order lines does one take a second. A best match, not Two's record: a refund
         * line that matches no order line keeps its empty prototype_id.
         *
         * @return array
         */
        public static function refunds_with_parent_lines($two_order)
        {
            $refunds = self::two_order_list($two_order, 'refunds') ?? [];
            $left = [];
            $by_look = [];
            foreach (self::two_order_list($two_order, 'line_items') ?? [] as $line) {
                if (is_array($line) && !empty($line['id'])) {
                    $left[(string) $line['id']] = (float) ($line['gross_amount'] ?? 0);
                    $by_look[self::two_line_look($line)][] = (string) $line['id'];
                }
            }
            // Lines Two already names come off first, so a matched line is judged on what is really left.
            foreach ($refunds as $refund) {
                foreach (is_array($refund['line_items'] ?? null) ? $refund['line_items'] : [] as $line) {
                    if (is_array($line) && !empty($line['prototype_id']) && isset($left[(string) $line['prototype_id']])) {
                        $left[(string) $line['prototype_id']] -= abs((float) ($line['gross_amount'] ?? 0));
                    }
                }
            }
            foreach ($refunds as $r => $refund) {
                if (!is_array($refund['line_items'] ?? null)) {
                    continue;
                }
                $unnamed = [];
                foreach ($refund['line_items'] as $l => $line) {
                    if (is_array($line) && empty($line['prototype_id']) && isset($by_look[self::two_line_look($line)])) {
                        $unnamed[$l] = abs((float) ($line['gross_amount'] ?? 0));
                    }
                }
                // Largest first, each to the matching order line with the most left that this refund has not credited.
                arsort($unnamed);
                $used = [];
                foreach ($unnamed as $l => $gross) {
                    $candidates = $by_look[self::two_line_look($refund['line_items'][$l])];
                    $fresh = array_values(array_diff($candidates, $used));
                    $parent = null;
                    foreach ($fresh === [] ? $candidates : $fresh as $id) {
                        if (null === $parent || $left[$id] > $left[$parent] + 0.0001) {
                            $parent = $id;
                        }
                    }
                    $left[$parent] -= $gross;
                    $used[] = $parent;
                    $refunds[$r]['line_items'][$l]['prototype_id'] = $parent;
                }
            }
            return $refunds;
        }

        /**
         * The fields a refund line copies from the order line it was made from, as one key.
         *
         * @return string
         */
        private static function two_line_look(array $line)
        {
            $look = [];
            foreach (['name', 'description', 'type', 'tax_code'] as $field) {
                $look[] = isset($line[$field]) && is_scalar($line[$field]) ? (string) $line[$field] : '';
            }
            $look[] = isset($line['tax_rate']) && is_numeric($line['tax_rate']) ? number_format((float) $line['tax_rate'], 6, '.', '') : '';
            return implode("\0", $look);
        }

        /**
         * The order's tenders (TWO-26309): what has already paid part of the order without being an order line, so its
         * amount sits outside line_items and the order total is what is left to pay. Read from the order items gift
         * card plugins record (TENDER_ITEM_TYPES), then passed through `twoinc_order_tenders` so a merchant or an
         * adapter can declare others. Coupons and negative fees are order lines, never tenders. Each tender is
         * `{type, label, amount, source}`: type `gift_card`, `store_credit` or `other`, amount a positive 2dp string.
         * An entry the filter returns that is not a tender is dropped and logged.
         *
         * @return array<int, array{type: string, label: string, amount: string, source: string}>
         */
        public static function order_tenders($order)
        {
            $tenders = [];
            if (is_object($order) && method_exists($order, 'get_items')) {
                foreach (self::TENDER_ITEM_TYPES as $item_type => $reader) {
                    foreach ((array) $order->get_items($item_type) as $item) {
                        if (!is_object($item) || !method_exists($item, 'get_amount')) {
                            continue;
                        }
                        $amount = (float) $item->get_amount();
                        if ($reader['currency_filter']) {
                            $amount = (float) apply_filters($reader['currency_filter'], $amount, $order);
                        }
                        // Labelled by kind only: a gift card's name is often its redeemable number.
                        $tenders[] = ['type' => $reader['type'], 'label' => 'Gift card', 'amount' => $amount, 'source' => $item_type];
                    }
                }
            }
            if (is_object($order) && method_exists($order, 'get_id') && !$order->get_id()) {
                $tenders = array_merge($tenders, self::cart_tenders());
            }
            // A card worth nothing paid nothing: skipped here, before the filter, so it is never logged as dropped.
            $tenders = array_values(array_filter($tenders, static function ($tender) {
                return round((float) $tender['amount'], 2) > 0;
            }));
            $declared = apply_filters(self::ORDER_TENDERS_FILTER, $tenders, $order);
            $valid = [];
            foreach (is_array($declared) ? $declared : [] as $tender) {
                $raw = is_array($tender) ? ($tender['amount'] ?? null) : null;
                $amount = is_numeric($raw) ? round((float) $raw, 2) : null;
                if (0.0 === $amount) {
                    // Paid nothing: not worth a line on every build.
                    continue;
                }
                if (null === $amount || $amount < 0) {
                    // Never the label, which may hold a card number.
                    if (function_exists('wc_get_logger')) {
                        $field = static function ($key) use ($tender) {
                            return is_array($tender) && is_scalar($tender[$key] ?? null) ? self::cut_diff_string((string) $tender[$key]) : 'none';
                        };
                        wc_get_logger()->warning(
                            sprintf('%s: an entry that is not a tender with a positive amount was dropped: type %s, source %s, amount %s', self::ORDER_TENDERS_FILTER, $field('type'), $field('source'), $field('amount')),
                            ['source' => 'twoinc-payment-gateway']
                        );
                    }
                    continue;
                }
                $type = is_string($tender['type'] ?? null) && in_array($tender['type'], self::TENDER_TYPES, true) ? $tender['type'] : 'other';
                $valid[] = [
                    'type' => $type,
                    'label' => is_scalar($tender['label'] ?? null) ? (string) $tender['label'] : '',
                    'amount' => number_format($amount, 2, '.', ''),
                    'source' => is_scalar($tender['source'] ?? null) ? (string) $tender['source'] : self::ORDER_TENDERS_FILTER,
                ];
            }
            return $valid;
        }

        private static function clear_pending_checks()
        {
            self::$shop_match_refusals = [];
            self::$whole_order_check = null;
        }

        /**
         * The tenders the request's build read for this order, else read now, so the filter runs once per request.
         *
         * @return array
         */
        private static function built_order_tenders($order)
        {
            $check = self::$whole_order_check;
            $order_id = is_object($order) && method_exists($order, 'get_id') ? $order->get_id() : null;
            if ($check && is_object($order) && $check['order'] === spl_object_id($order) && $check['order_id'] === $order_id) {
                return $check['tenders'];
            }
            return self::order_tenders($order);
        }

        /**
         * The gift cards applied to the cart (TENDER_SESSION_KEYS), for the unsaved order the intent builds from it.
         *
         * @return array
         */
        private static function cart_tenders()
        {
            $session = function_exists('WC') && WC()->session ? WC()->session : null;
            $tenders = [];
            foreach ($session ? self::TENDER_SESSION_KEYS : [] as $key => $reader) {
                $value = $session->get($key);
                $cards = null === $reader['list'] ? $value : ($value[$reader['list']] ?? null);
                foreach (is_array($cards) ? $cards : [] as $card) {
                    $amount = null === $reader['amount'] ? $card : (is_array($card) ? ($card[$reader['amount']] ?? null) : null);
                    if (is_numeric($amount)) {
                        $tenders[] = ['type' => 'gift_card', 'label' => 'Gift card', 'amount' => (float) $amount, 'source' => $reader['source']];
                    }
                }
            }
            return $tenders;
        }

        /**
         * @param array $tenders order_tenders(), or the context's order_tenders
         *
         * @return float
         */
        private static function tender_total($tenders)
        {
            $total = 0.0;
            foreach (is_array($tenders) ? $tenders : [] as $tender) {
                $total += is_array($tender) && is_numeric($tender['amount'] ?? null) ? (float) $tender['amount'] : 0.0;
            }
            return round($total, 2);
        }

        /**
         * Whether a merchant handler is on `twoinc_order_postprocessing`: any callback other than the plugin's own.
         *
         * @return bool
         */
        public static function has_merchant_order_postprocessing_handler()
        {
            return self::merchant_order_postprocessing_handlers() !== [];
        }

        /**
         * The one choke point every outbound order request passes before it is sent (TWO-26092): fires
         * `twoinc_order_postprocessing` and sends what it returns. The plugin does not check a subscriber's figures:
         * Two's API validates the request as it arrives. Only a subscriber that throws, returns something other
         * than an array, or returns something that cannot be encoded as JSON fails the request, as a code bug.
         * The plugin's own handler on the hook, default_order_postprocessing(), runs the shop-match checks when no
         * merchant handler is registered (TWO-26275); its refusal, or one a merchant handler opts back in to,
         * passes through unwrapped. A request the API defines with no body is handled by
         * postprocess_bodyless_request() instead.
         *
         * @param array $payload the body exactly as it would be sent; [] for a request with no body
         * @param array $context from order_postprocessing_context()
         * @param bool  $record  false for a payload that is only hashed, never sent
         *
         * @return array the payload to send
         * @throws WC_Twoinc_Order_Postprocessing_Exception when a subscriber failed
         * @throws WC_Twoinc_Shop_Match_Exception when a shop-match check refused the payload
         */
        public static function postprocess_order_request(array $payload, array $context, $record = true)
        {
            if (in_array($context['request_type'] ?? '', self::BODYLESS_REQUEST_TYPES, true)) {
                return self::postprocess_bodyless_request($context);
            }
            try {
                /**
                 * Stable extension contract, see README "Stable extension contract: order postprocessing".
                 *
                 * @param array $payload The complete request body.
                 * @param array $context request_type, trigger, endpoint, order, refund, shipping_tax_rate,
                 *                       fallback_shipping_tax_rate, fallback_shipping_tax_code, contract_version,
                 *                       order_lines, order_refunds, order_tenders.
                 */
                $processed = apply_filters(self::ORDER_POSTPROCESSING_HOOK, $payload, $context);
            } catch (WC_Twoinc_Shop_Match_Exception $e) {
                self::clear_pending_checks();
                throw $e;
            } catch (Throwable $e) {
                // The default handler never ran to consume this build's checks: a later request must not meet them.
                self::clear_pending_checks();
                // Never the subscriber's message, which can carry buyer data: its class and where it was thrown.
                self::fail_postprocessing($context, 'a subscriber threw ' . get_class($e) . ' at ' . self::throw_site($e), $e);
            }
            if (!is_array($processed)) {
                self::fail_postprocessing($context, 'a subscriber returned ' . gettype($processed) . ', not an array');
            }
            if (json_encode(self::utf8ize($processed)) === false) {
                self::fail_postprocessing($context, 'a subscriber returned a payload that cannot be encoded as JSON: ' . json_last_error_msg());
            }

            if ($record && function_exists('wc_get_logger')) {
                $diff = self::payload_diff($payload, $processed);
                if ($diff !== []) {
                    // Debug level: recorded only when the WooCommerce log threshold includes debug.
                    wc_get_logger()->debug(
                        sprintf(
                            'twoinc_order_postprocessing changed the %s request (%s). Diff: %s',
                            $context['request_type'],
                            $context['trigger'] ?? '',
                            (string) json_encode(self::compact_diff($diff), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                        ),
                        ['source' => 'twoinc-payment-gateway']
                    );
                }
            }

            return $processed;
        }

        /**
         * A request the API defines with no body (TWO-26340): the hook runs with an empty payload and the usual
         * context, and the request is sent empty whatever it does. The shop has already confirmed or cancelled the
         * order, so a subscriber cannot hold the request back: a body it returns is dropped and logged by its paths
         * only, and a subscriber that throws is logged by its class and throw site, never its message.
         *
         * @param array $context from order_postprocessing_context()
         *
         * @return array always []
         */
        private static function postprocess_bodyless_request(array $context)
        {
            try {
                $processed = apply_filters(self::ORDER_POSTPROCESSING_HOOK, [], $context);
            } catch (Throwable $e) {
                // The default handler never ran to consume this build's checks: a later request must not meet them.
                self::clear_pending_checks();
                self::log_ignored_postprocessing($context, WC_Twoinc_Order_Postprocessing_Exception::CODE, 'a subscriber threw ' . get_class($e) . ' at ' . self::throw_site($e));
                return [];
            }
            if (!is_array($processed)) {
                self::log_ignored_postprocessing($context, WC_Twoinc_Order_Postprocessing_Exception::CODE, 'a subscriber returned ' . gettype($processed) . ', not an array');
            } elseif ($processed !== []) {
                $diff = self::payload_diff([], $processed);
                $paths = array_map(static function ($entry) {
                    return self::cut_diff_string($entry['path']);
                }, array_slice($diff, 0, self::MAX_DIFF_ENTRIES));
                self::log_ignored_postprocessing($context, self::BODY_NOT_ACCEPTED_CODE, sprintf(
                    'a subscriber returned a body, which was dropped (%d changes, by %s): %s',
                    count($diff),
                    implode(', ', self::merchant_order_postprocessing_handlers()),
                    (string) json_encode($paths, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                ));
            }
            return [];
        }

        /**
         * Logs what a subscriber did to a request with no body, which is sent empty regardless.
         *
         * @param string $detail never a subscriber's exception message or a value it returned
         */
        private static function log_ignored_postprocessing(array $context, $code, $detail)
        {
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->error(
                    sprintf('%s - twoinc_order_postprocessing on the %s request (%s) was ignored and the request sent with no body: %s', $code, $context['request_type'], $context['trigger'] ?? '', $detail),
                    ['source' => 'twoinc-payment-gateway']
                );
            }
        }

        /**
         * The plugin's own `twoinc_order_postprocessing` handler (TWO-26275), registered at PHP_INT_MAX. With no
         * merchant handler on the hook it refuses on any shop-match refusal the request's build recorded, as the
         * builder did before the deprecated filters ran. With one,
         * it stands down: the merchant handler owns shop-match correctness, and each request sent says so in one
         * log line naming the handler. The change hash recomposes the order without sending it, so it logs nothing.
         *
         * @param array $payload
         * @param array $context from order_postprocessing_context()
         *
         * @return array the payload, unchanged
         * @throws WC_Twoinc_Shop_Match_Exception
         */
        public static function default_order_postprocessing($payload, $context)
        {
            // Consumed here, last on the hook, so a later request in the same PHP request cannot pick them up.
            $refusals = self::$shop_match_refusals;
            $whole_order = self::$whole_order_check;
            self::$shop_match_refusals = [];
            self::$whole_order_check = null;
            $merchant = self::merchant_order_postprocessing_handlers();
            if ($merchant === []) {
                // Every refusal this build recorded, whatever the deprecated filters did to its line since: the
                // builder refused before they ran. Only a payload with lines was built by get_line_items(), which
                // resets the record, so a request with no body never meets a refusal left by a build that failed.
                $refusal = reset($refusals);
                $lines = isset($payload['line_items']) && is_array($payload['line_items']) && $payload['line_items'] !== [];
                if ($refusal && $lines) {
                    self::refuse($refusal['log'], $refusal['message'], WC_Twoinc_Shop_Match_Exception::class);
                }
                // As the build judged it. The change hash sends nothing: the request it is taken for refuses.
                $refusal = $whole_order['refusal'] ?? null;
                if ($refusal && $whole_order['strict'] && $lines && ($context['trigger'] ?? '') !== 'change_hash') {
                    self::refuse($refusal['log'], $refusal['message'], WC_Twoinc_Shop_Match_Exception::class);
                }
                return $payload;
            }
            if (($context['trigger'] ?? '') !== 'change_hash' && function_exists('wc_get_logger')) {
                wc_get_logger()->info(
                    sprintf(
                        '%s: the shop-match checks on the %s request are delegated to the merchant handler %s.',
                        self::ORDER_POSTPROCESSING_HOOK,
                        $context['request_type'] ?? '',
                        implode(', ', $merchant)
                    ),
                    ['source' => 'twoinc-payment-gateway']
                );
            }
            return $payload;
        }

        /**
         * The shop-match checks (TWO-26275): whether what a payload sends matches what the shop worked out. On a
         * single line: a shipping line with no rate row, sent at the rate the shipping tax control resolves, must carry the
         * tax that rate gives (within 0.02). Each check applies to the line the plugin built it for, while that line
         * is in the payload with its name, type, amounts and rate unchanged. A merchant handler calls it to opt back
         * in, on the payload it returns or on the one it received; with no merchant handler the default handler
         * refuses on every refusal the build recorded instead. Part of the stable contract.
         *
         * `$scope` SHOP_MATCH_PER_LINE runs only the checks made for single lines, on the lines left as built, for a
         * handler that declares its own split of the order. SHOP_MATCH_ALL also runs the whole-order check: the
         * payload's lines against the order's totals (TWO-26309).
         *
         * @param array  $payload
         * @param string $scope   SHOP_MATCH_ALL (the default) or SHOP_MATCH_PER_LINE
         *
         * @return array the payload, unchanged
         * @throws WC_Twoinc_Shop_Match_Exception naming the first line that fails, with the message checkout shows
         * @throws InvalidArgumentException for an unknown scope
         */
        public static function check_shop_match(array $payload, $scope = self::SHOP_MATCH_ALL)
        {
            if (!in_array($scope, [self::SHOP_MATCH_ALL, self::SHOP_MATCH_PER_LINE], true)) {
                throw new InvalidArgumentException(sprintf('Unknown shop-match scope %s.', var_export($scope, true)));
            }
            $lines = isset($payload['line_items']) && is_array($payload['line_items']) ? $payload['line_items'] : [];
            foreach ($lines as $line) {
                $refusal = is_array($line) ? (self::$shop_match_refusals[self::line_fingerprint($line)] ?? null) : null;
                if ($refusal) {
                    self::refuse($refusal['log'], $refusal['message'], WC_Twoinc_Shop_Match_Exception::class);
                }
            }
            $check = self::$whole_order_check;
            $refusal = self::SHOP_MATCH_ALL === $scope && $check && $lines !== [] ? self::whole_order_refusal($lines, $check) : null;
            if ($refusal) {
                self::refuse($refusal['log'], $refusal['message'], WC_Twoinc_Shop_Match_Exception::class);
            }
            return $payload;
        }

        /**
         * The whole-order shop-match check (TWO-26309): lines against the order's own totals plus its tenders (gross
         * and net; tax is not reduced by a payment), each within 0.02, whether or not each line's gross is its net plus tax.
         *
         * @param array $check from expect_order_totals()
         *
         * @return array{log: string, message: string}|null null when the lines add up
         */
        private static function whole_order_refusal(array $lines, array $check)
        {
            $sums = self::sum_lines($lines);
            // Each line is rounded to the price decimals on its own, by up to half a unit, and the order rounds its
            // totals once more (taxes rounded at subtotal, or no decimals at all). So the lines may drift by up to half
            // a unit per line plus half for the order; never less than 0.02. Epsilon: neither bound is exactly
            // representable.
            $tolerance = max(self::WHOLE_ORDER_TOLERANCE, (count($lines) + 1) * 0.5 / pow(10, max(0, (int) wc_get_price_decimals()))) + 1e-9;
            $drifted = [];
            foreach (['gross', 'net', 'tax'] as $figure) {
                $sum = round($sums[$figure], 2);
                if (abs($sum - $check[$figure]) > $tolerance) {
                    $drifted[] = sprintf('%s order %s vs order lines %s', $figure, number_format($check[$figure], 2, '.', ''), number_format($sum, 2, '.', ''));
                }
            }
            if ($drifted === []) {
                return null;
            }
            $gap = round($sums['gross'] - $check['gross'], 2);
            return [
                'log' => sprintf(
                    'The %s request\'s order lines do not add up to the order totals plus tenders of %s: %s. Unexplained gap %s:'
                        . ' a payment taken outside the order lines (a gift card, store credit) can be declared with the %s filter.',
                    $check['label'],
                    number_format($check['tendered'] ?? 0.0, 2, '.', ''),
                    implode('; ', $drifted),
                    number_format($gap, 2, '.', ''),
                    self::ORDER_TENDERS_FILTER
                ),
                'message' => __('The order lines do not add up to the order total.', 'twoinc-payment-gateway'),
            ];
        }

        /**
         * Every callback on `twoinc_order_postprocessing` other than the plugin's own, named for the log. A plugin
         * that is deactivated, or a callback removed with remove_filter(), registers nothing and so counts as none.
         *
         * @return string[]
         */
        private static function merchant_order_postprocessing_handlers()
        {
            $hook = $GLOBALS['wp_filter'][self::ORDER_POSTPROCESSING_HOOK] ?? null;
            $names = [];
            foreach (is_object($hook) ? $hook->callbacks : [] as $callbacks) {
                foreach ($callbacks as $callback) {
                    $name = self::describe_callback($callback['function']);
                    if ($name !== self::DEFAULT_ORDER_POSTPROCESSING_HANDLER) {
                        $names[] = $name;
                    }
                }
            }
            return $names;
        }

        /**
         * @param mixed $callback
         *
         * @return string a function or Class::method name, or where a closure was defined
         */
        private static function describe_callback($callback)
        {
            if (is_string($callback)) {
                return $callback;
            }
            if (is_array($callback) && count($callback) === 2) {
                return (is_object($callback[0]) ? get_class($callback[0]) : (string) $callback[0]) . '::' . $callback[1];
            }
            if ($callback instanceof Closure) {
                $reflection = new ReflectionFunction($callback);
                return sprintf('closure at %s:%d', $reflection->getFileName(), $reflection->getStartLine());
            }
            return is_object($callback) ? get_class($callback) . '::__invoke' : gettype($callback);
        }

        /**
         * What identifies a built line for the shop-match checks: the fields their verdict reads, and its name and
         * type. Tax codes are left out: the intent strips them from lines the order build gave them.
         *
         * @return string
         */
        private static function line_fingerprint(array $line)
        {
            $fields = [];
            foreach (['type', 'name', 'net_amount', 'tax_amount', 'gross_amount', 'tax_rate'] as $field) {
                $fields[] = isset($line[$field]) && is_scalar($line[$field]) ? (string) $line[$field] : null;
            }
            return (string) json_encode($fields);
        }

        /**
         * Opt-in for `twoinc_order_postprocessing` subscribers (TWO-26092): sets each order total, each per-rate tax
         * subtotal and a refund's amount to the sum over the payload's own lines plus the residual the original
         * carried beyond its lines (rounding), touching only the fields the payload already carries. `$original` is
         * the payload as the subscriber received it. `$tenders`, the context's order_tenders (TWO-26309), is declared
         * as already paid: net and tax stay the full lines, invoice_amount is their sum, prepaid_amount the tenders
         * and payable_amount, and gross_amount if carried, the invoice less the tenders. Those three fields are set
         * whenever there are tenders or the payload carries them. A refund's amount is its lines less the prepaid
         * part the original declared. A total the subscriber edited by hand before calling this is overwritten: the
         * helper's result wins. Arithmetic only; part of the stable contract.
         *
         * @param array $payload
         * @param array $original the payload before the subscriber's edits
         * @param array $tenders  the context's order_tenders
         *
         * @return array
         */
        public static function recompute_totals_from_lines(array $payload, array $original, array $tenders = [])
        {
            $carry = self::residuals($original);
            $tendered = $tenders !== [] ? self::tender_total($tenders) : (float) ($payload['prepaid_amount'] ?? 0);
            $lines = isset($payload['line_items']) && is_array($payload['line_items']) ? $payload['line_items'] : [];
            $sums = self::sum_lines($lines);
            // Only a body that declares an order's amounts: one with no body (capture, cancel, confirm) stays empty.
            $amounts = $lines !== [] || array_intersect_key($payload, array_flip(['gross_amount', 'net_amount', 'tax_amount', 'invoice_amount'])) !== [];
            $prepaid = $amounts && !array_key_exists('amount', $payload) && ($tendered > 0 || array_key_exists('invoice_amount', $payload));
            $gross = array_key_exists('gross_amount', $payload);
            if ($gross || $prepaid) {
                foreach (['net_amount' => 'net', 'tax_amount' => 'tax', 'gross_amount' => 'gross'] as $field => $sum) {
                    $payload[$field] = self::format_amount($sums[$sum] + ($carry[$field] ?? 0.0));
                }
            }
            if ($prepaid) {
                $invoice = round((float) $payload['net_amount'] + (float) $payload['tax_amount'], 2);
                $payload['invoice_amount'] = self::format_amount($invoice);
                $payload['payable_amount'] = self::format_amount($invoice - $tendered);
                $payload['prepaid_amount'] = self::format_amount($tendered);
                if ($gross) {
                    $payload['gross_amount'] = $payload['payable_amount'];
                } else {
                    unset($payload['gross_amount']);
                }
            }
            if (array_key_exists('tax_subtotals', $payload)) {
                $buckets = self::sum_lines_by_rate($lines);
                foreach ($carry as $key => $residual) {
                    if (round($residual, 2) && preg_match('/^tax_subtotals@([0-9.]+)\/(net|tax)$/', $key, $match)) {
                        $buckets[$match[1]] = $buckets[$match[1]] ?? ['net' => 0.0, 'tax' => 0.0];
                        $buckets[$match[1]][$match[2]] += $residual;
                    }
                }
                $payload['tax_subtotals'] = [];
                foreach ($buckets as $rate => $bucket) {
                    $payload['tax_subtotals'][] = [
                        'tax_amount' => self::format_amount($bucket['tax']),
                        'tax_rate' => (string) $rate,
                        'taxable_amount' => self::format_amount($bucket['net']),
                    ];
                }
            }
            if (array_key_exists('amount', $payload) && $lines !== []) {
                $sign = (float) $payload['amount'] < 0 ? -1 : 1;
                $payload['amount'] = self::format_amount($sign * (abs($sums['gross']) + ($carry['amount'] ?? 0.0)));
            }
            return $payload;
        }

        /**
         * What each figure a payload declares carries beyond what its lines sum to: zero for a shop whose totals
         * are its lines, not zero where store credit, a gift card or rounding sits outside them.
         *
         * @return array<string, float>
         */
        private static function residuals(array $payload)
        {
            $lines = isset($payload['line_items']) && is_array($payload['line_items']) ? $payload['line_items'] : [];
            $sums = self::sum_lines($lines);
            $residuals = [];
            if (isset($payload['tax_subtotals']) && is_array($payload['tax_subtotals'])) {
                $declared = [];
                foreach ($payload['tax_subtotals'] as $subtotal) {
                    $rate = self::round_rate((float) ($subtotal['tax_rate'] ?? 0));
                    $declared[$rate]['net'] = ($declared[$rate]['net'] ?? 0.0) + (float) ($subtotal['taxable_amount'] ?? 0);
                    $declared[$rate]['tax'] = ($declared[$rate]['tax'] ?? 0.0) + (float) ($subtotal['tax_amount'] ?? 0);
                }
                $from_lines = self::sum_lines_by_rate($lines);
                // A rate with lines but no declared bucket carries nothing (TWO-26117).
                foreach (array_keys($declared) as $rate) {
                    foreach (['net', 'tax'] as $part) {
                        $residuals["tax_subtotals@$rate/$part"] = ($declared[$rate][$part] ?? 0.0)
                            - ($from_lines[$rate][$part] ?? 0.0);
                    }
                }
            }
            foreach (['net_amount' => 'net', 'tax_amount' => 'tax', 'gross_amount' => 'gross'] as $field => $sum) {
                if (array_key_exists($field, $payload)) {
                    $residuals[$field] = (float) $payload[$field] - $sums[$sum];
                }
            }
            // Magnitudes: refund lines are negative while the amount may be either sign.
            if (array_key_exists('amount', $payload) && $lines !== []) {
                $residuals['amount'] = abs((float) $payload['amount']) - abs($sums['gross']);
            }
            return $residuals;
        }

        /**
         * Logs and throws a subscriber's code failure: the request is not sent.
         *
         * @param string         $detail   never a subscriber's exception message, which can carry buyer data
         * @param Throwable|null $previous
         *
         * @return never
         * @throws WC_Twoinc_Order_Postprocessing_Exception
         */
        private static function fail_postprocessing(array $context, $detail, $previous = null)
        {
            $code = WC_Twoinc_Order_Postprocessing_Exception::CODE;
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->error(
                    sprintf('%s - twoinc_order_postprocessing failed on the %s request (%s), which was not sent: %s', $code, $context['request_type'], $context['trigger'] ?? '', $detail),
                    ['source' => 'twoinc-payment-gateway']
                );
            }
            throw new WC_Twoinc_Order_Postprocessing_Exception(sprintf(
                /* translators: 1: request type (e.g. order_update). 2: product name (e.g. Two). 3: what went wrong. */
                __('The %1$s request was not sent to %2$s: the twoinc_order_postprocessing filter failed (%3$s).', 'twoinc-payment-gateway'),
                $context['request_type'],
                WC_Twoinc_Brand::get('product_name'),
                $code . ': ' . $detail
            ), 0, $previous);
        }

        /**
         * Where an exception was thrown, relative to the plugin or the WordPress root; any other path is cut to its
         * file name.
         *
         * @return string
         */
        public static function throw_site(Throwable $e)
        {
            $file = str_replace('\\', '/', (string) $e->getFile());
            $roots = [dirname(__DIR__), defined('ABSPATH') ? (string) ABSPATH : ''];
            foreach ($roots as $root) {
                $root = rtrim(str_replace('\\', '/', $root), '/') . '/';
                if ('/' !== $root && 0 === strpos($file, $root)) {
                    return substr($file, strlen($root)) . ':' . (int) $e->getLine();
                }
            }
            return basename($file) . ':' . (int) $e->getLine();
        }

        /**
         * Leaf-level changes as JSON pointers; key order is not a change, list order is.
         *
         * @return array list of ['path', 'before', 'after']
         */
        private static function payload_diff($before, $after, $path = '')
        {
            if (!is_array($before) || !is_array($after)) {
                return $before === $after ? [] : [['path' => $path, 'before' => $before, 'after' => $after]];
            }
            $diff = [];
            foreach (array_unique(array_merge(array_keys($before), array_keys($after)), SORT_REGULAR) as $key) {
                $sub = $path . '/' . str_replace(['~', '/'], ['~0', '~1'], (string) $key);
                if (!array_key_exists($key, $before)) {
                    $diff[] = ['path' => $sub, 'before' => null, 'after' => $after[$key]];
                } elseif (!array_key_exists($key, $after)) {
                    $diff[] = ['path' => $sub, 'before' => $before[$key], 'after' => null];
                } else {
                    $diff = array_merge($diff, self::payload_diff($before[$key], $after[$key], $sub));
                }
            }
            return $diff;
        }

        /**
         * What the subscribers changed, for the debug log (TWO-26309): the merchant handlers, the number of changes,
         * and at most MAX_DIFF_ENTRIES of them with values outside the amount, line and tax subtotal paths withheld
         * and long strings cut.
         *
         * @return array{subscribers: string[], changes: int, diff: array}
         */
        public static function compact_diff(array $diff)
        {
            $entries = [];
            foreach (array_slice($diff, 0, self::MAX_DIFF_ENTRIES) as $entry) {
                $keep = 1 === preg_match(self::DIFF_VALUE_PATHS, $entry['path']);
                $entries[] = [
                    'path' => self::cut_diff_string($entry['path']),
                    'before' => $keep ? self::diff_scalar($entry['before']) : (null === $entry['before'] ? null : 'redacted'),
                    'after' => $keep ? self::diff_scalar($entry['after']) : (null === $entry['after'] ? null : 'redacted'),
                ];
            }
            return [
                'subscribers' => self::merchant_order_postprocessing_handlers(),
                'changes' => count($diff),
                'diff' => $entries,
            ];
        }

        private static function diff_scalar($value)
        {
            if (is_array($value) || is_object($value)) {
                return self::cut_diff_string((string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            }
            return is_string($value) ? self::cut_diff_string($value) : $value;
        }

        private static function cut_diff_string($value)
        {
            $value = (string) $value;
            if (strlen($value) <= self::MAX_DIFF_STRING) {
                return $value;
            }
            return (function_exists('mb_strcut') ? mb_strcut($value, 0, self::MAX_DIFF_STRING, 'UTF-8') : substr($value, 0, self::MAX_DIFF_STRING)) . '...';
        }

        /**
         * @return array ['net', 'tax', 'gross'] as floats
         */
        private static function sum_lines(array $lines)
        {
            $sums = ['net' => 0.0, 'tax' => 0.0, 'gross' => 0.0];
            foreach ($lines as $line) {
                $sums['net'] += (float) ($line['net_amount'] ?? 0);
                $sums['tax'] += (float) ($line['tax_amount'] ?? 0);
                $sums['gross'] += (float) ($line['gross_amount'] ?? 0);
            }
            return $sums;
        }

        /**
         * @return array rate (6dp string) => ['net', 'tax'], in first-seen order
         */
        private static function sum_lines_by_rate(array $lines)
        {
            $buckets = [];
            foreach ($lines as $line) {
                $rate = self::round_rate((float) ($line['tax_rate'] ?? 0));
                $buckets[$rate]['net'] = ($buckets[$rate]['net'] ?? 0.0) + (float) ($line['net_amount'] ?? 0);
                $buckets[$rate]['tax'] = ($buckets[$rate]['tax'] ?? 0.0) + (float) ($line['tax_amount'] ?? 0);
            }
            return $buckets;
        }

        /**
         * @return string
         */
        private static function format_amount($amount)
        {
            return number_format(round((float) $amount, 2) + 0.0, 2, '.', '');
        }

        /**
         * @return void
         */
        public static function append_admin_force_reload()
        {
            add_action('woocommerce_admin_order_items_after_line_items', function () {
                print('<script>location.reload();</script>');
            });
        }

        /**
         * @return bool
         */
        public static function is_country_supported($country)
        {
            return in_array($country, array('NO', 'GB'));
        }

        /**
         * The merchant's "Validate tax subtotals" setting is the only source
         * of truth (TWO-25502). Swedish shops need it on, which the one-time
         * backfill in WC_Twoinc::migrate_se_tax_subtotals() takes care of.
         *
         * @return bool
         */
        public static function is_tax_subtotals_required_by_twoinc()
        {
            $gateway = WC_Twoinc::get_instance();
            return $gateway && 'yes' === $gateway->get_option('enable_tax_subtotals');
        }

        /**
         * @return bool
         */
        public static function is_twoinc_development()
        {
            $hostname = str_replace(array('http://', 'https://'), '', get_home_url());

            if (preg_match('/^localhost(?::[0-9]{1,5})?$/', $hostname) === 1) {
                return true;
            }

            $env_dev_hostnames = getenv('TWOINC_DEV_HOSTNAMES');
            if ($env_dev_hostnames && in_array($hostname, explode(',', $env_dev_hostnames))) {
                return true;
            }

            $twoinc_dev_sites = '/^.*\.(?:staging|release|experimental|perf|cyber|demo|sandbox)\.two\.inc$/';
            if (preg_match($twoinc_dev_sites, $hostname) === 1) {
                return true;
            }

            return false;
        }

        /**
         * Stored values the Environment setting accepts, in the order the
         * dropdown offers them (TWO-26604). The mode is spliced into the API
         * hostname, and WooCommerce's select validation does not restrict
         * POSTed values to the options list, so this allowlist is also what
         * keeps an admin-supplied string from steering the API calls to an
         * arbitrary host.
         */
        public const ENVIRONMENT_MODES = ['production', 'sandbox', 'staging'];

        /** Fresh-install value, with or without TWO_INTERNAL_ENVIRONMENTS (TWO-26604). */
        public const ENVIRONMENT_MODE_DEFAULT = 'sandbox';

        /**
         * Whether this shop runs on Two's own infrastructure, which alone may
         * offer the Staging environment. Enabled only by
         * TWO_INTERNAL_ENVIRONMENTS=1 exactly; not a security gate (a staging
         * key is needed to use staging).
         *
         * @return bool
         */
        public static function is_internal_environments_enabled()
        {
            return getenv('TWO_INTERNAL_ENVIRONMENTS') === '1';
        }

        /**
         * The canonical mode for a stored value, or null when the value is not
         * recognised. Trimmed, lowercased, `prod` aliased to `production`.
         *
         * @param mixed $value
         *
         * @return string|null one of ENVIRONMENT_MODES
         */
        public static function recognise_environment_mode($value)
        {
            $mode = is_scalar($value) ? strtolower(trim((string) $value)) : '';
            if ($mode === 'prod') {
                $mode = 'production';
            }
            return in_array($mode, self::ENVIRONMENT_MODES, true) ? $mode : null;
        }

        /**
         * The mode a stored value resolves to: anything unrecognised is
         * sandbox, never production.
         *
         * @param mixed $value
         *
         * @return string one of ENVIRONMENT_MODES
         */
        public static function normalise_environment_mode($value)
        {
            return self::recognise_environment_mode($value) ?? 'sandbox';
        }

        /**
         * Modes the dropdown offers: Staging only on Two's infrastructure or
         * when already stored.
         *
         * @param mixed $stored
         *
         * @return string[]
         */
        public static function get_environment_mode_options($stored)
        {
            if (self::is_internal_environments_enabled() || self::recognise_environment_mode($stored) === 'staging') {
                return self::ENVIRONMENT_MODES;
            }
            return ['production', 'sandbox'];
        }

        /**
         * Whether a submitted mode may be saved over the stored one.
         *
         * @param mixed $submitted
         * @param mixed $stored
         *
         * @return bool
         */
        public static function is_environment_mode_save_allowed($submitted, $stored)
        {
            return is_string($submitted) && in_array($submitted, self::get_environment_mode_options($stored), true);
        }

        /**
         * Health checklist verdict: staging is healthy only on Two's
         * infrastructure, unrecognised values never.
         *
         * @param mixed $stored
         *
         * @return bool
         */
        public static function is_environment_mode_healthy($stored)
        {
            $mode = self::recognise_environment_mode($stored);
            return $mode !== null && ($mode !== 'staging' || self::is_internal_environments_enabled());
        }

        /**
         * One-time rewrite of a stored legacy value on an existing install
         * (TWO-26604), keeping each shop on the environment it reaches today.
         * A row with no checkout_env key reads the field default, sandbox. An
         * empty or unknown value was sent to production by every released
         * build, so it keeps production rather than taking the read path's
         * sandbox fallback. A shop released builds sent to staging by its
         * hostname (see is_twoinc_development()) instead of production keeps
         * staging, since that sniffing is gone.
         *
         * @param mixed $stored
         * @param bool  $sniffed_to_staging whether released builds' hostname
         *                                  sniffing moved a production shop to staging
         *
         * @return string one of ENVIRONMENT_MODES
         */
        public static function migrate_environment_mode($stored, $sniffed_to_staging = false)
        {
            if ($stored === null) {
                return 'sandbox';
            }
            $mode = self::recognise_environment_mode($stored) ?? 'production';
            return $mode === 'production' && $sniffed_to_staging ? 'staging' : $mode;
        }

        /**
         * Whether released builds sent this shop's production mode to
         * staging: a development hostname and no developer API host, which
         * would have taken over (TWO-26604 migration only).
         *
         * @return bool
         */
        public static function was_sniffed_to_staging()
        {
            // The name released builds read.
            $dev_api_host = getenv(self::LEGACY_DEV_HOST_ENV_VARS['api']);
            return self::is_twoinc_development() && !(is_string($dev_api_host) && $dev_api_host !== '');
        }

        /**
         * The configured mode, normalised as normalise_environment_mode().
         *
         * @param WC_Payment_Gateway $gateway
         *
         * @return string one of ENVIRONMENT_MODES
         */
        public static function get_environment_mode($gateway)
        {
            return self::normalise_environment_mode($gateway->get_option('checkout_env'));
        }

        /**
         * The environment the gateway actually talks to: the configured mode,
         * unless a developer API host override applies (see
         * get_dev_host_override()), in which case every other host follows
         * the environment of that override host.
         *
         * @param WC_Payment_Gateway $gateway
         *
         * @return string one of ENVIRONMENT_MODES
         */
        public static function get_effective_environment_mode($gateway)
        {
            $dev_api_host = self::get_dev_host_override('api', $gateway);
            if ($dev_api_host !== '') {
                return self::environment_mode_of_host($dev_api_host, $gateway);
            }
            return self::get_environment_mode($gateway);
        }

        /**
         * Classifies an arbitrary API host (from TWO_API_BASE_URL) so
         * every other host the gateway emits (checkout, signup) lands in the
         * same environment (TWO-25170). Production API host -> 'production';
         * `api.<mode>` labels -> that mode; anything else (localhost, a
         * bespoke tunnel) -> 'staging', since a dev-sniffed shop must not
         * resolve to production.
         *
         * @param string             $host
         * @param WC_Payment_Gateway $gateway
         *
         * @return string one of ENVIRONMENT_MODES
         */
        private static function environment_mode_of_host($host, $gateway)
        {
            $hostname = (string) parse_url($host, PHP_URL_HOST);
            $production = (string) parse_url(
                sprintf(WC_Twoinc_Brand::get('checkout_url_template'), 'api'),
                PHP_URL_HOST
            );
            if ($hostname !== '' && $hostname === $production) {
                return 'production';
            }
            $labels = explode('.', $hostname);
            if (
                count($labels) > 1
                && $labels[0] === 'api'
                && in_array($labels[1], self::ENVIRONMENT_MODES, true)
                && $labels[1] !== 'production'
            ) {
                return $labels[1];
            }
            return 'staging';
        }

        /**
         * Builds an environment host from the brand's URL template, mirroring
         * the Magento config repository: ('api', mode 'staging') on the Two
         * brand -> https://api.staging.two.inc; production drops the mode
         * suffix. Resolves off the *effective* mode, so every service host
         * sits in the same environment as the API host.
         *
         * @param string             $service 'api' or 'checkout'
         * @param WC_Payment_Gateway $gateway
         *
         * @return string
         */
        public static function get_environment_host($service, $gateway)
        {
            $override = self::get_dev_host_override($service, $gateway);
            if ($override !== '') {
                return $override;
            }
            $mode = self::get_effective_environment_mode($gateway);
            $prefix = $mode === 'production' ? $service : $service . '.' . $mode;
            return sprintf(WC_Twoinc_Brand::get('checkout_url_template'), $prefix);
        }

        /**
         * Developer env var backing each service host (TWO-40), named as on
         * the other Two plugins (TWO-27109). Three independent overrides:
         *
         *   - 'api'      the checkout/merchant API
         *   - 'checkout' Two's hosted checkout page — loaded by the BROWSER,
         *                so a Docker-network alias the shop's own server can
         *                reach is not necessarily one the buyer's browser can
         *                resolve
         *   - 'portal'   the merchant portal
         *
         * Server env vars, never wp-admin fields.
         */
        public const DEV_HOST_ENV_VARS = [
            'api' => 'TWO_API_BASE_URL',
            'checkout' => 'TWO_CHECKOUT_BASE_URL',
            'portal' => 'TWO_PORTAL_BASE_URL',
        ];

        /** The names before TWO-27109, still read for one release with a deprecation log line. */
        public const LEGACY_DEV_HOST_ENV_VARS = [
            'api' => 'TWOINC_DEV_API_HOST',
            'checkout' => 'TWOINC_DEV_CHECKOUT_HOST',
            'portal' => 'TWOINC_DEV_PORTAL_HOST',
        ];

        /** @var array<string, true> legacy names already logged this request */
        private static $legacy_dev_host_logged = [];

        /**
         * Whether WordPress says this is a developer's site: an environment
         * type of local or development. Production is WordPress's default, so
         * a shop that never set one is not.
         *
         * @return bool
         */
        public static function is_developer_environment()
        {
            return function_exists('wp_get_environment_type')
                && in_array(wp_get_environment_type(), ['local', 'development'], true);
        }

        /**
         * A developer's override for one service host, or '' (TWO-40).
         *
         * Gated on the WordPress environment type (TWO-27109), so a
         * production instance never honours one even if the variable leaks
         * into its process environment.
         *
         * @param string             $service key of DEV_HOST_ENV_VARS
         * @param WC_Payment_Gateway $gateway
         *
         * @return string
         */
        public static function get_dev_host_override($service, $gateway)
        {
            if (!array_key_exists($service, self::DEV_HOST_ENV_VARS) || !self::is_developer_environment()) {
                return '';
            }
            $host = getenv(self::DEV_HOST_ENV_VARS[$service]);
            if (is_string($host) && $host !== '') {
                return $host;
            }
            $legacy = getenv(self::LEGACY_DEV_HOST_ENV_VARS[$service]);
            if (!is_string($legacy) || $legacy === '') {
                return '';
            }
            if (!isset(self::$legacy_dev_host_logged[$service]) && function_exists('wc_get_logger')) {
                self::$legacy_dev_host_logged[$service] = true;
                wc_get_logger()->warning(
                    sprintf(
                        '%s is deprecated and will no longer be read after the next release: set %s instead.',
                        self::LEGACY_DEV_HOST_ENV_VARS[$service],
                        self::DEV_HOST_ENV_VARS[$service]
                    ),
                    ['source' => 'twoinc-payment-gateway']
                );
            }
            return $legacy;
        }

        /**
         * Brand's merchant-portal signup URL, host swapped for a developer
         * override when one applies (TWO-40); only the origin is
         * replaced, so a brand overlay's own signup path is kept.
         *
         * @param WC_Payment_Gateway $gateway
         *
         * @return string
         */
        public static function get_merchant_portal_signup_url($gateway)
        {
            $url = (string) WC_Twoinc_Brand::get('sign_up_url');
            $override = self::get_dev_host_override('portal', $gateway);
            if ($override === '') {
                return $url;
            }
            $path = (string) parse_url($url, PHP_URL_PATH);
            return rtrim($override, '/') . $path;
        }

        /**
         * A brand-supplied URL, or '' unless it is http(s). Anything else
         * (javascript:, data:, a bare path) would survive to markup as an
         * empty href once esc_url blanked it, so it is refused here instead.
         *
         * @param mixed $url
         *
         * @return string
         */
        public static function http_url_or_empty($url)
        {
            if (!is_string($url)) {
                return '';
            }
            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

            return in_array($scheme, ['http', 'https'], true) ? $url : '';
        }

        /**
         * Full-form locale (e.g. en_US) — sent as the invoice PDF `lang`
         * param and the Accept-Language header, both matching `lang`
         * literally against an allow-list (underscore, not hyphen).
         *
         * determine_locale(), not get_user_locale(): the storefront page
         * (including this plugin's own strings) renders in the
         * site/switched locale, which is the language the API should answer
         * in — get_user_locale() would instead return a logged-in buyer's WP
         * profile language, which can differ from the checkout page around
         * it.
         *
         * @return string
         */
        public static function get_locale()
        {
            $locale = determine_locale();
            if ($locale && strlen($locale) > 0) {
                return $locale;
            }
            return 'en_US';
        }

        /**
         * @return array
         */
        public static function utf8ize($d)
        {
            if (is_array($d)) {
                foreach ($d as $k => $v) {
                    $d[$k] = WC_Twoinc_Helper::utf8ize($v);
                }
            } elseif (is_object($d)) {
                foreach ($d as $k => $v) {
                    $d->$k = WC_Twoinc_Helper::utf8ize($v);
                }
            } elseif (is_string($d)) {
                if (mb_check_encoding($d, 'UTF-8')) {
                    return $d;
                }

                $encoding = mb_detect_encoding($d, mb_detect_order(), true);
                if ($encoding) {
                    return mb_convert_encoding($d, 'UTF-8', $encoding);
                }

                // Mimics removed utf8_encode()'s fallback behavior.
                return mb_convert_encoding($d, 'UTF-8', 'ISO-8859-1');
            }
            return $d;
        }

        /**
         * @return string
         */
        public static function hash_order($order, $twoinc_meta)
        {
            return self::hash_order_pair($order, $twoinc_meta)[0];
        }

        /**
         * The change hash, and a hash of only what the invoice bills: amounts,
         * addresses, each line's quantity and amount, and the name of each
         * line that is not a product. The second judges whether an admin edit
         * changed the order (TWO-26171). It leaves out shipping_details, which
         * moves on its own (a tracking number added late, an expected delivery
         * date taken from today) and is no edit to warn about (TWO-24762), and
         * the rest of the body, so that a plugin update to it does not read as
         * an edit. A product line's name is read from the catalogue, which a
         * rename or a translation layer changes and no order edit can, so it is
         * left out, and the order's products are identified by the product and
         * variation ids their order lines hold instead (TWO-27374). Those ids
         * are not in the body: the payload line carries no id, and its SKU can
         * be empty. That makes them the one input to the invoice hash that the
         * change hash lacks; a product swap that left the body byte-identical
         * would send no edit, but a swapped product's name or URL always moves
         * the body.
         *
         * The change hash leaves out merchant_urls (TWO-27376): the cancel URL
         * carries a nonce minted for whoever builds the body, so a body built
         * at checkout and the same order built on an admin save differ there
         * alone. An edit never changes those URLs.
         *
         * @return string[] [change hash, invoice hash]
         */
        public static function hash_order_pair($order, $twoinc_meta)
        {
            $twoinc_order = WC_Twoinc_Helper::compose_twoinc_order(
                $order,
                $twoinc_meta['order_reference'],
                $twoinc_meta['company_id'],
                $twoinc_meta['department'],
                $twoinc_meta['project'],
                $twoinc_meta['purchase_order_number'],
                $twoinc_meta['invoice_emails'],
                $twoinc_meta['payment_reference_message'],
                $twoinc_meta['payment_reference_ocr'],
                $twoinc_meta['payment_reference'],
                $twoinc_meta['payment_reference_type'],
                $twoinc_meta['vendor_name'],
                '',
                true
            );
            $context = self::order_postprocessing_context('order_create', 'change_hash', '/v1/order', $order);
            $body = self::postprocess_order_request($twoinc_order, $context, false);
            $invoiced = [];
            foreach (['currency', 'gross_amount', 'net_amount', 'tax_amount', 'discount_amount', 'billing_address', 'shipping_address'] as $key) {
                $invoiced[$key] = $body[$key] ?? null;
            }
            foreach ($body['line_items'] ?? [] as $line) {
                $is_product = in_array($line['type'] ?? '', self::PRODUCT_LINE_TYPES, true);
                $invoiced['line_items'][] = [$is_product ? null : ($line['name'] ?? null), $line['quantity'] ?? null, $line['gross_amount'] ?? null];
            }
            foreach ($order->get_items() as $item) {
                if (is_object($item) && method_exists($item, 'get_product_id')) {
                    $invoiced['products'][] = [(int) $item->get_product_id(), (int) $item->get_variation_id()];
                }
            }
            $changed = $body;
            unset($changed['merchant_urls']);
            return [WC_Twoinc_Helper::hash_obj($changed), WC_Twoinc_Helper::hash_obj($invoiced)];
        }

        /**
         * @return string
         */
        public static function hash_obj($obj)
        {
            return md5(json_encode(WC_Twoinc_Helper::utf8ize($obj)));
        }

        /**
         * @return array
         */
        public static function array_diff_r($src_arr, $dst_arr)
        {
            $diff = array();

            foreach ($src_arr as $key => $val) {
                if (array_key_exists($key, $dst_arr)) {
                    if (is_array($val)) {
                        $sub_diff = WC_Twoinc_Helper::array_diff_r($val, $dst_arr[$key]);
                        if (count($sub_diff)) {
                            $diff[$key] = $sub_diff;
                        }
                    } else {
                        if ($val != $dst_arr[$key]) {
                            $diff[$key] = $val;
                        }
                    }
                } else {
                    $diff[$key] = $val;
                }
            }
            return $diff;
        }

        /**
         * @return array
         */
        public static function get_product($line_item)
        {

            if (gettype($line_item) !== 'array' && get_class($line_item) === 'WC_Order_Item_Product') {
                return $line_item->get_product();
            } else {
                return $line_item['data'];
            }
        }

        /**
         * The rate the line's tax rows declare. `$declared` reports whether the line carries any rate row of the
         * order at all, including one charged 0 (a 0% rate), as distinct from a line with no rate row.
         *
         * @return array
         */
        private static function get_item_tax_rate($line_item, $order, &$declared = null)
        {
            $declared = false;
            $item_tax_rate_list = [];
            if ($line_item->get_taxes()['total']) {
                foreach ($line_item->get_taxes()['total'] as $rate_id => $tax_amt) {
                    foreach ($order->get_taxes() as $order_tax) {
                        if ($rate_id != $order_tax->get_rate_id()) {
                            continue;
                        }
                        $declared = true;
                        if ($tax_amt) {
                            $tax_name = isset($order_tax['label']) ? $order_tax['label'] : '';
                            array_push($item_tax_rate_list, [
                                'rate' => $order_tax->get_rate_percent() / 100,
                                'name' => $tax_name,
                                'compound' => (bool) $order_tax->get_compound(),
                            ]);
                        }
                    }
                }
            }
            return WC_Twoinc_Helper::get_tax_rate_from_tax_list($item_tax_rate_list);
        }

        /**
         * TWO-26117. A line with a rate row (including a 0% one) is sent at that rate, unchecked. A line with none is
         * sent as charged at 0% unless the shipping tax control is populated, in which case the rate comes from it
         * and the line's tax must reconcile with it. Two's API validates what is sent either way.
         * A refund line takes its rate from the parent line it refunds, which is what the order was charged at.
         * A line that does not reconcile is not refused here: `$refusal` reports it, for check_shop_match() to
         * apply after the hook (TWO-26275).
         *
         * @param array|null $refusal receives ['log', 'message'] when the line does not reconcile, else null
         *
         * @return array
         * @throws Exception when a refund line has no parent line to take its rate from
         */
        private static function get_shipping_tax_rate($shipping, $order, $is_refund = false, &$refusal = null)
        {
            $refusal = null;
            $charged = $is_refund ? self::get_refunded_line($shipping, $order) : $shipping;
            if (!$charged) {
                self::refuse(
                    sprintf(
                        'Refund of shipping "%s" on order %s has no parent line to take the charged tax rate from.',
                        $shipping->get_name(),
                        $order->get_id()
                    ),
                    sprintf(
                        /* translators: %s: shipping method name */
                        __('Shipping "%s" cannot be refunded: the order line it refunds was not found.', 'twoinc-payment-gateway'),
                        $shipping->get_name()
                    )
                );
            }
            $resolved = self::get_item_tax_rate($charged, $order, $declared);
            if ($declared) {
                return $resolved;
            }
            $controlled = self::get_undeclared_shipping_tax_rate($charged, $order, $refusal);
            if (null === $controlled) {
                return $resolved;
            }
            // A refund line returning only its tax, or only a net whose tax due at this rate Two would reject, is
            // refused after this in get_line_items (TWO-26541, TWO-26638); a partial line is not reconciled here.
            $partial = !round((float) $shipping->get_total(), 2) || !round((float) $shipping->get_total_tax(), 2);
            if (!$refusal && (!$is_refund || !$partial)) {
                $refusal = self::tax_reconcile_refusal($shipping, $controlled['rate']);
            }
            return $controlled;
        }

        /**
         * Refuses a refund line that returns only one of its net and its tax (each rounded as the payload rounds it,
         * to the shop's price decimals), so the refund is not sent. Two's refund validation requires a line's tax to
         * match its net at the line's rate, which neither half alone can. The plugin never fills in the missing half:
         * how tax is levied is the shop's decision.
         * - Tax with no net (TWO-26541). A wrong tax rate is corrected by refunding the whole order and rebooking it
         *   with the correct rates.
         * - Net with no tax, on a line whose tax due at `$rate`, rounded to cents (PHP rounds half up), exceeds
         *   REFUND_LINE_TAX_TOLERANCE, which Two would reject (TWO-26638). WooCommerce leaves a typed refund total's tax at 0, and shipping and fee rows are
         *   always typed. A line charged at 0%, or whose tax due is within the tolerance, is sent unchanged.
         *
         * @param float $rate the tax rate sent on the line, as a fraction
         *
         * @return void
         * @throws Exception naming the line
         */
        private static function refuse_unpaired_refund_line($type, $name, $net, $tax, $rate, $order)
        {
            $has_net = (bool) (float) self::round_amt($net);
            $has_tax = (bool) (float) self::round_amt($tax);
            if (!$has_net && $has_tax) {
                self::refuse(
                    sprintf(
                        'Refund of %s "%s" on order %s returns tax %s with no net amount: refused, not sent.',
                        $type,
                        $name,
                        $order->get_id(),
                        $tax
                    ),
                    sprintf(
                        /* translators: 1: order line name. 2: product name (e.g. Two). */
                        __('"%1$s" cannot be refunded as tax alone: %2$s refunds a line\'s tax only together with its net amount. To correct the tax charged, refund the whole order and rebook it with the correct tax rates.', 'twoinc-payment-gateway'),
                        $name,
                        WC_Twoinc_Brand::get('product_name')
                    )
                );
            }
            $tax_due = round(abs((float) self::round_amt($net)) * (float) self::round_rate($rate), 2);
            if ($has_net && !$has_tax && $tax_due > self::REFUND_LINE_TAX_TOLERANCE) {
                self::refuse(
                    sprintf(
                        'Refund of %s "%s" on order %s returns net %s with no tax at rate %s: refused, not sent.',
                        $type,
                        $name,
                        $order->get_id(),
                        $net,
                        self::round_rate($rate)
                    ),
                    sprintf(
                        /* translators: 1: order line name. 2: product name (e.g. Two). */
                        __('"%1$s" has no tax entered: %2$s refunds a line\'s net amount only together with its tax. Enter the tax refunded for this line as well.', 'twoinc-payment-gateway'),
                        $name,
                        WC_Twoinc_Brand::get('product_name')
                    )
                );
            }
        }

        /**
         * The order line a refund line refunds, or false when the refund records none or it was deleted.
         *
         * @return mixed
         */
        private static function get_refunded_line($line, $order)
        {
            $id = (int) $line->get_meta('_refunded_item_id');
            return $id ? $order->get_item($id) : false;
        }

        /**
         * A net-only refund line has no tax rows, so it takes the parent's; with no parent it keeps its own.
         *
         * @return mixed
         */
        private static function get_rate_line($line, $order, $is_refund)
        {
            return ($is_refund ? self::get_refunded_line($line, $order) : false) ?: $line;
        }

        /**
         * The rate for a shipping line with no rate row when the shipping tax control is populated, else null.
         * Decided from stored data after placement: the rate recorded on the line at checkout if the control was
         * populated then, else null. Only an order not yet placed reads the control and the shop's shipping tax class.
         *
         * @param array|null $refusal receives the reconcile refusal for a rate resolved now, else null
         *
         * @return array|null
         */
        private static function get_undeclared_shipping_tax_rate($line, $order, &$refusal = null)
        {
            $refusal = null;
            $meta_key = WC_Twoinc_Brand::meta_key(self::SHIPPING_TAX_RATE_META);
            $stored = $line->get_meta($meta_key);
            if (is_array($stored)) {
                return $stored;
            }
            $placed = $order->get_meta(WC_Twoinc_Brand::prefixed_name('order_id'))
                || $order->get_meta('tillit_order_id');
            $option = WC_Twoinc_Brand::prefixed_name(WC_Twoinc::SHIPPING_TAX_FROM_SHOP_RATES_OPTION);
            if ($placed || 'yes' !== get_option($option)) {
                return null;
            }
            $resolved = self::get_shop_shipping_tax_rate($line, $order);
            $refusal = self::tax_reconcile_refusal($line, $resolved['rate']);
            // A warning, as the shop is on the fallback: that must show in the log without reading the code.
            if (function_exists('wc_get_logger')) {
                $tax_class = self::get_shop_shipping_tax_class($order);
                wc_get_logger()->warning(
                    sprintf(
                        'Shipping "%s"%s has no tax rate row; assuming the shop\'s shipping tax class "%s" (%s, rate=%s%%) for the whole shipping charge of %s.',
                        $line->get_name(),
                        $order->get_id() ? ' on order ' . $order->get_id() : '',
                        null === $tax_class ? 'none found' : self::tax_class_key($tax_class),
                        (string) ($resolved['name'] ?? ''),
                        round((float) $resolved['rate'] * 100, 2),
                        self::round_amt((float) $line->get_total() + (float) $line->get_total_tax())
                    ),
                    ['source' => 'twoinc-payment-gateway']
                );
            }
            // Persisted by the order save that follows a successful create. A line the default handler will refuse
            // records nothing, as when the builder refused it; with the check delegated to a merchant handler the
            // line goes out at this rate, so later requests must take it too.
            if (!$refusal || self::merchant_order_postprocessing_handlers() !== []) {
                $line->update_meta_data($meta_key, $resolved);
            }
            return $resolved;
        }

        /**
         * Mirrors WC_Abstract_Order::calculate_taxes() and WC_Tax::get_shipping_tax_rates().
         *
         * @return array
         */
        private static function get_shop_shipping_tax_rate($shipping, $order)
        {
            $tax_class = self::get_shop_shipping_tax_class($order);
            $rates = [];
            // Core taxes nothing on a VAT-exempt order (e.g. a reverse-charge buyer), shipping included.
            $is_vat_exempt = apply_filters('woocommerce_order_is_vat_exempt', 'yes' === $order->get_meta('is_vat_exempt'), $order);
            if (!$is_vat_exempt && null !== $tax_class && wc_tax_enabled() && 'taxable' === $shipping->get_tax_status()) {
                $rates = WC_Tax::find_shipping_rates(array_merge($order->get_taxable_location(), ['tax_class' => $tax_class]));
            }
            return self::get_tax_rate_from_tax_list(self::shop_rate_list($rates));
        }

        /**
         * The rate WooCommerce's shipping tax class setting would apply at the order's tax address, whether or not
         * its shipping was taxed; null when none is configured. Deliberately separate from the reconciliation
         * resolvers above: this reports configuration, they describe the tax actually charged.
         *
         * @return float|null
         */
        public static function get_configured_shipping_tax_rate($order)
        {
            $tax_class = self::get_shop_shipping_tax_class($order);
            if (null === $tax_class || !wc_tax_enabled()) {
                return null;
            }
            $rates = WC_Tax::find_shipping_rates(array_merge($order->get_taxable_location(), ['tax_class' => $tax_class]));
            if (!$rates) {
                return null;
            }
            return (float) self::get_tax_rate_from_tax_list(self::shop_rate_list($rates))['rate'];
        }

        /**
         * @return string|null null when "based on cart items" finds no taxable item to follow
         */
        private static function get_shop_shipping_tax_class($order)
        {
            $tax_class = get_option('woocommerce_shipping_tax_class');
            if ('inherit' === $tax_class) {
                $found_classes = array_intersect(
                    array_merge([''], WC_Tax::get_tax_class_slugs()),
                    $order->get_items_tax_classes()
                );
                $tax_class = count($found_classes) ? current($found_classes) : (count($order->get_items()) ? null : '');
            }
            if (null === $tax_class) {
                return null;
            }
            return apply_filters(
                'woocommerce_shipping_tax_class',
                $tax_class,
                null,
                null,
                array_values($order->get_taxable_location())
            );
        }

        /**
         * @return array
         */
        private static function shop_rate_list($rates)
        {
            $tax_rate_list = [];
            foreach ($rates as $rate) {
                $tax_rate_list[] = [
                    'rate' => (float) $rate['rate'] / 100,
                    'name' => (string) ($rate['label'] ?? ''),
                    'compound' => 'yes' === $rate['compound'],
                ];
            }
            return $tax_rate_list;
        }

        /**
         * Same check and tolerance as the PrestaShop and Magento plugins. A shop-match check: the tax the shop
         * charged on the line against the rate its shipping tax setting gives it.
         *
         * @return array|null ['log', 'message'] when the line does not reconcile, else null
         */
        private static function tax_reconcile_refusal($line, $rate)
        {
            $net = round((float) $line->get_total(), 2);
            $tax = round((float) $line->get_total_tax(), 2);
            $expected = round($net * (float) $rate, 2);
            // Epsilon: 0.02 itself is not exactly representable.
            if (abs($tax - $expected) <= self::TAX_RECONCILE_TOLERANCE + 1e-9) {
                return null;
            }
            return [
                'log' => sprintf(
                    'Declared tax rate does not reconcile with the tax charged on "%s":'
                        . ' rate %s, net %s, tax %s, expected tax %s.'
                        . ' Check the shop tax rates for this shipping method.',
                    $line->get_name(),
                    self::round_rate($rate),
                    $net,
                    $tax,
                    $expected
                ),
                'message' => sprintf(
                    /* translators: %s: shipping method name */
                    __('The tax charged on "%s" does not match the shop\'s tax rates.', 'twoinc-payment-gateway'),
                    $line->get_name()
                ),
            ];
        }

        /**
         * @param class-string<Exception> $exception
         *
         * @return never
         * @throws Exception
         */
        private static function refuse($log, $message, $exception = Exception::class)
        {
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->error($log, ['source' => 'twoinc-payment-gateway']);
            }
            throw new $exception($message);
        }

        /**
         * Compound rows tax the price plus the taxes before them (WC_Tax::calc_exclusive_tax).
         *
         * @return array
         */
        private static function get_tax_rate_from_tax_list($tax_rate_list)
        {
            $no_zero_list = [];
            foreach ($tax_rate_list as $tax_rate) {
                if ($tax_rate['rate']) {
                    $no_zero_list[] = $tax_rate;
                }
            }
            if (count($no_zero_list) == 0) {
                return [
                    'rate' => 0,
                    'name' => 'NA'
                ];
            } elseif (count($no_zero_list) == 1) {
                return reset($no_zero_list);
            }
            $rate = 0;
            foreach ($no_zero_list as $tax_rate) {
                if (empty($tax_rate['compound'])) {
                    $rate += $tax_rate['rate'];
                }
            }
            foreach ($no_zero_list as $tax_rate) {
                if (!empty($tax_rate['compound'])) {
                    $rate += (1 + $rate) * $tax_rate['rate'];
                }
            }
            return [
                'rate' => $rate,
                'name' => 'Compound Tax'
            ];
        }
    }
}
