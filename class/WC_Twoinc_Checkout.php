<?php

/**
 * Twoinc Checkout page modifier
 *
 * @class WC_Twoinc_Checkout
 * @author Two
 */

if (!class_exists('WC_Twoinc_Checkout')) {
    class WC_Twoinc_Checkout
    {
        private $wc_twoinc;

        const CAPTURED_FIELD_MAX_LENGTH = 100;

        public function __construct($wc_twoinc)
        {

            $this->wc_twoinc = $wc_twoinc;

            add_filter('woocommerce_checkout_fields', [$this, 'move_country_field'], 20);
            add_filter('woocommerce_checkout_fields', [$this, 'add_tracking_fields'], 21);
            add_filter('woocommerce_checkout_fields', [$this, 'update_company_fields'], 23);

            // WooCommerce's address-i18n.js re-derives #billing_country's
            // client-side priority from THIS locale default array on every
            // checkout load and re-sorts the DOM, independent of the
            // woocommerce_checkout_fields chain above — without this mirror
            // move_country_field()'s fix is silently undone client-side.
            add_filter('woocommerce_get_country_locale_default', [$this, 'sync_locale_country_priority']);

            // Brand overlays add/modify checkout fields after the base set
            // is complete (priority 25 > the base mutations above)
            add_filter('woocommerce_checkout_fields', [$this, 'apply_brand_checkout_fields'], 25);

            add_action('woocommerce_before_checkout_billing_form', [$this, 'render_twoinc_fields'], 21);
            add_action('woocommerce_before_checkout_billing_form', [$this, 'render_twoinc_representative_fields'], 22);

            add_action('woocommerce_before_checkout_billing_form', [$this, 'inject_cart_details'], 23);
            // The shipping instance's own sole-trader signup note (TWO-40) —
            // the one piece of its markup WC's own field-loop
            // doesn't render for free the way it does the registered fields
            // above: the billing equivalent lives inside the payment-tile
            // description (WC_Twoinc::get_gateway_description()), which has no
            // shipping-scoped counterpart, so this instance needs its own
            // slot next to its own address panel instead.
            add_action('woocommerce_after_checkout_shipping_form', [$this, 'render_shipping_sole_trader_note_slot']);

            // A Blocks checkout fires none of the classic hooks above, so the
            // same bootstrap reaches it from the one hook it does fire.
            // DOM-ready is what reads it, and that is after the
            // footer.
            add_action('wp_footer', [$this, 'inject_blocks_cart_details']);

            // Address-area placement mounts on WooCommerce's own company row,
            // whose store-level toggle defaults to hidden on a Blocks store —
            // the same reason update_company_fields() registers the classic
            // field past that toggle.
            add_filter('option_woocommerce_checkout_company_field', [$this, 'reveal_blocks_company_field']);
            // Its block-attribute twin, reveal_blocks_company_attribute(), is
            // registered in load_twoinc_classes() instead (TWO-27186).
        }

        /**
         * @return void
         */
        public function inject_blocks_cart_details()
        {
            if (self::is_blocks_checkout_request()) {
                $this->inject_cart_details();
            }
        }

        /**
         * @param mixed $value
         *
         * @return mixed
         */
        public function reveal_blocks_company_field($value)
        {
            return self::reveal_company_field_for($this->wc_twoinc, $value);
        }

        /**
         * @param WC_Twoinc|null $gateway
         * @param mixed          $value
         *
         * @return mixed
         */
        private static function reveal_company_field_for($gateway, $value)
        {
            if ($value !== 'hidden' || !$gateway) {
                return $value;
            }
            // A disabled gateway leaves the merchant's own company row as
            // they set it (TWO-27227).
            if ($gateway->enabled !== 'yes' || $gateway->get_enable_company_search() !== 'yes') {
                return $value;
            }

            return self::is_blocks_checkout_request() ? 'optional' : $value;
        }

        /**
         * The same reveal as reveal_blocks_company_field(), for a Checkout
         * block that reads its company row from its own attribute (WooCommerce
         * 7.6). WooCommerce sends the parsed attributes to the browser, so an
         * empty block (all defaults) is covered as well as a saved one. The row
         * is revealed optional, as the option filter does, so a block saved as
         * hidden but required does not stop a consumer buyer.
         *
         * Registered at plugins_loaded rather than in the constructor: a block
         * theme renders the page content before anything has built the
         * gateway, so the gateway is looked up when the block renders, gated on
         * the same credentials that decide whether this class is built.
         *
         * @param mixed $parsed_block
         *
         * @return mixed
         */
        public static function reveal_blocks_company_attribute($parsed_block)
        {
            if (!is_array($parsed_block) || ($parsed_block['blockName'] ?? null) !== 'woocommerce/checkout') {
                return $parsed_block;
            }
            $attrs = isset($parsed_block['attrs']) && is_array($parsed_block['attrs']) ? $parsed_block['attrs'] : [];
            if (!empty($attrs['showCompanyField'])) {
                return $parsed_block;
            }
            $gateway = WC_Twoinc::get_instance();
            if (!$gateway || !$gateway->get_option('api_key') || !$gateway->get_merchant_id()) {
                return $parsed_block;
            }
            if (self::reveal_company_field_for($gateway, 'hidden') !== 'optional') {
                return $parsed_block;
            }
            $attrs['showCompanyField'] = true;
            $attrs['requireCompanyField'] = false;
            $parsed_block['attrs'] = $attrs;

            return $parsed_block;
        }

        /**
         * The Store API sends address fields HTML-escaped ("A & B" arrives as "A &#038; B"), the
         * Checkout block keeps that text in its cart store and posts it back at checkout, and
         * WooCommerce saves it as it arrives. So a Two order's company is decoded once here, the
         * point where the Store API has written the addresses and not yet saved the order, and
         * then sanitised as WooCommerce sanitises typed text (TWO-27368). Orders paid another
         * way are left as WooCommerce writes them.
         *
         * @param WC_Order $order
         */
        public static function decode_store_api_company($order): void
        {
            if (!WC_Twoinc_Helper::is_twoinc_order($order)) {
                return;
            }
            foreach (['billing', 'shipping'] as $role) {
                $company = (string) $order->{'get_' . $role . '_company'}();
                $decoded = sanitize_text_field(html_entity_decode($company, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($decoded !== $company) {
                    $order->{'set_' . $role . '_company'}($decoded);
                }
            }
        }

        /**
         * A Blocks checkout render, or the Store API call that serves it.
         *
         * @return bool
         */
        public static function is_blocks_checkout_request(): bool
        {
            if (WC_Twoinc_Helper::is_store_api_request()) {
                return true;
            }

            return function_exists('is_singular')
                && is_singular()
                && function_exists('has_block')
                && has_block('woocommerce/checkout');
        }

        /**
         * @return void
         */
        public function render_shipping_sole_trader_note_slot()
        {
            echo '<div class="twoinc-sole-trader-note-slot-shipping hidden"></div>';
        }

        /**
         * @return mixed
         */
        public function apply_brand_checkout_fields($fields)
        {
            return apply_filters('twoinc_checkout_fields', $fields);
        }

        public function move_country_field($fields)
        {

            // billing_company may be absent (e.g. the "Company name" field
            // toggle disabled) — fall back to core's default priority (30).
            // Clamped below 190 so country never lands at/above the
            // optional-fields baseline (200) — see update_company_fields().
            $company_priority = self::clamp_company_priority($fields['billing']['billing_company']['priority'] ?? 30);
            $fields['billing']['billing_country']['priority'] = $company_priority - 1;

            return $fields;
        }

        /**
         * Shared clamp so a company-name priority never pushes country/
         * optionals out of their intended band. move_country_field(),
         * update_company_fields() and sync_locale_country_priority() must
         * all agree on this number or the three drift apart.
         *
         * @return int
         */
        private static function clamp_company_priority($priority)
        {
            return min($priority, 190);
        }

        /**
         * Keeps WooCommerce's country-locale defaults in sync with the
         * country/company priority clamp above.
         *
         * address-i18n.js reads this exact filtered array on EVERY checkout
         * load, not only on country change, and re-sorts `.form-row`
         * elements in the billing wrapper by it — company/company_display
         * aren't in that JS's locale_fields list, so only country gets
         * overwritten. Left unfixed this silently reverts
         * move_country_field()'s fix a few hundred ms after load.
         *
         * @return mixed
         */
        public function sync_locale_country_priority($fields)
        {
            // Keys here are unprefixed ('company', 'country') — this is
            // WC_Countries::get_default_address_fields()'s own shape, not
            // the 'billing_'-prefixed shape move_country_field()/
            // update_company_fields() operate on.
            if (!isset($fields['country'])) {
                return $fields;
            }

            // WC core's hardcoded 'company' default — never customized by a
            // brand overlay (brands only hook woocommerce_checkout_fields),
            // so it can drift from billing_company's real priority above.
            // No brand currently touches it, so this is a documented latent
            // gap, not an active bug.
            $company_priority = self::clamp_company_priority($fields['company']['priority'] ?? 30);
            $fields['country']['priority'] = $company_priority - 1;

            return $fields;
        }

        /**
         * Add fields: Company name, Company ID, and the optional buyer fields
         * (invoice email, purchase order number, project, department).
         *
         * @param $fields
         *
         * @return mixed
         */
        public function update_company_fields($fields)
        {

            // billing_company may be absent (see move_country_field above).
            // Clamped below the optional-fields baseline (200, below) so the
            // company rows can never invert above invoice_email/PO/
            // project/department if a future brand overlay ever pushes
            // billing_company's own priority unusually high.
            $company_name_priority = self::clamp_company_priority($fields['billing']['billing_company']['priority'] ?? 30);

            // WC core deletes its own company field entirely on stores where
            // `woocommerce_checkout_company_field` is 'hidden' (the default
            // for block-checkout stores), so this plugin's own company
            // capture — the manual-entry/no-registry surface, and the buyer's
            // own company address line — cannot work without it.
            // Registering it here puts it beyond that store-level toggle.
            //
            // Filled in only when absent, never overwritten — a store or
            // brand overlay that already defines it owns that definition.
            // Registered before the two fields below so it stays first in
            // insertion order, which decides render order among fields that
            // share a priority (PHP's sort is stable).
            //
            // A disabled gateway adds neither company field (TWO-27227): the
            // store's own company field setting applies, hidden included.
            $gateway_enabled = $this->wc_twoinc->enabled === 'yes';
            if ($gateway_enabled && !isset($fields['billing']['billing_company'])) {
                $fields['billing']['billing_company'] = [
                    // The payment tile's own guidance is the only signal that
                    // a company is needed — no required flag, and no asterisk
                    // either.
                    'label' => __('Company name', 'twoinc-payment-gateway'),
                    'autocomplete' => 'organization',
                    'class' => array('form-row-wide'),
                    'required' => false,
                    'priority' => $company_name_priority
                ];
            }

            // Always registered (TWO-25326) — this is the ONE
            // company-search control; get_enable_company_search() only ever
            // decides WHERE it renders (address area vs payment tile), never
            // whether it exists. Gating registration on the checkbox left the
            // payment-tile branch with nothing to relocate.
            $fields['billing']['billing_company_display'] = [
                'label' => __('Company name', 'twoinc-payment-gateway'),
                // The browser's own autofill list would paint over the panel
                // this field opens.
                'autocomplete' => 'off',
                'type' => 'text',
                // form-row-wide carries the `clear: both` this row needs to
                // clear the first-/last-name float pair (TWO-25160).
                'class' => array('billing_company_search', 'form-row-wide', 'hidden'),
                'required' => false,
                'priority' => $company_name_priority
            ];

            // A registered billing field, so it survives a fragment refresh.
            $fields['billing']['company_name'] = [
                'label' => __('Company name', 'twoinc-payment-gateway'),
                'class' => array('hidden'),
                'required' => false,
                'priority' => $company_name_priority + 1
            ];

            $fields['billing']['company_id'] = [
                'label' => __('Company ID', 'twoinc-payment-gateway'),
                'class' => array('hidden'),
                'required' => false,
                'priority' => $company_name_priority + 2
            ];

            // The shipping/delivery role's own COMPLETE company-search
            // instance (TWO-40) — same three-field shape as billing's above
            // (search-anchor, name carrier, number carrier), registered
            // unconditionally: `TwoCompanySearch`'s shipping instance mounts
            // against `#shipping_company_display` regardless of whether the
            // "ship to a different address?" form is currently shown, the same
            // way the billing control is always registered regardless of the
            // admin's company-search-location setting.
            if ($gateway_enabled && !isset($fields['shipping']['shipping_company'])) {
                $fields['shipping']['shipping_company'] = [
                    'label' => __('Company name', 'twoinc-payment-gateway'),
                    'autocomplete' => 'organization',
                    'class' => array('form-row-wide'),
                    'required' => false,
                    'priority' => $company_name_priority
                ];
            }

            $fields['shipping']['shipping_company_display'] = [
                'label' => __('Company name', 'twoinc-payment-gateway'),
                'autocomplete' => 'off',
                'type' => 'text',
                'class' => array('shipping_company_search', 'form-row-wide', 'hidden'),
                'required' => false,
                'priority' => $company_name_priority
            ];

            // No `shipping_company_name` carrier: unlike billing, the shipping
            // instance has no payment-tile relocation to decouple from — its
            // name carrier is always the plain native `shipping_company`
            // field above (`TwoCompanySearch`'s `nameFieldSelector()` only
            // special-cases a carrier for the primary role's TILE placement).
            $fields['shipping']['shipping_company_id'] = [
                'label' => __('Company ID', 'twoinc-payment-gateway'),
                'class' => array('hidden'),
                'required' => false,
                'priority' => $company_name_priority + 1
            ];

            // ORDER IS LOAD-BEARING: WooCommerce sorts billing fields by
            // `priority`, so the ascending offsets below must match the
            // admin pane sequence in WC_Twoinc::init_form_fields() (TWO-25263).
            //
            // These sit below every native address/contact field priority
            // rather than riding on company's, so they land at the bottom
            // of the form regardless of company search/name state.
            $optional_field_priority = 200;

            if ($this->wc_twoinc->get_option('add_field_invoice_email') === 'yes') {
                $fields['billing']['invoice_email'] = [
                    'label'       => __('Invoice email address', 'twoinc-payment-gateway'),
                    'class'       => array('form-row-wide'),
                    'type'        => 'email',
                    'validate'    => array('email'),
                    'required'    => false,
                    'priority'    => $optional_field_priority + 1
                ];
            }

            if ($this->wc_twoinc->get_option('add_field_purchase_order_number') === 'yes') {
                $fields['billing']['purchase_order_number'] = [
                    'label' => __('PO Number', 'twoinc-payment-gateway'),
                    'class' => array('hidden'),
                    'required' => false,
                    'priority' => $optional_field_priority + 2
                ];
            }

            if ($this->wc_twoinc->get_option('add_field_project') === 'yes') {
                $fields['billing']['project'] = [
                    'label' => __('Project', 'twoinc-payment-gateway'),
                    'class' => array('hidden'),
                    'required' => false,
                    'priority' => $optional_field_priority + 3
                ];
            }

            if ($this->wc_twoinc->get_option('add_field_department') === 'yes') {
                $fields['billing']['department'] = [
                    'label' => __('Department', 'twoinc-payment-gateway'),
                    'class' => array('hidden'),
                    'required' => false,
                    'priority' => $optional_field_priority + 4
                ];
            }

            return $fields;
        }

        /**
         * @return array
         */
        public function add_tracking_fields($fields)
        {

            $fields['billing']['tracking_id'] = [
                'class' => array('hidden'),
                'required' => false,
                'type' => 'text',
                'priority' => 20
            ];

            return $fields;
        }

        /**
         * @return void
         */
        public function render_twoinc_fields()
        {
            ob_start();
            require_once WC_TWOINC_PLUGIN_PATH . '/views/woocommerce_checkout.php';
            $content = ob_get_clean();
            echo $content;
        }

        /**
         * @return void
         */
        public function render_twoinc_representative_fields()
        {
            ob_start();
            require_once WC_TWOINC_PLUGIN_PATH . '/views/woocommerce_after_checkout_billing_form.php';
            $content = ob_get_clean();
            echo $content;
        }

        /**
         * The order the pay-for-order endpoint is rendering, or null off that
         * endpoint.
         *
         * @return WC_Order|null
         */
        public static function get_order_being_paid()
        {
            if (!function_exists('get_query_var') || !function_exists('wc_get_order')) {
                return null;
            }

            $order_id = absint(get_query_var('order-pay'));
            if (!$order_id) {
                return null;
            }

            $order = wc_get_order($order_id);
            if (!$order || !method_exists($order, 'get_order_key')) {
                return null;
            }

            // wp_footer fires whether or not core's pay template accepted the
            // request, so this bootstrap judges ownership for itself.
            $key = isset($_GET['key']) ? sanitize_text_field(wp_unslash((string) $_GET['key'])) : '';
            if (!hash_equals((string) $order->get_order_key(), $key)) {
                return null;
            }

            if (!function_exists('current_user_can') || !current_user_can('pay_for_order', $order_id)) {
                return null;
            }

            return $order;
        }

        /**
         * The clearing hooks run on requests that construct no payment
         * gateway (the Store API's own cart routes), so they are registered
         * by loading this class rather than by instantiating anything.
         *
         * @return void
         */
        public static function register_capture_memory_hooks()
        {
            add_action('woocommerce_cart_emptied', ['WC_Twoinc_Checkout', 'forget_captured_company']);
            add_action('woocommerce_cart_item_removed', ['WC_Twoinc_Checkout', 'forget_captured_company_when_cart_ends']);
            add_action('woocommerce_checkout_update_customer', ['WC_Twoinc_Checkout', 'keep_capture_fields_off_customer']);
            add_filter('woocommerce_checkout_get_value', ['WC_Twoinc_Checkout', 'never_prefill_capture_fields'], 10, 2);
        }

        /**
         * The plugin's own capture fields that WooCommerce would otherwise keep:
         * core saves every posted `billing_`/`shipping_` field it has no setter for
         * as customer meta, and prefills the next checkout from it. A company
         * number replayed that way outlives an address the buyer has since moved to
         * another country (TWO-26286), so none of them is kept or replayed.
         */
        private const CUSTOMER_UNSAVED_CAPTURE_FIELDS = ['billing_company_display', 'shipping_company_display', 'shipping_company_id'];

        /**
         * Before the customer is saved at checkout, drop the capture fields core
         * just copied onto it, along with any copy an earlier order left.
         *
         * @param object $customer WC_Customer
         * @return void
         */
        public static function keep_capture_fields_off_customer($customer)
        {
            if (!is_object($customer) || !method_exists($customer, 'delete_meta_data')) {
                return;
            }
            foreach (self::CUSTOMER_UNSAVED_CAPTURE_FIELDS as $key) {
                $customer->delete_meta_data($key);
            }
        }

        /**
         * Render the capture fields empty, whatever an earlier order left on the
         * customer.
         *
         * @param mixed $value
         * @param string $input
         * @return mixed
         */
        public static function never_prefill_capture_fields($value, $input)
        {
            return in_array($input, self::CUSTOMER_UNSAVED_CAPTURE_FIELDS, true) ? '' : $value;
        }

        /** @return bool */
        private static function cart_has_contents()
        {
            $cart = function_exists('WC') && WC() ? WC()->cart : null;

            return $cart && method_exists($cart, 'is_empty') && !$cart->is_empty();
        }

        /**
         * Kept per buyer outside the WC session (WC_Twoinc_Buyer_State): the company pick that records it also
         * starts update_order_review through the address autofill (TWO-27633).
         *
         * @param string $country the country the company was captured under; kept so a
         *   replay can never pair the number with another country (TWO-26286)
         * @return void
         */
        public static function remember_captured_company($company_id, $company_name, $country = '')
        {
            // Never replay a number that cannot be one (TWO-27751).
            if (!WC_Twoinc_Helper::is_usable_org_number_candidate($company_id, $company_name)) {
                $company_id = '';
            }
            if ((string) $company_id === '' && (string) $company_name === '') {
                self::forget_captured_company();
                return;
            }

            // A capture belongs to a cart; written without one it would be
            // read back by whatever cart the buyer opens next.
            if (!self::cart_has_contents()) {
                return;
            }

            WC_Twoinc_Buyer_State::set(WC_Twoinc_Buyer_State::CAPTURED_COMPANY, [
                'company_id' => (string) $company_id,
                'company_name' => (string) $company_name,
                'country' => self::country_code($country),
            ]);
        }

        /** @return void */
        public static function forget_captured_company()
        {
            WC_Twoinc_Buyer_State::set(WC_Twoinc_Buyer_State::CAPTURED_COMPANY, null);
        }

        /** @return void */
        public static function forget_captured_company_when_cart_ends()
        {
            if (!self::cart_has_contents()) {
                self::forget_captured_company();
            }
        }

        /**
         * The company this page may replay: the one captured in the live
         * cart, or on the pay-for-order page the one the order carries.
         *
         * Each carries the country it was captured under, blank where none was
         * recorded (TWO-26286).
         *
         * @return array{company_id: string, company_name: string, country: string}
         */
        public static function remembered_company(): array
        {
            $order = self::get_order_being_paid();
            if ($order) {
                return [
                    'company_id' => method_exists($order, 'get_meta') ? (string) $order->get_meta('company_id') : '',
                    'company_name' => method_exists($order, 'get_meta') ? (string) $order->get_meta('company_name') : '',
                    // The order-pay page carries no billing country to judge it against; the browser replays it as is.
                    'country' => '',
                ];
            }

            $blank = ['company_id' => '', 'company_name' => '', 'country' => ''];

            // Judged on the read as well as on the hooks above, so a removal
            // path that reaches neither still cannot replay into a later cart.
            if (!self::cart_has_contents()) {
                self::forget_captured_company();
                return $blank;
            }

            $remembered = WC_Twoinc_Buyer_State::get(WC_Twoinc_Buyer_State::CAPTURED_COMPANY);
            if (!is_array($remembered)) {
                return $blank;
            }

            return [
                'company_id' => (string) ($remembered['company_id'] ?? ''),
                'company_name' => (string) ($remembered['company_name'] ?? ''),
                // A capture remembered before the country was kept has none, and is not replayed.
                'country' => self::country_code($remembered['country'] ?? ''),
            ];
        }

        /** An ISO 3166-1 alpha-2 code, upper-cased, or blank for anything else. */
        private static function country_code($value): string
        {
            $code = strtoupper(trim((string) $value));

            return preg_match('/^[A-Z]{2}$/', $code) === 1 ? $code : '';
        }

        public static function ajax_remember_company(): void
        {
            WC_Twoinc_Buyer_State::leave_session_unsaved();
            if (!check_ajax_referer('twoinc_checkout', 'csrf_token', false)) {
                wp_send_json_error('Invalid security token');
                return;
            }

            self::remember_captured_company(
                self::posted_capture_field('company_id'),
                self::posted_capture_field('company_name'),
                self::posted_capture_field('country')
            );
            wp_send_json_success();
        }

        /**
         * Bounded because whatever this accepts is held per buyer and
         * echoed into every later checkout render.
         */
        private static function posted_capture_field(string $key): string
        {
            $value = sanitize_text_field(wp_unslash((string) ($_POST[$key] ?? '')));

            return function_exists('mb_substr')
                ? mb_substr($value, 0, self::CAPTURED_FIELD_MAX_LENGTH)
                : substr($value, 0, self::CAPTURED_FIELD_MAX_LENGTH);
        }

        /**
         * Where the ONE company-search control renders in the checkout DOM
         * (TWO-25326). Pulled out as a pure function so it can be
         * unit-tested in isolation from prepare_twoinc_object().
         *
         * The SAME `enable_company_search` checkbox drives both whether the
         * control shows in the address form and, via this function, where
         * it lives otherwise — there is no separate location-only setting.
         * Unchecked relocates the same control into the payment tile rather
         * than turning it off.
         */
        private static function derive_company_search_location(?string $enable_company_search): string
        {
            return $enable_company_search === 'yes' ? 'address_area' : 'payment_tile';
        }

        private function prepare_twoinc_object($merchant): array
        {
            $currency = get_woocommerce_currency();

            $offered_terms = WC_Twoinc_Payment_Terms::get_available_terms($this->wc_twoinc);

            // Read once, fed to both `enable_company_search` below and
            // `derive_company_search_location()` — same option chain, same
            // request, no reason to hit `get_option()` twice.
            $enable_company_search = $this->wc_twoinc->get_enable_company_search();

            $properties = [
                'text' => [
                    'tooltip_phone' => __('We require your phone number so we can verify your purchase.', 'twoinc-payment-gateway'),
                    'tooltip_company' => __('We use your company name to automatically populate your address and register the company that made the purchase.', 'twoinc-payment-gateway'),
                    // Shown in the company-search dropdown when the lookup
                    // times out or comes back degraded (TWO-25232) — never
                    // for a search that simply matched nothing.
                    'company_search_unavailable' => __('Company search is temporarily unavailable. Please try again.', 'twoinc-payment-gateway'),
                    // What a search answers while no country is selected,
                    // in place of asking the registry (TWO-27235).
                    'company_search_no_country' => __('Select your country above to search for your company.', 'twoinc-payment-gateway'),
                    // Watermark inside the dropdown's own query field, stating
                    // the search threshold (TWO-25288). The %d is
                    // deliberately LEFT UNRESOLVED here: the JS
                    // interpolates it from its own minimum-length constant,
                    // which is also what the widget enforces, so the number
                    // the buyer is told cannot drift from the number required.
                    /* translators: %d: minimum number of characters the buyer must type before the company search runs. Left unresolved here and interpolated in JS from the threshold the widget enforces, so the two cannot disagree. */
                    'company_search_too_short' => __('Enter %d or more characters', 'twoinc-payment-gateway'),
                    // The "Enter manually" mode chip inside the company-search
                    // dropdown, and the link back out of manual entry
                    // (TWO-25288). Built in JS from here rather than as
                    // billing-form-view markup, so the pay-for-order page
                    // (which renders its own copy of the company inputs) gets
                    // the same translated strings too.
                    'enter_manually' => __('Enter manually', 'twoinc-payment-gateway'),
                    'search_company' => __('Search for company', 'twoinc-payment-gateway'),
                    // The panel announces this once a search answers.
                    /* translators: %d: number of companies the search returned, interpolated in JS. */
                    'search_results_plural' => __('%d results are available, use up and down arrow keys to navigate.', 'twoinc-payment-gateway'),
                    'search_results_one' => __('1 result is available, use up and down arrow keys to navigate.', 'twoinc-payment-gateway'),
                    // Same sentence process_payment() refuses with, so the
                    // client gate and the server gate never disagree.
                    'terms_not_accepted' => WC_Twoinc::get_terms_not_accepted_message(),
                ],
                'twoinc_checkout_host' => $this->wc_twoinc->get_twoinc_checkout_host(),
                // Query params make_request() attaches server-side, for the
                // one browser-direct call (fetchCurrentBuyer) that has none.
                'api_client_params' => WC_Twoinc::get_api_client_params(),
                // Always 'yes' at load (TWO-25326): the search control
                // is never "off", only relocated. `window.twoinc.enable_company_search`
                // is a RUNTIME flag in twoinc.js, toggled to "no" only when
                // the search widget stops being the active input method —
                // not the admin's raw checkbox value. Where the control
                // renders is `company_search_location`'s job, below.
                'enable_company_search' => 'yes',
                // Where the one company-search control renders. Any JS check
                // for the admin's checked preference must read THIS value
                // against 'address_area', not the runtime flag above.
                'company_search_location' => self::derive_company_search_location($enable_company_search),
                'enable_address_lookup' => $this->wc_twoinc->get_enable_address_lookup(),
                'enable_order_intent' => $this->wc_twoinc->get_option('enable_order_intent'),
                'display_tooltips' => $this->wc_twoinc->get_option('display_tooltips'),
                'gateway_id' => WC_Twoinc_Brand::get('gateway_id'),
                'merchant' => $merchant,
                'merchant_due_in_days' => $this->wc_twoinc->get_merchant_due_in_days(),
                'shop_base_country' => strtolower(WC()->countries->get_base_country()),
                // Mirrored to JS: the buyer moves country without a page load. Null restricts nothing.
                'supported_buyer_countries' => $this->wc_twoinc->get_supported_buyer_countries(),
                'currency' => $currency,
                'price_decimal_separator' => wc_get_price_decimal_separator(),
                'price_thousand_separator' => wc_get_price_thousand_separator(),
                'twoinc_plugin_url' => WC_TWOINC_PLUGIN_URL,
                // Addressed instead of the API host so make_request() can add
                // the merchant's custom headers server-side.
                'api_proxy' => [
                    'company_search_url' => class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('two_company_search') : '',
                    'company_by_id_url' => class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('two_company_by_id') : '',
                    'order_intent_url' => class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('two_order_intent') : '',
                    'payment_terms_url' => class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('two_payment_terms') : '',
                    'supported_countries_url' => class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('two_supported_countries') : '',
                    'csrf_token' => wp_create_nonce('twoinc_checkout'),
                ],
                'remember_company_url' => class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('two_remember_company') : '',
                // A Blocks store serves the pay-for-order endpoint from the
                // checkout page itself, so the capture controls mount there
                // too and must not post into the cart's memory.
                'order_pay' => self::get_order_being_paid() !== null,
                // Chip selector bootstrap (TWO-24751). JS renders only; the
                // live data (fees, selection) comes from the wc-ajax
                // endpoints in WC_Twoinc_Payment_Terms.
                'payment_terms' => [
                    'days_label' => __('%s days', 'twoinc-payment-gateway'),
                    // Sits ABOVE the chips whenever any is rendered: a chip's
                    // text states only the term, so this is what names the
                    // group, one term or several.
                    'heading' => __('Selected payment terms', 'twoinc-payment-gateway'),
                    // An end-of-month term falls due that many days after the end
                    // of the month, so the bare day count states the wrong due date
                    // for it. Both placeholders in the explainer are the
                    // same day count; the chip renderer substitutes every one.
                    'eom' => WC_Twoinc_Payment_Terms::is_end_of_month($this->wc_twoinc),
                    'days_label_eom' => __('EOM+%s', 'twoinc-payment-gateway'),
                    'eom_explainer' => __(
                        'EOM+%s: pay %s days after the end of the month',
                        'twoinc-payment-gateway'
                    ),
                    // An aria-label replaces the whole accessible name, so a
                    // chip's own fee is announced nowhere unless the name states
                    // it. `%1$s` is the day count, `%2$s` the formatted amount
                    // the browser holds.
                    'eom_explainer_fee' => __(
                        'EOM+%1$s: pay %1$s days after the end of the month, plus a %2$s surcharge',
                        'twoinc-payment-gateway'
                    ),
                    // Chips render whenever a term is offered, including the
                    // single-term case — Magento shows that one term (and its
                    // surcharge) as a disabled chip rather than hiding it.
                    // Whether the buyer can CHOOSE is not sent: render()
                    // derives it from the term list it is handed, which the
                    // fees response can revise after this bootstrap is
                    // written, so a flag fixed here would go stale.
                    'enabled' => WC_Twoinc_Payment_Terms::is_enabled($this->wc_twoinc),
                    'terms' => $offered_terms,
                    'selected' => WC_Twoinc_Payment_Terms::get_selected_term($this->wc_twoinc),
                    // An unrecognised stored method reads as no offset pricing.
                    'offset_pricing_enabled' => (bool) (
                        WC_Twoinc_Payment_Terms::surcharge_settings_or_null($this->wc_twoinc)['enabled'] ?? false
                    ),
                    'fees_url' => class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('two_term_fees') : '',
                    'select_url' => class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('two_select_term') : '',
                    'csrf_token' => wp_create_nonce('twoinc_checkout'),
                ],
                // Sole trader bootstrap (TWO-24754). JS renders only; country
                // availability and token minting come from the wc-ajax
                // endpoints in WC_Twoinc_Sole_Trader.
                'sole_trader' => [
                    'availability_url' => class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('two_sole_trader_availability') : '',
                    'tokens_url' => class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('two_sole_trader_tokens') : '',
                    'csrf_token' => wp_create_nonce('twoinc_checkout'),
                    'text' => [
                        'registered_business' => __('Registered company', 'twoinc-payment-gateway'),
                        'sole_trader' => __('Sole trader', 'twoinc-payment-gateway'),
                        // The one button on the panel a refused signup window leaves over the popover (TWO-26775).
                        'signup_panel' => __('Sign up or log in as a sole trader', 'twoinc-payment-gateway'),
                        // One link covers both "pick a different existing
                        // registration" and "register a new one" (TWO-40):
                        // that choice is made inside the hosted signup's own
                        // UI once the popup is open, so the copy here must
                        // not commit to either.
                        'select_different' => __('Select a different sole trader', 'twoinc-payment-gateway'),
                        'error' => __('Something went wrong setting up sole trader checkout. Please try again.', 'twoinc-payment-gateway'),
                    ],
                ],
            ];

            $user_id = wp_get_current_user()->ID;
            if ($user_id) {
                $properties['billing_company'] = get_user_meta($user_id, WC_Twoinc_Brand::prefixed_name('billing_company'), true);
                // The profile field is free text, so it may hold the company name rather than a number (TWO-27751).
                $profile_company_id = get_user_meta($user_id, WC_Twoinc_Brand::prefixed_name('company_id'), true);
                $properties['company_id'] = WC_Twoinc_Helper::is_usable_org_number_candidate($profile_company_id, $properties['billing_company'])
                    ? $profile_company_id
                    : '';
                // The profile records no country for the merchant-set company, so it is
                // taken as belonging to the buyer's own saved billing country (TWO-26286).
                $properties['company_country'] = self::country_code(get_user_meta($user_id, 'billing_country', true));
                $properties['department'] = get_user_meta($user_id, WC_Twoinc_Brand::prefixed_name('department'), true);
                $properties['project'] = get_user_meta($user_id, WC_Twoinc_Brand::prefixed_name('project'), true);
            }

            // Overrides the merchant-set company above: what the buyer captured in THIS cart is the more recent answer for it.
            $captured = self::remembered_company();
            if ($captured['company_id'] !== '' || $captured['company_name'] !== '') {
                $properties['company_id'] = $captured['company_id'];
                $properties['billing_company'] = $captured['company_name'];
                $properties['company_country'] = $captured['country'];
            }

            return $properties;
        }

        /**
         * @return void
         */
        public function inject_cart_details()
        {
            if (!is_checkout() && !self::is_blocks_checkout_request()) {
                return;
            }

            // window.twoinc must not be printed on an integration the
            // payment method itself is withheld from — the payment-tile
            // bootstrap and the address-block company-search widget are
            // both gated behind its presence, so withholding it here stops
            // company search from rendering there (TWO-25326 follow-up).
            // The same condition is_available() judges, and it adds no fetch
            // of its own to a checkout render.
            //
            // A disabled gateway withholds it too (TWO-27227): with company
            // search in the address area it would otherwise still mount for
            // other methods and query the registry for a gateway the merchant
            // switched off. Not logged: it is a setting, not a fault.
            if ($this->wc_twoinc->enabled !== 'yes') {
                return;
            }
            $status = $this->wc_twoinc->get_api_key_verification_status();
            if (WC_Twoinc::is_definitive_key_failure($status['status'])) {
                $this->wc_twoinc->log_withheld_from_checkout(
                    sprintf('checkout bootstrap withheld: API key verification status "%s"', $status['status'])
                );
                return;
            }

            $twoinc_obj = json_encode(WC_Twoinc_Helper::utf8ize($this->prepare_twoinc_object($status['body'])), JSON_UNESCAPED_UNICODE);
            if ($twoinc_obj) {
                printf('<script>window.twoinc = %s;</script>', $twoinc_obj);
            }
        }
    }

    WC_Twoinc_Checkout::register_capture_memory_hooks();
}
