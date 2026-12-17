<?php

/**
 * Twoinc Gateway
 *
 * Provides integration between WooCommerce and Twoinc
 *
 * @class WC_Twoinc
 * @extends WC_Payment_Gateway
 * @package WooCommerce/Classes/Payment
 * @author Two
 */

if (!class_exists('WC_Twoinc')) {
    class WC_Twoinc extends WC_Payment_Gateway
    {
        private static $instance;

        // Custom headers from the settings POST in flight; null outside a save.
        private $custom_headers_override = null;

        // Per-request memo for the merchant record (TWO-25024): one wire
        // fetch per request shared by every consumer, failures included.
        private static $merchant_record = null;
        private static $merchant_record_fetched = false;

        // How long to suppress a repeat of the "installed translation of an
        // API key notice does not match the source" log, per category. A bad
        // catalogue stays bad and the notices are rebuilt on every wp-admin
        // page view, so this is what keeps the log bounded.
        public const NOTICE_FORMAT_LOG_THROTTLE = 86400;

        // Hidden, WP-CLI only (TWO-26082): `wp option update twoinc_shipping_tax_from_shop_rates yes`.
        public const SHIPPING_TAX_FROM_SHOP_RATES_OPTION = 'shipping_tax_from_shop_rates';

        // BC-frozen: external integrations may read these constants, but all
        // runtime reads go through WC_Twoinc_Brand so overlays can rebrand.
        // They mirror brands/two.php; tests/unit pins them against drift.
        public const PROVIDER = 'Two';
        public const PROVIDER_FULL_NAME = 'Two';
        public const PRODUCT_NAME = 'Two';
        public const MERCHANT_SIGNUP_URL = 'https://portal.two.inc/auth/merchant/signup';
        public const ALERT_EMAIL_ADDRESS = 'woocom-alerts@two.inc';
        /**
         * Stored surcharge tax treatment that leaves the fee untaxed for
         * every destination. Named rather than repeated as a literal because
         * four enforcement sites and the runtime resolver compare against it
         * (TWO-25279).
         */
        public const NEVER_TAXED_SURCHARGE_TREATMENT = 'always_zero';

        /** Consent carrier, posted by the classic form and by the Blocks payment data alike. */
        public const TERMS_CONSENT_FIELD = 'twoinc_terms_accepted';

        /**
         * This base honours the brand key `allowed_fields` (TWO-26610). A
         * brand overlay checks it to tell a base that withholds unlisted
         * settings from one that would silently show them all.
         */
        public const SUPPORTS_ALLOWED_FIELDS = true;

        // Order states in which the Two API refuses order edits. Shared by
        // the fulfilment skip-check and the edit gate in
        // process_update_twoinc_order — their identity guarantees the
        // tracking-failure note in on_order_completed can never be
        // triggered by the state gate itself.
        /** The currencies Two invoices in, the same list every Two plugin gates on (TWO-27109). */
        public const SUPPORTED_CURRENCIES = ['NOK', 'GBP', 'SEK', 'USD', 'DKK', 'EUR'];

        private const TERMINAL_ORDER_STATES = ["FULFILLING", "FULFILLED", "DELIVERED", "CANCELLED", "REFUNDED", "PARTIALLY_REFUNDED"];

        // Backstop only — refreshed by event, not by expiry.
        const MERCHANT_RECORD_TTL = 86400;

        // Minimum spacing between read-path fetch attempts: bounds the store to one burst per interval, and backs off after a failure.
        const MERCHANT_RECORD_ATTEMPT_INTERVAL = 60;

        // Tolerance for judging an event on-anchor; a DST shift moves the event a full hour.
        private const MERCHANT_RECORD_ANCHOR_TOLERANCE = 300;

        // Dedicated rows written by one fetch, never the settings blob.
        private const MERCHANT_RECORD_OPTIONS = [
            'merchant_available_terms',
            'merchant_due_in_days',
            'platform_minimum_order',
            'merchant_surcharge_limit',
            'supported_buyer_countries',
            'merchant_record_last_error',
            'merchant_country',
            'tax_codes',
            'tax_codes_tried',
            'tax_code_profile',
        ];

        // How long a tax code list is served before it is fetched again (TWO-24877); the list changes only on deploy.
        private const TAX_CODES_TTL = 86400;

        // How long the tax code section's own merchant profile is served before it is looked up again (TWO-26153).
        private const TAX_CODE_PROFILE_TTL = 86400;

        // The least time between two lookups of the tax code section's profile, or of one country's code list, so an
        // outage costs one attempt per floor rather than one per page load (TWO-26153).
        const TAX_CODE_RETRY_FLOOR = 300;

        // A code's capitals run wider than the "0" a ch measures.
        private const TAX_CODE_SELECT_CH_PER_CHAR = 1.1;

        private bool $twoinc_process_confirmation_called = false;

        // What each status change dispatched this request returned, by order id: read by the bulk-action notices.
        private static array $status_change_results = [];

        // api_key/checkout_env as stored when a settings save began; null outside a save.
        private ?array $identity_before_save = null;

        // Base fields the brand's allowed_fields leaves out, by key: off the form, still read by get_option().
        private array $withheld_form_fields = [];

        // An empty allowed_fields is logged once per request, not on every gateway construction.
        private static bool $empty_allowlist_logged = false;

        public function __construct()
        {

            $this->id = WC_Twoinc_Brand::get('gateway_id');
            $this->has_fields = false;
            $this->order_button_text = __('Place order', 'twoinc-payment-gateway');
            $this->method_title = WC_Twoinc_Brand::get('product_name');
            $this->method_description = __('Making it easy for businesses to buy online.', 'twoinc-payment-gateway');
            $this->icon = WC_HTTPS::force_https_url(WC_Twoinc_Brand::get('logo_url'));
            $this->supports = ['products', 'refunds'];

            $this->init_form_fields();
            $this->init_settings();
            $this->migrate_legacy_company_search_key();
            $this->drop_removed_settings();
            $this->migrate_checkout_env();
            $this->clear_english_install_title();
            $this->drop_renamed_option_rows();
            $this->drop_fabricated_due_in_days();
            $this->migrate_se_tax_subtotals();
            $this->migrate_tax_code_map_to_rows();
            // After drop_fabricated_due_in_days(), so it judges the record's own default.
            $this->seed_default_term_selection();

            $this->title = $this->get_pay_title();
            /**
             * Filter the checkout payment-box description so a brand
             * overlay can replace the copy wholesale (a brand overlay
             * ships its own bullet list).
             *
             * Applied once at gateway construction: like
             * twoinc_brand_file, an overlay must register this filter no
             * later than plugins_loaded at default priority.
             *
             * @param string     $description Default description HTML.
             * @param WC_Twoinc  $gateway     The gateway instance (for
             *                                get_option reads).
             */
            $this->description = apply_filters(
                'twoinc_payment_description',
                $this->build_payment_description(),
                $this
            );

            if (null !== self::$instance) {
                return;
            }

            add_filter('woocommerce_gateway_description', [$this, 'append_about_block_to_description'], 10, 2);
            // Priority 20: after the about block, so the consent sits at the foot of the payment box.
            add_filter('woocommerce_gateway_description', [$this, 'append_terms_consent_to_description'], 20, 2);

            // Brand product constraints (e.g. a minimum order value in a
            // specific currency/market) remove the gateway from checkout
            // when unmet. Config-driven; the Two brand sets no gate.
            add_filter('woocommerce_available_payment_gateways', [$this, 'apply_brand_availability_gate']);

            // Payment terms chip selector + offset pricing fee (TWO-24751).
            // Business logic lives in WC_Twoinc_Payment_Terms; the JS layer
            // renders only what these endpoints return.
            // NOTE: the surcharge cart-fee hook and the wc_ajax_two_*
            // endpoints are registered in load_twoinc_classes()
            // (plugins_loaded), not here — the gateway constructor is not
            // guaranteed to have run before woocommerce_cart_calculate_fees
            // fires on an update_order_review recalc, nor on a standalone
            // wc-ajax request.

            if (is_admin()) {
                add_action('admin_notices', [$this, 'twoinc_account_init_notice']);
                add_action('network_admin_notices', [$this, 'twoinc_account_init_notice']);
                add_action('admin_enqueue_scripts', [$this, 'verify_api_key_action']);

                // Deactivation cleanup is registered in the main plugin file
                // (register_deactivation_hook) — a registration here would key
                // the hook off THIS file's basename and never fire (TWO-25028).

                add_action('admin_enqueue_scripts', [$this, 'twoinc_admin_styles_scripts']);
                add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
            }

            if (!$this->get_option('api_key') || !$this->get_merchant_id()) {
                return;
            }

            if (is_admin()) {
                add_action('woocommerce_admin_order_data_after_order_details', [$this, 'add_invoice_credit_note_urls']);

                // NOTE: render_invoice_download_notice is registered on
                // admin_notices in load_twoinc_classes() (plugins_loaded),
                // NOT here: on the order edit screen WooCommerce constructs
                // the gateway lazily during the order-data metabox render,
                // which is AFTER admin_notices has already fired — a
                // constructor registration is silently too late and the
                // parked notice never renders (TWO-25041 follow-up).

                // Advanced Custom Fields plugin hides custom fields, we must display them
                add_filter('acf/settings/remove_wp_meta_box', '__return_false');

                add_action('woocommerce_admin_order_item_headers', [$this, 'after_order_item_update'], 10, 1);
                // The admin order-form save is registered in load_twoinc_classes() (TWO-26175).
            }

            // Order status changes reach Two through one hook registered in
            // load_twoinc_classes(), see on_order_status_changed() (TWO-26291).

            self::$instance = $this;
            new WC_Twoinc_Checkout($this);
        }

        public static function get_instance()
        {
            if (null === self::$instance) {
                self::$instance = new WC_Twoinc();
            }
            return self::$instance;
        }
        public function get_twoinc_checkout_host()
        {
            // The stored environment mode decides the host (TWO-26604); the
            // hostname plays no part. Local/dev tooling that needs the API on
            // an arbitrary host reads TWO_API_BASE_URL, a server env var,
            // never a wp-admin field (TWO-25386), gated in
            // get_environment_host() alongside the sibling overrides (TWO-40).
            return WC_Twoinc_Helper::get_environment_host('api', $this);
        }

        /**
         * Options for the checkout_env select (TWO-26604): Production and
         * Sandbox, plus Staging on Two's infrastructure or when already
         * stored, so saving the form never resets a stored staging.
         *
         * @return array
         */
        public function get_checkout_env_options()
        {
            $labels = [
                'production' => __('Production', 'twoinc-payment-gateway'),
                'sandbox'    => __('Sandbox', 'twoinc-payment-gateway'),
                'staging'    => __('Staging', 'twoinc-payment-gateway'),
            ];
            $options = [];
            foreach (WC_Twoinc_Helper::get_environment_mode_options($this->get_stored_checkout_env()) as $mode) {
                $options[$mode] = $labels[$mode];
            }
            return $options;
        }

        /**
         * The stored checkout_env, read from the raw settings row, NOT
         * $this->get_option(): this runs inside init_form_fields(), and
         * WC_Settings_API::get_option() on a missing key re-enters
         * get_form_fields() -> init_form_fields(), infinite recursion on any
         * install whose settings blob lacks checkout_env.
         *
         * @return string|null null when nothing is stored
         */
        private function get_stored_checkout_env()
        {
            $saved = get_option($this->get_option_key(), null);
            if (!is_array($saved) || !array_key_exists('checkout_env', $saved)) {
                return null;
            }
            return is_scalar($saved['checkout_env']) ? (string) $saved['checkout_env'] : '';
        }

        /**
         * Refuses an Environment the dropdown does not offer (TWO-26604).
         * WooCommerce keeps the stored value when a field validator throws.
         *
         * @param string $key
         * @param mixed  $value
         *
         * @return string
         * @throws Exception
         */
        public function validate_checkout_env_field($key, $value)
        {
            $stored = $this->get_stored_checkout_env();
            // A post without the field leaves the stored value as it is.
            if ($value === null) {
                return $stored ?? WC_Twoinc_Helper::ENVIRONMENT_MODE_DEFAULT;
            }
            if (!WC_Twoinc_Helper::is_environment_mode_save_allowed($value, $stored)) {
                throw new Exception(__('Select a valid environment.', 'twoinc-payment-gateway'));
            }
            return $value;
        }

        /**
         * Rewrites a stored legacy checkout_env to the canonical set, once
         * (TWO-26604). Self-limiting: writes only when the stored value is
         * not already canonical. A fresh install has no settings row and is
         * left to the field default.
         *
         * @return void
         */
        private function migrate_checkout_env()
        {
            if (!is_array(get_option($this->get_option_key(), null)) || !is_array($this->settings)) {
                return;
            }
            $stored = $this->settings['checkout_env'] ?? null;
            $target = WC_Twoinc_Helper::migrate_environment_mode(
                $stored,
                WC_Twoinc_Helper::was_sniffed_to_staging()
            );
            if ($stored === $target) {
                return;
            }
            $this->settings['checkout_env'] = $target;
            update_option($this->get_option_key(), $this->settings);
        }

        /**
         * @return string
         */
        public function get_merchant_id()
        {
            return $this->get_option('merchant_id') ?? $this->get_option('tillit_merchant_id');
        }

        /**
         * Get enable company search. A legacy `enable_company_name` row is
         * carried over to this key at construction — see
         * migrate_legacy_company_search_key(), which is why there is no
         * fallback read here.
         *
         * Per TWO-25326, this ALSO decides WHERE the one company-search
         * control renders — see WC_Twoinc_Checkout::prepare_twoinc_object(),
         * which derives `window.twoinc.company_search_location` from this
         * same value. This setting is never "on vs off" in the sense of
         * removing the control: the control always exists, this only
         * decides its location. It does gate the address autofill setting —
         * see get_enable_address_lookup().
         *
         * @return string
         */
        public function get_enable_company_search()
        {
            return $this->get_option('enable_company_search');
        }

        /**
         * Autofill is withdrawn from the admin screen when company search in
         * the address entry is off, so a `yes` stored before that switch was
         * turned off must not keep autofilling.
         *
         * @return string
         */
        public function get_enable_address_lookup()
        {
            if ($this->get_enable_company_search() !== 'yes') {
                return 'no';
            }
            return $this->get_option('enable_address_lookup');
        }

        /**
         * The decoded merchant record from Two's API, fetched at most once
         * per PHP request — the memo covers failures too, so a hanging API
         * costs a single capped stall per request instead of one per
         * consumer (TWO-25024). Returns the decoded body, or null when the
         * fetch failed or the plugin is not configured. Consumers own their
         * TTL/degrade semantics; this owns the wire.
         */
        private function fetch_merchant_record(): ?array
        {
            if (self::$merchant_record_fetched) {
                return self::$merchant_record;
            }
            self::$merchant_record_fetched = true;
            self::$merchant_record = null;

            if (!$this->get_option('api_key')) {
                return null;
            }
            $merchant_id = $this->get_merchant_id();
            // Only a verified key save writes the id, so a seeded, cloned or migrated shop, or a save whose verify
            // failed, can hold none or a stale one (TWO-26309): resolve it from the key.
            if (!$merchant_id) {
                $merchant_id = $this->resolve_merchant_id('no merchant id is stored');
                if (!$merchant_id) {
                    return null;
                }
            }

            // Reached from render paths (checkout bootstrap, admin field
            // render, constructor via init_form_fields), so cap well under
            // make_request's 30s default.
            $response = $this->make_request("/v1/merchant/{$merchant_id}", [], 'GET', array(), null, 10);
            if (!is_wp_error($response) && 404 === (int) wp_remote_retrieve_response_code($response)) {
                $resolved = $this->resolve_merchant_id("merchant {$merchant_id} was not found");
                if ($resolved && $resolved !== $merchant_id) {
                    $response = $this->make_request("/v1/merchant/{$resolved}", [], 'GET', array(), null, 10);
                }
            }
            if (
                !is_wp_error($response)
                && !WC_Twoinc_Helper::get_twoinc_error_msg($response)
                && $response
                && !empty($response['body'])
            ) {
                $body = json_decode($response['body'] ?? '', true);
                if (is_array($body)) {
                    self::$merchant_record = $body;
                }
            }
            if (self::$merchant_record === null) {
                self::record_merchant_record_error($response);
            }
            return self::$merchant_record;
        }

        /**
         * The merchant id the stored API key verifies as, which verify_api_key() stores; '' when it cannot be
         * resolved. Logged either way, with why it was needed.
         *
         * @return string
         */
        private function resolve_merchant_id($why)
        {
            $result = $this->verify_api_key(null, 10);
            // A changed id resets the per-request memo; this fetch is still the request's one.
            self::$merchant_record_fetched = true;
            $resolved = is_array($result) && 200 === (int) ($result['code'] ?? 0) && isset($result['body']['id']) && is_scalar($result['body']['id'])
                ? (string) $result['body']['id']
                : '';
            if (function_exists('wc_get_logger')) {
                $logger = wc_get_logger();
                if ('' !== $resolved) {
                    $logger->warning(sprintf('Merchant record: %s; the API key resolves to merchant %s, now stored.', $why, $resolved), ['source' => 'twoinc-payment-gateway']);
                } else {
                    $logger->error(sprintf('Merchant record: %s, and the API key could not be resolved to a merchant (%s).', $why, is_array($result) ? ($result['error'] ?? 'HTTP ' . ($result['code'] ?? '?')) : 'not configured'), ['source' => 'twoinc-payment-gateway']);
                }
            }
            return $resolved;
        }

        /**
         * Persist why the last fetch produced no record. The render that has to
         * explain an unresolved term set is rarely the request whose fetch
         * failed, so the cause cannot live in a memo.
         *
         * @param array|WP_Error|null $response make_request()'s return value.
         */
        private static function record_merchant_record_error($response): void
        {
            $code = (is_array($response) && isset($response['response']['code']))
                ? (int) $response['response']['code']
                : null;
            if (!$response || is_wp_error($response)) {
                $status = 'unreachable';
            } elseif ($code === 401 || $code === 403) {
                $status = 'invalid_key';
            } elseif ($code === 429) {
                $status = 'rate_limited';
            } elseif ($code !== null && $code >= 500) {
                $status = 'service_error';
            } elseif ($code !== null && $code !== 200) {
                $status = 'error';
            } else {
                $status = 'malformed_response';
            }
            update_option(
                WC_Twoinc_Brand::prefixed_name('merchant_record_last_error'),
                ['status' => $status, 'code' => $code, 'at' => time()],
                false
            );
        }

        /**
         * Reset the per-request merchant-record memo. Production reaches
         * this only via invalidate_merchant_record_caches() (merchant
         * identity change, deactivation cleanup); it is public so the unit
         * harness can simulate request boundaries.
         */
        public static function reset_merchant_record_memo(): void
        {
            self::$merchant_record = null;
            self::$merchant_record_fetched = false;
        }

        /**
         * One merchant-record fetch writes every cached derivative; a failed fetch writes nothing.
         * Two epoch clocks: `merchant_record_checked_on` = last fully stored record, written
         * after the stores; `merchant_record_attempted_on` = last attempt by any entry point,
         * written before the wire call and the read path's only throttle (in-flight or failed).
         * $force (cron, button, identity save) ignores both clocks but reuses this request's own fetch.
         */
        public function refresh_merchant_record_caches(bool $force = false): bool
        {
            // No merchant id is resolved from the key by the fetch (TWO-26309).
            if (!$this->get_option('api_key')) {
                return false;
            }

            $checked_option = WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on');
            $attempted_option = WC_Twoinc_Brand::prefixed_name('merchant_record_attempted_on');
            if ($force) {
                if (self::$merchant_record === null) {
                    self::reset_merchant_record_memo();
                }
                update_option($attempted_option, time(), false);
            } else {
                if ((int) get_option($checked_option) + self::MERCHANT_RECORD_TTL > time()) {
                    return true;
                }
                if ((int) get_option($attempted_option) + self::MERCHANT_RECORD_ATTEMPT_INTERVAL > time()) {
                    return false;
                }
                update_option($attempted_option, time(), false);
            }

            $record = $this->fetch_merchant_record();
            if (!is_array($record)) {
                return false;
            }
            self::store_merchant_due_in_days($record);
            self::store_merchant_available_terms($record);
            self::store_platform_minimum_order($record);
            self::store_supported_buyer_countries($record);
            self::store_merchant_surcharge_limit($record);
            self::store_merchant_country($record);
            update_option($checked_option, time(), false);
            delete_option(WC_Twoinc_Brand::prefixed_name('merchant_record_last_error'));
            $this->seed_default_term_selection();

            return true;
        }

        /** Whether a settings row holds a term selection: a non-empty list of terms, or a custom term. */
        private static function has_term_selection($row): bool
        {
            if (!is_array($row)) {
                return false;
            }
            $days = $row['payment_terms_days'] ?? null;
            if (is_array($days) && array_filter(array_map('intval', $days)) !== []) {
                return true;
            }
            return trim((string) ($row['payment_terms_custom_days'] ?? '')) !== '';
        }

        /**
         * A shop that never saved a term selection offers the merchant
         * account's own default term (TWO-27109). Such a shop's orders were
         * booked on that term without a term block; an empty offered set now
         * refuses the order, so the term it already used is ticked instead.
         *
         * Runs at construction (the upgrade step) and after each merchant
         * record read, on the cached record only. A selection the merchant
         * saved is never touched. The settings form refuses an empty one, so
         * an empty or blank stored value is not a choice: a first save made
         * before the record was read stores [], and a stored blank can come
         * from WooCommerce's own read of the unset field. When the default is
         * not among the terms Two offers, nothing is ticked, the shop's
         * orders are refused, and the log says why once per change.
         *
         * @return void
         */
        public function seed_default_term_selection(): void
        {
            if (self::has_term_selection(get_option($this->get_option_key(), null))) {
                return;
            }
            if (!get_option(WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on'))) {
                return;
            }
            $stored_default = get_option(WC_Twoinc_Brand::prefixed_name('merchant_due_in_days'), null);
            if ($stored_default === null) {
                // The upgrade drops a default earlier versions made up. The record is read again
                // in the background, never in this request (it may be a buyer's), and that read
                // seeds the selection; a record with no default stores 0, so this does not repeat.
                $hook = self::merchant_record_refresh_hook();
                $attempted = (int) get_option(WC_Twoinc_Brand::prefixed_name('merchant_record_attempted_on'));
                // With no key the read cannot run (refresh_merchant_record_caches), so it is not queued.
                if (
                    function_exists('as_enqueue_async_action')
                    && trim((string) $this->get_option('api_key')) !== ''
                    && $attempted + self::MERCHANT_RECORD_ATTEMPT_INTERVAL <= time()
                    && !as_has_scheduled_action($hook)
                ) {
                    as_enqueue_async_action($hook, [], '', true);
                }
                return;
            }
            $default = (int) $stored_default;
            $offered = json_decode((string) get_option(WC_Twoinc_Brand::prefixed_name('merchant_available_terms')), true);
            $offered = is_array($offered) ? array_map('intval', $offered) : [];
            if ($default > 0 && in_array($default, $offered, true)) {
                // Re-read uncached just before writing, so a save made meanwhile is neither undone nor overridden.
                if (function_exists('wp_cache_delete')) {
                    wp_cache_delete('alloptions', 'options');
                    wp_cache_delete($this->get_option_key(), 'options');
                }
                $row = get_option($this->get_option_key(), null);
                if (self::has_term_selection($row)) {
                    return;
                }
                $row = is_array($row) ? $row : [];
                $row['payment_terms_days'] = [$default];
                update_option($this->get_option_key(), $row);
                if (is_array($this->settings)) {
                    $this->settings['payment_terms_days'] = [$default];
                }
                delete_option(WC_Twoinc_Brand::prefixed_name('term_seed_skipped'));
                return;
            }
            $state = $default . '|' . implode(',', $offered);
            if (get_option(WC_Twoinc_Brand::prefixed_name('term_seed_skipped')) === $state) {
                return;
            }
            update_option(WC_Twoinc_Brand::prefixed_name('term_seed_skipped'), $state, false);
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->warning(
                    sprintf(
                        'No payment term is ticked and the account default term (%s) is not one %s offers (%s), so none was ticked: orders are refused until a term is ticked under Payment terms.',
                        $default > 0 ? $default . ' days' : 'none',
                        WC_Twoinc_Brand::get('product_name'),
                        $offered === [] ? 'none' : implode(', ', $offered)
                    ),
                    ['source' => 'twoinc-payment-gateway']
                );
            }
        }

        /** Brand-prefixed like the FX hook, and read late for the same reason. */
        public static function merchant_record_refresh_hook(): string
        {
            return WC_Twoinc_Brand::prefixed_name('merchant_record_refresh');
        }

        /** Re-anchors a DST-drifted event; judged against the resolved anchor, since a skipped midnight resolves to 01:00. */
        public static function schedule_merchant_record_refresh(): void
        {
            $hook = self::merchant_record_refresh_hook();
            $target = (new DateTime('tomorrow midnight', wp_timezone()))->getTimestamp();
            $next = wp_next_scheduled($hook);
            if ($next) {
                if (self::is_on_refresh_anchor((int) $next, $target)) {
                    return;
                }
                wp_clear_scheduled_hook($hook);
            }
            wp_schedule_event($target, 'daily', $hook);
        }

        /** Whole days apart is still on-anchor: the event recurs daily. */
        private static function is_on_refresh_anchor(int $next, int $target): bool
        {
            $drift = abs(($next - $target) % 86400);

            return min($drift, 86400 - $drift) <= self::MERCHANT_RECORD_ANCHOR_TOLERANCE;
        }

        public static function run_scheduled_merchant_record_refresh(): void
        {
            self::get_instance()->refresh_merchant_record_caches(true);
        }

        private static function store_merchant_due_in_days(array $record): void
        {
            // 0 when the record carries none, so the term resolver can tell
            // "unset" from a real day count.
            $due_in_days = !empty($record['due_in_days']) ? (int) $record['due_in_days'] : 0;
            update_option(WC_Twoinc_Brand::prefixed_name('merchant_due_in_days'), $due_in_days, false);
        }

        private static function store_merchant_available_terms(array $record): void
        {
            $terms = $record['available_terms'] ?? null;
            if (!is_array($terms)) {
                // An older backend omitting the field must not blank the term set.
                return;
            }
            // is_numeric: a malformed element must not intval to a phantom "1 day" term.
            $days = array_values(array_unique(array_filter(
                array_map(
                    static function ($t) {
                        return is_numeric($t) ? (int) $t : 0;
                    },
                    $terms
                ),
                static function ($t) {
                    return $t > 0;
                }
            )));
            sort($days);
            update_option(WC_Twoinc_Brand::prefixed_name('merchant_available_terms'), wp_json_encode($days), false);
        }

        private static function store_platform_minimum_order(array $record): void
        {
            $amount = $record['min_order_amount'] ?? null;
            $currency = $record['min_order_currency'] ?? null;
            $basis = $record['min_order_basis'] ?? null;
            $minimum = null;
            // No minimum omits all three fields; a partial or malformed tuple is treated the same, not guessed at.
            if (
                is_numeric($amount) && (float) $amount > 0
                && is_string($currency) && $currency !== ''
                && in_array($basis, ['net', 'gross'], true)
            ) {
                $minimum = [
                    'amount' => (float) $amount,
                    'currency' => strtoupper($currency),
                    'basis' => $basis,
                ];
            }
            update_option(
                WC_Twoinc_Brand::prefixed_name('platform_minimum_order'),
                $minimum ? wp_json_encode($minimum) : '',
                false
            );
        }

        /** The storage step, reachable for a spec that drives the settings notice. */
        public static function expose_store_supported_buyer_countries(array $record): void
        {
            self::store_supported_buyer_countries($record);
        }

        private static function store_supported_buyer_countries(array $record): void
        {
            $countries = null;
            $malformed = false;
            if (array_key_exists('supported_buyer_countries', $record)) {
                $raw = $record['supported_buyer_countries'];
                if (is_array($raw)) {
                    $countries = self::normalize_buyer_country_codes($raw);
                } else {
                    $countries = [];
                    if ($raw !== null) {
                        self::log_buyer_countries_malformed($raw);
                        $malformed = true;
                    }
                }
            }
            // Separate option, read only by the settings notice: the gate's own
            // contract is "[] restricts and matches nothing" either way.
            $marker = WC_Twoinc_Brand::prefixed_name('supported_buyer_countries_malformed');
            if (!empty($malformed)) {
                update_option($marker, '1', false);
            } else {
                delete_option($marker);
            }
            // JSON-encoded so absent, empty and listed all survive the round trip.
            update_option(
                WC_Twoinc_Brand::prefixed_name('supported_buyer_countries'),
                wp_json_encode($countries),
                false
            );
        }

        private static function store_merchant_surcharge_limit(array $record): void
        {
            $amount = $record['surcharge_limit_amount'] ?? null;
            $currency = $record['surcharge_limit_currency'] ?? null;
            $limit = null;
            if (
                is_numeric($amount) && (float) $amount > 0
                && is_string($currency) && $currency !== ''
            ) {
                $limit = [
                    // 2dp at write: the label shows "Max 25.56" for 25.555, so 25.56 must be enterable.
                    'amount' => round((float) $amount, 2),
                    'currency' => strtoupper($currency),
                ];
            }
            // A record without the fields means "no limit" — cached too.
            update_option(
                WC_Twoinc_Brand::prefixed_name('merchant_surcharge_limit'),
                $limit ? wp_json_encode($limit) : '',
                false
            );
        }

        private static function store_merchant_country(array $record): void
        {
            $country = is_string($record['country_code'] ?? null) ? strtoupper($record['country_code']) : '';
            update_option(WC_Twoinc_Brand::prefixed_name('merchant_country'), $country, false);
        }

        /**
         * The merchant country the merchant record gave, or '' while it has not been read (no shop fallback), for a
         * decision that must fail closed.
         *
         * @return string
         */
        public static function get_recorded_merchant_country()
        {
            // Read, never fetched: the order paths calling this must not add a request of their own.
            return strtoupper((string) get_option(WC_Twoinc_Brand::prefixed_name('merchant_country'), ''));
        }

        /** The stored mapping's shape (TWO-26153): 2 keys it by row, migrate_tax_code_map_to_rows() moves older ones. */
        private const TAX_CODE_MAP_VERSION = 2;

        /** @var array<string, array<string, string>> zero_tax_rates() by tax class, for this request */
        private static $zero_tax_rates = [];

        /**
         * The merchant's tax code mapping by row (TWO-26153): `<class>|exempt`, `<class>|none` and `rate:<tax_rate_id>`,
         * with the standard class as `standard`. See WC_Twoinc_Helper::apply_tax_codes().
         *
         * @return array<string, string>
         */
        public static function get_tax_code_map()
        {
            $map = self::read_tax_code_map();
            if (null === $map) {
                // Once per request: every order build and checkout render reads it.
                if (!self::$tax_code_map_unreadable_logged && function_exists('wc_get_logger')) {
                    self::$tax_code_map_unreadable_logged = true;
                    wc_get_logger()->error(
                        'The stored tax code mapping (tax_code_map) is not one the settings form writes; re-save "Tax codes for 0% lines" in the plugin settings, or use "Clear saved tax codes" if the rows are not shown.',
                        ['source' => 'twoinc-payment-gateway']
                    );
                }
                throw new Exception('The stored tax code mapping is unreadable; re-save it in the plugin settings, or clear it');
            }
            return $map;
        }

        /** @var bool */
        private static $tax_code_map_unreadable_logged = false;

        /**
         * The stored mapping, or null when it is not one the settings form writes (TWO-26309): a value that is not a
         * list of codes by row. Nothing stored is an empty mapping.
         *
         * @return array<string, string>|null
         */
        public static function read_tax_code_map()
        {
            $map = self::get_instance()->get_option('tax_code_map');
            if (null === $map || false === $map || '' === $map) {
                return [];
            }
            if (!is_array($map)) {
                return null;
            }
            foreach ($map as $code) {
                if (!is_string($code)) {
                    return null;
                }
            }
            return array_filter($map, static function ($code) {
                return '' !== $code;
            });
        }

        /** A tax class's row for a buyer in another EU country with a VAT number (step 1). */
        public static function tax_code_exempt_key($tax_class)
        {
            return $tax_class . '|exempt';
        }

        /** A tax class's row for an address none of its rates covers (step 3). */
        public static function tax_code_no_rule_key($tax_class)
        {
            return $tax_class . '|none';
        }

        /** A 0% tax rate's row (step 2). A rate belongs to one tax class, so its id alone names it. */
        public static function tax_code_rate_key($rate_id)
        {
            return 'rate:' . $rate_id;
        }

        /**
         * A tax class's 0% rates, in the order WooCommerce lists them, labelled as its tax settings describe them.
         *
         * @param string $tax_class the mapping key, the standard class as `standard`
         *
         * @return array<string, string> label by tax rate id
         */
        public static function zero_tax_rates($tax_class)
        {
            // WooCommerce reads the whole rate locations table for each class, so once per class per request.
            if (isset(self::$zero_tax_rates[$tax_class])) {
                return self::$zero_tax_rates[$tax_class];
            }
            if (!class_exists('WC_Tax') || !method_exists('WC_Tax', 'get_rates_for_tax_class')) {
                return [];
            }
            $rates = [];
            foreach ((array) WC_Tax::get_rates_for_tax_class('standard' === $tax_class ? '' : $tax_class) as $rate) {
                $rate = (object) $rate;
                if (isset($rate->tax_rate_id) && 0.0 === (float) ($rate->tax_rate ?? 0)) {
                    $rates[(string) $rate->tax_rate_id] = self::tax_rate_label($rate);
                }
            }
            return self::$zero_tax_rates[$tax_class] = $rates;
        }

        /** Forget the memoised 0% rates. Hooked to WooCommerce's tax rate added, updated and deleted actions. */
        public static function reset_zero_tax_rates_memo()
        {
            self::$zero_tax_rates = [];
        }

        /**
         * A tax rate as WooCommerce's tax rate table shows it: country (`*` for any), state, postcodes, cities, rate
         * and, in brackets, its name. For example "ES 35*;38* 0% (IVA 0%)".
         *
         * @return string
         */
        private static function tax_rate_label($rate)
        {
            $parts = [trim((string) ($rate->tax_rate_country ?? '')) ?: '*'];
            if (trim((string) ($rate->tax_rate_state ?? '')) !== '') {
                $parts[] = trim((string) $rate->tax_rate_state);
            }
            foreach (['postcode', 'city'] as $location) {
                if (!empty($rate->$location) && is_array($rate->$location)) {
                    $parts[] = implode(';', $rate->$location);
                }
            }
            $parts[] = rtrim(rtrim(number_format((float) ($rate->tax_rate ?? 0), 4, '.', ''), '0'), '.') . '%';
            $name = trim((string) ($rate->tax_rate_name ?? ''));
            return implode(' ', $parts) . ($name !== '' ? ' (' . $name . ')' : '');
        }

        /**
         * The codes Two lists for a country, from `GET /v1/tax_codes/<country>` (TWO-24877), with whether a code is
         * mandatory on a 0% line there (TWO-26153), cached a day. A country with no code registry (400
         * COUNTRY_NOT_SUPPORTED) is an answer, cached the same way: no codes, not mandatory. A failed fetch serves the
         * last answer for the country, whatever its age; an entry cached without the metadata counts as none. Fetches
         * for one country are at least TAX_CODE_RETRY_FLOOR apart. Admin only.
         *
         * @param string     $country alpha-2, the tax code section's merchant country
         * @param array|null $meta    set to ['mandatory' => bool, 'http' => the failed fetch's status, 0 when none]
         * @return array|null the usable entries; null when there is no answer
         */
        public function get_tax_codes($country, &$meta = null)
        {
            $meta = ['mandatory' => false, 'http' => 0];
            $country = strtoupper((string) $country);
            if (1 !== preg_match('/^[A-Z]{2}$/', $country)) {
                return null;
            }
            $option = WC_Twoinc_Brand::prefixed_name('tax_codes');
            $cached = get_option($option);
            $held = is_array($cached) && ($cached['country'] ?? null) === $country && is_array($cached['codes'] ?? null)
                && isset($cached['fetched_at']) && is_array($cached['metadata'] ?? null);
            if ($held) {
                $meta['mandatory'] = !empty($cached['metadata']['mandatory']);
                if ((int) $cached['fetched_at'] + self::TAX_CODES_TTL > time()) {
                    return $cached['codes'];
                }
            }
            // Stamped "<country>:<time>" before the call and honoured only for that country, so a changed country is
            // asked at once. The list is written only on an answer, so a failed fetch keeps the last one.
            $tried_option = WC_Twoinc_Brand::prefixed_name('tax_codes_tried');
            $tried = explode(':', (string) get_option($tried_option, ''), 2);
            if (2 === count($tried) && $tried[0] === $country && (int) $tried[1] + self::TAX_CODE_RETRY_FLOOR > time()) {
                return $held ? $cached['codes'] : null;
            }
            update_option($tried_option, $country . ':' . time(), false);
            $response = $this->make_request('/v1/tax_codes/' . rawurlencode($country), [], 'GET', [], null, 10);
            $status = is_array($response) ? (int) ($response['response']['code'] ?? 0) : 0;
            $body = is_array($response) ? json_decode((string) ($response['body'] ?? ''), true) : null;
            $codes = null;
            $mandatory = false;
            if (200 === $status && is_array($body) && is_array($body['data'] ?? null)) {
                $codes = self::usable_tax_codes($body['data']);
                $mandatory = WC_Twoinc_Tax_Code_Section::is_mandatory_at_zero($body['metadata'] ?? null);
            } elseif (400 === $status && is_array($body) && 'COUNTRY_NOT_SUPPORTED' === ($body['error_code'] ?? null)) {
                $codes = [];
            }
            if (null !== $codes) {
                update_option($option, ['country' => $country, 'codes' => $codes, 'fetched_at' => time(), 'metadata' => ['mandatory' => $mandatory]], false);
                $meta['mandatory'] = $mandatory;
                return $codes;
            }
            if ($held) {
                return $cached['codes'];
            }
            self::log_tax_code_section(sprintf('GET /v1/tax_codes/%s failed (HTTP %d); the tax code section shows a notice', $country, $status));
            $meta['http'] = $status;
            return null;
        }

        /**
         * The listed codes a mapping can hold: every code except one that needs a reason the mapping cannot capture
         * (a required exemption reason with no default), so a mapped line can never be refused for a missing reason.
         *
         * @return array
         */
        public static function usable_tax_codes(array $entries)
        {
            return array_values(array_filter($entries, static function ($entry) {
                if (!is_array($entry) || !is_string($entry['code'] ?? null) || '' === $entry['code']) {
                    return false;
                }
                $default_reason = $entry['exemption_reason_code'] ?? null;
                return empty($entry['requires_exemption_reason']) || (null !== $default_reason && '' !== $default_reason);
            }));
        }

        /**
         * The mapping dropdown's options (TWO-26153): the usable codes at rate 0, labelled "CODE - name". Two refuses
         * any other code on a 0% line, and the rate is left out because every offered code is at 0%.
         *
         * @return array<string, string>
         */
        public static function tax_code_options(array $codes)
        {
            $options = [];
            foreach (WC_Twoinc_Tax_Code_Section::zero_rated(self::usable_tax_codes($codes)) as $entry) {
                $name = is_string($entry['display_name'] ?? null) ? trim($entry['display_name']) : '';
                $options[$entry['code']] = $entry['code'] . ('' !== $name ? ' - ' . $name : '');
            }
            return $options;
        }

        /**
         * The merchant behind the stored API key, for the tax code section alone (TWO-26153): the key's verification
         * gives the merchant id and GET /v1/merchant/<id> its country. There is no fallback to the shop's base country.
         * Held a day per key and environment, with a floor of TAX_CODE_RETRY_FLOOR stamped before the calls. Inside the
         * floor, or when the lookup fails, the last profile for this key is served, whatever its age.
         *
         * It never writes the merchant id, the merchant record or the key verdict that checkout uses.
         *
         * @param array|null $failure set to why there is no fresh profile: ['stage', 'category', 'http']
         * @return array{merchant_id: string, country: string}|null null when no profile for this key was ever resolved
         */
        public function get_tax_code_profile(&$failure = null)
        {
            $failure = null;
            $key = (string) $this->get_option('api_key');
            $slot = md5($key . '|' . (string) $this->get_twoinc_checkout_host());
            $option = WC_Twoinc_Brand::prefixed_name('tax_code_profile');
            $stored = get_option($option);
            $blank = ['slot' => $slot, 'merchant_id' => '', 'country' => '', 'fetched_at' => 0, 'tried_at' => 0, 'failure' => null];
            $held = is_array($stored) && ($stored['slot'] ?? null) === $slot ? $stored + $blank : $blank;
            $profile = is_string($held['merchant_id']) && '' !== $held['merchant_id'] && is_string($held['country']) && 1 === preg_match('/^[A-Z]{2}$/', $held['country'])
                ? ['merchant_id' => $held['merchant_id'], 'country' => $held['country']]
                : null;
            if (null !== $profile && (int) $held['fetched_at'] + self::TAX_CODE_PROFILE_TTL > time()) {
                return $profile;
            }
            if ((int) $held['tried_at'] + self::TAX_CODE_RETRY_FLOOR > time()) {
                $failure = is_array($held['failure']) ? $held['failure'] : ['stage' => '', 'category' => 'pending', 'http' => 0];
                return $profile;
            }
            $held['tried_at'] = time();
            update_option($option, $held, false);

            // Passing the key keeps the verification from writing the merchant id checkout uses.
            $verified = '' === $key ? null : $this->verify_api_key($key, 10);
            $code = is_array($verified) ? (int) ($verified['code'] ?? 0) : 0;
            $merchant_id = is_array($verified) && is_scalar($verified['body']['id'] ?? null) ? (string) $verified['body']['id'] : '';
            if (200 !== $code || '' === $merchant_id) {
                $category = is_array($verified) && isset($verified['error']) ? (string) $verified['error'] : 'HTTP ' . $code;
                $failure = ['stage' => 'verify_api_key', 'category' => $category, 'http' => $code];
            } else {
                $response = $this->make_request('/v1/merchant/' . rawurlencode($merchant_id), [], 'GET', [], null, 10);
                $status = is_array($response) ? (int) ($response['response']['code'] ?? 0) : 0;
                $body = is_array($response) ? json_decode((string) ($response['body'] ?? ''), true) : null;
                $country = is_array($body) && is_string($body['country_code'] ?? null) ? strtoupper(trim($body['country_code'])) : '';
                if (200 === $status && 1 === preg_match('/^[A-Z]{2}$/', $country)) {
                    $now = time();
                    update_option($option, ['slot' => $slot, 'merchant_id' => $merchant_id, 'country' => $country, 'fetched_at' => $now, 'tried_at' => $now, 'failure' => null], false);
                    return ['merchant_id' => $merchant_id, 'country' => $country];
                }
                $failure = ['stage' => 'GET /v1/merchant', 'category' => 'HTTP ' . $status, 'http' => $status];
            }
            self::log_tax_code_section(sprintf('merchant lookup failed at %s (%s); the tax code section shows a notice', $failure['stage'], $failure['category']));
            $held['failure'] = $failure;
            update_option($option, $held, false);
            return $profile;
        }

        /**
         * Expire the tax code section's profile and code list (TWO-26153), as "Refresh merchant profile" does, so the
         * next render looks both up afresh. Both are kept, so a lookup that then fails still shows them.
         *
         * @return void
         */
        public static function expire_tax_code_section_caches()
        {
            foreach (['tax_code_profile' => ['fetched_at', 'tried_at'], 'tax_codes' => ['fetched_at']] as $name => $stamps) {
                $option = WC_Twoinc_Brand::prefixed_name($name);
                $stored = get_option($option);
                if (is_array($stored)) {
                    foreach ($stamps as $stamp) {
                        $stored[$stamp] = 0;
                    }
                    if ('tax_code_profile' === $name) {
                        $stored['failure'] = null;
                    }
                    update_option($option, $stored, false);
                }
            }
            delete_option(WC_Twoinc_Brand::prefixed_name('tax_codes_tried'));
        }

        /** One warning per failed lookup: the floors bound it to one per TAX_CODE_RETRY_FLOOR. Never carries the key. */
        private static function log_tax_code_section(string $message): void
        {
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->warning('Tax codes: ' . $message, ['source' => 'twoinc-payment-gateway']);
            }
        }

        /**
         * The facts WC_Twoinc_Tax_Code_Section::state() decides on (TWO-26153). Admin only. The merchant country comes
         * from the section's own profile of the stored API key, never from checkout's record, and render and save use
         * the same one.
         *
         * @param bool $for_save a save asks only whether the rows are shown, and never compares checkout's details
         * @return array WC_Twoinc_Tax_Code_Section::state()
         */
        public function get_tax_code_section_state($for_save = false)
        {
            $facts = [
                'has_key' => '' !== (string) $this->get_option('api_key'),
                'readable' => true,
                'entries' => [],
                'profile' => null,
                'profile_failure' => null,
                'list' => null,
                'list_http' => 0,
                'checkout_id' => '',
                'checkout_country' => '',
            ];
            if (!$facts['has_key']) {
                return WC_Twoinc_Tax_Code_Section::state($facts);
            }
            $map = self::read_tax_code_map();
            $facts['readable'] = null !== $map;
            $facts['entries'] = $map ?? [];
            $failure = null;
            $profile = $this->get_tax_code_profile($failure);
            $facts['profile'] = $profile;
            $facts['profile_failure'] = $failure;
            if (null !== $profile) {
                $meta = null;
                $codes = $this->get_tax_codes($profile['country'], $meta);
                $facts['list'] = null === $codes ? null : ['codes' => $codes, 'mandatory' => $meta['mandatory']];
                $facts['list_http'] = $meta['http'];
                $facts['checkout_id'] = $for_save ? $profile['merchant_id'] : (string) $this->get_option('merchant_id');
                $facts['checkout_country'] = $for_save ? $profile['country'] : self::get_recorded_merchant_country();
            }
            return WC_Twoinc_Tax_Code_Section::state($facts);
        }

        /**
         * The rows of the tax code mapping: the standard class and every tax class the shop defines, by mapping key.
         *
         * @return array<string, string>
         */
        public static function tax_code_map_classes()
        {
            $classes = ['standard' => __('Standard', 'twoinc-payment-gateway')];
            if (class_exists('WC_Tax')) {
                foreach ((array) WC_Tax::get_tax_classes() as $name) {
                    $slug = sanitize_title((string) $name);
                    if ($slug !== '' && !isset($classes[$slug])) {
                        $classes[$slug] = (string) $name;
                    }
                }
            }
            return $classes;
        }

        /**
         * The rows of the tax code mapping (TWO-26153), by tax class: the exempt buyer, each 0% rate of the class,
         * then no rule. Rates above 0% are not listed: they never give a 0% line.
         *
         * @return array<string, array{name: string, rows: array<string, string>}>
         */
        public static function tax_code_map_rows()
        {
            $classes = [];
            foreach (self::tax_code_map_classes() as $slug => $name) {
                $rows = [self::tax_code_exempt_key($slug) => self::tax_code_column_caption('exempt')];
                foreach (self::zero_tax_rates($slug) as $rate_id => $label) {
                    $rows[self::tax_code_rate_key($rate_id)] = $label;
                }
                $rows[self::tax_code_no_rule_key($slug)] = self::tax_code_column_caption('none');
                $classes[$slug] = ['name' => $name, 'rows' => $rows];
            }
            return $classes;
        }

        /**
         * A column of the mapping table: `exempt`, `rates` or `none`.
         *
         * @return string
         */
        private static function tax_code_column_caption(string $column)
        {
            switch ($column) {
                case 'exempt':
                    return __('VAT-registered buyer, other EU state', 'twoinc-payment-gateway');
                case 'rates':
                    return __('Your 0% tax rates', 'twoinc-payment-gateway');
                default:
                    return __('Buyer\'s address does not match a tax rate (no tax charged, e.g. exports)', 'twoinc-payment-gateway');
            }
        }

        /**
         * A country's name as WooCommerce lists it, falling back to its ISO code.
         *
         * @return string
         */
        private static function tax_code_country_name(string $iso)
        {
            $countries = function_exists('WC') && WC() && isset(WC()->countries) && method_exists(WC()->countries, 'get_countries') ? (array) WC()->countries->get_countries() : [];
            return isset($countries[$iso]) && '' !== (string) $countries[$iso] ? html_entity_decode((string) $countries[$iso], ENT_QUOTES, 'UTF-8') : $iso;
        }

        /**
         * Why the section cannot show its rows (E1, E1b, E2), or null when nothing failed.
         *
         * @return string|null
         */
        private static function tax_code_section_error(array $state)
        {
            $brand = WC_Twoinc_Brand::get('product_name');
            $http = $state['http'] > 0 ? (string) $state['http'] : '-';
            if (WC_Twoinc_Tax_Code_Section::VIEW_PROFILE_ERROR === $state['view']) {
                return $state['rejected']
                    /* translators: %1$s is the brand product name (e.g. "Two") */
                    ? sprintf(__('%1$s rejected the stored API key; check "%1$s API key".', 'twoinc-payment-gateway'), $brand)
                    /* translators: %1$s is the brand product name (e.g. "Two"), %2$s an HTTP status or "-" */
                    : sprintf(__('Could not read your merchant details from %1$s (HTTP %2$s); try again in a few minutes.', 'twoinc-payment-gateway'), $brand, $http);
            }
            if (WC_Twoinc_Tax_Code_Section::VIEW_LIST_ERROR === $state['view']) {
                return sprintf(
                    /* translators: %1$s is the brand product name (e.g. "Two"), %2$s a country name, %3$s an HTTP status or "-" */
                    __('Could not check whether %1$s requires tax codes for your country (%2$s, HTTP %3$s); try again in a few minutes.', 'twoinc-payment-gateway'),
                    $brand,
                    self::tax_code_country_name($state['country']),
                    $http
                );
            }
            return null;
        }

        /**
         * Render the "Tax codes for 0% lines" section (WC Settings API custom field `two_tax_code_map`, TWO-24877,
         * TWO-26153) as WC_Twoinc_Tax_Code_Section decides it: nothing while it is hidden, else one full-width block
         * holding its notices and, while Two requires codes for the merchant's country, a table with one row per tax
         * class and the cases as columns.
         *
         * The dropdowns post nothing themselves: the form posts the whole mapping as one JSON field, which admin.js
         * rewrites on every change, so a large rate table cannot run past PHP's max_input_vars and lose rows.
         */
        public function generate_two_tax_code_map_html($key, $data)
        {
            $state = $this->get_tax_code_section_state();
            if (WC_Twoinc_Tax_Code_Section::VIEW_HIDDEN === $state['view']) {
                return '';
            }
            $field_key = $this->get_field_key($key);
            $data = wp_parse_args($data, ['title' => '']);
            $brand = WC_Twoinc_Brand::get('product_name');
            $country = self::tax_code_country_name($state['country']);
            $notices = [];
            $error = self::tax_code_section_error($state);
            if (null !== $error) {
                $notices[] = ['warning', $error];
            }
            $texts = [
                /* translators: %s is the brand product name (e.g. "Two") */
                WC_Twoinc_Tax_Code_Section::NOTICE_UNREADABLE => ['error', sprintf(__('Saved tax codes can\'t be read, so %s is hidden at checkout; clear them to restore it.', 'twoinc-payment-gateway'), $brand)],
                WC_Twoinc_Tax_Code_Section::NOTICE_CHECKOUT_STALE => ['warning', __('Checkout has not picked up your merchant details; press "Refresh merchant profile" under Diagnostics.', 'twoinc-payment-gateway')],
                /* translators: %1$s is the brand product name (e.g. "Two"), %2$s a country name */
                WC_Twoinc_Tax_Code_Section::NOTICE_SAVED_VALID => ['info', sprintf(__('Saved tax codes still apply at checkout, though %1$s does not require them for your country (%2$s).', 'twoinc-payment-gateway'), $brand, $country)],
                /* translators: %1$s is a country name, %2$s the brand product name (e.g. "Two") */
                WC_Twoinc_Tax_Code_Section::NOTICE_SAVED_INVALID => ['warning', sprintf(__('Some saved tax codes are not valid on 0%% lines for your country (%1$s), so %2$s refuses orders that use them.', 'twoinc-payment-gateway'), $country, $brand)],
            ];
            foreach ($state['notices'] as $notice) {
                $notices[] = $texts[$notice];
            }

            ob_start();
            ?>
            <tr valign="top" class="twoinc-tax-code-map-field">
                <?php // Not "forminp": WooCommerce shows that cell as a block, which drops the colspan and squeezes the table into the label column (TWO-27373). ?>
                <td colspan="2" style="padding-left:0;">
                    <h4 class="twoinc-tax-code-title" style="margin:0 0 8px;"><?php echo wp_kses_post($data['title']); ?></h4>
                    <?php foreach ($notices as [$level, $text]) : ?>
                        <div class="notice notice-<?php echo esc_attr($level); ?> inline twoinc-tax-code-notice"><p><?php echo esc_html($text); ?></p></div>
                    <?php endforeach; ?>
                    <?php if (WC_Twoinc_Tax_Code_Section::VIEW_ROWS === $state['view']) : ?>
                        <p class="description"><?php echo esc_html(sprintf(
                            /* translators: %1$s is the brand product name (e.g. "Two"), %2$s a country name */
                            __('%1$s requires a tax code on every 0%% line for your country (%2$s): choose one for each case below. A case left on (none) sends no code, and %1$s refuses the line. Shipping with no tax class of its own takes the code the order\'s other 0%% lines share. Northern Ireland counts as EU for goods only: in a services class\'s EU column, don\'t choose an intra-community services code.', 'twoinc-payment-gateway'),
                            $brand,
                            $country
                        )); ?></p>
                        <?php echo $this->render_tax_code_table($field_key, $state['codes']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside ?>
                    <?php endif; ?>
                    <?php if ($state['clear']) : ?>
                        <p><label><input type="checkbox" name="<?php echo esc_attr($field_key . '_clear'); ?>" value="1" /> <?php esc_html_e('Clear saved tax codes', 'twoinc-payment-gateway'); ?></label></p>
                    <?php endif; ?>
                </td>
            </tr>
            <?php
            return ob_get_clean();
        }

        /**
         * The mapping as a table, one row per tax class: the exempt buyer, the class's 0% rates (each with its own
         * select, labelled as WooCommerce's tax table shows the rate), and no rate. Every select offers (none) and
         * the listed codes at rate 0, plus a stored code that is not one of them, marked, so nothing saved
         * disappears unseen.
         *
         * @return string
         */
        private function render_tax_code_table(string $field_key, array $codes)
        {
            $stored = self::read_tax_code_map() ?? [];
            $options = self::tax_code_options($codes);
            $listed = array_column($codes, 'code');
            $classes = self::tax_code_map_rows();
            $posted = [];
            $longest = 0;
            foreach (array_keys($options) as $code) {
                $longest = max($longest, strlen((string) $code));
            }
            foreach ($classes as $class) {
                foreach (array_keys($class['rows']) as $row) {
                    $posted[$row] = $stored[$row] ?? '';
                    $longest = max($longest, strlen($posted[$row]));
                }
            }
            // Wide enough to show the longest code when closed, as goods and services codes can differ only at the
            // end; the description after the code may clip. The rest is the select's padding and arrow.
            $min_width = 'calc(' . (int) ceil($longest * self::TAX_CODE_SELECT_CH_PER_CHAR) . 'ch + 3em)';
            $select = function (string $row, string $name) use ($stored, $options, $listed, $min_width) {
                $current = $stored[$row] ?? '';
                $row_options = ['' => __('(none)', 'twoinc-payment-gateway')] + $options;
                $marker = '';
                if ('' !== $current && !isset($row_options[$current])) {
                    $marker = in_array($current, $listed, true) ? __('not valid on 0% lines', 'twoinc-payment-gateway') : __('no longer listed', 'twoinc-payment-gateway');
                    $row_options[$current] = $current . ' (' . $marker . ')';
                }
                $marker_id = 'twoinc-tax-code-marker-' . md5($row);
                $html = '<select data-twoinc-tax-code-row="' . esc_attr($row) . '" style="min-width:' . esc_attr($min_width) . ';max-width:100%;" aria-label="' . esc_attr($name) . '"'
                    . ('' !== $marker ? ' aria-describedby="' . esc_attr($marker_id) . '"' : '') . '>';
                foreach ($row_options as $value => $label) {
                    $value = (string) $value;
                    $html .= '<option value="' . esc_attr($value) . '"' . ($value === $current ? ' selected="selected"' : '') . '>' . esc_html($label) . '</option>';
                }
                $html .= '</select>';
                if ('' !== $marker) {
                    $html .= '<div id="' . esc_attr($marker_id) . '" class="twoinc-tax-code-marker" style="color:#996800;font-size:90%;margin-top:2px;">' . esc_html($current . ': ' . $marker) . '</div>';
                }
                return $html;
            };

            $html = '<input type="hidden" class="twoinc-tax-code-map-value" name="' . esc_attr($field_key) . '" value="' . esc_attr((string) wp_json_encode(['rows' => count($posted), 'map' => (object) $posted])) . '" />'
                . '<div style="overflow-x:auto;"><table class="widefat twoinc-tax-code-map" style="width:100%;"><thead><tr>'
                . '<th scope="col">' . esc_html(__('Tax class', 'twoinc-payment-gateway')) . '</th>'
                . '<th scope="col">' . esc_html(self::tax_code_column_caption('exempt')) . '</th>'
                . '<th scope="col">' . esc_html(self::tax_code_column_caption('rates')) . '</th>'
                . '<th scope="col">' . esc_html(self::tax_code_column_caption('none')) . '</th>'
                . '</tr></thead><tbody>';
            foreach ($classes as $slug => $class) {
                $exempt = self::tax_code_exempt_key($slug);
                $none = self::tax_code_no_rule_key($slug);
                $rates = '';
                foreach ($class['rows'] as $row => $label) {
                    if ($row === $exempt || $row === $none) {
                        continue;
                    }
                    $rates .= '<div style="margin-bottom:6px;"><div class="description" style="font-size:90%;">' . esc_html($label) . '</div>'
                        . $select($row, $class['name'] . ': ' . self::tax_code_column_caption('rates') . ': ' . $label) . '</div>';
                }
                if ('' === $rates) {
                    $rates = '<span class="description">' . esc_html(__('No 0% tax rate in this class', 'twoinc-payment-gateway')) . '</span>';
                }
                $html .= '<tr><th scope="row">' . esc_html($class['name']) . '</th>'
                    . '<td>' . $select($exempt, $class['name'] . ': ' . self::tax_code_column_caption('exempt')) . '</td>'
                    . '<td>' . $rates . '</td>'
                    . '<td>' . $select($none, $class['name'] . ': ' . self::tax_code_column_caption('none')) . '</td></tr>';
            }
            return $html . '</tbody></table></div>';
        }

        /**
         * Save the mapping (TWO-26153). "Clear saved tax codes" wins: the mapping becomes empty and every posted row
         * is ignored. Without Clear, the stored mapping is kept unless the section shows its rows: a save without the
         * field, or one from a stale page while the rows are hidden, changes nothing. The field is the JSON the form
         * posts, `{"rows": n, "map": {row: code}}`; one that is unreadable or holds fewer rows than it says arrived
         * cut short, so the save is refused and the stored mapping kept rather than rows deleted. Only rows the shop
         * has now are kept, "(none)" dropped, and a changed row must hold a code offered for 0% lines.
         *
         * @return mixed the mapping to store
         * @throws Exception when the posted mapping arrived incomplete or holds a code not offered for 0% lines
         */
        public function validate_two_tax_code_map_field($key, $value)
        {
            $stored = $this->get_option($key);
            $post = $this->get_post_data();
            if ('1' === (string) ($post[$this->get_field_key($key) . '_clear'] ?? '')) {
                return [];
            }
            if (null === $value) {
                return $stored;
            }
            $posted = is_string($value) ? json_decode(wp_unslash($value), true) : null;
            $complete = is_array($posted) && is_array($posted['map'] ?? null) && is_int($posted['rows'] ?? null)
                && $posted['rows'] === count($posted['map']);
            // Rows count only while the section shows them, so a stale page posting them, whole or cut short, changes
            // nothing and raises nothing.
            $state = $this->get_tax_code_section_state(true);
            if (WC_Twoinc_Tax_Code_Section::VIEW_ROWS !== $state['view']) {
                $error = self::tax_code_section_error($state);
                if (null !== $error && (!$complete || self::posted_tax_code_edits($posted['map'], self::read_tax_code_map() ?? []))) {
                    WC_Admin_Settings::add_error(sprintf(
                        /* translators: %s is why the tax code section could not be read */
                        __('The tax codes for 0%% lines were not saved, and your saved codes are unchanged: %s', 'twoinc-payment-gateway'),
                        $error
                    ));
                }
                return $stored;
            }
            if (!$complete) {
                throw new Exception(__('The tax codes for 0% lines arrived incomplete, so they were not saved and your saved codes are unchanged. Reload the page and try again.', 'twoinc-payment-gateway'));
            }
            $offered = self::tax_code_options($state['codes']);
            $current = self::read_tax_code_map() ?? [];
            $rows = [];
            foreach (self::tax_code_map_rows() as $class) {
                $rows += $class['rows'];
            }
            $map = [];
            foreach ($posted['map'] as $row => $code) {
                $row = (string) $row;
                $code = strtoupper(trim(sanitize_text_field(is_scalar($code) ? (string) $code : '')));
                if (!isset($rows[$row]) || '' === $code) {
                    continue;
                }
                if (($current[$row] ?? null) !== $code && !isset($offered[$code])) {
                    throw new Exception(sprintf(
                        /* translators: %s is a tax code */
                        __('The tax code %s is not offered for 0%% lines, so the tax codes were not saved and your saved codes are unchanged.', 'twoinc-payment-gateway'),
                        $code
                    ));
                }
                $map[$row] = $code;
            }
            return $map;
        }

        /**
         * Whether a posted mapping differs from the stored one, "(none)" counting as no code.
         *
         * @return bool
         */
        private static function posted_tax_code_edits(array $posted, array $current)
        {
            foreach ($posted as $row => $code) {
                $code = strtoupper(trim(is_scalar($code) ? (string) $code : ''));
                if ($code !== ($current[(string) $row] ?? '')) {
                    return true;
                }
            }
            return false;
        }

        /**
         * One-time move of a mapping stored per tax class (TWO-24877) to rows (TWO-26153): each class's code is
         * copied to its exempt row, its no-rule row and every 0% rate it has now, so every line the old mapping
         * covered keeps its code. Rates added later start on (none). Gated on TAX_CODE_MAP_VERSION.
         *
         * @return void
         */
        private function migrate_tax_code_map_to_rows()
        {
            $marker = WC_Twoinc_Brand::prefixed_name('tax_code_map_version');
            if ((int) get_option($marker, 0) >= self::TAX_CODE_MAP_VERSION) {
                return;
            }
            // Retry on a later load rather than burning the marker before WooCommerce's tax tables can be read.
            if (!class_exists('WC_Tax')) {
                return;
            }
            $stored = is_array($this->settings) && is_array($this->settings['tax_code_map'] ?? null) ? $this->settings['tax_code_map'] : null;
            if (null !== $stored) {
                $rows = self::fan_out_tax_code_map($stored);
                if ($rows !== $stored) {
                    $this->settings['tax_code_map'] = $rows;
                    update_option($this->get_option_key(), $this->settings);
                }
            }
            update_option($marker, (string) self::TAX_CODE_MAP_VERSION);
        }

        /**
         * A mapping with every per-class entry fanned out to that class's rows. Entries already keyed by row are kept,
         * and win over a fanned-out code for the same row.
         *
         * @return array<string, string>
         */
        public static function fan_out_tax_code_map(array $map)
        {
            $rows = [];
            $classes = [];
            foreach ($map as $key => $code) {
                if (!is_string($code) || '' === $code) {
                    continue;
                }
                $key = (string) $key;
                if (false !== strpos($key, '|') || 0 === strpos($key, 'rate:')) {
                    $rows[$key] = $code;
                } else {
                    $classes[$key] = $code;
                }
            }
            foreach ($classes as $class => $code) {
                $fan = [self::tax_code_exempt_key($class), self::tax_code_no_rule_key($class)];
                foreach (array_keys(self::zero_tax_rates($class)) as $rate_id) {
                    $fan[] = self::tax_code_rate_key($rate_id);
                }
                foreach ($fan as $row) {
                    $rows[$row] = $rows[$row] ?? $code;
                }
            }
            return $rows;
        }

        /** Display copy only: 14 stands in for a merchant with no default. */
        public function get_merchant_due_in_days()
        {
            return $this->get_merchant_default_term() ?? 14;
        }

        public function get_merchant_default_term(): ?int
        {
            $this->refresh_merchant_record_caches();
            $due_in_days = (int) get_option(WC_Twoinc_Brand::prefixed_name('merchant_due_in_days'));

            return $due_in_days > 0 ? $due_in_days : null;
        }

        /**
         * The platform's minimum order value for this merchant, resolved
         * from the Two API (min_order_amount/min_order_currency/
         * min_order_basis on the merchant record - the funding-partner
         * default with merchant override, the same value the API
         * enforces at order create/intent), as
         * ['amount', 'currency', 'basis'] or null when none is configured.
         *
         * The no-minimum outcome is cached too — the common case must not
         * cost an API call per checkout render. A failed refresh keeps the
         * last-known minimum instead of resolving to none.
         *
         * @return array|null
         */
        public function get_platform_minimum_order()
        {
            if (!$this->get_merchant_id() || !$this->get_option('api_key')) {
                return null;
            }
            $this->refresh_merchant_record_caches();

            $cached = get_option(WC_Twoinc_Brand::prefixed_name('platform_minimum_order'));
            if (!$cached) {
                return null;
            }
            $minimum = json_decode((string) $cached, true);
            if (!is_array($minimum) || !isset($minimum['amount'], $minimum['currency'], $minimum['basis'])) {
                return null;
            }
            // JSON round-trip turns whole floats into ints — re-cast for callers.
            $minimum['amount'] = (float) $minimum['amount'];

            return $minimum;
        }

        /**
         * The merchant's buyer-country allowlist as uppercase ISO-3166-1
         * alpha-2 codes, or null when the merchant record carries no
         * allowlist field at all — every buyer country is then allowed
         * (TWO-40). An empty array is a restriction no country satisfies.
         *
         * Outcomes turn on the field's PRESENCE, not its truthiness: a
         * record without it predates the API's own enforcement, so the
         * plugin must not restrict.
         *
         * A missing or unparseable cache entry resolves to unrestricted; a
         * failed refresh keeps the last-known allowlist instead.
         *
         * @return array|null
         */
        public function get_supported_buyer_countries()
        {
            if (!$this->get_merchant_id() || !$this->get_option('api_key')) {
                return null;
            }
            $this->refresh_merchant_record_caches();

            $cached = get_option(WC_Twoinc_Brand::prefixed_name('supported_buyer_countries'));
            if ($cached === false || $cached === '') {
                return null;
            }
            $decoded = json_decode((string) $cached, true);
            return is_array($decoded) ? self::normalize_buyer_country_codes($decoded) : null;
        }

        /**
         * Is this buyer country one the merchant may sell to? True whenever
         * no allowlist is configured; a restricted merchant with no
         * resolvable buyer country withholds rather than guesses (TWO-40).
         */
        public function is_buyer_country_supported(string $buyer_country): bool
        {
            $allowlist = $this->get_supported_buyer_countries();
            if ($allowlist === null) {
                return true;
            }
            $code = strtoupper(trim($buyer_country));
            return $code !== '' && in_array($code, $allowlist, true);
        }

        /**
         * A submission the buyer-country allowlist refused. Withholding is
         * silent to the merchant and the buyer copy is deliberately generic,
         * so this line carries the reason.
         */
        public function log_buyer_country_rejection(string $context, string $buyer_country): void
        {
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->warning(
                    sprintf(
                        'Buyer country %s is not supported at %s (merchant %s, supported buyer countries %s)',
                        $buyer_country !== '' ? strtoupper(trim($buyer_country)) : 'unresolved',
                        $context,
                        (string) $this->get_merchant_id(),
                        $this->describe_buyer_country_allowlist()
                    ),
                    ['source' => 'twoinc-payment-gateway']
                );
            }
        }

        /**
         * The allowlist as the rejection logs name it (TWO-40).
         */
        private function describe_buyer_country_allowlist(): string
        {
            $allowlist = $this->get_supported_buyer_countries();
            if ($allowlist === null) {
                return 'any';
            }
            return $allowlist ? implode(',', $allowlist) : 'none';
        }

        /**
         * The two-letter codes in a raw allowlist; empty when none is usable.
         *
         * @param array $raw
         *
         * @return array
         */
        private static function normalize_buyer_country_codes(array $raw): array
        {
            $codes = [];
            foreach ($raw as $code) {
                if (is_string($code) && strlen(trim($code)) === 2) {
                    $codes[] = strtoupper(trim($code));
                }
            }
            return array_values(array_unique($codes));
        }

        /**
         * Named apart from an empty allowlist: this one is a contract break,
         * not the merchant's answer.
         *
         * @param mixed $raw
         */
        private static function log_buyer_countries_malformed($raw): void
        {
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->warning(
                    sprintf(
                        'Merchant record supported_buyer_countries is a %s, not a list — no buyer country is supported',
                        gettype($raw)
                    ),
                    ['source' => 'twoinc-payment-gateway']
                );
            }
        }

        /**
         * The buyer country the merchant allowlist is judged on: billing,
         * falling back to shipping, empty string when neither is set (TWO-40).
         */
        private static function resolve_buyer_country(): string
        {
            $customer = WC()->customer;
            if (!$customer) {
                return '';
            }
            $billing = strtoupper(trim((string) $customer->get_billing_country()));
            return $billing !== '' ? $billing : strtoupper(trim((string) $customer->get_shipping_country()));
        }

        /**
         * The merchant's fixed-fee surcharge cap from the merchant record
         * (surcharge_limit_amount/_currency — the funding partner's upper
         * bound on what a merchant may pass on per order, TWO-24950), as
         * ['amount', 'currency'] or null when none is configured
         * (TWO-24954).
         *
         * @return array|null
         */
        public function get_merchant_surcharge_limit()
        {
            $this->refresh_merchant_record_caches();

            $cached = get_option(WC_Twoinc_Brand::prefixed_name('merchant_surcharge_limit'));
            if (!$cached) {
                return null;
            }
            $limit = json_decode((string) $cached, true);
            if (!is_array($limit) || !isset($limit['amount'], $limit['currency'])) {
                return null;
            }
            // JSON round-trip turns whole floats into ints — re-cast so the
            // shape is stable for callers regardless of cache state.
            return [
                'amount' => round((float) $limit['amount'], 2),
                'currency' => (string) $limit['currency'],
            ];
        }

        /**
         * Human-readable "EUR 25" / "EUR 25.5" label for a surcharge cap
         * (['amount', 'currency']) — the single formatting shared by the
         * grid help text and the save-validation error, so the claimed and
         * the enforced maximum can never drift apart.
         */
        private function format_surcharge_limit_label(array $limit): string
        {
            return $limit['currency'] . ' '
                . rtrim(rtrim(number_format((float) $limit['amount'], 2, '.', ''), '0'), '.');
        }

        /**
         * The merchant's offerable payment terms (net days, ascending) from the merchant record's
         * `available_terms`, the authoritative set the admin narrows from (TWO-24812). Empty
         * leaves nothing to offer, and an order is refused at create (TWO-27109). A cache read, except on a cold or >24h clock,
         * where one request pays one 10s-capped fetch; a failed fetch leaves that clock unmoved,
         * so one request every 60s pays it again until one succeeds.
         *
         * @return int[]
         */
        public function get_merchant_available_terms(): array
        {
            $this->refresh_merchant_record_caches();

            $cached = get_option(WC_Twoinc_Brand::prefixed_name('merchant_available_terms'));
            if (!$cached) {
                return [];
            }
            $terms = json_decode((string) $cached, true);
            if (!is_array($terms)) {
                return [];
            }
            $days = [];
            foreach ($terms as $key => $value) {
                // Refused whole, not part-trusted: the gate reads any survivor of a corrupted row as resolved.
                if (!is_int($key) || !is_numeric($value) || (int) $value <= 0) {
                    return [];
                }
                $days[] = (int) $value;
            }
            return $days;
        }

        /**
         * Why the offerable term set is what it is, for the admin surfaces that
         * have to explain it. `state` is
         * one of 'resolved', 'fetch_failed' (`reason`/`code` name the failure),
         * 'none_offered' (a successful read of an account offering nothing),
         * 'not_reported' (a successful read carrying no term list at all),
         * 'never_fetched', 'not_configured'.
         *
         * `reason`/`code` carry the recorded failure whatever the state, so a
         * set served from cache while refreshes keep failing can say why it is
         * stale rather than reading as current. `stale` is true when
         * a failure is on record, or the figures are older than the refresh
         * window they should have been replaced within.
         *
         * @return array{state: string, reason: string|null, code: int|null, checked_on: int,
         *     attempted_on: int, count: int, stale: bool, refresh_failed: bool} `attempted_on` is
         *     the last fetch attempt, success or not, and is read only for an unresolved set.
         */
        public function get_merchant_terms_state(): array
        {
            $terms = $this->get_merchant_available_terms();
            $checked_on = (int) get_option(WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on'));
            // A successful refresh deletes this row and moves the clock above,
            // so its presence beside a resolved set means the figures on screen
            // are the last known good and the newest attempt failed.
            $error = get_option(WC_Twoinc_Brand::prefixed_name('merchant_record_last_error'));
            $recorded_failure = is_array($error) && isset($error['status']);
            $state = [
                'state' => 'resolved',
                'reason' => $recorded_failure ? (string) $error['status'] : null,
                'code' => $recorded_failure && isset($error['code']) ? $error['code'] : null,
                'checked_on' => $checked_on,
                'attempted_on' => 0,
                'count' => count($terms),
                // Age half is refresh_merchant_record_caches()'s own freshness
                // test, negated; the recorded failure is an additional reason,
                // and one that clock cannot see.
                'stale' => $recorded_failure || !($checked_on + self::MERCHANT_RECORD_TTL > time()),
                // Separate from `reason`, which not_configured nulls to keep the
                // withhold log line's shape: the display still has to say which
                // of the two staleness causes it is looking at.
                'refresh_failed' => $recorded_failure,
            ];

            if ($state['count'] > 0) {
                return $state;
            }
            // Read only for an unresolved set: the admin notice is its only
            // consumer, and a checkout render never reaches here.
            $state['attempted_on'] = (int) get_option(
                WC_Twoinc_Brand::prefixed_name('merchant_record_attempted_on')
            );
            if ($recorded_failure && isset($error['at'])) {
                $state['attempted_on'] = max($state['attempted_on'], (int) $error['at']);
            }
            if (!$this->get_option('api_key')) {
                $state['state'] = 'not_configured';
                $state['reason'] = null;
                $state['code'] = null;
                return $state;
            }
            if ($recorded_failure) {
                $state['state'] = 'fetch_failed';
                return $state;
            }
            if ($checked_on > 0) {
                // A stored "[]" is an account that offers nothing; no row at all
                // means the record carried no term field to store.
                $row = get_option(WC_Twoinc_Brand::prefixed_name('merchant_available_terms'));
                $state['state'] = ($row === false || $row === '') ? 'not_reported' : 'none_offered';
                return $state;
            }
            $state['state'] = 'never_fetched';

            return $state;
        }

        /**
         * Merchant-facing explanation of an unresolved term set: the cause, the
         * consequence, and when the terms were last read. '' when resolved.
         */
        public function get_merchant_terms_notice(): string
        {
            $state = $this->get_merchant_terms_state();
            if ($state['state'] === 'resolved') {
                return '';
            }
            $product_name = WC_Twoinc_Brand::get('product_name');
            $sentences = [
                self::describe_merchant_terms_cause($state, $product_name),
                sprintf(
                    /* translators: %s is the brand product name (e.g. "Two") */
                    __('The %s payment method stays available; buyers are offered no payment term to choose from until one can be read.', 'twoinc-payment-gateway'),
                    $product_name
                ),
                $state['checked_on'] > 0
                    ? sprintf(
                        /* translators: %s is a date and time in the site's own format */
                        __('Payment terms were last read successfully on %s.', 'twoinc-payment-gateway'),
                        self::format_merchant_record_timestamp($state['checked_on'])
                    )
                    : __('Payment terms have never been read successfully on this site.', 'twoinc-payment-gateway'),
            ];
            // A cause with no time and no field to check leaves the
            // merchant with nothing to do next.
            if ($state['attempted_on'] > 0) {
                $sentences[] = sprintf(
                    /* translators: %s is a date and time in the site's own format */
                    __('The last attempt was on %s.', 'twoinc-payment-gateway'),
                    self::format_merchant_record_timestamp($state['attempted_on'])
                );
            } elseif ($state['checked_on'] === 0) {
                // Only when nothing has ever been read: an install upgraded
                // before the attempt stamp existed has a read to report above.
                $sentences[] = __('No attempt has been made yet.', 'twoinc-payment-gateway');
            }
            // Only where the read itself failed: a successful read of an
            // account offering nothing is not a credentials problem.
            if (in_array($state['state'], ['fetch_failed', 'never_fetched', 'not_configured'], true)) {
                $sentences[] = sprintf(
                    /* translators: %s is the brand product name (e.g. "Two") */
                    __('Check the "%s API key" and "Environment" settings.', 'twoinc-payment-gateway'),
                    $product_name
                );
            }
            // Nothing to retry without a key saved.
            if (in_array($state['state'], ['fetch_failed', 'never_fetched'], true)) {
                $sentences[] = __('The plugin retries by itself; "Refresh merchant profile" under Diagnostics retries now.', 'twoinc-payment-gateway');
            }

            return implode(' ', $sentences);
        }

        /** One sentence naming the cause, with the HTTP status where the API gave one. */
        private static function describe_merchant_terms_cause(array $state, string $product_name): string
        {
            switch ($state['state']) {
                case 'not_configured':
                    /* translators: %s is the brand product name (e.g. "Two") */
                    return sprintf(__('No API key is saved, so your payment terms cannot be read from %s.', 'twoinc-payment-gateway'), $product_name);
                case 'none_offered':
                    /* translators: %s is the brand product name (e.g. "Two") */
                    return sprintf(__('Your %s account currently offers no payment terms.', 'twoinc-payment-gateway'), $product_name);
                case 'not_reported':
                    /* translators: %s is the brand product name (e.g. "Two") */
                    return sprintf(__('Your %s account returned no list of payment terms.', 'twoinc-payment-gateway'), $product_name);
                case 'never_fetched':
                    /* translators: %s is the brand product name (e.g. "Two") */
                    return sprintf(__('Your payment terms have not been read from %s yet.', 'twoinc-payment-gateway'), $product_name);
            }
            $code = (int) $state['code'];
            switch ($state['reason']) {
                case 'unreachable':
                    /* translators: %s is the brand product name (e.g. "Two") */
                    return sprintf(__('Your payment terms could not be read: %s could not be reached (network failure or timeout).', 'twoinc-payment-gateway'), $product_name);
                case 'invalid_key':
                    /* translators: %1$s is the brand product name (e.g. "Two"), %2$d an HTTP status code */
                    return sprintf(__('Your payment terms could not be read: %1$s rejected the saved API key (HTTP %2$d).', 'twoinc-payment-gateway'), $product_name, $code);
                case 'rate_limited':
                    /* translators: %1$s is the brand product name (e.g. "Two"), %2$d an HTTP status code */
                    return sprintf(__('Your payment terms could not be read: %1$s refused the request as too frequent (HTTP %2$d).', 'twoinc-payment-gateway'), $product_name, $code);
                case 'service_error':
                    /* translators: %1$s is the brand product name (e.g. "Two"), %2$d an HTTP status code */
                    return sprintf(__('Your payment terms could not be read: %1$s reported a server error (HTTP %2$d).', 'twoinc-payment-gateway'), $product_name, $code);
                case 'error':
                    /* translators: %1$s is the brand product name (e.g. "Two"), %2$d an HTTP status code */
                    return sprintf(__('Your payment terms could not be read: %1$s answered HTTP %2$d.', 'twoinc-payment-gateway'), $product_name, $code);
            }

            /* translators: %s is the brand product name (e.g. "Two") */
            return sprintf(__('Your payment terms could not be read: the answer from %s could not be understood.', 'twoinc-payment-gateway'), $product_name);
        }

        /**
         * When the figures were read, and why they cannot be trusted as current.
         * A recorded failure is reported as the failure it is even
         * when the read itself is minutes old — the figures are not out of
         * date in that case, the attempt to replace them simply did not land.
         *
         * @param array{checked_on: int, stale: bool, refresh_failed: bool} $state
         */
        private static function describe_merchant_record_age(array $state): string
        {
            if ($state['checked_on'] <= 0) {
                return __('Never', 'twoinc-payment-gateway');
            }
            $read_on = self::format_merchant_record_timestamp($state['checked_on']);
            if (!$state['stale']) {
                return $read_on;
            }
            if ($state['refresh_failed']) {
                return sprintf(
                    /* translators: %s is a date and time in the site's own format */
                    __('%s — the last attempt to refresh these figures failed; use "Refresh merchant profile" under Diagnostics to retry', 'twoinc-payment-gateway'),
                    $read_on
                );
            }

            return sprintf(
                /* translators: %s is a date and time in the site's own format */
                __('%s — these figures are out of date; use "Refresh merchant profile" under Diagnostics', 'twoinc-payment-gateway'),
                $read_on
            );
        }

        /** Site timezone, in the site's own date and time format. */
        private static function format_merchant_record_timestamp(int $timestamp): string
        {
            $format = trim((string) get_option('date_format') . ' ' . (string) get_option('time_format'));

            return (string) wp_date($format !== '' ? $format : 'Y-m-d H:i', $timestamp);
        }

        /**
         * Why the payment method is absent from the payment list.
         * Only reasons decidable without a basket are judged; a
         * basket-dependent one is named as a constraint instead.
         *
         * @return array{label: string, value: string, ok: bool}
         */
        private function checkout_visibility_row(): array
        {
            $label = __('Payment method at checkout', 'twoinc-payment-gateway');
            /* translators: prefix of a reason the payment method is absent from checkout */
            $not_shown = __('Not shown at checkout', 'twoinc-payment-gateway');
            $reason = null;

            if ($this->enabled !== 'yes') {
                $reason = __('the payment method is disabled. Check "Turn on/off".', 'twoinc-payment-gateway');
            } elseif ((string) $this->get_option('api_key') === '') {
                $reason = sprintf(
                    /* translators: %s is the brand product name (e.g. "Two") */
                    __('no API key is saved. Check "%s API key".', 'twoinc-payment-gateway'),
                    WC_Twoinc_Brand::get('product_name')
                );
            }
            if ($reason === null) {
                $status = $this->get_api_key_verification_status();
                if (self::is_definitive_key_failure($status['status'])) {
                    $reason = sprintf(
                        /* translators: %s is the brand product name (e.g. "Two") */
                        __('the API key was rejected. Check "%s API key" and "Environment".', 'twoinc-payment-gateway'),
                        WC_Twoinc_Brand::get('product_name')
                    );
                }
            }
            if ($reason === null && null === self::read_tax_code_map()) {
                $reason = __('the saved tax code mapping is unreadable. Use "Clear saved tax codes" under Tax.', 'twoinc-payment-gateway');
            }
            // The FX arm of surcharge_currency_unquotable() cannot fire in
            // wp-admin, where the checkout currency IS the store currency, so
            // the only reachable cause here is an unrecognised saved method.
            if ($reason === null && WC_Twoinc_Payment_Terms::surcharge_settings_or_null($this) === null) {
                $reason = __('the saved surcharge method is not recognised. Check "Surcharge method".', 'twoinc-payment-gateway');
            }
            if ($reason === null && $this->get_supported_buyer_countries() === []) {
                $malformed = get_option(
                    WC_Twoinc_Brand::prefixed_name('supported_buyer_countries_malformed')
                );
                $reason = $malformed
                    ? sprintf(
                        /* translators: %s is the brand provider's full name */
                        __('the buyer countries on your account could not be read. Contact %s.', 'twoinc-payment-gateway'),
                        WC_Twoinc_Brand::get('provider_full_name')
                    )
                    : sprintf(
                        /* translators: %s is the brand provider's full name */
                        __('no buyer countries are currently enabled for your account. Contact %s to have them enabled.', 'twoinc-payment-gateway'),
                        WC_Twoinc_Brand::get('provider_full_name')
                    );
            }
            if ($reason !== null) {
                return ['label' => $label, 'value' => $not_shown . ' — ' . $reason, 'ok' => false];
            }

            return ['label' => $label, 'value' => $this->checkout_offered_value(), 'ok' => true];
        }

        /**
         * "Shown at checkout", plus the minimum-order floors that hide it for a
         * small basket. Both floors bind and can be denominated differently, so
         * neither reduces to the other without an FX rate.
         */
        private function checkout_offered_value(): string
        {
            $shown = __('Shown at checkout', 'twoinc-payment-gateway');
            $clauses = [];
            $countries = self::billing_country_constraint();
            if ($countries !== '') {
                $clauses[] = $countries;
            }
            $allowed = $this->get_supported_buyer_countries();
            if (is_array($allowed) && $allowed) {
                $clauses[] = sprintf(
                    /* translators: %s is a comma-separated list of ISO country codes */
                    __('offered only to buyers in %s', 'twoinc-payment-gateway'),
                    implode(', ', $allowed)
                );
            }
            $platform = $this->get_platform_minimum_order();
            if ($platform === null && $this->get_merchant_terms_state()['checked_on'] === 0) {
                $clauses[] = __('minimum order value not known until your profile refreshes', 'twoinc-payment-gateway');
            }
            $floors = self::binding_minimum_floors([
                $platform,
                $this->get_merchant_minimum_order(),
            ]);
            if ($floors) {
                $clauses[] = count($floors) === 1
                    ? sprintf(
                        /* translators: %s is an amount with its currency, e.g. "250.00 EUR (excluding tax)" */
                        __('hidden for baskets below %s', 'twoinc-payment-gateway'),
                        self::describe_minimum_floor($floors[0])
                    )
                    : sprintf(
                        /* translators: %1$s and %2$s are amounts with their currencies */
                        __('hidden for baskets below %1$s or %2$s', 'twoinc-payment-gateway'),
                        self::describe_minimum_floor($floors[0]),
                        self::describe_minimum_floor($floors[1])
                    );
            }
            $surcharge = WC_Twoinc_Payment_Terms::surcharge_settings_or_null($this);
            if ($surcharge !== null && !empty($surcharge['enabled'])) {
                $clauses[] = __(
                    'hidden for baskets in a currency the buyer surcharge cannot be priced in',
                    'twoinc-payment-gateway'
                );
            }
            if (!$clauses) {
                return $shown;
            }

            return $shown . ' — ' . implode('; ', $clauses);
        }

        /**
         * The brand's own billing-country allowlist, as a clause to append to
         * the "shown at checkout" row, or '' when it restricts nothing.
         */
        private static function billing_country_constraint(): string
        {
            $gate = WC_Twoinc_Brand::get('availability_gate');
            if (!is_array($gate) || empty($gate['billing_countries']) || !is_array($gate['billing_countries'])) {
                return '';
            }

            return sprintf(
                /* translators: %s is a comma-separated list of ISO country codes */
                __('offered only to buyers billed in %s', 'twoinc-payment-gateway'),
                implode(', ', $gate['billing_countries'])
            );
        }

        /**
         * Two floors in the same currency on the same basis are one floor —
         * only the higher binds. Different currencies cannot be reduced
         * without a rate.
         *
         * @param array<int, array|null> $candidates
         * @return array<int, array{amount: float, currency: string, basis: string}>
         */
        private static function binding_minimum_floors(array $candidates): array
        {
            $binding = [];
            foreach (array_filter($candidates) as $floor) {
                $key = $floor['currency'] . '|' . $floor['basis'];
                if (!isset($binding[$key]) || (float) $floor['amount'] > (float) $binding[$key]['amount']) {
                    $binding[$key] = $floor;
                }
            }

            return array_values($binding);
        }

        /** @param array{amount: float, currency: string, basis: string} $floor */
        private static function describe_minimum_floor(array $floor): string
        {
            return sprintf(
                '%s %s (%s)',
                number_format((float) $floor['amount'], 2, '.', ''),
                $floor['currency'],
                $floor['basis'] === 'net'
                    ? __('excluding tax', 'twoinc-payment-gateway')
                    : __('including tax', 'twoinc-payment-gateway')
            );
        }

        /** Terse resolved/unresolved wording for the install health summary. */
        private static function summarise_merchant_terms_state(array $state): string
        {
            switch ($state['state']) {
                case 'resolved':
                    if (!$state['stale']) {
                        /* translators: %d is a count of payment terms */
                        return sprintf(__('Resolved (%d available)', 'twoinc-payment-gateway'), (int) $state['count']);
                    }

                    return $state['refresh_failed']
                        /* translators: %d is a count of payment terms */
                        ? sprintf(__('Resolved (%d available), last refresh failed', 'twoinc-payment-gateway'), (int) $state['count'])
                        /* translators: %d is a count of payment terms */
                        : sprintf(__('Resolved (%d available), out of date', 'twoinc-payment-gateway'), (int) $state['count']);
                case 'not_configured':
                    return __('No API key saved', 'twoinc-payment-gateway');
                case 'none_offered':
                    return __('None offered by the account', 'twoinc-payment-gateway');
                case 'not_reported':
                    return __('Not returned by the account', 'twoinc-payment-gateway');
                case 'never_fetched':
                    return __('Not read yet', 'twoinc-payment-gateway');
            }
            $code = (int) $state['code'];

            return $code > 0
                /* translators: %d is an HTTP status code */
                ? sprintf(__('Could not be read (HTTP %d)', 'twoinc-payment-gateway'), $code)
                : __('Could not be read', 'twoinc-payment-gateway');
        }

        /**
         * Drop every cached derivative of the merchant record (and the
         * per-request memo). Called when the merchant identity changes
         * (new API key, new merchant id) — serve-stale caching must never
         * serve the OLD merchant's values under a new identity, and the
         * stale entries would otherwise never self-heal (the refetch
         * against a mismatched id fails, which the serve-stale posture
         * keeps). Also the cleanup path for deactivation.
         *
         */
        private static function invalidate_merchant_record_caches(): void
        {
            self::reset_merchant_record_memo();
            foreach (self::MERCHANT_RECORD_OPTIONS as $name) {
                delete_option(WC_Twoinc_Brand::prefixed_name($name));
            }
            delete_option(WC_Twoinc_Brand::prefixed_name('merchant_record_checked_on'));
            delete_option(WC_Twoinc_Brand::prefixed_name('merchant_record_attempted_on'));
        }

        /**
         * Delete option rows whose key was renamed, so an upgraded install
         * doesn't leave an orphan row behind under the old name. Self-limiting:
         * only writes when a legacy row is present, so no versioned migration
         * runner is needed. To retire another renamed row, add its unprefixed
         * name to $renamed.
         *
         * `days_on_invoice` / `days_on_invoice_checked_on` (TWO-24859) —
         * renamed to `merchant_due_in_days` since the value is the MERCHANT's
         * default due-in-days off the merchant record, not anything about a
         * specific invoice.
         *
         * The per-consumer `*_checked_on` stamps are retired for the single
         * `merchant_record_checked_on` — one fetch, one clock. The cached
         * values keep their names, so only the stamp is lost and the first
         * read after the upgrade refetches.
         *
         * @return void
         */
        private function drop_renamed_option_rows()
        {
            $renamed = [
                'days_on_invoice',
                'days_on_invoice_checked_on',
                'merchant_due_in_days_checked_on',
                'merchant_available_terms_checked_on',
                'platform_minimum_order_checked_on',
                'merchant_surcharge_limit_checked_on',
                'supported_buyer_countries_checked_on',
            ];
            foreach ($renamed as $name) {
                $option = WC_Twoinc_Brand::prefixed_name($name);
                if (get_option($option, null) !== null) {
                    delete_option($option);
                }
            }
        }

        /**
         * Drop settings keys whose feature no longer exists, so an upgraded
         * install doesn't carry a dead key inside the gateway settings blob
         * (a WooCommerce gateway keeps every setting in one
         * `woocommerce_<gateway id>_settings` option, so there is no row to
         * delete — the key has to be unset from the stored array). No
         * versioned migration runner: self-limiting, only writes when a
         * removed key is present. To retire another key, add it to $removed.
         *
         * - `enable_sole_trader` (TWO-25163): sole trader checkout is gated
         *   on the registry's country answer alone, never a merchant toggle.
         * - `company_search_location` (TWO-25326): folded into
         *   `enable_company_search`.
         * - `enable_company_search_for_others` (TWO-25326):
         *   folded into the same checkbox — see
         *   `WC_Twoinc_Checkout::prepare_twoinc_object()` and
         *   `twoincDomHelper.toggleBusinessFields()` in twoinc.js.
         * - `test_checkout_host` (TWO-25386): removed outright
         *   — see get_effective_environment_mode().
         * - `firewall_token` / `firewall_token_browser`: replaced
         *   by the `custom_headers` table. Nothing is carried across — the
         *   fields only ever existed on staging, never in a release.
         * - `enable_company_name`: renamed to `enable_company_search`. Runs
         *   AFTER migrate_legacy_company_search_key(), so the value is
         *   already carried over by the time the key is dropped.
         * - `default_shipping_tax_class` (TWO-26072): shipping tax now comes
         *   from WooCommerce's own shipping tax class setting.
         */
        private function drop_removed_settings()
        {
            $removed = [
                'enable_sole_trader',
                'company_search_location',
                'enable_company_search_for_others',
                'test_checkout_host',
                'firewall_token',
                'firewall_token_browser',
                'enable_company_name',
                'default_shipping_tax_class',
            ];
            $present = [];
            foreach ($removed as $key) {
                if (is_array($this->settings) && array_key_exists($key, $this->settings)) {
                    $present[] = $key;
                }
            }
            if (count($present) === 0) {
                return;
            }
            $old_shipping_class = (string) ($this->settings['default_shipping_tax_class'] ?? '');
            if ($old_shipping_class !== '' && function_exists('wc_get_logger')) {
                wc_get_logger()->notice(
                    sprintf(
                        'Removed the "Default shipping tax class" setting (was "%s"). If shipping is taxed by a module'
                            . ' that records no tax rate, run: wp option update %s yes',
                        $old_shipping_class,
                        WC_Twoinc_Brand::prefixed_name(self::SHIPPING_TAX_FROM_SHOP_RATES_OPTION)
                    ),
                    ['source' => 'twoinc-payment-gateway']
                );
            }
            foreach ($present as $key) {
                unset($this->settings[$key]);
            }
            update_option($this->get_option_key(), $this->settings);
        }

        /**
         * Carry a legacy `enable_company_name` row over to
         * `enable_company_search`. Self-limiting: it writes only
         * while the legacy key is present and the current one absent. The row is
         * rewritten rather than read through a fallback because the current
         * key's own `'default' => 'yes'` is what renders the admin checkbox,
         * so only one stored value can make the screen and every getter agree.
         *
         * Must run before any get_option() read of that key memoises the
         * default into `$this->settings` — see the constructor.
         *
         * @return void
         */
        private function migrate_legacy_company_search_key()
        {
            if (!is_array($this->settings)) {
                return;
            }
            if (array_key_exists('enable_company_search', $this->settings)) {
                return;
            }
            if (!array_key_exists('enable_company_name', $this->settings)) {
                return;
            }
            $this->settings['enable_company_search'] = $this->settings['enable_company_name'];
            unset($this->settings['enable_company_name']);
            update_option($this->get_option_key(), $this->settings);
        }

        /**
         * One-time backfill of `enable_tax_subtotals` for Swedish shops
         * (TWO-25502). Tax subtotals used to be forced on for a Swedish base
         * country in code, ignoring the setting; now the setting is the only
         * source of truth, so a Swedish install that stored 'no' would
         * silently stop sending them. Unlike the self-limiting cleanups
         * above this needs its own marker row: without one, a merchant who
         * deliberately switches the setting back off is re-enabled on the
         * next page load.
         *
         * @return void
         */
        private function migrate_se_tax_subtotals()
        {
            $marker = WC_Twoinc_Brand::prefixed_name('tax_subtotals_se_backfilled');
            if (get_option($marker, null) !== null) {
                return;
            }
            // Retry on a later load rather than burning the marker if the
            // countries service is not up yet.
            $countries = WC() ? WC()->countries : null;
            if (!$countries) {
                return;
            }
            update_option($marker, 'yes');

            // A fresh install carries the field default ('yes'), so the only
            // rows to fix are stored ones that say otherwise.
            if (!is_array($this->settings) || !array_key_exists('enable_tax_subtotals', $this->settings)) {
                return;
            }
            if ('yes' === $this->settings['enable_tax_subtotals']) {
                return;
            }
            if ('se' !== strtolower((string) $countries->get_base_country())) {
                return;
            }
            $this->update_option('enable_tax_subtotals', 'yes');
        }

        /**
         * Retire the `merchant_due_in_days` row written under the rule that
         * stored 14 for a merchant with no default term, it is
         * indistinguishable from a real 14, and a shop whose record cannot
         * resolve never overwrites it. Its absence reads as no default term
         * until the next refresh restores it, which the resolver handles;
         * the record's own freshness stamp stays, because the admin's
         * terms-state notice reads that and would report a set it holds as
         * never fetched.
         *
         * @return void
         */
        private function drop_fabricated_due_in_days()
        {
            $marker = WC_Twoinc_Brand::prefixed_name('merchant_due_in_days_dropped');
            if (get_option($marker, null) !== null) {
                return;
            }
            delete_option(WC_Twoinc_Brand::prefixed_name('merchant_due_in_days'));
            // Last, so a failure before it retries rather than leaving the
            // fabricated row behind for good.
            update_option($marker, 'yes', false);
        }

        private function get_abt_twoinc_html()
        {
            // A brand with no about page ('' — e.g. a partner edition whose
            // subtitle already carries its own inline "read more" link) renders nothing
            // here, regardless of the merchant's show_abt_link setting. Any
            // non-http(s) value is treated the same way: esc_url would blank
            // it and leave an icon whose empty href reloads checkout.
            $abt_url = WC_Twoinc_Helper::http_url_or_empty(WC_Twoinc_Brand::get('about_url'));
            if ($this->get_option('show_abt_link') === 'yes' && $abt_url !== '') {
                $product_name = WC_Twoinc_Brand::get('product_name');
                $tooltip_id = 'abt-twoinc-text-' . $this->id;
                // aria-hidden, yet still announced: aria-describedby resolves
                // a directly referenced node even when hidden.
                // noopener without noreferrer: the Referer is how the brand's
                // own about page attributes the visit.
                $icon = sprintf(
                    '<a class="abt-twoinc-icon" href="%s" target="_blank" rel="noopener" aria-label="%s" aria-describedby="%s"><img alt="" src="%s" /></a>',
                    esc_url($abt_url),
                    esc_attr(sprintf(__('What is %s?', 'twoinc-payment-gateway'), $product_name)),
                    esc_attr($tooltip_id),
                    esc_url(WC_TWOINC_PLUGIN_URL . 'assets/images/question.svg')
                );
                $escaped_product_name = esc_html($product_name);
                $text = sprintf(
                    '<p>%s</p><p><strong>%s</strong></p><p>%s</p>',
                    sprintf(__('%s is a payment solution for B2B purchases online, allowing you to buy from your favourite merchants and suppliers on trade credit. Using %s, you can access flexible trade credit instantly to make purchasing simple.', 'twoinc-payment-gateway'), $escaped_product_name, $escaped_product_name),
                    __('Buy now, receive your goods, pay your invoice later.', 'twoinc-payment-gateway'),
                    // Plain text, not an anchor: the icon is the link.
                    __('Click to find out more', 'twoinc-payment-gateway')
                );
                $html = $icon . sprintf('<div class="abt-twoinc-text" role="tooltip" aria-hidden="true" id="%s">%s</div>', esc_attr($tooltip_id), $text);
            } else {
                $html = '';
            }

            /**
             * Filter the "about" control rendered beside the payment-method
             * title — the piece brand overlays actually replace (a brand
             * overlay ships its own bullet list). Register by plugins_loaded
             * (computed at gateway construction).
             *
             * @param string    $html    Default about-block HTML ('' when
             *                           the merchant disabled the link).
             * @param WC_Twoinc $gateway The gateway instance.
             */
            return apply_filters('twoinc_about_html', $html, $this);
        }

        /**
         * The order-intent check's loading state: the shared spinner GIF
         * (assets/images/loader.gif, already in this repo for the
         * company-search field) beside the VISIBLE words "Checking
         * availability".
         *
         * Both halves are the cross-platform target agreed 2026-08-04 for
         * TWO-25326: the same spokes asset and the same sentence on all four
         * checkouts.
         *
         * The spinner is decorative, so aria-hidden. The sentence is now
         * on screen rather than in a `.twoinc-sr-only` span — visible text
         * is its own accessible name, so there is nothing to keep in step —
         * and role="status" still lets assistive technology announce the
         * wait when the box is unhidden.
         *
         * Returns '' when the brand suppressed the intent-approved notice
         * (TWO-25224). That switch turns off the *reassurance messaging*
         * around the order-intent pre-check, and this loader is part of it —
         * it carries our own sentence about the check being in progress, so
         * a brand that declined the approval sentence was still announcing
         * the check. The two error boxes are NOT gated on the switch: a
         * merchant who wants no reassurance still needs failures surfaced.
         *
         * With the div absent, assets/js/twoinc.js's "checking-intent"
         * branch unhides an empty jQuery set — a no-op, no JS-side gate
         * needed.
         *
         * @param bool $notice_enabled resolved once per render by the caller,
         *                             so an invalid brand value is reported
         *                             once rather than once per consumer.
         */
        private function get_intent_loader_html(bool $notice_enabled): string
        {
            if (!$notice_enabled) {
                return '';
            }

            return sprintf(
                '<div class="twoinc-pay-box twoinc-loader hidden" role="status">'
                . '<span class="twoinc-loader__spinner" aria-hidden="true"></span>'
                . '<span class="twoinc-loader__text">%s</span>'
                . '</div>',
                /* translators: shown beside the spinner while the order-intent availability check runs. */
                esc_html(__('Checking availability', 'twoinc-payment-gateway'))
            );
        }

        /**
         * Placeholder the buyer's company name is substituted for, in the
         * browser, inside the intent-approved notice's company variant.
         * Must match the token assets/js/twoinc.js replaces.
         */
        private const INTENT_NOTICE_COMPANY_TOKEN = '{company}';

        /**
         * Whether the brand wants the intent-approved notice at all.
         * 'intent_approved_notice_enabled' is an explicit boolean, shared
         * verbatim with the other platforms: true/false as given, absent/
         * null defaults to true, anything else logs an error naming the
         * key/value/brand and falls back to true.
         *
         * The invalid case deliberately does NOT throw: this runs on a
         * buyer-facing checkout render, where a white screen is worse than
         * a notice that stays on — erring to ON is also the fail-safe
         * direction, since nobody loses a sale over it.
         */
        private function is_intent_approved_notice_enabled(): bool
        {
            $enabled = WC_Twoinc_Brand::get('intent_approved_notice_enabled');
            if (is_bool($enabled)) {
                return $enabled;
            }
            if ($enabled === null) {
                return true;
            }

            $message = sprintf(
                'Brand "%s" declares intent_approved_notice_enabled as %s; an explicit bool is required.'
                . ' Falling back to the documented default true (notice shown).',
                (string) WC_Twoinc_Brand::get('code'),
                gettype($enabled)
            );
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->error($message, ['source' => 'twoinc-payment-gateway']);
            } else {
                error_log('Twoinc: ' . $message);
            }
            return true;
        }

        /**
         * Whether the brand wants the intent-declined "not available" notice
         * at all. Mirrors is_intent_approved_notice_enabled() above:
         * 'intent_declined_notice_enabled' explicit bool honoured, absent/
         * null defaults to true (TWO-25224's original unconditional-by-
         * default behaviour), anything else logs and falls back to true.
         */
        private function is_intent_declined_notice_enabled(): bool
        {
            $enabled = WC_Twoinc_Brand::get('intent_declined_notice_enabled');
            if (is_bool($enabled)) {
                return $enabled;
            }
            if ($enabled === null) {
                return true;
            }

            $message = sprintf(
                'Brand "%s" declares intent_declined_notice_enabled as %s; an explicit bool is required.'
                . ' Falling back to the documented default true (notice shown).',
                (string) WC_Twoinc_Brand::get('code'),
                gettype($enabled)
            );
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->error($message, ['source' => 'twoinc-payment-gateway']);
            } else {
                error_log('Twoinc: ' . $message);
            }
            return true;
        }

        /**
         * Buyer-facing notice shown once order intent is approved, pending
         * final checks — the whole `.twoinc-intent-approved` block, or ''.
         *
         * On/off is 'intent_approved_notice_enabled' (see above); this
         * method owns only the wording, from 'intent_approved_notice':
         * absent/null/''/whitespace-only falls back to the platform default
         * below — an empty override is INERT, not "suppressed" (TWO-25213),
         * so a stale overlay still renders the default rather than breaking
         * checkout. A non-empty string is used verbatim as the sprintf
         * template.
         *
         * %1$s is the brand product name, substituted here. %2$s is the
         * buyer's captured company, known only to the browser, so it's
         * emitted as a token on data-company-template for twoinc.js to
         * substitute at unhide time with the "<name> (<number>)" chunk
         * (TWO-25326). The div's own text is the no-company variant,
         * for a buyer whose company is unknown or whose JS never runs.
         *
         * A brand override keeps its own wording and %1$s, and only needs
         * %2$s placed somewhere to get the same substitution (TWO-25326).
         *
         * @param bool $notice_enabled resolved once per render by the caller
         *                             (see get_intent_loader_html()).
         */
        private function get_intent_approved_notice(bool $notice_enabled): string
        {
            if (!$notice_enabled) {
                return '';
            }

            $template = WC_Twoinc_Brand::get('intent_approved_notice');
            if (!is_string($template) || trim($template) === '') {
                // TWO-25326 literal wording drops "subject to additional
                // checks" from this variant; it stays in the no-company
                // fallback below, which that wording change doesn't cover.
                /* translators: %1$s: brand product name (e.g. "Two"); %2$s: the buyer's captured company name and number, substituted client-side — reorderable, do not assume %1$s precedes %2$s in every locale */
                $template = __('This order by %2$s is likely to be accepted by %1$s', 'twoinc-payment-gateway');
            }

            $product_name = WC_Twoinc_Brand::get('product_name');
            $with_company = sprintf($template, $product_name, self::INTENT_NOTICE_COMPANY_TOKEN);
            // The no-company fallback is always the platform default copy:
            // a brand override only overrides the company variant, since
            // dropping a clause out of arbitrary brand copy isn't safe here.
            $without_company = sprintf(
                __('Your invoice with %1$s is likely to be accepted, subject to additional checks.', 'twoinc-payment-gateway'),
                $product_name
            );

            // role="status": announces the verdict to screen readers once the
            // checkout JS unhides this box. Polite rather than assertive —
            // an approval is good news that can wait for a gap in speech.
            return sprintf(
                '<div class="twoinc-pay-box twoinc-intent-approved hidden" role="status" data-company-template="%s">%s</div>',
                esc_attr($with_company),
                esc_html($without_company)
            );
        }

        /**
         * Buyer-facing notice shown when order intent is NOT approved (or no
         * intent check has run) — the whole `.twoinc-err-payment-default`
         * block, or '' (TWO-25326).
         *
         * On/off is 'intent_declined_notice_enabled' (see
         * is_intent_declined_notice_enabled() above), independent of the
         * approved notice's switch — TWO-25224's original ruling that this
         * box is unconditional stays the documented default (both switches
         * default true), but an overlay brand may suppress it too.
         *
         * @param bool $notice_enabled resolved once per render by the caller.
         */
        private function get_intent_declined_notice(bool $notice_enabled): string
        {
            if (!$notice_enabled) {
                return '';
            }

            return sprintf(
                '<div class="twoinc-pay-box twoinc-err-payment-default hidden" role="alert" data-company-template="%s">%s</div>',
                esc_attr($this->get_intent_declined_notice_template()),
                sprintf(__('Invoice purchase with %s is not available for this order.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'))
            );
        }

        /**
         * The declined notice's wording — %1$s the brand product name,
         * %2$s the company token twoinc.js substitutes.
         *
         * @return string sprintf template with %1$s and the company TOKEN,
         *                 ready for esc_attr() into data-company-template.
         */
        private function get_intent_declined_notice_template(): string
        {
            // TWO-25326 literal wording: "<product> is not available
            // for this order by <name> (<number>)".
            /* translators: %1$s: brand product name (e.g. "Two"); %2$s: the buyer's captured company name and number, substituted client-side */
            $template = __('%1$s is not available for this order by %2$s', 'twoinc-payment-gateway');

            $product_name = WC_Twoinc_Brand::get('product_name');
            return sprintf($template, $product_name, self::INTENT_NOTICE_COMPANY_TOKEN);
        }

        private function get_pay_box_description()
        {
            // The selected term rides the checkout form post so
            // process_payment can validate it without the session. The chips
            // JS maintains its own hidden input INSIDE the chips container
            // (later in the DOM, so it wins the POST when chips render);
            // this server-side one is the fallback for every path where that
            // JS never runs — JS disabled, or a theme that strips the
            // container (TWO-24812 — a withdrawn single term must abort, not
            // silently re-price).
            $term_input = '';
            if (class_exists('WC_Twoinc_Payment_Terms') && WC_Twoinc_Payment_Terms::is_enabled($this)) {
                $selected = WC_Twoinc_Payment_Terms::get_selected_term($this);
                if ($selected !== null) {
                    $term_input = sprintf(
                        '<input type="hidden" name="%s" value="%d" />',
                        esc_attr(WC_Twoinc_Payment_Terms::TERM_FIELD),
                        $selected
                    );
                }
            }

            // Block order is cross-platform parity: term chips first, then
            // the sole-trader signup note.
            //
            // $term_input stays AHEAD of the chips container: the chips JS
            // appends its own copy of the same input INSIDE that container,
            // and the later element wins the POST — moving this one after
            // would let a stale server-rendered term override the chip pick.
            //
            // Sole-trader MODE CHIPS (Registered company / Sole trader) are
            // NOT rendered here (TWO-40) — they render inside the
            // company-capture popover. `.twoinc-sole-trader-note-slot` below
            // only ever holds the signup-prompt note + in-flight error.
            //
            // One resolution of the brand's notice switch feeds both the
            // loading state and the approved notice (TWO-25224), so it isn't
            // reported twice per render.
            $notice_enabled = $this->is_intent_approved_notice_enabled();
            $declined_notice_enabled = $this->is_intent_declined_notice_enabled();

            // The standalone `<name> (<number>)` tile label is REMOVED
            // (TWO-25326); the company lives only inside the
            // intent-approved/declined sentences (see those methods' doc
            // comments for the token mechanism).
            //
            // This slot is empty/hidden by default. When the merchant
            // unchecks "Enable Company Search In Address Entry",
            // twoincSelectWooHelper.syncCompanySearchTileLocation() in
            // twoinc.js builds the company-name row inside it from state —
            // never moves the address row here, which this fragment's own
            // wholesale replacement would destroy. Always rendered (a hidden
            // empty div is cheap) so the JS never has to special-case
            // "slot doesn't exist" vs "setting off".
            $company_search_tile_slot = '<div class="twoinc-company-search-tile-slot hidden"></div>';

            // The two decline boxes carry role="alert" — assertive, since this
            // payment method has just been deselected under the buyer. The
            // approved notice, the retry notice and the company-required
            // notice carry role="status": none of them deselects anything.
            // The chip heading is a `span`, not a `label`: it names the chip
            // radiogroup through aria-labelledby, and a `label` names a single
            // form control.
            return sprintf(
                '<div>
                    %s
                    <span class="twoinc-term-chips-heading hidden" id="twoinc-term-chips-heading"></span>
                    <div class="twoinc-term-chips hidden" role="radiogroup" aria-labelledby="twoinc-term-chips-heading"></div>
                    <div class="twoinc-sole-trader-note-slot hidden"></div>
                    %s
                    %s
                    %s
                    %s
                    <div class="twoinc-pay-box twoinc-err-phone-number hidden" role="alert">%s</div>
                    <div class="twoinc-pay-box twoinc-busy-retry hidden" role="status">%s</div>
                    <div class="twoinc-pay-box twoinc-err-no-company hidden" role="status">%s</div>
                </div>',
                $term_input,
                $company_search_tile_slot,
                $this->get_intent_loader_html($notice_enabled),
                $this->get_intent_approved_notice($notice_enabled),
                $this->get_intent_declined_notice($declined_notice_enabled),
                __('Phone number is invalid.', 'twoinc-payment-gateway'),
                __('We could not complete that just now. Please wait a moment and try again.', 'twoinc-payment-gateway'),
                sprintf(
                    // Placement-neutral on purpose: the search sits in the billing
                    // form on some shops and inside this tile on others.
                    __('To pay with %s, search for your company name and select it from the results.', 'twoinc-payment-gateway'),
                    WC_Twoinc_Brand::get('product_name')
                )
            );
        }

        /**
         * Admin option list of the merchant's offerable term days (from the
         * merchant record's `available_terms`), for the payment-terms
         * settings fields: the backend owns which terms exist; the admin
         * narrows (TWO-24812).
         *
         * @return array<string, string>
         */
        private function get_payment_term_day_options(): array
        {
            $options = [];
            foreach ($this->get_merchant_available_terms() as $days) {
                $options[strval((int) $days)] = sprintf(__('%s days', 'twoinc-payment-gateway'), (int) $days);
            }
            return $options;
        }

        /**
         * Option list for the "Default Payment Term" select: exactly the terms
         * the merchant currently offers (ticked checkboxes plus a custom day),
         * not every brand preset, so the dropdown reflects the saved selection
         * on render (admin JS keeps it in sync live before save).
         *
         * @return array<string, string>
         */
        private function get_offered_payment_term_options(): array
        {
            // First, so an admin can leave the term to the checkout's own
            // resolver rather than pin one.
            $options = ['' => __('Automatic', 'twoinc-payment-gateway')];
            if (class_exists('WC_Twoinc_Payment_Terms')) {
                foreach (WC_Twoinc_Payment_Terms::get_available_terms($this) as $days) {
                    $options[strval((int) $days)] = sprintf(__('%s days', 'twoinc-payment-gateway'), (int) $days);
                }
            }
            return $options;
        }

        /**
         * Admin option list of the brand's surcharge rounding steps, in
         * canonical two-decimal form so the stored value round-trips
         * against the option list (WC_Twoinc_Payment_Terms reads it back).
         *
         * @return array<string, string>
         */
        private function get_rounding_step_options(): array
        {
            $options = [];
            $brand_steps = WC_Twoinc_Brand::get('available_rounding_steps');
            foreach (is_array($brand_steps) ? $brand_steps : [] as $step) {
                if (!is_numeric($step) || (float) $step <= 0) {
                    continue;
                }
                $value = number_format((float) $step, 2, '.', '');
                $options[$value] = $value;
            }
            // Ascending; keys are the formatted strings, so equal values
            // already dedup.
            ksort($options, SORT_NUMERIC);
            return $options;
        }

        /**
         * Enforce that a saved rounding step is one the brand actually
         * offers. WooCommerce's default select validation sanitises but does
         * not enforce option-list membership, so without this a tampered or
         * stale POST could persist an arbitrary step that build_rounding()
         * would relay verbatim to the pricing API. Empty ('' = no rounding)
         * is allowed; any other value must be a current option.
         */
        public function validate_surcharge_rounding_step_field($key, $value)
        {
            $value = trim((string) $value);
            if ($value === '') {
                return '';
            }
            if (!array_key_exists($value, $this->get_rounding_step_options())) {
                throw new Exception(__('Rounding step must be one of the offered values.', 'twoinc-payment-gateway'));
            }
            return $value;
        }

        /**
         * Admin option list for the surcharge tax class: the store's LIVE
         * additional tax classes (WC_Tax::get_tax_classes), keyed by slug —
         * the value WC_Cart_Fees::add_fee() resolves rates by. Built fresh
         * on every settings render, never hardcoded, so it always mirrors
         * WooCommerce → Settings → Tax. Mirrors core's
         * wc_get_product_tax_class_options() slug mapping (minus the
         * implicit Standard entry, which is the 'standard' treatment mode).
         *
         * @return array<string, string> slug => display name
         */
        public function get_surcharge_tax_class_options(): array
        {
            $options = ['' => __('— select a tax class —', 'twoinc-payment-gateway')];
            if (!class_exists('WC_Tax')) {
                return $options;
            }
            foreach ((array) WC_Tax::get_tax_classes() as $name) {
                $name = (string) $name;
                if ($name === '') {
                    continue;
                }
                $slug = sanitize_title($name);
                if ($slug === '') {
                    // A pathological class name (e.g. all punctuation) can
                    // sanitize to '' — skip it rather than overwrite the
                    // placeholder option keyed by ''.
                    continue;
                }
                $options[$slug] = $name;
            }
            return $options;
        }

        /**
         * THE decision point for "does this surcharge tax treatment leave the
         * fee untaxed for every destination?" (TWO-25279).
         *
         * Four places need that answer and they MUST agree exactly:
         *  - get_surcharge_tax_treatment_options(), which omits such a mode
         *    from the dropdown;
         *  - validate_surcharge_tax_treatment_field(), which refuses the save;
         *  - validate_surcharge_type_field(), which refuses to enable
         *    surcharges against it;
         *  - get_surcharge_never_taxed_notice(), which fails loud when a shop
         *    is already sitting on it.
         *
         * A shop that is warned but can still save, or blocked but never told
         * why, would each be worse than either alone — so the rule lives here
         * once instead of being restated four times.
         *
         * Matched by exact string, deliberately NOT trimmed, because this
         * must be true exactly when
         * WC_Twoinc_Payment_Terms::resolve_surcharge_tax_treatment() would in
         * fact leave the fee untaxed — and that resolver compares untrimmed
         * against the same canonical key. A settings row carrying stray
         * whitespace (only reachable from a direct DB or API write) therefore
         * resolves to the Standard treatment at checkout, and reporting it as
         * never-taxed here would tell the merchant something untrue. It is
         * still absent from the dropdown and still refused at save, so the
         * merchant is asked to pick a real mode either way.
         *
         * @param mixed $value stored or submitted treatment value
         */
        public function is_never_taxed_surcharge_treatment($value): bool
        {
            return is_string($value) && $value === self::NEVER_TAXED_SURCHARGE_TREATMENT;
        }

        /**
         * Admin option list for the surcharge tax treatment.
         *
         * The never-taxed mode is NOT offered, unconditionally (TWO-25279).
         * It is a plugin-supplied never-taxed mode rather than a tax rule the
         * merchant set up, and choosing it silently means "the fee is untaxed
         * for every destination" — a tax decision made by picking an option we
         * handed them. A merchant who wants an untaxed fee creates a 0%-rate
         * WooCommerce tax class and selects it under "Specific tax class", so
         * the treatment is visible and auditable under WooCommerce → Settings
         * → Tax. Same rule across the WooCommerce / PrestaShop / Magento
         * plugins.
         *
         * There is deliberately NO grandfathering: a shop that already stores
         * the mode does not get the option back. Its <select> falls back to
         * the '' placeholder, and get_surcharge_never_taxed_notice() puts a
         * loud error on the field, so "looks unset" cannot be mistaken for
         * "is unset" while the fee is in fact untaxed. Such a shop must pick a
         * real mode before it can save this settings section again.
         *
         * The candidate list is filtered through the shared predicate rather
         * than simply omitting the key, so the dropdown cannot drift from
         * what the validators refuse.
         *
         * @return array<string, string> stored value => display name
         */
        public function get_surcharge_tax_treatment_options(): array
        {
            $candidates = [
                ''                                    => __('-- Select surcharge tax treatment --', 'twoinc-payment-gateway'),
                'standard'                            => __('Standard (store default tax rules)', 'twoinc-payment-gateway'),
                'custom_class'                        => __('Specific tax class', 'twoinc-payment-gateway'),
                self::NEVER_TAXED_SURCHARGE_TREATMENT => __('Never taxed', 'twoinc-payment-gateway'),
            ];
            $options = [];
            foreach ($candidates as $mode => $label) {
                if ($this->is_never_taxed_surcharge_treatment($mode)) {
                    continue;
                }
                $options[$mode] = $label;
            }
            return $options;
        }

        /**
         * Fail-loud error text for a shop whose STORED surcharge tax
         * treatment is the never-taxed mode, or '' when there is nothing to
         * report (TWO-25279).
         *
         * There is deliberately no migration and no silent rewrite of the
         * merchant's tax configuration, which leaves exactly one case to
         * handle honestly: a shop configured before this change that still
         * stores the mode. Doing nothing would be the worst option — a
         * <select> cannot render a value absent from its options, so it falls
         * back to the placeholder and the field simply looks unset, giving no
         * hint that the fee is currently being charged untaxed on every
         * order.
         *
         * Reads the RAW settings row, not $this->get_option(), for the same
         * reason get_checkout_env_options() reads raw: this is called from
         * init_form_fields(), which the constructor runs BEFORE
         * init_settings(), and WC_Settings_API::get_option() lazily re-enters
         * get_form_fields() when $this->settings is empty. A half-primed
         * $this->settings would report no stored treatment and silently drop
         * the warning — the one failure this notice exists to prevent.
         */
        public function get_surcharge_never_taxed_notice(): string
        {
            $saved = get_option($this->get_option_key(), null);
            $stored = is_array($saved) && isset($saved['surcharge_tax_treatment'])
                ? $saved['surcharge_tax_treatment']
                : '';
            if (!$this->is_never_taxed_surcharge_treatment($stored)) {
                return '';
            }
            return __('⚠ This store is set to leave the surcharge UNTAXED for every destination. That treatment is no longer available and these settings cannot be saved while it is stored — select a tax treatment above. To keep the fee untaxed, create a tax class with a 0% rate under WooCommerce → Settings → Tax and select it as the surcharge tax class.', 'twoinc-payment-gateway');
        }

        /**
         * Visible warning for the surcharge tax class field when the stored
         * selection no longer matches a live tax class (the merchant deleted
         * it). Without this the failure is silent twice over: core's
         * add_fee() would quietly tax the fee as Standard, and the effective-
         * treatment resolver (WC_Twoinc_Payment_Terms::
         * resolve_surcharge_tax_treatment) therefore deliberately degrades
         * to standard mode — this notice is what makes that degradation
         * visible to the merchant.
         */
        public function get_surcharge_tax_class_stale_notice(): string
        {
            if ($this->get_option('surcharge_tax_treatment') !== 'custom_class') {
                return '';
            }
            $stored = trim((string) $this->get_option('surcharge_tax_class'));
            if ($stored === '' || array_key_exists($stored, $this->get_surcharge_tax_class_options())) {
                return '';
            }
            return sprintf(
                __('⚠ The previously selected tax class ("%s") no longer exists. The surcharge is currently taxed under the Standard treatment — select an existing tax class or change the tax treatment above.', 'twoinc-payment-gateway'),
                // The notice is rendered as raw HTML in the settings field
                // description, so escape the stored value (it may have been
                // written outside the dropdown, e.g. direct DB/API edits).
                esc_html($stored)
            );
        }

        /**
         * A sibling field's value as it will stand AFTER this save: the
         * posted value when the field is in the submission, else the stored
         * option. Lets one field's validator enforce a cross-field invariant
         * against the state actually being saved, not the stale stored one
         * (e.g. enabling surcharges and picking a tax treatment in the same
         * save must pass).
         */
        private function get_sibling_field_save_value(string $key): string
        {
            $post_data = $this->get_post_data();
            $field_key = $this->get_field_key($key);
            if (is_array($post_data) && array_key_exists($field_key, $post_data)) {
                // Non-scalar values (e.g. a tampered field[]= submission)
                // are meaningless for these scalar selects — treat as unset
                // rather than tripping PHP's array-to-string warning.
                return is_scalar($post_data[$field_key]) ? trim((string) $post_data[$field_key]) : '';
            }
            $stored = $this->get_option($key);
            return is_scalar($stored) ? trim((string) $stored) : '';
        }

        /**
         * Whether one cap cell is a cap of zero, i.e. the value the grid
         * refuses (TWO-25289).
         *
         * Rounds to the money precision FIRST rather than testing `=== 0.0`:
         * the cap is rounded to 2dp before it goes on the wire, so a sub-cent
         * cap would pass an exact-zero test and then arrive as a hard cap of
         * 0.00 — the refused outcome, one step later.
         *
         * An empty cell is NOT zero. It is the legitimate "no cap", and
         * absence must stay distinguishable from zero on every path.
         *
         * @param mixed $raw one posted or stored cap cell
         */
        private static function is_zero_cap($raw): bool
        {
            if (!is_scalar($raw)) {
                return false;
            }
            $raw = trim(str_replace(',', '.', (string) $raw));
            if ($raw === '' || !is_numeric($raw)) {
                return false;
            }
            return round((float) $raw, WC_Twoinc_Payment_Terms::MONEY_DECIMALS) === 0.0;
        }

        /**
         * The term days in the POSTED surcharge grid whose cap cell is a cap
         * of zero — the caps validate_two_surcharge_grid_field() refuses.
         *
         * Exists to close a partial-save asymmetry. WooCommerce skips only
         * the field that threw, so refusing the zero on the GRID alone still
         * saved surcharge_type: `none -> percentage` on a shop carrying a
         * legacy stored zero enabled surcharges and rejected the grid,
         * leaving the shop live with a cap of zero, which clamps the entire
         * fee line to nothing. The merchant saw an error, the surcharge was
         * on, and no surcharge was ever charged. Refusing on BOTH fields is
         * what makes the save all-or-nothing for this invariant.
         *
         * Keyed on the POSTED rows, and only those — the same "was this row
         * actually on the form" signal the grid validator's preservation loop
         * uses, and for the same two reasons. It is the honest rendered
         * signal (a rendered row always posts its three inputs, even blank),
         * so the merchant can always see and clear the cell this refuses
         * over; and it does not depend on the offered-term set, which is read
         * from an option a sibling validator may already have rewritten
         * earlier in the same save loop.
         *
         * @return int[] term days
         */
        private function posted_zero_cap_term_days(): array
        {
            $post_data = $this->get_post_data();
            $grid_key = $this->get_field_key('surcharge_grid');
            if (!is_array($post_data) || !isset($post_data[$grid_key]) || !is_array($post_data[$grid_key])) {
                return [];
            }
            $offending = [];
            foreach ($post_data[$grid_key] as $days => $row) {
                if ((int) $days > 0 && is_array($row) && isset($row['limit']) && self::is_zero_cap($row['limit'])) {
                    $offending[] = (int) $days;
                }
            }
            sort($offending);
            return $offending;
        }

        /**
         * Refuse a surcharge method outside the known set, and refuse
         * enabling surcharges with no valid tax treatment selected.
         */
        /**
         * The product-page switch accepts only what its own checkbox submits
         * (TWO-25799).
         *
         * WooCommerce's generic checkbox validator turns any non-empty value
         * into 'yes', so a crafted POST of `product_page_message_enabled=bogus`
         * would silently start advertising on every product page. Judged on
         * the RAW submission: absent is the unset default and stays valid.
         *
         * @param string $key
         * @param mixed $value
         * @return string
         * @throws Exception
         */
        public function validate_product_page_message_enabled_field($key, $value)
        {
            if ($value === null || $value === false) {
                return 'no';
            }

            if (is_string($value) && in_array($value, ['1', 'yes'], true)) {
                return 'yes';
            }

            $reported = is_scalar($value) ? (string) $value : gettype($value);

            throw new Exception(sprintf(
                /* translators: %s: submitted value */
                __('Unrecognised value for the product page message switch: %s.', 'twoinc-payment-gateway'),
                esc_html($reported)
            ));
        }

        /**
         * The wording is free text, but only text: an array or object posted
         * into this field would be cast on the storefront and advertise
         * something the merchant never typed.
         *
         * @param string $key
         * @param mixed  $value
         *
         * @return string
         * @throws Exception
         */
        public function validate_product_page_message_field($key, $value)
        {
            if ($value === null || $value === false) {
                return '';
            }

            if (!is_string($value)) {
                throw new Exception(sprintf(
                    /* translators: %s: the type of the submitted value */
                    __('Product page message accepts text only; a %s was submitted.', 'twoinc-payment-gateway'),
                    esc_html(gettype($value))
                ));
            }

            return trim(stripslashes($value));
        }

        /**
         * The buy-button switch accepts only what its own checkbox submits
         * (TWO-25800), for the same reason the message switch does:
         * WooCommerce's generic checkbox validator turns any non-empty value
         * into 'yes', so a crafted POST would silently start rendering a
         * purchase control on every product page.
         *
         * @param string $key
         * @param mixed $value
         * @return string
         * @throws Exception
         */
        public function validate_product_page_button_enabled_field($key, $value)
        {
            if ($value === null || $value === false) {
                return 'no';
            }

            if (is_string($value) && in_array($value, ['1', 'yes'], true)) {
                return 'yes';
            }

            $reported = is_scalar($value) ? (string) $value : gettype($value);

            throw new Exception(sprintf(
                /* translators: %s: submitted value */
                __('Unrecognised value for the product page button switch: %s.', 'twoinc-payment-gateway'),
                esc_html($reported)
            ));
        }

        public function validate_surcharge_type_field($key, $value)
        {
            // Judged on the RAW value: a posted false casts to '' but is tampering, not absence.
            $blank = $value === null || (is_string($value) && trim($value) === '');
            if (is_string($value)) {
                $reported = trim($value);
            } else {
                $reported = is_scalar($value) ? var_export($value, true) : gettype($value);
            }
            $value = $blank ? 'none' : $reported;
            if (!in_array($value, WC_Twoinc_Payment_Terms::KNOWN_SURCHARGE_TYPES, true)) {
                throw new Exception(sprintf(
                    /* translators: 1: submitted value, 2: comma-separated list of valid methods */
                    __('Unrecognised surcharge method: %1$s. Choose one of: %2$s.', 'twoinc-payment-gateway'),
                    esc_html($reported),
                    implode(', ', WC_Twoinc_Payment_Terms::KNOWN_SURCHARGE_TYPES)
                ));
            }
            // Selectable modes come from the same source the treatment
            // validator uses, minus the '' placeholder — so the never-taxed
            // mode is refused here too (TWO-25279). When the two lists
            // diverged, a POST of an unoffered treatment alongside an enabled
            // surcharge type passed THIS gate and threw on the treatment
            // field — and since WooCommerce keeps the old value for a throwing
            // field, the shop was left with surcharges enabled and no
            // treatment, the exact invariant this gate exists to enforce.
            $selectable = array_values(array_filter(
                array_keys($this->get_surcharge_tax_treatment_options()),
                function ($mode) {
                    return $mode !== '';
                }
            ));
            if (
                in_array($value, ['percentage', 'fixed', 'fixed_and_percentage'], true)
                && !in_array(
                    $this->get_sibling_field_save_value('surcharge_tax_treatment'),
                    $selectable,
                    true
                )
            ) {
                throw new Exception(__('Select a surcharge tax treatment before enabling surcharges.', 'twoinc-payment-gateway'));
            }
            // A cap only applies alongside a percentage, so only the
            // percentage-bearing methods can be blocked by one. 'fixed' and
            // 'none' save freely — the cap is inert under them, and refusing
            // there would stop a merchant DISABLING surcharges to get out of
            // the very state being refused.
            if (in_array($value, ['percentage', 'fixed_and_percentage'], true)) {
                $zero_cap_days = $this->posted_zero_cap_term_days();
                if (!empty($zero_cap_days)) {
                    throw new Exception(sprintf(
                        /* translators: %s: comma-separated term days, e.g. "14, 30" */
                        __('Clear or correct the surcharge limit of 0 on these terms before enabling a percentage surcharge: %s. A limit of 0 charges nothing at all; to charge nothing on a term, set its percentage and fixed fee to 0 and leave the limit empty.', 'twoinc-payment-gateway'),
                        implode(', ', $zero_cap_days)
                    ));
                }
            }
            return $value;
        }

        /**
         * Enforce that a saved surcharge tax treatment is one of the modes
         * actually OFFERED (WooCommerce's default select validation sanitises
         * but does not enforce option-list membership). The '' placeholder
         * is only storable while surcharges are (staying) disabled — with
         * surcharges enabled a real treatment must be selected; there is no
         * silent fall-back to Standard at save time.
         */
        public function validate_surcharge_tax_treatment_field($key, $value)
        {
            $value = is_scalar($value) ? trim((string) $value) : '';
            if ($value === '') {
                $type = $this->get_sibling_field_save_value('surcharge_type');
                if (in_array($type, ['percentage', 'fixed', 'fixed_and_percentage'], true)) {
                    throw new Exception(__('Select a surcharge tax treatment — surcharges cannot be used without one.', 'twoinc-payment-gateway'));
                }
                return '';
            }
            // The never-taxed mode is refused outright, with its own message
            // (TWO-25279). Removing it from the dropdown is a UI rule only;
            // without this check a crafted POST would still persist a fee
            // that is untaxed on every order. There is no already-stored
            // exemption — a shop sitting on the mode is told to pick a real
            // treatment, not allowed to re-save it.
            if ($this->is_never_taxed_surcharge_treatment($value)) {
                throw new Exception(__('That surcharge tax treatment leaves the surcharge untaxed for every destination and is no longer available. Create a tax class with a 0% rate and select it as the surcharge tax class instead.', 'twoinc-payment-gateway'));
            }
            // Against the OFFERED list, not a hardcoded mode list, so
            // option-list membership is enforced server-side rather than
            // being a UI convention a crafted POST can walk past. Mirrors
            // validate_surcharge_tax_class_field below.
            if (!array_key_exists($value, $this->get_surcharge_tax_treatment_options())) {
                throw new Exception(__('Surcharge tax treatment must be one of the offered modes.', 'twoinc-payment-gateway'));
            }
            return $value;
        }

        /**
         * Enforce that a saved surcharge tax class is one of the store's
         * live tax classes ('' = none selected is allowed; the effective
         * treatment then degrades to standard). Guards against a tampered
         * or stale POST persisting a slug that WC_Cart_Fees::add_fee()
         * would silently tax as Standard.
         */
        public function validate_surcharge_tax_class_field($key, $value)
        {
            $value = trim((string) $value);
            if ($value === '') {
                return '';
            }
            if (!array_key_exists($value, $this->get_surcharge_tax_class_options())) {
                throw new Exception(__('Surcharge tax class must be one of the store\'s existing tax classes.', 'twoinc-payment-gateway'));
            }
            return $value;
        }

        /**
         * Render the per-term surcharge grid (WC Settings API custom field
         * `two_surcharge_grid`). One row per offered term, columns
         * fixed/percentage/cap, mirroring the Magento surcharge grid. Values
         * are stored as a single option array keyed by term days.
         */
        public function generate_two_surcharge_grid_html($key, $data)
        {
            $field_key = $this->get_field_key($key);
            $data = wp_parse_args($data, ['title' => '', 'description' => '']);
            $stored = $this->get_option($key);
            $stored = is_array($stored) ? $stored : [];
            $terms = class_exists('WC_Twoinc_Payment_Terms') ? WC_Twoinc_Payment_Terms::get_available_terms($this) : [];
            // Same currency guard as the save-validation: the grid must not claim a limit it won't enforce.
            $fixed_limit = $this->get_merchant_surcharge_limit();
            // The grid's values are denominated in the STORE currency — the
            // saved woocommerce_currency option, which is what
            // WC_Twoinc_Payment_Terms::build_buyer_fee_share() converts FROM.
            // Deliberately NOT get_woocommerce_currency(), which is the
            // ACTIVE currency of the current request: under a multicurrency
            // plugin an admin browsing in a non-default currency would be
            // told the grid is denominated in a currency the plugin never
            // reads it as.
            $currency_code = strtoupper((string) get_option('woocommerce_currency'));
            $fixed_limit_label = $fixed_limit && $fixed_limit['currency'] === $currency_code
                ? $this->format_surcharge_limit_label($fixed_limit)
                : '';
            // Shared trailing sentence on both percentage-bearing help
            // variants. %s is the currency SYMBOL, not the code.
            $limit_sentence = sprintf(
                /* translators: %s: store currency symbol, e.g. "€" */
                __('Enter a limit amount (in %s) if you do not want to charge your customer more than a specific amount. Leave the limit field empty if you don\'t want to impose a limit amount.', 'twoinc-payment-gateway'),
                html_entity_decode(get_woocommerce_currency_symbol($currency_code), ENT_QUOTES, 'UTF-8')
            );
            // Zero is NOT the way to express "no fee on this term" — the
            // grid refuses it on save. Say so next to the instruction that
            // otherwise invites it (TWO-25289).
            $limit_zero_sentence = __('A limit of 0 is not allowed. To charge nothing on a term, set the percentage and the fixed fee for that term to 0 instead.', 'twoinc-payment-gateway');
            // Stated only for fixed_and_percentage, the one method where the
            // distinction is load-bearing: the cap is applied to the summed
            // fee, so it can wipe the fixed fee as well as the percentage.
            $limit_whole_fee_sentence = __('The limit applies to the whole fee: the percentage and the fixed fee together, not the percentage alone.', 'twoinc-payment-gateway');
            // One help paragraph per surcharge method, keyed by the method
            // slug so admin.js can switch between them. Composed here rather
            // than inline in the markup below so the template stays readable.
            $percentage_sentence = __('Enter the percentage of the fee\'s cost to you that you want the surcharge to recover. 100% means the fee no longer reduces your revenue at all.', 'twoinc-payment-gateway');
            $help_text = [];
            $help_text['fixed'] = __('Enter the amount you want to charge your customer.', 'twoinc-payment-gateway');
            if ($fixed_limit_label !== '') {
                $help_text['fixed'] .= ' ' . sprintf(
                    /* translators: %s: maximum fixed amount with currency, e.g. "EUR 25" */
                    __('Max %s.', 'twoinc-payment-gateway'),
                    $fixed_limit_label
                );
            }
            $help_text['percentage'] = $percentage_sentence . ' ' . $limit_sentence . ' ' . $limit_zero_sentence;
            $help_text['fixed_and_percentage'] = __('Enter the amount and percentage of the fee charged to you that you want to offset with a surcharge. Max 100%.', 'twoinc-payment-gateway')
                . ' ' . $limit_sentence . ' ' . $limit_whole_fee_sentence . ' ' . $limit_zero_sentence;

            ob_start();
            // Rendered rows mirror the SAVED offered set; admin.js keeps the
            // grid live against unsaved term ticks (rows keyed by data-days,
            // inputs named like the server-rendered ones) and toggles column
            // visibility from the surcharge method. Keep the classes and data
            // attributes in sync with the equivalent grid initialiser on the
            // other platforms.
            ?>
            <tr valign="top" class="twoinc-surcharge-grid-field">
                <th scope="row" class="titledesc"><label><?php echo wp_kses_post($data['title']); ?></label></th>
                <td class="forminp">
                    <?php // Grid, notes and help text share ONE width source: the
                    // container. The grid table is width:100% of it and the
                    // paragraphs are its children, so the help text below the
                    // grid wraps at exactly the grid's width and stays locked
                    // to it if that width ever changes. Without the container
                    // the help paragraphs are laid out against the full
                    // <td class="forminp">, which in a WooCommerce settings
                    // table runs to the page margin. ?>
                    <div class="twoinc-surcharge-grid-container">
                    <p class="twoinc-surcharge-grid-empty"<?php echo empty($terms) ? '' : ' style="display:none"'; ?>><?php esc_html_e('No payment terms are offered yet — configure the offered terms above first.', 'twoinc-payment-gateway'); ?></p>
                    <table class="widefat twoinc-surcharge-grid" data-field-key="<?php echo esc_attr($field_key); ?>"<?php echo empty($terms) ? ' style="display:none"' : ''; ?>>
                        <thead><tr>
                            <th><?php esc_html_e('Term (days)', 'twoinc-payment-gateway'); ?></th>
                            <th class="twoinc-col-fixed"><?php esc_html_e('Fixed', 'twoinc-payment-gateway'); ?></th>
                            <th class="twoinc-col-percentage"><?php esc_html_e('Percent of fee', 'twoinc-payment-gateway'); ?></th>
                            <th class="twoinc-col-limit"><?php esc_html_e('Limit', 'twoinc-payment-gateway'); ?></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($terms as $days) :
                            $row = isset($stored[$days]) && is_array($stored[$days]) ? $stored[$days] : []; ?>
                            <tr data-days="<?php echo esc_attr($days); ?>">
                                <td><?php echo esc_html($days); ?></td>
                                <td class="twoinc-col-fixed"><input type="text" name="<?php echo esc_attr($field_key); ?>[<?php echo esc_attr($days); ?>][fixed]" value="<?php echo esc_attr(isset($row['fixed']) ? $row['fixed'] : ''); ?>" style="width:90px" /></td>
                                <td class="twoinc-col-percentage"><input type="text" name="<?php echo esc_attr($field_key); ?>[<?php echo esc_attr($days); ?>][percentage]" value="<?php echo esc_attr(isset($row['percentage']) ? $row['percentage'] : ''); ?>" style="width:90px" /></td>
                                <td class="twoinc-col-limit"><input type="text" name="<?php echo esc_attr($field_key); ?>[<?php echo esc_attr($days); ?>][limit]" value="<?php echo esc_attr(isset($row['limit']) ? $row['limit'] : ''); ?>" style="width:90px" /></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php if ($data['description']) : ?>
                        <p class="description"><?php echo wp_kses_post($data['description']); ?></p>
                    <?php endif; ?>
                    <p class="description twoinc-surcharge-grid-currency-note"<?php echo empty($terms) ? ' style="display:none"' : ''; ?>><?php echo esc_html(sprintf(
                        /* translators: %s: store currency code, e.g. "EUR" */
                        __('Amounts are shown in %s.', 'twoinc-payment-gateway'),
                        $currency_code
                    )); ?></p>
                    <?php foreach ($help_text as $method => $sentence) : ?>
                        <p class="description twoinc-surcharge-grid-help twoinc-surcharge-grid-help--<?php echo esc_attr($method); ?>" style="display:none"><?php echo esc_html($sentence); ?></p>
                    <?php endforeach; ?>
                    </div>
                </td>
            </tr>
            <?php
            return ob_get_clean();
        }

        /**
         * The column keys are storage identifiers, so interpolating one raw
         * would put untranslated English inside a translated sentence.
         */
        private static function surcharge_grid_column_label(string $col): string
        {
            $labels = [
                'fixed'      => __('fixed fee', 'twoinc-payment-gateway'),
                'percentage' => __('percentage', 'twoinc-payment-gateway'),
                'limit'      => __('limit', 'twoinc-payment-gateway'),
            ];
            return $labels[$col] ?? $col;
        }

        /**
         * Validate + normalise the posted surcharge grid into an array keyed
         * by term days, each row holding the non-empty of fixed/percentage/
         * limit as canonical numeric strings. Empty cells are dropped; blank
         * rows omitted. Rejects negatives and out-of-range percentages.
         */
        public function validate_two_surcharge_grid_field($key, $value)
        {
            // Funding-partner cap on the per-term fixed fee (TWO-24954).
            // Only enforceable when the cap's currency matches the store
            // currency — Woo does no FX conversion (unlike Magento), so on
            // a mismatch the cap is skipped here and the backend enforces.
            // The posted amounts are STORE-denominated, so the comparison is
            // against the saved woocommerce_currency option and NOT against
            // get_woocommerce_currency() (the active request currency), which
            // would let an admin session in a non-default currency skip the
            // cap entirely (TWO-25268).
            $max_fixed = null;
            $limit = null;
            // Not judged when the identity is changing: the old cap is the wrong merchant's, the new one is not yet fetchable.
            if (!$this->identity_changing_in_save() && self::posts_fixed_fee($value)) {
                // Judged against the live cap, not a day-old cache.
                $this->refresh_merchant_record_caches(true);
                $limit = $this->get_merchant_surcharge_limit();
                if ($limit && $limit['currency'] === strtoupper((string) get_option('woocommerce_currency'))) {
                    $max_fixed = (float) $limit['amount'];
                }
            }

            // Whether the Cap column is VISIBLE for the surcharge type being
            // saved. It is shown only alongside a percentage, and admin.js
            // hides it otherwise — but a hidden input still posts, so a cap
            // stored while the type was percentage keeps arriving after the
            // merchant switches away. Refusing a zero there would fail the
            // whole save over a cell they can neither see nor clear, which is
            // the dead end the funding-partner cap note below already warns
            // about, so the zero rule is SKIPPED while the column is hidden.
            //
            // Skipped, not dropped: the cell's value is still stored, exactly
            // as the equally-inapplicable percentage cell's is. Deleting it
            // would silently discard a valid configured cap on any save made
            // while surcharges are disabled or fixed-only — a normal round
            // trip, and one that keeps percentages but would lose caps. A
            // legacy zero simply surfaces again when the column comes back
            // into view, which is where the merchant can act on it.
            //
            // Read from the POST, not the stored option: type and grid are
            // saved in the same request (TWO-25289).
            $cap_column_live = in_array(
                $this->get_sibling_field_save_value('surcharge_type'),
                ['percentage', 'fixed_and_percentage'],
                true
            );


            $clean = [];
            // A non-array POST means NO grid rows were rendered (empty term
            // list at render time) — fall through to the preservation loop
            // rather than wiping the stored grid.
            $posted = is_array($value) ? $value : [];
            foreach ($posted as $days => $cols) {
                $days = (int) $days;
                if ($days <= 0 || !is_array($cols)) {
                    continue;
                }
                $row = [];
                foreach (['fixed', 'percentage', 'limit'] as $col) {
                    $raw = isset($cols[$col]) ? trim(str_replace(',', '.', (string) $cols[$col])) : '';
                    if ($raw === '') {
                        continue;
                    }
                    if (!is_numeric($raw) || (float) $raw < 0) {
                        throw new Exception(sprintf(
                            /* translators: 1: grid column name, already translated; 2: term days */
                            __('Surcharge %1$s for the %2$s-day term must be a non-negative number.', 'twoinc-payment-gateway'),
                            self::surcharge_grid_column_label($col),
                            $days
                        ));
                    }
                    if ($col === 'percentage' && (float) $raw > 100) {
                        throw new Exception(sprintf(
                            /* translators: %s: term days */
                            __('Surcharge percentage for the %s-day term must be between 0 and 100.', 'twoinc-payment-gateway'),
                            $days
                        ));
                    }
                    // A cap of exactly 0 is refused (TWO-25289). It is never
                    // what a merchant means by it: the cap bounds the WHOLE
                    // fee line — the percentage part and the fixed fee
                    // together, not the percentage alone — so a cap of 0
                    // silently wipes a configured fixed fee as well, and
                    // nothing in the grid says so. The intent it gets
                    // mistaken for ("charge nothing on this term") is
                    // expressible directly, by entering 0 in the percentage
                    // and fixed cells. An EMPTY cap is a wholly legitimate
                    // configuration meaning "no cap" and never reaches here
                    // — the blank-cell `continue` above returns first, so
                    // absence and zero stay distinguishable.
                    // Shared with validate_surcharge_type_field via is_zero_cap
                    // so both fields refuse the same save on the same rule —
                    // see saved_zero_cap_term_days() for why one field alone
                    // was not enough. The helper rounds to the money precision
                    // rather than testing `=== 0.0`, so a sub-cent cap cannot
                    // pass here and then arrive as a hard cap of 0.00.
                    $cap_rounds_away = $col === 'limit' && self::is_zero_cap($raw);
                    if ($cap_rounds_away && $cap_column_live) {
                        throw new Exception(sprintf(
                            /* translators: %s: term days */
                            __('Surcharge limit for the %s-day term cannot be 0. To charge nothing on this term, set the percentage and the fixed fee to 0 instead, and leave the limit empty.', 'twoinc-payment-gateway'),
                            $days
                        ));
                    }
                    if ($col === 'fixed' && $max_fixed !== null && (float) $raw > $max_fixed) {
                        throw new Exception(sprintf(
                            /* translators: 1: term days, 2: maximum amount with currency */
                            __('Surcharge fixed amount for the %1$s-day term exceeds the maximum of %2$s.', 'twoinc-payment-gateway'),
                            $days,
                            $this->format_surcharge_limit_label($limit)
                        ));
                    }
                    $row[$col] = $raw;
                }
                if (!empty($row)) {
                    $clean[$days] = $row;
                }
            }

            // Preserve stored rows for terms whose row was NOT on the form.
            // A rendered row always posts its three inputs (even blank), so
            // absence from the POSTed array — not the live term set, which
            // can shift between render and save (backend-sourced, and the
            // sibling payment_terms_days field validates first) — is the
            // honest "never rendered" signal. A rendered-and-blanked row
            // posts its key, lands nothing in $clean, and is deliberately
            // dropped; an unrendered stored row survives untouched for the
            // term the backend (or the admin's ticks) later restores.
            //
            // Preserved rows deliberately bypass the funding-partner cap
            // check above: the admin can neither see nor fix a row that
            // was never rendered, so failing the whole save on it would be
            // a dead end. Save-time enforcement is UX parity with Magento;
            // the funding partner's backend is the authoritative
            // enforcement point for anything that slips through.
            $stored = $this->get_option($key);
            foreach (is_array($stored) ? $stored : [] as $days => $row) {
                $days = (int) $days;
                // A key only counts as "rendered" when it posted the row's
                // input array — a malformed scalar entry must not delete
                // the stored row as if it had been deliberately blanked.
                $was_rendered = array_key_exists($days, $posted) && is_array($posted[$days]);
                if ($days > 0 && is_array($row) && !$was_rendered && !isset($clean[$days])) {
                    $clean[$days] = $row;
                }
            }
            return $clean;
        }

        /** Whether the save in progress changes the API key or environment. */
        private function identity_changing_in_save(): bool
        {
            if ($this->identity_before_save === null) {
                return false;
            }
            $env = $this->get_sibling_field_save_value('checkout_env');
            // A refused environment is never stored, so it changes nothing (TWO-26604).
            $env_changing = $env !== $this->identity_before_save['checkout_env']
                && WC_Twoinc_Helper::is_environment_mode_save_allowed($env, $this->get_stored_checkout_env());
            return $this->get_sibling_field_save_value('api_key') !== $this->identity_before_save['api_key']
                || $env_changing;
        }

        /** Whether the posted grid carries a fixed fee for the cap to judge. */
        private static function posts_fixed_fee($posted): bool
        {
            foreach (is_array($posted) ? $posted : [] as $cols) {
                if (is_array($cols) && trim((string) ($cols['fixed'] ?? '')) !== '') {
                    return true;
                }
            }
            return false;
        }

        /**
         * Render the "Payment Terms" checkboxes (WC Settings API custom field
         * `two_payment_terms`). One checkbox per term the merchant's account
         * makes available (the merchant record's `available_terms`); the merchant
         * ticks which to offer the buyer. Stored as a single option array of
         * int day counts (the offered subset).
         */
        public function generate_two_payment_terms_html($key, $data)
        {
            $field_key = $this->get_field_key($key);
            $data = wp_parse_args($data, ['title' => '', 'description' => '', 'desc_tip' => false]);
            $stored = $this->get_option($key);
            $stored = is_array($stored) ? array_map('intval', $stored) : [];
            $options = $this->get_payment_term_day_options();
            if (count($stored) === 0 && count($options) > 0) {
                // Prepopulate the shortest available term so the form never loads
                // with no selection (a selection is mandatory on save).
                $days = array_map('intval', array_keys($options));
                sort($days);
                $stored = [$days[0]];
            }

            // Inline merchant-rate fee beside each checkbox. Brand overlays
            // opt out by setting the brand 'inline_term_fees' config to false;
            // default on.
            $inline_fees = WC_Twoinc_Brand::get('inline_term_fees');
            $show_fees = ($inline_fees === null) ? true : (bool) $inline_fees;

            ob_start();
            ?>
            <tr valign="top">
                <th scope="row" class="titledesc">
                    <label><?php echo wp_kses_post($data['title']); ?></label>
                    <?php echo $this->get_tooltip_html($data); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </th>
                <td class="forminp">
                    <?php if (empty($options)) : ?>
                        <p><?php echo esc_html($this->get_merchant_terms_notice()); ?></p>
                    <?php else : ?>
                    <fieldset class="twoinc-term-checkboxes"<?php echo $show_fees ? ' data-fees="1"' : ''; ?>>
                        <?php foreach ($options as $value => $label) :
                            $days = (int) $value; ?>
                            <label style="display:block;margin-bottom:4px">
                                <input type="checkbox"
                                       class="twoinc-term-checkbox"
                                       name="<?php echo esc_attr($field_key); ?>[]"
                                       value="<?php echo esc_attr($days); ?>"
                                       <?php checked(in_array($days, $stored, true)); ?> />
                                <?php echo esc_html($label); ?>
                                <?php if ($show_fees) : ?>
                                    <span class="twoinc-term-fee" data-term="<?php echo esc_attr($days); ?>" style="color:#666"></span>
                                <?php endif; ?>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                    <?php endif; ?>
                </td>
            </tr>
            <?php
            return ob_get_clean();
        }

        /**
         * Validate the posted "Payment Terms" checkboxes into a sorted array of
         * unique int day counts, restricted to the merchant's available terms.
         *
         * A selection is mandatory on save. "No selection" is well-defined
         * internally (an empty offer refuses every order at create), but
         * it gives the merchant no feedback on the resulting behaviour, so we
         * insist on a selection every time they save. The custom-days sibling
         * field (posted in the same form) also satisfies it, so a single
         * off-preset term may be offered alone.
         */
        public function validate_two_payment_terms_field($key, $value)
        {
            $stored = $this->get_option($key);
            $stored = is_array($stored) ? array_values(array_unique(array_map('intval', $stored))) : [];

            // Cache-only read: the list the checkboxes were rendered from.
            $allowed = array_map('intval', array_keys($this->get_payment_term_day_options()));

            // Unresolved (or explicitly empty) backend set: the checkboxes
            // were never rendered, so an empty POST is not a merchant
            // choice — keep the stored selection untouched rather than
            // erasing it or throwing the mandatory-selection error (a fresh
            // install's first API-key save lands here).
            if (count($allowed) === 0) {
                return $stored;
            }

            // Non-destructive against a list that narrowed between render
            // and save: a previously saved day stays saveable even if the
            // current backend list no longer carries it. The read-time
            // intersect in WC_Twoinc_Payment_Terms enforces the live list;
            // save-time filtering must not permanently erase the tick.
            $allowed = array_values(array_unique(array_merge($allowed, $stored)));

            $clean = [];
            if (is_array($value)) {
                foreach ($value as $day) {
                    $day = (int) $day;
                    if ($day > 0 && in_array($day, $allowed, true)) {
                        $clean[] = $day;
                    }
                }
            }
            $clean = array_values(array_unique($clean));
            sort($clean);

            $custom_key = $this->get_field_key('payment_terms_custom_days');
            $posted_custom = WC_Twoinc_Stored_Term::days($_POST[$custom_key] ?? null); // phpcs:ignore WordPress.Security.NonceVerification.Missing

            // The deprecated sibling holds a term the merchant record offers as a standard one; it
            // belongs on that term's checkbox instead.
            if ($this->custom_term_folds_in($posted_custom) && !in_array($posted_custom, $clean, true)) {
                $clean[] = $posted_custom;
                sort($clean);
            }

            // Counted only where checkout would offer it, else a save with no ticks at all leaves
            // the shop offering no term and withholding the method, with nothing said.
            $reaches_checkout = WC_Twoinc_Stored_Term::reaches_checkout(
                $posted_custom,
                $this->get_merchant_available_terms()
            );
            if (count($clean) === 0 && !$reaches_checkout) {
                throw new Exception(__('Select at least one payment term or enter a custom term.', 'twoinc-payment-gateway'));
            }
            return $clean;
        }

        /**
         * True where the stored term is one the merchant record offers as a standard term, so the
         * save folds it onto that term's checkbox. An unresolvable offered set matches nothing
         * rather than everything, so an API outage cannot delete a migration value.
         *
         * @param int|null $days
         */
        private function custom_term_folds_in($days): bool
        {
            if ($days === null) {
                return false;
            }
            $offered = $this->get_merchant_available_terms();

            return count($offered) > 0 && in_array($days, $offered, true);
        }

        /** Names End-of-Month semantics in the legacy help text only where that type is stored. */
        private function legacy_custom_term_description(string $days): string
        {
            if ($this->get_option('payment_terms_type') === 'end_of_month') {
                return sprintf(
                    /* translators: %s is the stored number of days. */
                    __('Legacy setting. This offers a custom term of %s days after the end of the month. It is no longer supported and cannot be edited. Choose Remove to withdraw it, or use the payment terms above to change what you offer.', 'twoinc-payment-gateway'),
                    $days
                );
            }

            return sprintf(
                /* translators: %s is the stored number of days. */
                __('Legacy setting. This offers a custom term of %s days from fulfilment. It is no longer supported and cannot be edited. Choose Remove to withdraw it, or use the payment terms above to change what you offer.', 'twoinc-payment-gateway'),
                $days
            );
        }

        /**
         * Render the deprecated "Custom payment terms (days)" field as keep-or-remove, so the only
         * edit the merchant is offered is the only one the save accepts. The row is
         * hidden where nothing is stored and where the value folds into an offered term's
         * checkbox — hidden but still posted, which is what lets that fold-in happen.
         */
        public function generate_two_custom_payment_days_html($key, $data)
        {
            $field_key = $this->get_field_key($key);
            $defaults  = array(
                'title'    => '',
                'disabled' => false,
                'class'    => '',
                'css'      => '',
                'desc_tip' => false,
            );
            $data = wp_parse_args($data, $defaults);
            $stored = $this->stored_custom_payment_term();
            $days = WC_Twoinc_Stored_Term::days($stored);
            $data['description'] = $this->legacy_custom_term_description(
                esc_html($days === null ? $stored : (string) $days)
            );
            $hidden = WC_Twoinc_Stored_Term::is_blank($stored) || $this->custom_term_folds_in($days);
            $keep_label = $days === null
                ? $stored
                : sprintf(__('%s days', 'twoinc-payment-gateway'), $days);
            ob_start();
            ?>
            <tr valign="top" class="twoinc-custom-payment-days-field" <?php echo $hidden ? 'style="display:none;"' : ''; ?>>
                <th scope="row" class="titledesc">
                    <label for="<?php echo esc_attr($field_key); ?>"><?php echo wp_kses_post($data['title']); ?> <?php echo $this->get_tooltip_html($data); // WPCS: XSS ok.
                    ?></label>
                </th>
                <td class="forminp">
                    <fieldset>
                        <legend class="screen-reader-text"><span><?php echo wp_kses_post($data['title']); ?></span></legend>
                        <select class="select <?php echo esc_attr($data['class']); ?>" name="<?php echo esc_attr($field_key); ?>" id="<?php echo esc_attr($field_key); ?>" style="<?php echo esc_attr($data['css']); ?>" <?php disabled($data['disabled'], true); ?>>
                            <?php if ($stored !== '') : ?>
                                <option value="<?php echo esc_attr($stored); ?>" selected="selected"><?php echo esc_html($keep_label); ?></option>
                            <?php endif; ?>
                            <option value=""><?php echo esc_html(__('Remove', 'twoinc-payment-gateway')); ?></option>
                        </select>
                        <?php echo $this->get_description_html($data); // WPCS: XSS ok.
                        ?>
                    </fieldset>
                </td>
            </tr>
            <?php
            return ob_get_clean();
        }

        /**
         * The deprecated custom term may be removed but never replaced, whatever writes the
         * settings row: the admin form is one of several routes to it, and the REST settings
         * endpoint runs none of the field validators.
         *
         * @param mixed $value
         * @param mixed $option
         * @param mixed $old_value
         * @return mixed
         */
        public static function keep_stored_custom_payment_term($value, $option, $old_value)
        {
            if (!is_array($value) || !is_string($option) || substr($option, -9) !== '_settings') {
                return $value;
            }
            if ($option !== 'woocommerce_' . WC_Twoinc_Brand::get('gateway_id') . '_settings') {
                return $value;
            }
            // No row yet on a fresh install, so the stored term is nothing and any value is a change.
            $stored = is_array($old_value)
                ? WC_Twoinc_Stored_Term::text($old_value['payment_terms_custom_days'] ?? '')
                : '';
            if (!array_key_exists('payment_terms_custom_days', $value)) {
                // A write that omits the row would drop the value; only an empty one removes it.
                $value['payment_terms_custom_days'] = $stored;

                return $value;
            }
            $raw = $value['payment_terms_custom_days'];
            $posted = WC_Twoinc_Stored_Term::text($raw);
            if (!is_scalar($raw) || ($posted !== '' && $posted !== $stored)) {
                $value['payment_terms_custom_days'] = $stored;
            }

            return $value;
        }

        /**
         * The persisted custom term. Read off the settings row, not $this->settings: the save
         * compares against what is stored, whatever the in-memory copy holds.
         */
        private function stored_custom_payment_term(): string
        {
            $saved = get_option($this->get_option_key(), null);

            return is_array($saved) ? WC_Twoinc_Stored_Term::text($saved['payment_terms_custom_days'] ?? '') : '';
        }

        /**
         * Why the posted custom term cannot be saved, or null where it can. Removal is the only
         * edit accepted, and a stored value that is not a number of days blocks the save while it
         * stands: hiding or silently dropping it would leave nothing to correct.
         *
         * @param mixed $posted
         */
        private function custom_payment_term_refusal($posted): ?string
        {
            $posted = WC_Twoinc_Stored_Term::text(wp_unslash($posted));
            if ($posted !== '' && $posted !== $this->stored_custom_payment_term()) {
                return __('Custom payment terms (days) can only be removed, not changed.', 'twoinc-payment-gateway');
            }
            if (WC_Twoinc_Stored_Term::is_unusable($posted)) {
                return sprintf(
                    /* translators: %s is the unusable stored value. */
                    __('Custom payment terms (days) holds "%s", which is not a usable number of days. Choose Remove on that field to clear it.', 'twoinc-payment-gateway'),
                    $posted
                );
            }

            return null;
        }

        /**
         * The deprecated custom term may be removed but never replaced, and clears itself once the
         * merchant record offers the same term as a standard one — announced, since the merchant
         * did not ask for it and the checkbox above is where it lands.
         */
        public function validate_payment_terms_custom_days_field($key, $value)
        {
            // Only an empty row removes the value: a post that carries no row, or something other
            // than a value, leaves it alone. The admin form always posts a row.
            if (!is_scalar($value)) {
                return $this->stored_custom_payment_term();
            }

            $refusal = $this->custom_payment_term_refusal($value);
            if ($refusal !== null) {
                throw new Exception($refusal);
            }

            $posted = WC_Twoinc_Stored_Term::text(wp_unslash($value));
            $days = WC_Twoinc_Stored_Term::days($posted);
            if ($this->custom_term_folds_in($days)) {
                WC_Admin_Settings::add_message(sprintf(
                    /* translators: %s is the stored number of days. */
                    __('Custom payment terms (days) of %s is now one of the standard terms you offer, so it has been selected under Payment terms and the custom field cleared.', 'twoinc-payment-gateway'),
                    $days
                ));
                return '';
            }

            return $posted;
        }

        /**
         * Coerce the saved default to a term actually being offered. The
         * offered set is computed from the POSTed sibling fields (they save in
         * the same request, so the stored options are stale here), mirroring
         * the offered set the admin JS rebuilds the dropdown from. A posted
         * default that is not offered — including the empty Automatic option —
         * is stored empty, leaving the choice to get_default_term().
         */
        public function validate_default_payment_term_field($key, $value)
        {
            $options = $this->get_payment_term_day_options();

            // Unresolved backend list: the checkbox field never rendered,
            // so nothing (or only the custom term) posted — that is not a
            // merchant decision about the default. Keep the stored value
            // BEFORE the custom-term append below, or a saved custom term
            // would silently repoint the default on an API-blip save. Same
            // degrade path as validate_two_payment_terms_field; read-time
            // get_default_term repairs any residual incoherence.
            if (count($options) === 0) {
                $current = $this->get_option($key);
                return is_scalar($current) ? (string) $current : '';
            }

            $offered = [];
            // Same union as validate_two_payment_terms_field: a previously
            // saved day survives a backend list that narrowed between render
            // and save, so the default must not be repointed off it either.
            $stored = $this->get_option('payment_terms_days');
            $stored = is_array($stored) ? array_map('intval', $stored) : [];
            $allowed = array_map('intval', array_keys($options));
            $allowed = array_values(array_unique(array_merge($allowed, $stored)));

            $terms_key = $this->get_field_key('payment_terms_days');
            $posted_terms = isset($_POST[$terms_key]) ? (array) $_POST[$terms_key] : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing
            foreach ($posted_terms as $day) {
                $day = (int) $day;
                if ($day > 0 && in_array($day, $allowed, true)) {
                    $offered[] = $day;
                }
            }

            $custom_key = $this->get_field_key('payment_terms_custom_days');
            $posted_custom = WC_Twoinc_Stored_Term::days($_POST[$custom_key] ?? null); // phpcs:ignore WordPress.Security.NonceVerification.Missing
            if ($posted_custom !== null) {
                $offered[] = $posted_custom;
            }

            $offered = array_values(array_unique($offered));
            sort($offered);

            // Nothing offered at all is the selection validate_two_payment_terms_field refuses, so
            // the stored terms stand and the default that pointed at them must stand with them —
            // computing Automatic from a rejected selection changes a setting nobody edited.
            if (count($offered) === 0) {
                $current = $this->get_option($key);
                return is_scalar($current) ? (string) $current : '';
            }

            $value = (int) $value;
            if (in_array($value, $offered, true)) {
                return (string) $value;
            }
            // Automatic: get_default_term() owns the choice, so a stored day
            // count never outranks the merchant's own default term or the
            // 30-day preference.
            return '';
        }

        /**
         * Assemble the checkout payment-box description.
         *
         * Block order is cross-platform parity: brand tagline directly under
         * the method title, then the term chips, then the sole-trader toggle.
         *
         * WooCommerce core renders the method title and the gateway icon
         * together inside the payment method's <label>, and this
         * description in the payment box below it. The tagline therefore
         * leads the description box rather than sitting inside the label:
         * a tagline may carry a link, and an <a> inside a <label for>
         * both toggles the radio and follows the href.
         */
        public function build_payment_description()
        {
            return $this->get_pay_subtitle()
                . $this->get_pay_box_description();
        }

        /**
         * The brand's terms page, or '' when the brand declares none — which
         * is the consent's only off switch. A declared path is
         * resolved against the brand's checkout host, so it follows
         * checkout_env; an absolute URL is taken verbatim.
         */
        public function get_terms_page_url()
        {
            $declared = WC_Twoinc_Brand::get('payment_terms_link');
            $declared = is_string($declared) ? trim($declared) : '';
            if ($declared === '') {
                return '';
            }

            $url = parse_url($declared, PHP_URL_SCHEME)
                ? $declared
                : WC_Twoinc_Helper::get_environment_host('checkout', $this) . '/' . ltrim($declared, '/');

            return apply_filters('twoinc_terms_page_url', $url);
        }

        /**
         * Whether this plugin renders the consent itself. An overlay still
         * rendering its own returns false here, so the two never both appear
         * during a staged rollout.
         */
        public function renders_terms_consent()
        {
            return $this->get_terms_page_url() !== ''
                && apply_filters('twoinc_render_terms_consent', true) !== false;
        }

        /**
         * Refusal shown when the order is placed with the consent unticked —
         * client-side and by process_payment() alike, so both state the same
         * sentence.
         */
        public static function get_terms_not_accepted_message()
        {
            return sprintf(
                /* translators: %s: the link text naming Two's terms, e.g. "payment terms". */
                __('You must accept %s to place order.', 'twoinc-payment-gateway'),
                __('payment terms', 'twoinc-payment-gateway')
            );
        }

        /**
         * The consent block, built once and emitted by both checkouts — the
         * classic one from `append_terms_consent_to_description()`, the Blocks
         * tile from the payment-method data it is handed.
         *
         * Never fold this into build_payment_description(): WooCommerce runs
         * that string through wp_kses_post(), which drops the checkbox and
         * leaves a consent the buyer cannot give.
         *
         * No HTML5 `required`: core hides the payment box of an unselected
         * method, and a required control inside a hidden box blocks the whole
         * form unfocusably. The gate is twoincTermsConsent plus
         * process_payment().
         */
        public function get_terms_consent_html()
        {
            if (!$this->renders_terms_consent()) {
                return '';
            }

            $link = sprintf(
                '<a href="%s" target="_blank" rel="noopener">%s</a>',
                esc_url($this->get_terms_page_url()),
                esc_html(__('payment terms', 'twoinc-payment-gateway'))
            );

            // The brand's own sentence when it declares one; gettext
            // extraction is static, so a brand template is never translatable
            // and the base default is (TWO-25270's rule, same as the tagline).
            $template = WC_Twoinc_Brand::get('payment_terms_text');
            $template = is_string($template) && trim($template) !== ''
                ? $template
                /* translators: %1$s: a link to the brand's terms page; %2$s: the provider's full name. */
                : __('I accept the %1$s and authorize %2$s to process my data automatically.', 'twoinc-payment-gateway');

            // Emitted unescaped below, so the anchor-only escaper is the whole
            // trust boundary on this sentence.
            $message = WC_Twoinc_Helper::escape_anchor_only_html(sprintf(
                $template,
                $link,
                WC_Twoinc_Brand::get('provider_full_name')
            ));

            // aria-labelledby rather than a wrapping label: the sentence
            // carries the terms link, and a link inside a label makes
            // activation ambiguous.
            return sprintf(
                '<div class="twoinc-terms-consent">
                    <div class="twoinc-terms-row">
                        <input type="checkbox" id="%1$s" name="%1$s" value="1" aria-labelledby="twoinc-terms-text" aria-required="true" />
                        <span class="twoinc-terms-text" id="twoinc-terms-text">%2$s</span>
                    </div>
                    <div class="twoinc-terms-error hidden" role="alert">%3$s</div>
                </div>',
                esc_attr(self::TERMS_CONSENT_FIELD),
                $message,
                esc_html(self::get_terms_not_accepted_message())
            );
        }

        /**
         * The classic checkout's emitter. A filter rather than part of the
         * description string because core runs that string through
         * wp_kses_post(), which drops the checkbox, then runs this filter on
         * the result — so the consent reaches `.payment_box` intact and rides
         * core's show/hide of the selected method.
         *
         * @param string $description
         * @param string $gateway_id
         *
         * @return string
         */
        public function append_terms_consent_to_description($description, $gateway_id)
        {
            if ($gateway_id !== $this->id) {
                return $description;
            }

            return $description . $this->get_terms_consent_html();
        }

        /** @return bool */
        private static function terms_consent_given()
        {
            $posted = array_key_exists(self::TERMS_CONSENT_FIELD, $_POST)
                ? sanitize_text_field($_POST[self::TERMS_CONSENT_FIELD])
                : '';

            return in_array($posted, ['1', 'on', 'true'], true);
        }

        /**
         * Brand tagline shown directly under the payment-method title.
         *
         * Returns ONLY the tagline; the about control renders beside the
         * method title instead (see locate_payment_method_template).
         *
         * The SENTENCE lives here as a literal msgid; the brand supplies only
         * the FAQ link TARGET ('checkout_subtitle_faq_url'). gettext
         * extraction is static, so a variable msgid never reaches
         * languages/*.po and could not be translated at all — a brand's
         * source-language tagline would render verbatim on every locale
         * (TWO-25270).
         */
        public function get_pay_subtitle()
        {
            // Merchant-configured free-text subtitle (TWO-25386) takes
            // priority over the brand's default FAQ tagline below — a
            // single-field equivalent of PrestaShop's per-language subtitle.
            // WooCommerce has no per-language multistore model the way
            // PrestaShop does, so this is one field for the whole shop; a
            // merchant needing per-language copy should use a string-
            // translation plugin (WPML, Loco Translate) the same way the
            // rest of this plugin's __() strings are made translatable.
            // Plain escaped text with no link (TWO-27109): markup saved before
            // that rule shows as its words. Tested after stripping, so copy
            // that is only markup emits no empty subtitle element.
            $custom_subtitle = trim(wp_strip_all_tags((string) $this->get_option('payment_subtitle')));
            if ($custom_subtitle !== '') {
                return sprintf('<div class="twoinc-payment-subtitle">%s</div>', esc_html($custom_subtitle));
            }

            // Escape first, then test: esc_url returns '' for a disallowed
            // scheme, and a tagline whose "read more" points at the current
            // page is worse than no tagline. is_string guards a brand
            // declaring an array, which esc_url would fatal on.
            $faq_url = WC_Twoinc_Brand::get('checkout_subtitle_faq_url');
            $faq_url = is_string($faq_url) ? esc_url($faq_url) : '';
            if (!$faq_url) {
                return '';
            }

            $subtitle = sprintf(
                /* translators: %1$s opens and %2$s closes a link to the brand's FAQ page. */
                __('For all companies, %1$sread more%2$s.', 'twoinc-payment-gateway'),
                sprintf('<a href="%s" target="_blank" rel="noopener">', $faq_url),
                '</a>'
            );

            // The subtitle is emitted unescaped by its caller, so the
            // anchor-only escaper is the whole trust boundary on it: the
            // brand FAQ "read more" link survives and nothing else does.
            $subtitle = WC_Twoinc_Helper::escape_anchor_only_html($subtitle);
            if ($subtitle === '') {
                return '';
            }

            return sprintf('<div class="twoinc-payment-subtitle">%s</div>', $subtitle);
        }

        /**
         * Serve this plugin's copy of checkout/payment-method.php, which
         * renders the about control between the method's </label> and its
         * .payment_box — core offers no other seam beside the title that is
         * outside the label.
         *
         * A theme's own override wins: $template still points inside
         * WooCommerce only when nothing earlier in wc_locate_template's
         * search order matched.
         *
         * @param string $template
         * @param string $template_name
         *
         * @return string
         */
        public static function locate_payment_method_template($template, $template_name)
        {
            if ($template_name !== 'checkout/payment-method.php') {
                return $template;
            }
            if (!defined('WC_PLUGIN_FILE') || strpos((string) $template, dirname(WC_PLUGIN_FILE)) !== 0) {
                return $template;
            }
            $override = WC_TWOINC_PLUGIN_PATH . 'templates/checkout/payment-method.php';

            return file_exists($override) ? $override : $template;
        }

        /**
         * Whether checkout will load this plugin's copy of
         * checkout/payment-method.php — asked rather than remembered, because
         * WooCommerce instantiates its own gateway object for the methods
         * list and caches the located path.
         */
        private static function payment_method_template_is_ours()
        {
            if (!function_exists('wc_locate_template')) {
                return false;
            }

            return wc_locate_template('checkout/payment-method.php')
                === WC_TWOINC_PLUGIN_PATH . 'templates/checkout/payment-method.php';
        }

        /**
         * The about control for a checkout whose payment-method template is a
         * theme's rather than this plugin's. Such a theme never renders the
         * control at all, and the premium themes this repo ships checkout CSS
         * for are exactly the ones that override that template.
         *
         * The description renders inside .payment_box, which core hides until
         * the method is chosen, so on those themes the control is an icon at
         * the foot of a collapsed box rather than one beside the title.
         *
         * A Blocks checkout takes neither route: its tile is built by
         * WC_Twoinc_Blocks_Support, which hands the about control to the
         * client as its own field.
         *
         * @param string $description
         * @param string $gateway_id
         *
         * @return string
         */
        public function append_about_block_to_description($description, $gateway_id)
        {
            if ($gateway_id !== $this->id || self::payment_method_template_is_ours()) {
                return $description;
            }

            return $description . $this->get_about_block_html();
        }

        /**
         * The about control, wrapped, rendered between the payment method's
         * </label> and its .payment_box by this plugin's copy of core's
         * checkout/payment-method.php. Public because that template calls it
         * on the gateway it was handed, and its absence on every other
         * gateway is what scopes the override to this one.
         *
         * The twoinc_about_html filter seam is untouched and still applies
         * inside get_abt_twoinc_html; an empty result renders no wrapper, so
         * a brand with no about page contributes nothing at all.
         */
        public function get_about_block_html()
        {
            $about = $this->get_abt_twoinc_html();

            // A div, not a span: the tooltip body holds <p>s, which a span's
            // phrasing-only content model forbids.
            return $about === '' ? '' : sprintf('<div class="abt-twoinc">%s</div>', $about);
        }

        /**
         * The configured Title verbatim - no term suffix, no placeholder
         * substitution - or the default title when it is blank.
         */
        public function get_pay_title()
        {
            $configured = trim((string) $this->get_option('title'));

            return $configured === ''
                ? self::default_pay_title()
                : __($configured, 'twoinc-payment-gateway');
        }

        /**
         * The title shown while none is saved: the brand's default in the
         * shop's language, never stored (TWO-27109). The Two default is a
         * literal msgid so it reaches the catalogues; a variable one is not
         * extracted.
         */
        public static function default_pay_title(): string
        {
            $default = (string) WC_Twoinc_Brand::get('title_default');
            if ($default === 'Business invoice') {
                return __('Business invoice', 'twoinc-payment-gateway');
            }
            return $default !== '' ? __($default, 'twoinc-payment-gateway') : (string) WC_Twoinc_Brand::get('product_name');
        }

        /** Every English title earlier versions stored at install, exactly as stored. */
        private const ENGLISH_INSTALL_TITLES = [
            'Pay with Tillit',
            'Pay in 15 days with invoice',
            'Business invoice 30 days',
            'Business invoice %s days',
            'Business invoice - %s days',
            'Business invoice',
        ];

        /**
         * Once per shop: clear a saved title that is exactly one of the
         * English titles earlier versions stored at install, so the shop shows
         * the default in its own language (TWO-27109). The subtitle is never
         * touched. Marked done even with nothing stored, so a title typed
         * later is never cleared.
         *
         * @return void
         */
        private function clear_english_install_title()
        {
            $done = WC_Twoinc_Brand::prefixed_name('english_install_title_cleared');
            if (get_option($done)) {
                return;
            }
            if (is_array(get_option($this->get_option_key(), null)) && is_array($this->settings)) {
                $title = $this->settings['title'] ?? null;
                if (is_string($title) && in_array($title, self::ENGLISH_INSTALL_TITLES, true)) {
                    $this->settings['title'] = '';
                    update_option($this->get_option_key(), $this->settings);
                }
            }
            update_option($done, '1');
        }

        /**
         * Re-verify the stored key on the gateway's own settings screen. The
         * hook fires on every wp-admin request, so without the screen check an
         * unreachable API blocked the whole administration area.
         *
         * @param string $hook_suffix current admin page, from the hook.
         */
        public function verify_api_key_action($hook_suffix = '')
        {
            if (!$this->is_gateway_settings_screen((string) $hook_suffix)) {
                return;
            }

            $api_key = (string) $this->get_option('api_key');
            if ($api_key === '') {
                return;
            }

            // A cached verdict spares the call, EXCEPT a cached 'ok' with no
            // merchant identity: the Validate button caches an 'ok' for a
            // TYPED key, and only a live check of the STORED key persists
            // merchant_id.
            $cached = get_transient(self::verification_cache_key($api_key));
            if (is_array($cached) && isset($cached['status'])) {
                if ($cached['status'] !== 'ok' || (string) $this->get_merchant_id() !== '') {
                    return;
                }
            }

            // Feeds the checkout-side cache too, so a merchant who just fixed
            // a broken key doesn't wait out API_KEY_VERIFICATION_TTL for
            // checkout to notice (TWO-25326 follow-up).
            $this->cache_verification_result(
                $api_key,
                $this->verify_api_key(null, self::ADMIN_API_KEY_VERIFICATION_TIMEOUT)
            );
        }

        /** WooCommerce's settings page, Payments tab, this gateway's own section. */
        private function is_gateway_settings_screen(string $hook_suffix): bool
        {
            if ($hook_suffix !== 'woocommerce_page_wc-settings') {
                return false;
            }
            $tab = self::settings_query_arg('tab');
            $section = self::settings_query_arg('section');
            // WooCommerce's payment-gateway settings router accepts either the
            // gateway id or its sanitized class name as the section, and older
            // Manage links use the latter.
            $sections = [strtolower((string) $this->id), strtolower(sanitize_title(get_class($this)))];

            return $tab === 'checkout' && in_array($section, $sections, true);
        }

        /** Lower-cased scalar $_GET value; a nested array is not a section name. */
        private static function settings_query_arg(string $key): string
        {
            $value = $_GET[$key] ?? '';

            return is_string($value) ? strtolower((string) wp_unslash($value)) : '';
        }

        /**
         * @param mixed $api_key  string|null, as verify_api_key() takes.
         * @param int   $timeout  seconds. Callers evaluated inline in a
         *   customer-facing request (get_api_key_verification_status() on a
         *   cache miss) must pass a short timeout — WordPress's own
         *   wp_remote_request() default the underlying make_request() falls
         *   back to is 30s, which would otherwise block that page render for
         *   up to 30s while Two is unreachable (TWO-25326 follow-up).
         *   Admin-initiated checks (the settings page, on load or
         *   on typing) keep the longer default since a slower-but-certain
         *   answer is the right trade there.
         */
        public function verify_api_key($api_key = null, $timeout = 30)
        {
            $api_key_to_use = $api_key ?: $this->get_option('api_key');

            if (!$api_key_to_use || !$this->get_twoinc_checkout_host()) {
                // Nothing configured to verify — distinct from an actual
                // network failure below (TWO-25326 follow-up: an admin
                // needs to tell "not set up" apart from "Two is
                // unreachable"). categorize_verification_result() reads
                // this null the same way it always has.
                return;
            }

            $response = $this->make_request("/v1/merchant/verify_api_key", [], 'GET', [], $api_key_to_use, $timeout);

            if (!$response || is_wp_error($response)) {
                // Transport-level failure (network/timeout/no response) —
                // never a 401/403, so it must not be reported as "invalid
                // key" (TWO-25326 follow-up). categorize_verification_result()
                // maps this to 'unreachable'.
                return ['error' => 'unreachable', 'code' => null];
            }
            if (isset($response['body'])) {
                $body = json_decode($response['body'], true);
                $code = $response['response']['code'];
                if ($code == 200 && isset($body['id']) && is_scalar($body['id']) && (string) $body['id'] !== '' && !$api_key) {
                    // Only persist when verifying the saved API key. verify_api_key
                    // returns {id, short_name}; cache both for the settings display.
                    if ((string) $this->get_option('merchant_id') !== (string) $body['id']) {
                        // Different merchant resolved: the cached term list
                        // belongs to the old identity and must not be served
                        // (serve-stale would otherwise pin it — TWO-24812).
                        $this->invalidate_merchant_record_caches();
                    }
                    $this->update_option('merchant_id', $body['id']);
                    $this->update_option('merchant_short_name', isset($body['short_name']) ? (string) $body['short_name'] : '');
                }
                return ['body' => $body, 'code' => $code];
            }
            // A truthy, non-WP_Error response that lacks a 'body' key at all
            // is malformed/unexpected — NOT the same as "not configured"
            // (categorize_verification_result() would otherwise conflate
            // the two — TWO-25326 follow-up). Not reproducible via a real
            // wp_remote_request() response today, but a mocked/future
            // make_request() could hit it.
            return ['error' => 'malformed_response', 'code' => null];
        }

        /**
         * Categorizes verify_api_key()'s return value into buckets an admin
         * can act on ("is my key wrong, or is Two down") without exposing
         * the raw response body anywhere (TWO-25326 follow-up: every
         * non-200 response, including 5xx and network failures, was
         * previously reported identically as "API key is invalid", which
         * sent the admin chasing the wrong fix).
         *
         * Shared by the settings-page AJAX handler
         * (twoinc_ajax_verify_api_key in tillit-payment-gateway.php) and
         * get_api_key_verification_status() below, so both surfaces agree.
         *
         * @param array|null $result verify_api_key()'s return value.
         *
         * @return array{status: string, code: int|null} status is one of:
         *   'ok' (200 carrying a merchant record), 'invalid_key'
         *   (401/403), 'service_error' (5xx), 'unreachable'
         *   (network/timeout/no response), 'error' (any other code, and a
         *   200 with no merchant record), 'not_configured' (no key/host
         *   set).
         */
        public static function categorize_verification_result($result)
        {
            if (!is_array($result)) {
                return ['status' => 'not_configured', 'code' => null];
            }
            if (isset($result['error']) && $result['error'] === 'unreachable') {
                return ['status' => 'unreachable', 'code' => null];
            }
            $code = isset($result['code']) ? (int) $result['code'] : null;
            if ($code === 200) {
                // A captive portal or maintenance page answers 200 too; with no merchant record there is no identity to offer the method under.
                // An empty id is no record either: reported as 'ok' it left the
                // settings screen re-verifying on every load, never resolving
                // an identity.
                if (!isset($result['body']['id']) || !is_scalar($result['body']['id']) || (string) $result['body']['id'] === '') {
                    return ['status' => 'error', 'code' => $code];
                }
                return ['status' => 'ok', 'code' => $code];
            }
            if ($code === 401 || $code === 403) {
                return ['status' => 'invalid_key', 'code' => $code];
            }
            if ($code !== null && $code >= 500) {
                return ['status' => 'service_error', 'code' => $code];
            }
            return ['status' => 'error', 'code' => $code];
        }

        /**
         * Whether a category is a DEFINITIVE rejection of the stored key — Two
         * said no, or there is no key to say no to. The ONE definition of that
         * set; nothing else re-lists the categories.
         *
         * @param string $status one of categorize_verification_result()'s categories.
         *
         * @return bool
         */
        public static function is_definitive_key_failure($status)
        {
            return $status === 'invalid_key' || $status === 'not_configured';
        }

        /**
         * TTL for the cached verification status consulted by
         * is_available() and the checkout script bootstrap
         * (WC_Twoinc_Checkout::inject_cart_details()) — both can be
         * evaluated many times per page load (cart totals, order-review
         * refreshes), and a live HTTP call on every evaluation would be
         * needlessly expensive (TWO-25326 follow-up). Mirrors the
         * TTL-cache shape already used for sole-trader company types
         * (WC_Twoinc_Sole_Trader::CACHE_TTL_SECONDS), scaled down since a
         * wrong key or an outage should surface within minutes, not an
         * hour.
         */
        const API_KEY_VERIFICATION_TTL = 300;

        /**
         * Timeout (seconds) for the live call get_api_key_verification_status()
         * makes on a cache miss. Short and explicit because that call can
         * land inline in a customer-facing request — unlike the admin
         * settings page's own re-verification, which can afford
         * verify_api_key()'s longer default (TWO-25326 follow-up). Mirrors
         * WC_Twoinc_FX::FETCH_TIMEOUT's reasoning for the same constraint.
         */
        const API_KEY_VERIFICATION_TIMEOUT = 5;

        /** Bounded because it runs inline in a page render. */
        const ADMIN_API_KEY_VERIFICATION_TIMEOUT = 10;

        /**
         * Request-scoped memo so a single page load never reads the
         * transient (or fires a live call) more than once. Instance
         * property (not static): the gateway is a per-request singleton in
         * production, so this is equivalent there, but a static property
         * shared by name across every WC_Twoinc instance would leak one
         * test's (or, in theory, one API key's) cached verdict into
         * another's.
         */
        private $api_key_verification_memo = null;

        /**
         * Cached, categorized outcome of a live verify_api_key() call
         * against the CURRENTLY STORED api_key. Keyed by a hash of the key
         * itself, so a changed key always misses the cache and re-verifies
         * immediately; an unchanged key that starts failing (or recovers)
         * is re-checked at most every API_KEY_VERIFICATION_TTL seconds.
         *
         * @return array{status: string, code: int|null, body: array|null}
         */
        public function get_api_key_verification_status()
        {
            if ($this->api_key_verification_memo !== null) {
                return $this->api_key_verification_memo;
            }

            $api_key = $this->get_option('api_key');
            if (!$api_key) {
                return $this->api_key_verification_memo = ['status' => 'not_configured', 'code' => null, 'body' => null];
            }

            $cached = get_transient(self::verification_cache_key($api_key));
            if (is_array($cached) && isset($cached['status'])) {
                return $this->api_key_verification_memo = $cached;
            }

            // Short, explicit timeout: this can run inline in a
            // customer-facing request (cart/checkout/mini-cart — anywhere
            // WooCommerce core evaluates is_available()) on a cold cache.
            // The transient above only bounds how OFTEN this fires, not how
            // LONG a single miss can take — inheriting verify_api_key()'s
            // 30s admin-page default would let one unreachable-Two request
            // block that render for up to 30s (TWO-25326 follow-up).
            $result = $this->verify_api_key(null, self::API_KEY_VERIFICATION_TIMEOUT);
            return $this->cache_verification_result($api_key, $result);
        }

        /**
         * Categorizes $result and stores it under $api_key's cache slot —
         * the single place both the cache-miss path above AND a fresher
         * live check elsewhere (verify_api_key_action() on the settings
         * page, twoinc_ajax_verify_api_key()) feed their outcome into, so a
         * merchant who just fixed their key on the settings page doesn't
         * have to wait out the TTL for checkout to notice (TWO-25326
         * follow-up).
         *
         * @param string     $api_key
         * @param array|null $result verify_api_key()'s return value.
         *
         * @return array{status: string, code: int|null, body: array|null}
         */
        public function cache_verification_result($api_key, $result)
        {
            $status = self::categorize_verification_result($result);
            $status['body'] = ($status['status'] === 'ok' && isset($result['body'])) ? $result['body'] : null;
            // Checkout's cache is per key and speaks for the saved environment, so a
            // verdict from another environment, judged on a save, stays out of it.
            $saved_environment = $this->environment_under_judgement === null
                || $this->environment_under_judgement === WC_Twoinc_Helper::normalise_environment_mode($this->get_stored_checkout_env());
            if ($api_key && $saved_environment) {
                set_transient(self::verification_cache_key($api_key), $status, self::API_KEY_VERIFICATION_TTL);
            }
            if ($api_key) {
                $this->record_definitive_key_verdict((string) $api_key, $status['status']);
            }
            if ($api_key === $this->get_option('api_key') && $saved_environment) {
                $this->api_key_verification_memo = $status;
            }
            return $status;
        }

        /**
         * Brand-scoped transient key for one API key's cached verification
         * status. Routed through WC_Twoinc_Brand::prefixed_name() to match
         * the naming convention the plugin's other transient/option keys
         * already follow (see WC_Twoinc_FX), rather than a bare literal.
         *
         * @param string $api_key
         *
         * @return string
         */
        public static function verification_cache_key($api_key)
        {
            return WC_Twoinc_Brand::prefixed_name('api_key_status_' . md5($api_key));
        }

        /**
         * The api-key verdict is the only upstream failure that may withhold
         * the Two payment method, and only when it is a definitive rejection
         * (TWO-25326 follow-up). An unresolvable offerable-term set
         * does not withhold: the tile is offered with no term chips, and the
         * order is refused at create (TWO-27109).
         *
         * @return bool
         */
        public function is_available()
        {
            if (!parent::is_available()) {
                // Debug, not info: a deliberate setting is not a fault, but it
                // is the branch a merchant hunting an absent method hits first.
                $this->log_withheld_from_checkout(
                    sprintf('"Turn on/off" is "%s"', (string) $this->enabled),
                    null,
                    'debug'
                );
                return false;
            }
            $currency = (string) get_woocommerce_currency();
            if (!self::is_supported_currency($currency)) {
                $this->log_withheld_from_checkout(
                    sprintf('the basket currency %s is not one %s invoices in', $currency, WC_Twoinc_Brand::get('product_name')),
                    'currency'
                );
                return false;
            }
            $status = $this->get_api_key_verification_status();
            if (self::is_definitive_key_failure($status['status'])) {
                $this->log_withheld_from_checkout(sprintf(
                    'API key verification status "%s"%s',
                    $status['status'],
                    $status['code'] ? " (HTTP {$status['code']})" : ''
                ));
                return false;
            }
            // An order is never built on a mapping nobody chose (TWO-26309): Two is withheld until it is re-saved.
            if (null === self::read_tax_code_map()) {
                $this->log_withheld_from_checkout('the stored tax code mapping is unreadable; re-save "Tax codes for 0% lines", or use "Clear saved tax codes"');
                return false;
            }
            return true;
        }

        /** Whether Two invoices in this currency. */
        public static function is_supported_currency(string $currency): bool
        {
            return in_array(strtoupper(trim($currency)), self::SUPPORTED_CURRENCIES, true);
        }

        /** @var array<string, true> */
        private static $withhold_reasons_logged = [];

        /** The per-request guard is request state, and the suite shares a process. */
        public static function reset_withhold_log_guard(): void
        {
            self::$withhold_reasons_logged = [];
        }

        /**
         * Removing the gateway is invisible to the merchant — log the reason
         * once per request so a withhold doesn't read as the gateway simply
         * vanishing (mirrors apply_brand_availability_gate()'s own pattern).
         *
         * Keyed per reason, not once per request: a store hitting two of these
         * needs both named, and the reason set is finite.
         *
         * @param string|null $key groups reasons whose text varies per basket.
         */
        public function log_withheld_from_checkout(string $reason, ?string $key = null, string $level = 'info'): void
        {
            $guard = $key ?? $reason;
            if (isset(self::$withhold_reasons_logged[$guard]) || !function_exists('wc_get_logger')) {
                return;
            }
            self::$withhold_reasons_logged[$guard] = true;
            wc_get_logger()->{$level}(
                sprintf('%s hidden from checkout: %s', $this->id, $reason),
                ['source' => 'twoinc-payment-gateway']
            );
        }



        /** The states Two holds an order in once it has accepted the fulfilment that issues the invoice. */
        private const INVOICED_ORDER_STATES = ['FULFILLING', 'FULFILLED', 'DELIVERED', 'REFUNDED', 'PARTIALLY_REFUNDED'];

        /** Seconds the order screen waits for Two's order state before falling back to the WooCommerce status. */
        private const INVOICE_STATE_TIMEOUT = 5;

        /**
         * Whether Two holds an invoice for the order (TWO-27373). The WooCommerce status alone is not enough: an
         * order can be completed while Two refused the fulfilment, and Two can fulfil an order (merchant portal,
         * API) that WooCommerce still shows as processing. The recorded state answers without a call once it is
         * a fulfilled one or the terminal cancelled one, and so does an invoice number, which releases before 4.2.0 stored from the fulfilment
         * answer. Otherwise the recorded state may be stale, so Two's own state decides. Only when Two cannot
         * be read does the WooCommerce status decide, as it did before; the download then reports an invoice
         * that is not ready yet.
         *
         * @param WC_Order $order
         */
        public function has_invoice($order): bool
        {
            if ('' !== (string) $order->get_meta('invoice_number', true)) {
                return true;
            }
            $recorded = (string) $order->get_meta(WC_Twoinc_Brand::meta_key('order_state'), true);
            if (in_array($recorded, self::INVOICED_ORDER_STATES, true)) {
                return true;
            }
            if ('CANCELLED' === $recorded) {
                // Terminal: a cancelled order never gains an invoice, so the panel need not wait on Two.
                return false;
            }
            $twoinc_order_id = $this->get_twoinc_order_id($order);
            $response = $twoinc_order_id
                ? $this->make_request("/v1/order/{$twoinc_order_id}", [], 'GET', [], null, self::INVOICE_STATE_TIMEOUT)
                : null;
            $body = $response && !is_wp_error($response) && 200 === (int) wp_remote_retrieve_response_code($response)
                ? json_decode((string) wp_remote_retrieve_body($response), true)
                : null;
            if (is_array($body) && isset($body['state']) && is_string($body['state'])) {
                return in_array($body['state'], self::INVOICED_ORDER_STATES, true);
            }
            return in_array($order->get_status(), ['completed', 'refunded'], true);
        }

        public function add_invoice_credit_note_urls($order)
        {
            if (!WC_Twoinc_Helper::is_twoinc_order($order)) {
                return;
            }

            // Set by mark_refused_edit (TWO-26171).
            $not_sent_at = $order->get_meta(WC_Twoinc_Brand::meta_key('not_sent_at'));
            if ($not_sent_at) {
                print('<div class="notice notice-warning inline" style="clear:both;"><p>' . esc_html(sprintf(
                    __('Changes made to this order since %1$s UTC were not sent to %2$s. The %2$s invoice does not include them.', 'twoinc-payment-gateway'),
                    $not_sent_at,
                    WC_Twoinc_Brand::get('product_name')
                )) . '</p></div>');
            }

            if (!$this->has_invoice($order)) {
                return;
            }

            $twoinc_order_id = $this->get_twoinc_order_id($order);

            if ($twoinc_order_id) {
                // Route the downloads through the plugin's admin-ajax handler
                // (ajax_download_invoice) instead of linking straight at the
                // API: a direct link surfaces the raw 400 ORDER_NOT_FULFILLED
                // JSON when the order is still being fulfilled, while the
                // handler can check the order state and show a proper notice
                // (TWO-25041).
                $download_url = function ($variant) use ($order) {
                    return wp_nonce_url(
                        add_query_arg(
                            [
                                'action' => 'twoinc_download_invoice',
                                'order_id' => $order->get_id(),
                                'variant' => $variant,
                            ],
                            admin_url('admin-ajax.php')
                        ),
                        // Scope the token to the exact order + variant this
                        // link authorizes — not the shared twoinc_admin_csrf_token
                        // action the unrelated XHR handlers use.
                        "twoinc_download_invoice_{$order->get_id()}_{$variant}"
                    );
                };

                print('<div style="margin-top:20px;float:left;">');

                print('<p><a href="' . esc_url($download_url('original'))
                    . '"><button type="button" class="button">'
                    . sprintf(__('Download %s invoice', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'))
                    . '</button></a></p>');

                $refunded_payments = array_filter($order->get_refunds(), fn($refund) => $refund->get_refunded_payment());
                if (count($refunded_payments) > 0) {
                    print('<p><a href="' . esc_url($download_url('credit_note'))
                        . '"><button type="button" class="button">'
                        . sprintf(__('Download %s credit note', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'))
                        . '</button></a><p>');
                }

                print('</div>');
            }
        }

        /**
         * Timeout (seconds) for the admin invoice-download API calls. The
         * download is a blocking browser navigation that can chain up to
         * three serial requests (invoice fetch, order-state fetch, invoice
         * retry), so it uses a tighter timeout than make_request's default
         * 30s — scoped to this call site only.
         */
        private const INVOICE_DOWNLOAD_TIMEOUT = 10;

        /**
         * Resolve an admin invoice/credit-note download attempt into a
         * discriminated result — either the PDF bytes to stream or an admin
         * notice — implementing the ORDER_NOT_FULFILLED state check
         * (TWO-25041):
         *
         *   - invoice fetch OK → stream the PDF
         *   - 400 ORDER_NOT_FULFILLED → GET /v1/order/{id} and branch on state:
         *       FULFILLING → info notice "not ready yet, try again later"
         *       FULFILLED  → retry the invoice fetch once; error notice if it
         *                    fails again
         *       any other  → info notice naming the state
         *   - any other error → error notice (same terminal path as before
         *     the state check existed)
         *
         * Pure branching over make_request (no echo/exit/headers) so the
         * unit runner can cover every branch; ajax_download_invoice maps the
         * result to stream-or-redirect.
         *
         * @param $order WC_Order
         * @param string $variant 'original' | 'credit_note'
         *
         * @return array ['action' => 'stream', 'body' => string, 'filename' => string]
         *             | ['action' => 'notice', 'level' => 'info'|'error', 'message' => string]
         */
        public function resolve_invoice_download($order, $variant)
        {
            $product_name = WC_Twoinc_Brand::get('product_name');

            $twoinc_order_id = $this->get_twoinc_order_id($order);
            if (!$twoinc_order_id) {
                return [
                    'action' => 'notice',
                    'level' => 'error',
                    'message' => sprintf(__('No %s order reference is set for this order.', 'twoinc-payment-gateway'), $product_name),
                ];
            }

            $endpoint = "/v1/invoice/{$twoinc_order_id}/pdf";
            $params = ['lang' => WC_Twoinc_Helper::get_locale()];
            if ($variant === 'original') {
                $params['v'] = 'original';
            }

            $response = $this->make_request($endpoint, [], 'GET', $params, null, self::INVOICE_DOWNLOAD_TIMEOUT);

            if ($this->is_pdf_response($response)) {
                return $this->invoice_stream_result($response, $variant, $twoinc_order_id, $product_name);
            }

            if (is_wp_error($response)) {
                return $this->invoice_unreachable_notice($product_name);
            }

            $code = (int) wp_remote_retrieve_response_code($response);
            $body = json_decode(wp_remote_retrieve_body($response), true);
            $error_code = (is_array($body) && isset($body['error_code']) && is_string($body['error_code'])) ? $body['error_code'] : '';

            if ($code !== 400 || $error_code !== 'ORDER_NOT_FULFILLED') {
                // Any error other than ORDER_NOT_FULFILLED keeps today's
                // terminal-error behaviour.
                return $this->invoice_error_notice($response, $product_name);
            }

            // Invoice not ready: ask the API what state the order is in.
            $order_response = $this->make_request("/v1/order/{$twoinc_order_id}", [], 'GET', [], null, self::INVOICE_DOWNLOAD_TIMEOUT);
            $state = '';
            if (!is_wp_error($order_response) && (int) wp_remote_retrieve_response_code($order_response) === 200) {
                $order_body = json_decode(wp_remote_retrieve_body($order_response), true);
                if (is_array($order_body) && isset($order_body['state']) && is_string($order_body['state'])) {
                    $state = $order_body['state'];
                }
            }
            if ($state === '') {
                return $this->invoice_unreachable_notice($product_name);
            }

            if ($state === 'FULFILLING') {
                return [
                    'action' => 'notice',
                    'level' => 'info',
                    'message' => __('The invoice for this order is still being prepared. Please try again later.', 'twoinc-payment-gateway'),
                ];
            }

            if ($state === 'FULFILLED') {
                // The order claims fulfilled, so the 400 was likely a race —
                // retry once. No retry on other states (pointless).
                $retry = $this->make_request($endpoint, [], 'GET', $params, null, self::INVOICE_DOWNLOAD_TIMEOUT);
                if ($this->is_pdf_response($retry)) {
                    return $this->invoice_stream_result($retry, $variant, $twoinc_order_id, $product_name);
                }
                if (is_wp_error($retry)) {
                    return $this->invoice_unreachable_notice($product_name);
                }
                return $this->invoice_error_notice($retry, $product_name);
            }

            return [
                'action' => 'notice',
                'level' => 'info',
                'message' => sprintf(__('No %1$s invoice is available because the order is in state: %2$s.', 'twoinc-payment-gateway'), $product_name, $state),
            ];
        }

        /**
         * A response is streamable only if it is a 200 that actually carries
         * a PDF (content-type or %PDF- magic bytes) — never stream a JSON
         * error body as a .pdf.
         */
        private function is_pdf_response($response)
        {
            if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
                return false;
            }
            $content_type = wp_remote_retrieve_header($response, 'content-type');
            if (is_string($content_type) && stripos($content_type, 'application/pdf') !== false) {
                return true;
            }
            return strpos((string) wp_remote_retrieve_body($response), '%PDF-') === 0;
        }

        private function invoice_stream_result($response, $variant, $twoinc_order_id, $product_name)
        {
            $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $product_name), '-'));
            $kind = $variant === 'credit_note' ? 'credit-note' : 'invoice';
            // The order id is order meta (normally a UUID, but never
            // validated) and lands in a quoted Content-Disposition filename
            // — strip anything that could break out of the quoting.
            $safe_id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $twoinc_order_id);
            return [
                'action' => 'stream',
                'body' => wp_remote_retrieve_body($response),
                'filename' => "{$slug}-{$kind}-{$safe_id}.pdf",
            ];
        }

        private function invoice_unreachable_notice($product_name)
        {
            return [
                'action' => 'notice',
                'level' => 'error',
                'message' => sprintf(__('Could not reach %s to retrieve the invoice. Please try again.', 'twoinc-payment-gateway'), $product_name),
            ];
        }

        private function invoice_error_notice($response, $product_name)
        {
            $message = WC_Twoinc_Helper::get_twoinc_error_msg($response);
            if (!$message) {
                $message = sprintf(__('Could not retrieve the %s invoice.', 'twoinc-payment-gateway'), $product_name);
            }
            // get_twoinc_error_msg returns the generic "Response code from
            // X: NNN" for any >= 400 response before it ever reaches its
            // error_code branch, so surface the API's error_code alongside
            // it where the body carries one.
            $body = json_decode((string) wp_remote_retrieve_body($response), true);
            if (is_array($body) && isset($body['error_code']) && is_string($body['error_code']) && $body['error_code'] !== '' && strpos($message, $body['error_code']) === false) {
                $message .= ' (' . $body['error_code'] . ')';
            }
            return [
                'action' => 'notice',
                'level' => 'error',
                'message' => $message,
            ];
        }

        /**
         * Admin-ajax handler for wp_ajax_twoinc_download_invoice — the
         * invoice / credit-note buttons on the admin order edit screen.
         *
         * This is a browser navigation (link click), not an XHR POST like
         * twoinc_ajax_verify_api_key / twoinc_ajax_term_fees, so — unlike
         * those handlers' wp_verify_nonce($_POST['csrf_token']) pattern — the
         * token travels as the _wpnonce query arg and is verified with
         * check_admin_referer(). Registered in load_twoinc_classes().
         */
        public static function ajax_download_invoice()
        {
            $order_id = isset($_GET['order_id']) ? absint($_GET['order_id']) : 0;
            $variant = isset($_GET['variant']) ? sanitize_key(wp_unslash($_GET['variant'])) : '';

            // The token action is scoped to the exact order + variant the
            // link was minted for (add_invoice_credit_note_urls), so the
            // request params must be read before the token can be checked.
            check_admin_referer("twoinc_download_invoice_{$order_id}_{$variant}");

            if (!in_array($variant, ['original', 'credit_note'], true)) {
                wp_die(__('Invalid invoice variant.', 'twoinc-payment-gateway'), '', ['response' => 400]);
            }

            $order = $order_id ? wc_get_order($order_id) : false;
            if (!$order || !WC_Twoinc_Helper::is_twoinc_order($order)) {
                wp_die(__('Order not found.', 'twoinc-payment-gateway'), '', ['response' => 404]);
            }

            // Gate on the per-order meta capability (WC's idiom for
            // per-order actions), NOT manage_options or the blanket
            // edit_shop_orders type capability: shop managers must not be
            // locked out, but plugins that scope order visibility per user
            // (multi-vendor etc.) hook the meta-cap, so the check must name
            // the specific order being downloaded.
            if (!current_user_can('edit_shop_order', $order_id)) {
                wp_die(__('You are not allowed to download this invoice.', 'twoinc-payment-gateway'), '', ['response' => 403]);
            }

            $result = self::get_instance()->resolve_invoice_download($order, $variant);

            if ($result['action'] === 'stream') {
                // Discard anything already buffered (admin-ajax and
                // third-party plugins are known to leave stray output or
                // whitespace) — any preceding bytes corrupt the PDF.
                while (ob_get_level()) {
                    ob_end_clean();
                }
                nocache_headers();
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="' . $result['filename'] . '"');
                header('Content-Length: ' . strlen($result['body']));
                // Raw PDF bytes — must not be escaped or re-encoded.
                echo $result['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                exit;
            }

            // Notice outcome: park the message in a short-TTL one-shot
            // transient and bounce back to the order edit screen, where
            // render_invoice_download_notice (admin_notices) pops it.
            // Keyed by user AND order: two order tabs downloading close
            // together must not overwrite each other's notice (and a notice
            // for order A must never render on order B's screen).
            self::park_order_notice((int) $order_id, $result['level'], $result['message']);

            // get_edit_order_url() is HPOS-aware, unlike get_edit_post_link
            // (which also HTML-encodes ampersands — wrong for a Location
            // header); pair it with esc_url_raw, not esc_url, to keep the
            // redirect URL raw.
            wp_safe_redirect(esc_url_raw(wp_specialchars_decode($order->get_edit_order_url())));
            exit;
        }

        /** Diagnostics "Refresh merchant profile"; a failed refetch keeps last-known-good, so it is reported. */
        public static function ajax_refresh_merchant_record()
        {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
                wp_send_json_error(['message' => 'Invalid request method']);
                return;
            }

            if (!isset($_POST['csrf_token']) || !wp_verify_nonce($_POST['csrf_token'], 'twoinc_admin_csrf_token')) {
                wp_send_json_error(['message' => 'Security check failed']);
                return;
            }

            if (!current_user_can('manage_options')) {
                wp_send_json_error(['message' => 'Insufficient permissions']);
                return;
            }

            $gateway = self::get_instance();
            // The tax code section looks its merchant and code list up afresh on the reload that follows.
            self::expire_tax_code_section_caches();
            if (!$gateway->refresh_merchant_record_caches(true)) {
                $notice = $gateway->get_merchant_terms_notice();
                wp_send_json_error([
                    'message' => $notice !== ''
                        ? $notice
                        : __('Could not refresh the merchant profile; the values read previously are still in use.', 'twoinc-payment-gateway'),
                ]);
                return;
            }

            // Which profile was refreshed is the point of the button.
            $short_name = (string) $gateway->get_option('merchant_short_name');
            $merchant_id = (string) $gateway->get_option('merchant_id');
            wp_send_json_success([
                'message' => __('Merchant profile refreshed.', 'twoinc-payment-gateway'),
                'merchant' => trim($short_name === '' ? $merchant_id : $short_name . ' - ' . $merchant_id),
            ]);
        }

        /**
         * Parks a one-shot notice for this user on this order's edit screen, where
         * render_invoice_download_notice() shows it: for an action that redirects
         * back there, an invoice download or a "Check status" order action.
         */
        public static function park_order_notice(int $order_id, string $level, string $message): void
        {
            set_transient('twoinc_invoice_notice_' . get_current_user_id() . '_' . $order_id, [
                'level' => $level,
                'message' => $message,
            ], 60);
        }

        /**
         * Render (and clear) the one-shot invoice-download notice parked by
         * ajax_download_invoice for the current user.
         *
         * Static and registered on admin_notices in load_twoinc_classes()
         * (plugins_loaded), not in the gateway constructor: on the order
         * edit screen the gateway is only constructed during the order-data
         * metabox render, after admin_notices has fired, so a
         * constructor-registered callback never runs on the very request
         * that should display the notice.
         */
        public static function render_invoice_download_notice()
        {
            // admin_notices fires on every wp-admin page, but the transient
            // is scoped to one order — only render it on that order's edit
            // screen. Resolve the order id the way WooCommerce routes the
            // two order-edit screens: HPOS is admin.php?page=wc-orders&id=N,
            // legacy is post.php?post=N.
            if (isset($_GET['page'], $_GET['id']) && sanitize_key(wp_unslash($_GET['page'])) === 'wc-orders') {
                $order_id = absint($_GET['id']);
            } elseif (isset($_GET['post'])) {
                $order_id = absint($_GET['post']);
            } else {
                return;
            }
            if (!$order_id) {
                return;
            }

            $key = 'twoinc_invoice_notice_' . get_current_user_id() . '_' . $order_id;
            $notice = get_transient($key);
            if (!is_array($notice) || !isset($notice['message'])) {
                return;
            }
            delete_transient($key);
            $class = (isset($notice['level']) && $notice['level'] === 'info') ? 'notice-info' : 'notice-error';
            printf(
                '<div class="notice %s is-dismissible"><p>%s</p></div>',
                esc_attr($class),
                esc_html($notice['message'])
            );
        }

        /**
         * Enqueue the admin styles and scripts
         *
         * @return void
         */
        public function twoinc_admin_styles_scripts()
        {
            if (!did_action('wp_enqueue_media')) {
                wp_enqueue_media();
            }

            wp_enqueue_script('twoinc.admin', WC_TWOINC_PLUGIN_URL . '/assets/js/admin.js', ['jquery'], twoinc_get_asset_version('assets/js/admin.js'));
            wp_enqueue_style('twoinc.admin', WC_TWOINC_PLUGIN_URL . '/assets/css/admin.css', false, twoinc_get_asset_version('assets/css/admin.css'));

            wp_localize_script('twoinc.admin', 'twoinc_admin', [
                'gateway_id' => $this->id,
                'csrf_token' => wp_create_nonce('twoinc_admin_csrf_token'),
                // The key field renders empty, so the saved key is checked by reference.
                'has_saved_key' => (string) $this->get_option('api_key') !== '',
                'ajax_url' => admin_url('admin-ajax.php'),
                // %s days label for the live Default Payment Term rebuild.
                'days_label' => __('%s days', 'twoinc-payment-gateway'),
                // Its leading empty option, which the rebuild re-creates.
                'automatic_label' => __('Automatic', 'twoinc-payment-gateway'),
                // Decimal separator for rendering fetched inline fee amounts.
                'decimal_separator' => wc_get_price_decimal_separator(),
                // The live surcharge grid mirrors ticked terms ∩ this list, like the PHP render.
                'merchant_available_terms' => $this->get_merchant_available_terms(),
                // Stored grid values: rows the live grid re-creates must carry
                // the saved cell values — an empty re-created row would post
                // blank cells and wipe the stored row on save (the validator
                // treats rendered-and-blank as a deliberate clear).
                'surcharge_grid' => (array) $this->get_option('surcharge_grid', []),
                // Categorized API-key verification failure text (TWO-25326
                // follow-up) — admin.js's invalidNoticeText() renders these
                // instead of hardcoded English so the notice is translatable.
                'api_key_notices' => $this->get_api_key_notices(),
                // Button label for header rows admin.js appends client-side.
                'i18n_remove' => __('Remove', 'twoinc-payment-gateway'),
                'i18n_refreshing' => __('Refreshing…', 'twoinc-payment-gateway'),
                'i18n_refresh_failed' => __('Could not refresh the merchant profile.', 'twoinc-payment-gateway'),
                // Beside a term the fee answer did not price; an empty gap
                // there reads as "this term carries no fee".
                'i18n_no_fee_figure' => __('no figure', 'twoinc-payment-gateway'),
            ]);
        }

        /**
         * Categorized API-key verification failure text for admin.js's
         * invalidNoticeText(), keyed by the category
         * categorize_verification_result() reports.
         *
         * The product name is resolved through WC_Twoinc_Brand rather than
         * written into the copy, so a brand overlay's admin sees its own
         * name — the same convention every other user-facing string in this
         * file follows. The HTTP status code is NOT available at localize
         * time (it arrives with the AJAX response), so service_error and
         * unexpected_response deliberately pass a literal '%s' as their
         * status argument: sprintf() does not rescan its own output, so the
         * brand is substituted here and the '%s' survives for admin.js to
         * replace with the status code (mirrors the days_label pattern).
         *
         * @return array
         */
        public function get_api_key_notices()
        {
            $product_name = WC_Twoinc_Brand::get('product_name');
            $templates = self::api_key_notice_templates();

            return [
                // Passed through the placeholder strip like every other entry:
                // this template declares none, so any placeholder present came
                // from a broken catalogue and nothing downstream would fill it.
                'invalid_key' => self::strip_unfilled_placeholders($templates['invalid_key']),
                // The '%s' passed as the status argument is a literal that
                // survives into the output for admin.js to replace with the
                // real HTTP status code; only the two templates that declare a
                // status placeholder are given one, so a translation of the
                // other two that invents an extra placeholder is caught as the
                // mismatch it is rather than quietly rendering a raw '%s'.
                'service_error' => self::format_api_key_notice(
                    'service_error',
                    $templates['service_error'],
                    [$product_name, '%s'],
                    $templates['unverified'],
                    true
                ),
                'unreachable' => self::format_api_key_notice(
                    'unreachable',
                    $templates['unreachable'],
                    [$product_name],
                    $templates['unverified'],
                    false
                ),
                'not_configured' => self::format_api_key_notice(
                    'not_configured',
                    $templates['not_configured'],
                    [$product_name],
                    $templates['unverified'],
                    false
                ),
                'request_failed' => self::strip_unfilled_placeholders($templates['request_failed']),
                'unexpected_response' => self::format_api_key_notice(
                    'unexpected_response',
                    $templates['unexpected_response'],
                    [$product_name, '%s'],
                    $templates['unverified'],
                    true
                ),
                'unverified' => self::strip_unfilled_placeholders($templates['unverified']),
            ];
        }

        /**
         * Drop conversion specifiers from a notice that nothing will substitute
         * into, so a catalogue that invented one cannot print it at an admin.
         *
         * Only reached for copy the plugin does NOT format: the three notices
         * with no arguments, and the degraded fallback. admin.js substitutes a
         * status code into exactly two categories and nothing else touches the
         * rest, so any specifier here is catalogue damage.
         *
         * Numbered ('%1$s') and width-qualified ('%05d') specifiers are
         * matched. Deliberately NOT matched: an escaped '%%', and a percent
         * sign used as prose ('100% of the time'). That is why sprintf's flag
         * characters are left out of the pattern — the space flag would make
         * '% o' in a real sentence look like a specifier, and stripping it
         * mangles the sentence worse than leaving a stray specifier visible.
         * The trade is deliberate and the residue it accepts is narrow: a
         * flagged specifier ('%-5s'), and an escaped percent immediately
         * followed by a real one ('%%%s'), both survive. Neither is reachable
         * for the copy this actually runs on — the three notices with no
         * arguments, which contain no percent sign in any shipped locale.
         *
         * @param string $text
         *
         * @return string
         */
        private static function strip_unfilled_placeholders($text)
        {
            return preg_replace('/(?<!%)%(?:\d+\$)?[0-9.]*[bcdeEfFgGosuxX]/', '', (string) $text);
        }

        /**
         * Interpolate the brand into one notice template, degrading rather
         * than fataling on a catalogue that does not match the source.
         *
         * These strings pass through __(), so the format string is whatever
         * catalogue is installed at RUNTIME — a Loco-edited .mo or a
         * translate.wordpress.org import can carry a placeholder the source
         * never had, which this repo's msgfmt gate cannot see. Both failure
         * shapes are handled because the plugin supports PHP 7.4 as well as 8:
         * PHP 8 throws ArgumentCountError/ValueError, PHP 7.4 emits a warning
         * and returns false. Unhandled, from admin_enqueue_scripts, the PHP 8
         * shape takes down the whole gateway settings page and the 7.4 shape
         * puts a bare `false` into the notice, so a non-string result degrades
         * to the placeholder-free copy (what was shown before the failures
         * were categorized at all).
         *
         * @param string $key            notice category, for the log
         * @param string $template
         * @param array  $args           arguments for the template's placeholders
         * @param string $fallback       placeholder-free notice text
         * @param bool   $expects_status whether this category's copy declares a
         *                               status placeholder for admin.js to fill,
         *                               stated by the caller rather than inferred
         *                               from the argument count
         *
         * @return string
         */
        private static function format_api_key_notice($key, $template, array $args, $fallback, $expects_status)
        {
            $reason = 'sprintf() rejected the format string';
            try {
                // Silenced deliberately: PHP 7.4 reports the mismatch as a
                // warning and returns false, and the is_string() check below is
                // what acts on it. The warning itself would otherwise print
                // into the admin page's output.
                $formatted = @vsprintf($template, $args);
                if (is_string($formatted)) {
                    if (!$expects_status) {
                        // Nothing downstream substitutes into these, and
                        // formatting does not remove an escaped '%%s' — it
                        // UNescapes it into a literal '%s' that would render
                        // verbatim at the admin. Strip whatever survived.
                        return self::strip_unfilled_placeholders($formatted);
                    }
                    if (strpos($formatted, '%s') !== false) {
                        return $formatted;
                    }
                    // vsprintf accepts a format string that uses FEWER
                    // arguments than it was given, so a translation that
                    // dropped the status placeholder formats cleanly and simply
                    // loses the HTTP status code — the one detail that tells a
                    // merchant which failure they are looking at. Treat it as
                    // the mismatch it is rather than shipping a notice that
                    // silently says less than it should.
                    $reason = 'the translation dropped the HTTP status placeholder';
                }
            } catch (Throwable $e) {
                $reason = $e->getMessage();
            }

            // Throttled per category through a transient, not just a static:
            // these notices are rebuilt on EVERY wp-admin page view (the hook
            // has no screen check) and a bad catalogue stays bad, so a
            // per-request guard would still write a line per page view forever.
            // Per category, because four can break at once and one line naming
            // none of them is not diagnosable.
            $throttle_key = WC_Twoinc_Brand::prefixed_name('notice_format_logged_' . $key);
            if (!get_transient($throttle_key) && function_exists('wc_get_logger')) {
                set_transient($throttle_key, 1, self::NOTICE_FORMAT_LOG_THROTTLE);
                wc_get_logger()->error(
                    sprintf(
                        'Installed translation of the "%s" API key notice does not match the'
                        . ' source placeholders (%s); showing the generic notice instead',
                        $key,
                        $reason
                    ),
                    ['source' => 'twoinc-payment-gateway']
                );
            }

            // The fallback is a translated string too, so a catalogue broken
            // enough to reach this branch could have put a placeholder in it as
            // well.
            return self::strip_unfilled_placeholders($fallback);
        }

        /**
         * The translated source copy behind get_api_key_notices(), before the
         * brand and status-code placeholders are filled in.
         *
         * Separate from get_api_key_notices() so a catalogue-drift test can
         * read the msgids off the live source instead of retyping them (see
         * the skip_confirm_auth precedent in the unit suite): a retyped copy
         * of a literal cannot see the source being reworded without the
         * catalogues being regenerated, which is the regression that matters.
         *
         * @return array
         */
        public static function api_key_notice_templates()
        {
            return [
                'invalid_key' => __('This API key is invalid or has expired.', 'twoinc-payment-gateway'),
                /* translators: 1: product name (e.g. Two). 2: HTTP status code returned by the API (e.g. 502), substituted by admin.js. */
                'service_error' => __("%1\$s's API returned a service error (HTTP %2\$s). This is likely temporary on %1\$s's side — try again shortly.", 'twoinc-payment-gateway'),
                /* translators: %s: product name (e.g. Two). */
                'unreachable' => __("Could not reach %s's API (network or connectivity error). Try again shortly.", 'twoinc-payment-gateway'),
                /* translators: %s: product name (e.g. Two). */
                'not_configured' => __('Enter an API key above to enable %s.', 'twoinc-payment-gateway'),
                'request_failed' => __('Could not complete verification — try again shortly.', 'twoinc-payment-gateway'),
                /* translators: 1: product name (e.g. Two). 2: HTTP status code returned by the API (e.g. 418), substituted by admin.js. */
                'unexpected_response' => __("%1\$s's API returned an unexpected response (HTTP %2\$s).", 'twoinc-payment-gateway'),
                'unverified' => __('This API key could not be verified.', 'twoinc-payment-gateway'),
            ];
        }

        public function after_order_item_update($order)
        {
            if (!WC_Twoinc_Helper::is_twoinc_order($order)) {
                return;
            }

            if (!isset($_POST) || !isset($_POST['action'])) {
                return;
            }
            $action = sanitize_text_field($_POST['action']);

            $twoinc_meta = $this->get_save_twoinc_meta($order);
            if (!$twoinc_meta) {
                return;
            }

            if ($action == 'woocommerce_add_order_item') {
                $order->calculate_totals(true);
                $this->process_update_twoinc_order($order, $twoinc_meta, true);
            } elseif ($action == 'woocommerce_remove_order_item') {
                $this->process_update_twoinc_order($order, $twoinc_meta, true);
            } elseif ($action == 'woocommerce_save_order_items') {
                $this->process_update_twoinc_order($order, $twoinc_meta, true);
            } elseif ($action == 'woocommerce_add_order_fee') {
                $this->process_update_twoinc_order($order, $twoinc_meta, true);
            } elseif ($action == 'woocommerce_add_order_shipping') {
                $this->process_update_twoinc_order($order, $twoinc_meta, true);
                // } else if ($action == 'woocommerce_add_order_tax') {
                // } else if ($action == 'woocommerce_remove_order_tax') {
            } elseif ($action == 'woocommerce_calc_line_taxes') {
                $this->process_update_twoinc_order($order, $twoinc_meta, true);
            }
        }

        /**
         * An admin saved the order form, on the legacy post screen or the
         * HPOS order screen: WooCommerce fires woocommerce_process_shop_order_meta
         * from both. Registered at plugins_loaded, after
         * WC_Meta_Box_Order_Data::save (priority 40) has saved the addresses,
         * because the gateway itself is only constructed partway through that
         * save (TWO-26175).
         *
         * @param int $order_id
         */
        public static function on_admin_order_save($order_id)
        {
            // The hook also fires for other order types' screens (a subscription, say).
            $order = wc_get_order($order_id);
            if (!$order || 'shop_order' !== $order->get_type() || !WC_Twoinc_Helper::is_twoinc_order($order)) {
                return;
            }

            $gateway = self::get_instance();
            if (!$gateway->get_option('api_key') || !$gateway->get_merchant_id()) {
                return;
            }

            $twoinc_meta = $gateway->get_save_twoinc_meta($order);
            if (!$twoinc_meta) {
                return;
            }

            $gateway->process_update_twoinc_order($order, $twoinc_meta);
        }

        /**
         * The one place an order status change is sent to Two (TWO-26291).
         *
         * Bound to woocommerce_order_status_changed in load_twoinc_classes(),
         * which WooCommerce fires once per saved transition on every path:
         * the order screen, the list-table action buttons and bulk actions
         * (legacy and HPOS), the customer's own cancel link, REST and code.
         * The per-status hooks it replaces were bound in the gateway
         * constructor alongside woocommerce_order_edit_status, and a manual
         * change fires both, so each change was sent to Two twice.
         */
        public static function on_order_status_changed($order_id, $from_status, $to_status)
        {
            $wc_twoinc_instance = WC_Twoinc::get_instance();
            if (!$wc_twoinc_instance->get_option('api_key') || !$wc_twoinc_instance->get_merchant_id()) {
                return;
            }

            $to_status = strtolower(self::strip_wc_status_prefix($to_status));
            // Cancelled/refunded are checked FIRST and unconditionally,
            // ahead of the merchant-configured trigger set (TWO-25386):
            // 'cancelled' and 'refunded' are excluded from the
            // fulfilment-trigger multiselect's own options list, but
            // this ordering is the actual safety net. It holds even
            // against a stale/hand-edited settings row that somehow
            // contains one of them, so a cancellation can never be
            // mis-dispatched as a fulfilment.
            if ($to_status == 'cancelled') {
                $result = $wc_twoinc_instance->on_order_cancelled($order_id);
            } elseif ($to_status == 'refunded') {
                $result = $wc_twoinc_instance->on_order_refunded($order_id);
            } elseif (in_array($to_status, $wc_twoinc_instance->get_fulfilment_trigger_statuses(), true)) {
                $result = $wc_twoinc_instance->on_order_completed($order_id);
            } else {
                return;
            }
            self::$status_change_results[(int) $order_id] = $result;
        }

        /**
         * Notices for the legacy order list's "Change status to completed /
         * cancelled" bulk actions. Registered after WooCommerce's own handler,
         * which changes the statuses and so sends them to Two through
         * on_order_status_changed(); this only reports what those sends
         * returned, and sends nothing itself.
         */
        public static function on_order_bulk_edit_action($redirect, $doaction, $object_ids)
        {
            $actions = ['mark_completed' => 'marked_completed', 'mark_cancelled' => 'marked_cancelled'];
            if (!isset($actions[$doaction])) {
                return $redirect;
            }
            $success = [];
            $failure = [];
            foreach ($object_ids as $order_id) {
                $result = self::$status_change_results[(int) $order_id] ?? null;
                if ($result === true) {
                    $success[] = $order_id;
                } elseif ($result === false) {
                    $failure[] = $order_id;
                }
            }
            return add_query_arg(
                array(
                    'bulk_action' => $actions[$doaction],
                    'two_success' => implode(",", $success),
                    'two_failure' => implode(",", $failure),
                ),
                $redirect
            );
        }

        public static function on_order_bulk_edit_notices()
        {
            if (!isset($_REQUEST['bulk_action'])) {
                return;
            }

            $bulk_action = $_REQUEST['bulk_action'];
            if (!in_array($bulk_action, ["marked_completed", "marked_cancelled"])) {
                return;
            }

            $failure_order_ids = [];
            if (isset($_REQUEST['two_failure']) && $_REQUEST['two_failure']) {
                $failure_order_ids = explode(",", $_REQUEST['two_failure']);
            }
            $success_order_ids = [];
            if (isset($_REQUEST['two_success']) && $_REQUEST['two_success']) {
                $success_order_ids = explode(",", $_REQUEST['two_success']);
            }
            $success = count($success_order_ids);
            if ($_REQUEST['bulk_action'] == "marked_completed") {
                if ($success) {
                    $success_notice = _n(
                        '%s has acknowledged request to fulfill %d order. An invoice will be sent to the buyer when the fulfilment is complete.',
                        '%s has acknowledged request to fulfill %d orders. Invoices will be sent to the buyers when the fulfilments are complete.',
                        $success,
                        'twoinc-payment-gateway'
                    );
                    printf('<div id="message" class="notice notice-success is-dismissible"><p>' . $success_notice . '</p></div>', WC_Twoinc_Brand::get('product_name'), $success);
                }
                foreach ($failure_order_ids as $order_id) {
                    $failure_notice = __('%s has failed to issue invoice for order %s.', 'twoinc-payment-gateway');
                    $order_url = sprintf('<a href="%s">%s</a>', wc_get_order($order_id)->get_edit_order_url(), $order_id);
                    printf('<div id="message" class="notice notice-error is-dismissible"><p>' . $failure_notice . '</p></div>', WC_Twoinc_Brand::get('product_name'), $order_url);
                }
            } elseif ($_REQUEST['bulk_action'] == "marked_cancelled") {
                if ($success) {
                    $success_notice = _n('%s has cancelled %d order.', '%s has cancelled %d orders.', $success, 'twoinc-payment-gateway');
                    printf('<div id="message" class="notice notice-success is-dismissible"><p>' . $success_notice . '</p></div>', WC_Twoinc_Brand::get('product_name'), $success);
                }
                foreach ($failure_order_ids as $order_id) {
                    $failure_notice = __('%s has failed to cancel order %s.', 'twoinc-payment-gateway');
                    $order_url = sprintf('<a href="%s">%s</a>', wc_get_order($order_id)->get_edit_order_url(), $order_id);
                    printf('<div id="message" class="notice notice-error is-dismissible"><p>' . $failure_notice . '</p></div>', WC_Twoinc_Brand::get('product_name'), $order_url);
                }
            }
        }

        /**
         * Statuses that must never appear as a fulfilment trigger: each has
         * its own dedicated dispatch (on_order_cancelled / on_order_refunded)
         * with different Two API semantics, and on_order_status_changed() checks
         * them ahead of the trigger set specifically so a stale settings row
         * containing one of these can never override that (TWO-25386 review
         * finding — a merchant could otherwise select "Cancelled" in the
         * multiselect and have a cancelled order reported to Two as
         * fulfilled). Excluded from both the selectable options and the
         * stored-value getter, belt and braces.
         */
        private const FULFILMENT_TRIGGER_EXCLUDED_STATUSES = ['cancelled', 'refunded'];

        /**
         * The order status(es) that should trigger fulfilment notification
         * to Two (TWO-25386). Defaults to just 'completed' — the previous
         * hardcoded behaviour — for merchants who have never touched the
         * setting or fresh installs. Keys are normalised without any
         * 'wc-' prefix so they match the string WooCommerce hooks and
         * order objects actually hand back; blanks and cancelled/refunded
         * are dropped defensively even though neither is a selectable
         * option, in case of a stale or hand-edited settings row.
         *
         * @return string[]
         */
        public function get_fulfilment_trigger_statuses()
        {
            $statuses = $this->get_option('fulfilment_trigger_statuses', ['completed']);
            if (!is_array($statuses) || count($statuses) === 0) {
                return ['completed'];
            }
            $normalized = array_map([self::class, 'strip_wc_status_prefix'], $statuses);
            $filtered = array_values(array_filter($normalized, static function ($status) {
                return $status !== '' && !in_array($status, self::FULFILMENT_TRIGGER_EXCLUDED_STATUSES, true);
            }));
            return $filtered === [] ? ['completed'] : $filtered;
        }

        /**
         * Order status options for the fulfilment-trigger multiselect,
         * keyed without the 'wc-' prefix wc_get_order_statuses() returns.
         * Excludes cancelled/refunded — see FULFILMENT_TRIGGER_EXCLUDED_STATUSES.
         *
         * @return array<string, string>
         */
        private function get_order_status_options()
        {
            $options = [];
            foreach (wc_get_order_statuses() as $key => $label) {
                $status = self::strip_wc_status_prefix($key);
                if (in_array($status, self::FULFILMENT_TRIGGER_EXCLUDED_STATUSES, true)) {
                    continue;
                }
                $options[$status] = $label;
            }
            return $options;
        }

        /**
         * Strip WooCommerce's 'wc-' order-status key prefix, if present.
         *
         * @param string $status
         *
         * @return string
         */
        private static function strip_wc_status_prefix($status)
        {
            return preg_replace('/^wc-/', '', (string) $status);
        }

        public function on_order_completed($order_id)
        {

            $order = wc_get_order($order_id);

            if (!WC_Twoinc_Helper::is_twoinc_order($order)) {
                return;
            }

            $twoinc_order_id = $this->get_twoinc_order_id($order);
            if (!$twoinc_order_id) {
                $error_message = sprintf(__('Could not update status to "Fulfilled" with %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $error_reason = sprintf(__('Reason: Could not find %s order ID.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $order->add_order_note($error_message . " " . $error_reason);
                return false;
            }

            $state = $order->get_meta(WC_Twoinc_Brand::meta_key('order_state'), true);
            if (in_array($state, self::TERMINAL_ORDER_STATES)) {
                $order->add_order_note($state === 'CANCELLED'
                    ? sprintf(
                        /* translators: 1: the payment method's product name, 2: its order id */
                        __('%1$s order %2$s is cancelled, so it was not fulfilled.', 'twoinc-payment-gateway'),
                        WC_Twoinc_Brand::get('product_name'),
                        $twoinc_order_id
                    )
                    : sprintf(
                        /* translators: 1: the payment method's product name, 2: its order id */
                        __('%1$s order %2$s was already sent for fulfilment, so it was not sent again.', 'twoinc-payment-gateway'),
                        WC_Twoinc_Brand::get('product_name'),
                        $twoinc_order_id
                    ));
                return;
            }

            // Send what the invoice must carry BEFORE fulfilling: Two only
            // accepts edits until then. That is tracking (TWO-24762), and an
            // edit to what the invoice bills saved in the same order-screen
            // Update that sets the fulfilment status, whose own sync runs
            // only after this and would be refused (TWO-27374). Gated on one
            // or the other so ordinary fulfilments don't grow an extra edit
            // round-trip, and best-effort by design: an edit failure must
            // never block fulfilment (process_update_twoinc_order only leaves
            // an order note on failure).
            $shipping_details = WC_Twoinc_Helper::get_shipping_details($order);
            $has_tracking = isset($shipping_details['tracking_number']) && $shipping_details['tracking_number'] !== '';
            // Only an order holding its invoice hash and company number is checked for a pending edit: with the
            // number on the order, get_save_twoinc_meta() reads no Two order and so adds no note of its own.
            // Every order placed with this release holds both, as checkout refuses an order without a number.
            $checkable = $order->get_meta(WC_Twoinc_Brand::meta_key('invoice_hash')) && $order->get_meta('company_id');
            $twoinc_meta = $has_tracking || $checkable ? $this->get_save_twoinc_meta($order) : null;
            $synced = false;
            if ($twoinc_meta && ($has_tracking || $this->invoice_edit_pending($order, $twoinc_meta))) {
                $synced = $this->process_update_twoinc_order($order, $twoinc_meta, false, $has_tracking ? 'tracking_number' : 'status_change');
            }
            if ($has_tracking && !$synced) {
                // The generic edit-failure note already added downstream
                // says "contact support"; this one says what was
                // actually lost so the merchant isn't left guessing.
                $order->add_order_note(sprintf(
                    __('The tracking number could not be attached to the %s order. The invoice will be sent without it.', 'twoinc-payment-gateway'),
                    WC_Twoinc_Brand::get('product_name')
                ));
            }

            try {
                $response = $this->make_order_request('capture', 'status_change', "/v1/order/{$twoinc_order_id}/fulfillments", [], 'POST', $order);
            } catch (WC_Twoinc_Order_Postprocessing_Exception $e) {
                $order->add_order_note($e->getMessage());
                return false;
            }

            if ($this->note_status_change_failure($order, 'fulfil', $response, $twoinc_order_id)) {
                return false;
            }

            $order_note = sprintf(__('%s has acknowledged the request to fulfil the order. An invoice will be sent to the buyer when the fulfilment is complete.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
            $order->add_order_note($order_note);

            $body = json_decode($response['body'], true);
            $order->update_meta_data(WC_Twoinc_Brand::meta_key('order_state'), 'FULFILLING');
            $order->save();
            do_action('twoinc_order_completed', $order, $body);

            // Deliberate gap (TWO-24757): no merchant self-invoice upload on
            // fulfilment. The PrestaShop plugin uploads its native invoice
            // PDF to Two here when the merchant's
            // invoice_distributed_by_merchant flag is set; WooCommerce has
            // no native invoice renderer, so supporting this would mean
            // bundling a PDF generator (e.g. dompdf) into client sites — a
            // maintenance and security overhead we won't take on without
            // demand. If that demand materialises, implement it here: queue
            // an Action Scheduler background job after the fulfillments
            // call above (TWO-24757 has the full design).
            return true;
        }

        public function on_order_cancelled($order_id)
        {
            $order = wc_get_order($order_id);

            if (!WC_Twoinc_Helper::is_twoinc_order($order)) {
                return;
            }

            $twoinc_order_id = $this->get_twoinc_order_id($order);

            if (!$twoinc_order_id) {
                $error_message = sprintf(__('Could not update status to "Cancelled".', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $error_reason = sprintf(__('Reason: Could not find %s order ID.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $order->add_order_note($error_message . " " . $error_reason);
                return false;
            }

            $state = $order->get_meta(WC_Twoinc_Brand::meta_key('order_state'), true);
            if ($state == 'CANCELLED') {
                $order_note = sprintf(__('Order is already cancelled with %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $order->add_order_note($order_note);
                return;
            }
            // Every other terminal state follows a fulfilment, which Two refunds rather than cancels (TWO-27109).
            if (in_array($state, self::TERMINAL_ORDER_STATES, true)) {
                $order->add_order_note(sprintf(
                    /* translators: 1: the payment method's product name, 2: its order id */
                    __('%1$s order %2$s has been fulfilled, so it was not cancelled. A fulfilled order is refunded, not cancelled.', 'twoinc-payment-gateway'),
                    WC_Twoinc_Brand::get('product_name'),
                    $twoinc_order_id
                ));
                return false;
            }

            // Sent with no body whatever the postprocessing hook does, so it never refuses (TWO-26340).
            $response = $this->make_order_request('cancel', 'status_change', "/v1/order/{$twoinc_order_id}/cancel", [], 'POST', $order);

            if ($this->note_status_change_failure($order, 'cancel', $response, $twoinc_order_id)) {
                return false;
            }

            $order->add_order_note(sprintf(
                /* translators: 1: the payment method's product name, 2: its order id */
                __('%1$s order %2$s cancelled.', 'twoinc-payment-gateway'),
                WC_Twoinc_Brand::get('product_name'),
                $twoinc_order_id
            ));
            $order->update_meta_data(WC_Twoinc_Brand::meta_key('order_state'), "CANCELLED");
            $order->save();
            do_action('twoinc_order_cancelled', $order, $response);
            return true;
        }

        /**
         * Write the order note for a fulfil or cancel Two did not carry out
         * (TWO-27109). It says Two refused only when Two answered; no answer
         * says Two could not be reached.
         *
         * @param WC_Order        $order
         * @param string          $action 'fulfil' or 'cancel'
         * @param array|WP_Error  $response
         * @param string          $twoinc_order_id
         *
         * @return bool whether the change failed
         */
        private function note_status_change_failure($order, string $action, $response, $twoinc_order_id): bool
        {
            $product_name = WC_Twoinc_Brand::get('product_name');
            $answered = !is_wp_error($response) && is_array($response) && (int) ($response['response']['code'] ?? 0) > 0;
            if (!$answered) {
                $order->add_order_note(sprintf(
                    $action === 'fulfil'
                        /* translators: 1: the payment method's product name, 2: its order id */
                        ? __('%1$s could not be reached, so %1$s order %2$s was not fulfilled. Set the order to Completed again to retry.', 'twoinc-payment-gateway')
                        /* translators: 1: the payment method's product name, 2: its order id */
                        : __('%1$s could not be reached, so %1$s order %2$s was not cancelled. Set the order to Cancelled again to retry.', 'twoinc-payment-gateway'),
                    $product_name,
                    $twoinc_order_id
                ));
                return true;
            }
            $reason = WC_Twoinc_Helper::get_twoinc_error_msg($response);
            if (!$reason) {
                return false;
            }
            $order->add_order_note(sprintf(
                $action === 'fulfil'
                    /* translators: 1: the payment method's product name, 2: its order id, 3: the reason it gave */
                    ? __('%1$s refused to fulfil order %2$s: %3$s', 'twoinc-payment-gateway')
                    /* translators: 1: the payment method's product name, 2: its order id, 3: the reason it gave */
                    : __('%1$s refused to cancel order %2$s: %3$s', 'twoinc-payment-gateway'),
                $product_name,
                $twoinc_order_id,
                $reason
            ));
            return true;
        }

        /**
         * Notify Twoinc API when the order status is refunded
         *
         * @param $order_id
         */
        public function on_order_refunded($order_id)
        {
            $order = wc_get_order($order_id);
            $state = $order->get_meta(WC_Twoinc_Brand::meta_key('order_state'), true);
            if ($state == 'REFUNDED') {
                return;
            }
            $result = $this->process_refund($order_id);
            if ($result && is_wp_error($result)) {
                $order->add_order_note($result->get_error_message());
            }
            return;
        }

        /**
         * @return void
         */
        public static function display_user_meta_edit($user)
        {
            ?>
            <h3><?php printf(__('%s pre-filled fields', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name')); ?></h3>

            <table class="form-table">
                <tr>
                    <th><label for="twoinc_billing_company"><?php _e('Billing company name', 'twoinc-payment-gateway'); ?></label></th>
                    <td>
                        <input type="text" name="twoinc_billing_company" id="twoinc_billing_company" value="<?php echo esc_attr(get_the_author_meta(WC_Twoinc_Brand::prefixed_name('billing_company'), $user->ID)); ?>" class="regular-text" />
                    </td>
                </tr>
                <tr>
                    <th><label for="twoinc_company_id"><?php _e('Billing company ID', 'twoinc-payment-gateway'); ?></label></th>
                    <td>
                        <input type="text" name="twoinc_company_id" id="twoinc_company_id" value="<?php echo esc_attr(get_the_author_meta(WC_Twoinc_Brand::prefixed_name('company_id'), $user->ID)); ?>" class="regular-text" />
                    </td>
                </tr>
                <tr>
                    <th><label for="twoinc_project"><?php _e('Project', 'twoinc-payment-gateway'); ?></label></th>
                    <td>
                        <input type="text" name="twoinc_project" id="twoinc_project" value="<?php echo esc_attr(get_the_author_meta(WC_Twoinc_Brand::prefixed_name('project'), $user->ID)); ?>" class="regular-text" />
                        <br />
                        <span class="description"><?php _e('The project displayed on the invoices', 'twoinc-payment-gateway'); ?></span>
                    </td>
                </tr>
                <tr>
                    <th><label for="twoinc_department"><?php _e('Department', 'twoinc-payment-gateway'); ?></label></th>
                    <td>
                        <input type="text" name="twoinc_department" id="twoinc_department" value="<?php echo esc_attr(get_the_author_meta(WC_Twoinc_Brand::prefixed_name('department'), $user->ID)); ?>" class="regular-text" />
                        <br />
                        <span class="description"><?php _e('The department displayed on the invoices', 'twoinc-payment-gateway'); ?></span>
                    </td>
                </tr>
            </table>
            <?php
        }

        /**
         * @return void
         */
        public static function save_user_meta($user_id)
        {

            if (empty($_POST['_wpnonce']) || ! wp_verify_nonce($_POST['_wpnonce'], 'update-user_' . $user_id)) {
                return;
            }

            if (!current_user_can('edit_user', $user_id)) {
                return false;
            }

            // Keyed on presence, not value: this nonce covers the whole
            // profile form, and a form that omits these fields is not an
            // instruction to empty them.
            $posted = [
                'company_id' => 'twoinc_company_id',
                'billing_company' => 'twoinc_billing_company',
                'department' => 'twoinc_department',
                'project' => 'twoinc_project',
            ];
            foreach ($posted as $meta_name => $field) {
                if (!isset($_POST[$field])) {
                    continue;
                }
                update_user_meta(
                    $user_id,
                    WC_Twoinc_Brand::prefixed_name($meta_name),
                    sanitize_text_field(wp_unslash((string) $_POST[$field]))
                );
            }
        }

        /**
         * Remove the gateway from checkout when the platform minimum
         * (API-resolved, see get_platform_minimum_order()), the brand's
         * billing-country restriction (availability_gate in the brand
         * config), the merchant's buyer-country allowlist (TWO-40), the
         * merchant's own minimum is unmet, the configured surcharge
         * cannot be quoted in the checkout currency at all (TWO-25269), or
         * the pricing service could not price the term being charged.
         * The two country gates are independent and ANDed: neither reads
         * the other.
         * The surcharge-currency judgement applies in admin too; the
         * failed-quote and basket-based judgements are front-end only. Minimums are inclusive (an
         * exactly-minimum basket passes).
         *
         * @param array $available_gateways
         *
         * @return array
         */
        public function apply_brand_availability_gate($available_gateways)
        {
            if (!isset($available_gateways[$this->id])) {
                return $available_gateways;
            }

            // Surcharge FX resolvability is judged FIRST, and deliberately
            // OUTSIDE the $basket_is_judgeable guard further down. That
            // guard exists because the minimums judge a basket; whether the
            // store→checkout currency pair has a rate does not depend on
            // the basket at all.
            // It also precedes the "no gate and no minimums configured"
            // early return below: a shop with neither still charges
            // surcharges. Fail CLOSED, the same shape as the minimums' own
            // FX handling — better no Two payment method than a buyer
            // silently charged no surcharge with nobody told (TWO-25269).
            if (WC_Twoinc_Payment_Terms::surcharge_currency_unquotable($this)) {
                unset($available_gateways[$this->id]);
                // Both arms of the gate log their own cause but neither says
                // the method was withheld.
                $this->log_withheld_from_checkout(sprintf(
                    'the buyer surcharge cannot be priced in checkout currency %s',
                    get_woocommerce_currency()
                ));
                return $available_gateways;
            }
            // Everything below judges a BASKET, which an admin-created order
            // has none of; the surcharge judgement above is basket-independent
            // and so applies in admin too — an admin-placed order must not
            // carry a silently absent fee (TWO-25503).
            if (is_admin()) {
                return $available_gateways;
            }

            // Withheld outright on the pay-for-order page: a placed order
            // leaves the buyer nothing left to decide, and a refusal is a
            // credit or fraud verdict a retry must not reopen.
            if (function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('order-pay')) {
                unset($available_gateways[$this->id]);
                return $available_gateways;
            }

            // A surcharge the pricing service could not price fails CLOSED
            // like one no rate can express, but at CHECKOUT ONLY — never
            // against the merchant's own admin. The quote's own
            // error log already names the term and the cause.
            if (WC_Twoinc_Payment_Terms::surcharge_quote_failed($this)) {
                unset($available_gateways[$this->id]);
                return $available_gateways;
            }
            $gate = WC_Twoinc_Brand::get('availability_gate');
            if ($gate && !isset($gate['billing_countries'])) {
                // A truthy but malformed gate must not judge with missing
                // criteria; leave the gateway available and let the log
                // below stay quiet (config bug, not a basket decision).
                $gate = null;
            }
            $platform_minimum = $this->get_platform_minimum_order();
            $merchant_minimum = $this->get_merchant_minimum_order();
            $supported_buyer_countries = $this->get_supported_buyer_countries();
            if (!$gate && !$platform_minimum && !$merchant_minimum && $supported_buyer_countries === null) {
                return $available_gateways;
            }
            if (!function_exists('WC') || !WC()->cart || !WC()->customer) {
                return $available_gateways;
            }

            // Basket value on each minimum's own basis - the platform
            // minimum's basis is explicit (a funding partner's rule may
            // be net; the platform's defaults are gross) and the merchant
            // selects theirs independently.
            $basket_value = static function (string $basis): float {
                return $basis === 'gross'
                    ? (float) WC()->cart->total
                    : (float) WC()->cart->total - (float) WC()->cart->get_total_tax();
            };

            // The minimums judge the basket being purchased, so a cartless
            // context leaves only the billing-country gate — the API still
            // enforces the platform minimum at order creation.
            // Before wp_loaded the cart is not yet read from the session, and
            // WooCommerce's Blocks registry asks this filter during init
            // (TWO-27178). Reading it then is "called incorrectly" and says
            // nothing about the basket, so that is a cartless context too;
            // the minimums are judged once the cart has loaded.
            $basket_is_judgeable = did_action('wp_loaded') && !WC()->cart->is_empty();

            // A basket in another currency is judged by converting its
            // value into the minimum's currency via the Two FX layer
            // (TWO-25104): last-known-good rates, so a transient rates-API
            // failure never flaps the gateway. Null (no rate ever fetched,
            // or an unsupported currency) fails CLOSED — a basket that
            // cannot be proven to satisfy a minimum is not offered the
            // gateway; the API still enforces the platform minimum at
            // order creation. Same-currency baskets never touch the FX
            // layer.
            $meets_minimum = function (array $minimum) use ($basket_value): bool {
                $value = $basket_value($minimum['basis']);
                $basket_currency = get_woocommerce_currency();
                if ($basket_currency !== $minimum['currency']) {
                    $value = WC_Twoinc_FX::convert($this, $value, $basket_currency, $minimum['currency']);
                    if ($value === null) {
                        return false;
                    }
                }
                return $value >= $minimum['amount'];
            };

            $refused_by = null;
            if ($platform_minimum && $basket_is_judgeable && !$meets_minimum($platform_minimum)) {
                $refused_by = 'basket below the minimum order value set for your account';
            }
            if (
                $refused_by === null
                && $gate
                && !in_array(WC()->customer->get_billing_country(), $gate['billing_countries'], true)
            ) {
                $refused_by = 'billing country not one this store offers the payment method in';
            }
            if (
                $refused_by === null
                && $supported_buyer_countries !== null
                && !$this->is_buyer_country_supported(self::resolve_buyer_country())
            ) {
                $refused_by = 'buyer country not one your account may sell to';
            }
            if ($refused_by === null && $merchant_minimum && $basket_is_judgeable && !$meets_minimum($merchant_minimum)) {
                $refused_by = 'basket below the Minimum order value in these settings';
            }
            if ($refused_by !== null) {
                unset($available_gateways[$this->id]);
                $this->log_withheld_from_checkout(
                    sprintf(
                        '%s (gross=%s net=%s currency=%s billing_country=%s buyer_country=%s; platform min %s, merchant min %s, supported buyer countries %s)',
                        $refused_by,
                        $basket_value('gross'),
                        $basket_value('net'),
                        get_woocommerce_currency(),
                        WC()->customer->get_billing_country(),
                        self::resolve_buyer_country(),
                        $platform_minimum
                            ? $platform_minimum['amount'] . ' ' . $platform_minimum['currency'] . ' ' . $platform_minimum['basis']
                            : 'none',
                        $merchant_minimum
                            ? $merchant_minimum['amount'] . ' ' . $merchant_minimum['currency'] . ' ' . $merchant_minimum['basis']
                            : 'none',
                        $this->describe_buyer_country_allowlist()
                    ),
                    $refused_by
                );
            }

            return $available_gateways;
        }

        /**
         * Dynamic description for the Minimum Order Value setting: shows
         * the platform minimum the merchant's value must exceed. The
         * field is interpreted in the STORE currency; when that differs
         * from the platform minimum's currency an approximate store-
         * currency figure converted via the Two FX layer is appended
         * (display conversion — fail soft: without a rate the floor is
         * shown in its native currency only).
         *
         * @return string
         */
        public function get_merchant_minimum_order_description()
        {
            $platform_minimum = $this->get_platform_minimum_order();
            if ($platform_minimum) {
                $native_display = get_woocommerce_currency_symbol($platform_minimum['currency'])
                    . number_format($platform_minimum['amount'], 2);
                $basis_label = $platform_minimum['basis'] === 'gross'
                    ? __('including', 'twoinc-payment-gateway')
                    : __('excluding', 'twoinc-payment-gateway');
                if (get_option('woocommerce_currency') === $platform_minimum['currency']) {
                    return sprintf(
                        __('Platform minimum %1$s, %2$s tax. A value here is interpreted in the store currency on the tax basis selected below and must exceed it.', 'twoinc-payment-gateway'),
                        $native_display,
                        $basis_label
                    );
                }
                $converted = WC_Twoinc_FX::convert(
                    $this,
                    (float) $platform_minimum['amount'],
                    (string) $platform_minimum['currency'],
                    strval(get_option('woocommerce_currency'))
                );
                if ($converted !== null) {
                    return sprintf(
                        /* translators: 1: platform minimum in its native currency, e.g. "EUR 250.00", 2: the same minimum converted into the store currency at the current FX rate, e.g. "NOK 2,941.18", 3: tax basis label, "including" or "excluding" */
                        __('Platform minimum %1$s (approximately %2$s at the current exchange rate), %3$s tax. A value here is interpreted in the store currency on the tax basis selected below — both minimums are enforced independently.', 'twoinc-payment-gateway'),
                        $native_display,
                        get_woocommerce_currency_symbol(get_option('woocommerce_currency')) . number_format($converted, 2),
                        $basis_label
                    );
                }
                return sprintf(
                    __('Platform minimum %1$s, %2$s tax. A value here is interpreted in the store currency on the tax basis selected below; it cannot be checked against the platform minimum (different currency) — both minimums are enforced independently.', 'twoinc-payment-gateway'),
                    $native_display,
                    $basis_label
                );
            }
            return __('Hide the payment method below this order value (store currency, on the tax basis selected below). Leave empty for no minimum.', 'twoinc-payment-gateway');
        }

        /**
         * The merchant's own optional minimum order value, as
         * ['amount', 'currency', 'basis'] or null. Interpreted in the
         * STORE currency (the saved woocommerce_currency option, not the
         * active multicurrency display currency) on the tax basis the
         * merchant selects, falling back to the platform minimum's basis
         * when unset, else gross.
         *
         * @return array|null
         */
        public function get_merchant_minimum_order()
        {
            $value = (float) $this->get_option('merchant_minimum_order');
            if ($value <= 0) {
                return null;
            }
            $basis = (string) $this->get_option('merchant_minimum_order_basis');
            if (!in_array($basis, ['net', 'gross'], true)) {
                $platform_minimum = $this->get_platform_minimum_order();
                $basis = $platform_minimum['basis'] ?? 'gross';
            }
            return [
                'amount' => $value,
                'currency' => get_option('woocommerce_currency'),
                'basis' => $basis,
            ];
        }

        /**
         * Refuse a subtitle carrying markup: the tile shows it as plain
         * escaped text with no link (TWO-27109). A saved subtitle posted back
         * unchanged is let through, so one saved with a link before this rule
         * does not refuse every later save; the tile shows its words.
         *
         * @param string $key
         * @param string $value
         *
         * @return string
         * @throws Exception
         */
        public function validate_payment_subtitle_field($key, $value)
        {
            $value = trim(stripslashes((string) $value));
            $plain = trim(wp_strip_all_tags($value));
            if ($value === $plain) {
                return $value;
            }
            $saved = (string) $this->get_option($key);
            if ($value === trim($saved)) {
                return $saved;
            }
            throw new Exception(sprintf(
                /* translators: 1: the subtitle as typed, 2: what the checkout tile would show */
                __('Subtitle accepts plain text only, with no links or other markup; "%1$s" would be shown as "%2$s".', 'twoinc-payment-gateway'),
                esc_html($value),
                esc_html($plain)
            ));
        }

        /** Printable ASCII, at most 255 characters: what every Two plugin accepts as a vendor name (TWO-27109). */
        public static function is_sendable_vendor_name(string $name): bool
        {
            return preg_match('/^[\x20-\x7E]{1,255}$/', $name) === 1;
        }

        /**
         * Refuse a vendor name that is not printable ASCII or is over 255
         * characters, keeping the saved one; the other fields still save. A
         * saved name posted back unchanged is let through, so a name stored
         * before the rule does not refuse every later save.
         *
         * @param string $key
         * @param mixed  $value
         *
         * @return string
         * @throws Exception
         */
        public function validate_vendor_name_field($key, $value)
        {
            $value = trim(stripslashes(is_scalar($value) ? (string) $value : ''));
            if ($value === '' || self::is_sendable_vendor_name($value)) {
                return wp_kses_post($value);
            }
            // A saved name went through wp_kses_post, so "&" is stored as "&amp;" and posted back as "&".
            $saved = (string) $this->get_option($key);
            if ($value === trim($saved) || $value === trim(html_entity_decode($saved, ENT_QUOTES, 'UTF-8'))) {
                return $saved;
            }
            throw new Exception(__('Enter a vendor name of at most 255 characters, using unaccented letters, digits, spaces and punctuation only, with no line breaks. The previously saved vendor name was kept.', 'twoinc-payment-gateway'));
        }

        /**
         * Validate the merchant minimum on settings save: numeric and
         * non-negative always; strictly above the platform minimum when
         * the brand declares one IN THE STORE CURRENCY. A platform
         * minimum in another currency is deliberately not floor-checked
         * even though an FX rate may be available (TWO-25104): a save
         * that is valid one day would fail the next as rates drift, so
         * both minimums are enforced independently at checkout instead
         * (the availability gate converts there).
         *
         * @param string $key
         * @param string $value
         *
         * @return string
         * @throws Exception
         */
        public function validate_merchant_minimum_order_field($key, $value)
        {
            $value = trim((string) $value);
            if ($value === '') {
                return '';
            }
            $value = str_replace(',', '.', $value);
            if (!is_numeric($value) || (float) $value < 0) {
                throw new Exception(__('Minimum order value must be a non-negative number.', 'twoinc-payment-gateway'));
            }
            $platform_minimum = $this->get_platform_minimum_order();
            if (
                $platform_minimum
                && get_option('woocommerce_currency') === $platform_minimum['currency']
                && (float) $value <= $platform_minimum['amount']
            ) {
                throw new Exception(sprintf(
                    __('Minimum order value must exceed the platform minimum of %1$s, %2$s tax.', 'twoinc-payment-gateway'),
                    get_woocommerce_currency_symbol($platform_minimum['currency']) . number_format($platform_minimum['amount'], 2),
                    $platform_minimum['basis'] === 'gross' ? __('including', 'twoinc-payment-gateway') : __('excluding', 'twoinc-payment-gateway')
                ));
            }
            return $value;
        }

        /**
         * Name the trusted-proxy entries the limiter will skip, so a proxy the
         * merchant believes is trusted and is not surfaces at save time.
         *
         * @param string $key
         * @param string $value
         *
         * @return string
         */
        public function validate_trusted_proxies_field($key, $value)
        {
            // The sanitisation WC's own textarea validator applies, which this
            // one replaces.
            $value = wp_kses_post(trim(stripslashes((string) $value)));

            $invalid = [];
            foreach (preg_split('/[\s,]+/', $value) ?: [] as $entry) {
                if ($entry !== '' && !WC_Twoinc_Rate_Limiter::is_valid_proxy_entry($entry)) {
                    $invalid[] = $entry;
                }
            }
            if ($invalid) {
                WC_Admin_Settings::add_error(sprintf(
                    /* translators: %s is a comma-separated list of the rejected entries */
                    __('Trusted proxy addresses: %s is not a valid IP address or CIDR block, and is ignored. Requests from it are not treated as coming from a trusted proxy.', 'twoinc-payment-gateway'),
                    implode(', ', $invalid)
                ));
            }
            return $value;
        }

        /**
         * Brand veto on payment processing, resolved via the
         * twoinc_payment_validation_error filter (e.g. a brand overlay's
         * required terms-acceptance checkbox). Returns the buyer-facing
         * error message, or null to proceed.
         *
         * @param int $order_id
         *
         * @return string|null
         */
        public function get_brand_payment_validation_error($order_id)
        {
            /**
             * Filter: a brand overlay vetoes payment with a buyer-facing
             * error without overriding process_payment().
             *
             * @param string|null $error    Error message, or null to proceed.
             * @param int         $order_id WooCommerce order id.
             */
            return apply_filters('twoinc_payment_validation_error', null, $order_id);
        }

        /** Compared across a hand-typed field and an API payload, so formatting is not significant. */
        private static function intent_verdict_key(string $company_id): string
        {
            return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $company_id));
        }

        /** The current WooCommerce session's customer id, or '' without a session. */
        private static function session_customer_id(): string
        {
            $session = function_exists('WC') ? (WC()->session ?? null) : null;
            return $session && method_exists($session, 'get_customer_id') ? (string) $session->get_customer_id() : '';
        }

        /** Banked so order creation can refuse a declined company (TWO-25657), per buyer as the session was (TWO-27353). */
        public static function record_order_intent_verdict(string $company_id, bool $approved): void
        {
            $key = self::intent_verdict_key($company_id);
            $customer_id = self::session_customer_id();
            if ($key === '' || $customer_id === '') {
                return;
            }
            $verdicts = WC_Twoinc_Intent_Verdicts::read($customer_id);
            $verdicts[$key] = $approved;
            WC_Twoinc_Intent_Verdicts::write($customer_id, $verdicts);
        }

        /**
         * Carries a guest's verdicts, term and company pick to the user id WooCommerce switches
         * the session to when the guest logs in or creates an account at checkout, before
         * payment is processed. Hooked to woocommerce_guest_session_to_user_id (WooCommerce
         * 8.8+), which only moves what the login hooks have not already moved.
         * A guest verdict replaces the account's own for the same company. Only a
         * guest's, as WooCommerce migrates only a guest session: a signed-in user's
         * verdicts are their own, never another account's. A user id is all digits;
         * a guest id is a generated hash.
         *
         * @param bool $replace drop the account's own term and company pick where the guest has
         *   none, as WooCommerce drops the account's session for the guest's (TWO-27633)
         */
        public static function carry_guest_state($guest_id, $user_id, bool $replace = false): void
        {
            $from = (string) $guest_id;
            $to = (string) $user_id;
            if ($from === '' || $to === '' || $from === $to || (string) (int) $from === $from) {
                return;
            }
            WC_Twoinc_Buyer_State::carry($from, $to, $replace);
            $verdicts = WC_Twoinc_Intent_Verdicts::read($from);
            if ($verdicts !== []) {
                WC_Twoinc_Intent_Verdicts::write($to, $verdicts + WC_Twoinc_Intent_Verdicts::read($to));
            }
        }

        /**
         * The same from the session's current id, while the session still holds the guest
         * id: woocommerce_created_customer passes the new user's id, wp_login the login name
         * and then the user. These fire first. When the browser has a guest session cookie, they
         * replace the account's term and company pick with the guest's, as WooCommerce replaces
         * the account's session. Without one, WooCommerce keeps the account's session, and so do they.
         */
        public static function carry_session_guest_state_to($user_id, $user = null): void
        {
            $to = is_object($user) && isset($user->ID) ? $user->ID : $user_id;
            self::carry_guest_state(self::session_customer_id(), $to, WC_Twoinc_Buyer_State::has_session_cookie());
        }

        /** @return bool|null Null = no answer, never a decline. */
        public static function get_order_intent_verdict(string $company_id): ?bool
        {
            $key = self::intent_verdict_key($company_id);
            $customer_id = self::session_customer_id();
            $verdicts = $customer_id === '' ? [] : WC_Twoinc_Intent_Verdicts::read($customer_id);
            if ($key === '' || !array_key_exists($key, $verdicts)) {
                return null;
            }
            return (bool) $verdicts[$key];
        }

        /**
         * Record whether this gateway is the buyer's current choice, from the
         * Blocks tile. The surcharge cart fee is conditional on it,
         * and a Blocks checkout otherwise names its payment method only at
         * submit — after the order summary the buyer reads.
         *
         * @param array $data
         *
         * @return void
         */
        public static function set_blocks_chosen_method($data)
        {
            $session = function_exists('WC') ? (WC()->session ?? null) : null;
            if (!$session) {
                return;
            }
            $id = WC_Twoinc_Brand::get('gateway_id');
            if (!empty($data['active'])) {
                $session->set('chosen_payment_method', $id);
            } elseif ($session->get('chosen_payment_method') === $id) {
                // Never blanks another gateway's choice.
                $session->set('chosen_payment_method', '');
            }
        }

        /**
         * WooCommerce's documented failure result.
         *
         * @param string|string[] $message
         *
         * @return array
         */
        private static function payment_failure($message)
        {
            // The Store API throws the message below itself, and reaches its
            // own wc_clear_notices() only on the success path — so a notice
            // left queued here surfaces as a stale 409 on the buyer's NEXT
            // attempt, before that attempt reaches payment at all.
            if (WC_Twoinc_Helper::is_store_api_request()) {
                wc_clear_notices();
            }

            return [
                'result'  => 'failure',
                'message' => is_array($message) ? implode(' ', $message) : (string) $message,
            ];
        }

        /**
         * @param int $order_id
         *
         * @return array
         */
        public function process_payment($order_id)
        {

            $order = wc_get_order($order_id);

            if (!WC_Twoinc_Helper::is_twoinc_order($order)) {
                return self::payment_failure(sprintf(
                    __('This order cannot be paid with %s.', 'twoinc-payment-gateway'),
                    WC_Twoinc_Brand::get('product_name')
                ));
            }

            // Repeated at placement: the buyer may have switched currency
            // after the method was offered.
            $order_currency = (string) $order->get_currency();
            if (!self::is_supported_currency($order_currency)) {
                $currency_error = sprintf(
                    /* translators: 1: the payment method's product name, 2: the order's currency code */
                    __('%1$s is not available for orders in %2$s. Please choose another currency or payment method.', 'twoinc-payment-gateway'),
                    WC_Twoinc_Brand::get('product_name'),
                    $order_currency
                );
                WC_Twoinc_Helper::display_ajax_error($currency_error);
                return self::payment_failure($currency_error);
            }

            $brand_validation_error = $this->get_brand_payment_validation_error($order_id);
            if ($brand_validation_error) {
                WC_Twoinc_Helper::display_ajax_error($brand_validation_error);
                return self::payment_failure($brand_validation_error);
            }

            // A client-side tick is not a consent record. Gated on
            // the same predicate as the render, so a brand with no terms page
            // is never asked for a consent it never offered.
            if ($this->renders_terms_consent() && !self::terms_consent_given()) {
                $terms_error = self::get_terms_not_accepted_message();
                WC_Twoinc_Helper::display_ajax_error($terms_error);
                return self::payment_failure($terms_error);
            }

            // The backend-sourced term list can change between checkout
            // render and submit (TWO-24812). A buyer whose selected term was
            // withdrawn must re-confirm against the current set — silently
            // falling back to the default term could charge a different
            // (potentially higher) surcharge than the total they approved.
            if (class_exists('WC_Twoinc_Payment_Terms')) {
                // No offered term means no term anyone chose: the order is
                // refused rather than booked on the account default (TWO-27109).
                if (!WC_Twoinc_Payment_Terms::is_enabled($this)) {
                    $no_term_error = WC_Twoinc_Payment_Terms::no_offered_term_message();
                    WC_Twoinc_Helper::display_ajax_error($no_term_error);
                    return self::payment_failure($no_term_error);
                }
                // The choice may be the posted field or one already recorded in
                // the session (a term withdrawn since it was selected): either
                // is refused, and only a buyer who never chose gets the default.
                if (WC_Twoinc_Payment_Terms::get_unoffered_chosen_term($this) > 0) {
                    WC_Twoinc_Payment_Terms::recover_from_unoffered_refusal($this);
                    $term_error = WC_Twoinc_Payment_Terms::unoffered_term_message();
                    WC_Twoinc_Helper::display_ajax_error($term_error);
                    return self::payment_failure($term_error);
                }
            }

            $company_id = array_key_exists('company_id', $_POST) ? sanitize_text_field($_POST['company_id']) : '';
            $department = array_key_exists('department', $_POST) ? sanitize_text_field($_POST['department']) : '';
            $project = array_key_exists('project', $_POST) ? sanitize_text_field($_POST['project']) : '';
            $purchase_order_number = array_key_exists('purchase_order_number', $_POST) ? sanitize_text_field($_POST['purchase_order_number']) : '';
            $tracking_id = array_key_exists('tracking_id', $_POST) ? sanitize_text_field($_POST['tracking_id']) : '';
            $merchant_id = $this->get_merchant_id();
            $order_reference = wp_generate_password(64, false, false);
            // For requests from order pay page
            $billing_country = array_key_exists('billing_country', $_POST) ? sanitize_text_field($_POST['billing_country']) : '';
            // Sometimes, billing_company_display is sent to the backend instead of billing_company
            $billing_company_display = array_key_exists('billing_company_display', $_POST) ? sanitize_text_field($_POST['billing_company_display']) : '';
            $billing_company = array_key_exists('billing_company', $_POST) ? sanitize_text_field($_POST['billing_company']) : $billing_company_display;
            $billing_phone = array_key_exists('billing_phone', $_POST) ? sanitize_text_field($_POST['billing_phone']) : '';
            // The capture's own name; in tile placement $billing_company is
            // the buyer's address line.
            $posted_company_name = array_key_exists('company_name', $_POST) ? sanitize_text_field($_POST['company_name']) : '';
            $company_name = $posted_company_name !== '' ? $posted_company_name : $billing_company;
            // The browser's rule, applied again where the order is made (TWO-27751).
            if (!WC_Twoinc_Helper::is_usable_org_number_candidate($company_id, $company_name)) {
                $company_id = '';
            }

            // Billing (invoice) first, shipping (delivery) only as a fallback
            // when billing captured no company number at all (TWO-40) — the
            // same rule the client-side resolver
            // (`twoincCompanyCapture.write()`/`syncOrderCompany()`) already
            // applies to the order-INTENT check; this is its order-CREATION
            // counterpart. Untrusted the same way `$company_id` above already
            // is — the order-creation endpoint validates the organisation
            // number itself, so a tampered field carries no more risk than
            // searching a different real company.
            //
            // Never under billing's manual entry: the delivery role's number
            // must not go out with a typed name, whether another company's or
            // the very number the buyer just gave up (TWO-26775).
            $billing_manual_entry = array_key_exists('company_manual_entry', $_POST)
                && sanitize_text_field($_POST['company_manual_entry']) === '1';
            if ($company_id === '' && !$billing_manual_entry) {
                $shipping_company_id = array_key_exists('shipping_company_id', $_POST)
                    ? sanitize_text_field($_POST['shipping_company_id'])
                    : '';
                $shipping_company = array_key_exists('shipping_company', $_POST)
                    ? sanitize_text_field($_POST['shipping_company'])
                    : '';
                $shipping_company_display = array_key_exists('shipping_company_display', $_POST)
                    ? sanitize_text_field($_POST['shipping_company_display'])
                    : '';
                $shipping_company_name = $shipping_company !== '' ? $shipping_company : $shipping_company_display;
                // The delivery number passes the same rule (TWO-27751).
                if (WC_Twoinc_Helper::is_usable_org_number_candidate($shipping_company_id, $shipping_company_name)) {
                    $company_id = $shipping_company_id;
                    $company_name = $shipping_company_name;
                }
            }
            $invoice_email = array_key_exists('invoice_email', $_POST) ? sanitize_text_field($_POST['invoice_email']) : '';
            $invoice_emails = $invoice_email ? array_map('sanitize_text_field', explode(',', $invoice_email)) : [];

            // A company (organization number) is mandatory: the order-creation
            // endpoint treats the buyer company's organization number as a
            // required field and rejects an empty one with a 400 schema error.
            // Fail fast with a clear checkout error instead of letting that raw
            // 400 surface as a silent failure when no company has been selected
            // (e.g. the company search result was never picked, or the
            // selection was cleared by a later country change). Sole-trader
            // checkout also populates company_id (via the resolved registry
            // identity), so this guard is safe for both flows.
            if ($company_id === '') {
                $company_error = sprintf(
                    __('Please select your company before paying with %s.', 'twoinc-payment-gateway'),
                    WC_Twoinc_Brand::get('product_name')
                );
                WC_Twoinc_Helper::display_ajax_error($company_error);
                return self::payment_failure($company_error);
            }

            // The allowlist can change between checkout render and submit.
            $buyer_country = $billing_country !== '' ? $billing_country : (string) $order->get_billing_country();
            if ($buyer_country === '') {
                $buyer_country = (string) $order->get_shipping_country();
            }
            if (!$this->is_buyer_country_supported($buyer_country)) {
                $this->log_buyer_country_rejection('order creation', $buyer_country);
                $country_error = sprintf(
                    __('Invoice purchase with %s is not available for this order.', 'twoinc-payment-gateway'),
                    WC_Twoinc_Brand::get('product_name')
                );
                WC_Twoinc_Helper::display_ajax_error($country_error);
                return self::payment_failure($country_error);
            }

            // The browser disable is not enforcement (TWO-25657).
            if (self::get_order_intent_verdict($company_id) === false) {
                $verdict_error = sprintf(
                    __('Invoice purchase with %s is not available for this order.', 'twoinc-payment-gateway'),
                    WC_Twoinc_Brand::get('product_name')
                );
                WC_Twoinc_Helper::display_ajax_error($verdict_error);
                return self::payment_failure($verdict_error);
            }

            // The pay-for-order page records no order in the session; the decline return needs to know this
            // browser was paying it (TWO-27388).
            if (isset($_POST['woocommerce_pay']) && WC()->session) {
                WC()->session->set(WC_Twoinc_Brand::prefixed_name('order_pay_order'), $order->get_id());
            }

            // A new attempt on an order closed as failed because Two would not take payment for it: that Two order is
            // over and no longer describes this one. The block checkout has already set the order pending, so were the
            // id kept, a create Two refuses or that errors would leave the order waiting on it, and the scheduled check
            // would close it as failed a second time (TWO-27388).
            if ($order->get_meta(WC_Twoinc_Brand::meta_key('order_state'), true) === 'CANCELLED') {
                $order->delete_meta_data(WC_Twoinc_Brand::prefixed_name('order_id'));
                $order->delete_meta_data('tillit_order_id');
            }
            $order->update_meta_data(WC_Twoinc_Brand::meta_key('order_reference'), $order_reference);
            $order->update_meta_data(WC_Twoinc_Brand::meta_key('merchant_id'), $merchant_id);
            $order->update_meta_data('company_id', $company_id);
            $order->update_meta_data('company_name', $company_name);
            $order->update_meta_data('department', $department);
            $order->update_meta_data('project', $project);
            $order->update_meta_data('purchase_order_number', $purchase_order_number);

            // For requests from order pay page: Store in order object, not DB
            if ($billing_country) {
                $order->set_billing_country($billing_country);
            }
            if ($billing_company) {
                $order->set_billing_company($billing_company);
            }
            if ($billing_phone) {
                $order->set_billing_phone($billing_phone);
            }

            $payment_reference_message = ''; // strval($order_id);
            if (has_filter('two_payment_reference_message')) {
                $payment_reference_message = apply_filters('two_payment_reference_message', $order_id);
                $order->update_meta_data('_payment_reference_message', $payment_reference_message);
            }
            $payment_reference_ocr = '';
            if (has_filter('two_payment_reference_ocr')) {
                $payment_reference_ocr = apply_filters('two_payment_reference_ocr', $order_id);
                $order->update_meta_data('_payment_reference_ocr', $payment_reference_ocr);
            }
            $payment_reference = '';
            $payment_reference_type = '';
            if (has_filter('two_payment_reference')) {
                $payment_reference = apply_filters('two_payment_reference', $order_id);
                $order->update_meta_data('_payment_reference', $payment_reference);
                $payment_reference_type = 'assigned_by_merchant';
                $order->update_meta_data('_payment_reference_type', $payment_reference_type);
            }
            $order->update_meta_data('_invoice_emails', $invoice_emails);

            $vendor_name = $this->get_option('vendor_name');
            $order->update_meta_data('vendor_name', $vendor_name);

            $payment_terms = WC_Twoinc_Payment_Terms::get_order_payload_terms($this, $order);
            if ($payment_terms) {
                $order->update_meta_data(WC_Twoinc_Brand::meta_key('selected_term_days'), $payment_terms['terms']['duration_days']);
            }

            $order->save();

            // The company the buyer captured is deliberately NOT written here:
            // this meta is the merchant's own prefill, and a capture reaching
            // it prefills every later cart.
            $user_id = wp_get_current_user()->ID;
            if ($user_id) {
                if (!get_the_author_meta(WC_Twoinc_Brand::prefixed_name('department'), $user_id)) {
                    update_user_meta($user_id, WC_Twoinc_Brand::prefixed_name('department'), $department);
                }
                if (!get_the_author_meta(WC_Twoinc_Brand::prefixed_name('project'), $user_id)) {
                    update_user_meta($user_id, WC_Twoinc_Brand::prefixed_name('project'), $project);
                }
            }

            $create_body = WC_Twoinc_Helper::compose_twoinc_order(
                $order,
                $order_reference,
                $company_id,
                $department,
                $project,
                $purchase_order_number,
                $invoice_emails,
                $payment_reference_message,
                $payment_reference_ocr,
                $payment_reference,
                $payment_reference_type,
                $vendor_name,
                $tracking_id,
                false,
                $payment_terms
            );
            try {
                $response = $this->make_order_request('order_create', 'checkout', '/v1/order', $create_body, 'POST', $order);
            } catch (WC_Twoinc_Order_Postprocessing_Exception $e) {
                $order->add_order_note($e->getMessage());
                $error_message = sprintf(__('Invoice purchase with %s is not available for this order.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                WC_Twoinc_Helper::display_ajax_error($error_message);
                return self::payment_failure($error_message);
            }

            if (is_wp_error($response)) {
                $error_message = sprintf(__('Failed to request order creation with %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $order->add_order_note($error_message);
                return self::payment_failure($error_message);
            }

            if (isset($response) && isset($response['result']) && $response['result'] === 'failure') {
                $error_message = sprintf(__('Failed to process payment with %s', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $order->add_order_note($error_message);
                return self::payment_failure($response['message'] ?? $error_message);
            }

            $twoinc_err = WC_Twoinc_Helper::get_twoinc_validation_msg($response);
            if ($twoinc_err) {
                $order->add_order_note(
                    sprintf(__('Failed to request order creation with %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'))
                    . ' ' . sprintf(__('Response: %s', 'twoinc-payment-gateway'), WC_Twoinc_Helper::get_twoinc_error_msg($response))
                );
                WC_Twoinc_Helper::display_ajax_error($twoinc_err);
                return self::payment_failure($twoinc_err);
            }

            $body = json_decode($response['body'], true);

            if ($body['status'] == 'REJECTED') {
                $error_message = sprintf(__('Invoice purchase with %s is not available for this order.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                // Surface the minimum when the decline is attributable to
                // it: primarily by the API's machine-readable decline
                // reason, with a strictly-below-minimum check as fallback
                // while older backends carry only a generic reason. Same
                // currency only: WooCommerce has no FX rate source.
                $platform_minimum = $this->get_platform_minimum_order();
                if ($platform_minimum) {
                    $order_value = $platform_minimum['basis'] === 'gross'
                        ? (float) $order->get_total()
                        : (float) $order->get_total() - (float) $order->get_total_tax();
                    $declined_on_minimum = ($body['decline_reason'] ?? null) === 'ORDER_BELOW_MIN_INVOICE_AMOUNT'
                        || ($order->get_currency() === $platform_minimum['currency']
                            && $order_value < $platform_minimum['amount']);
                    if ($declined_on_minimum && $order->get_currency() === $platform_minimum['currency']) {
                        $error_message .= ' ' . sprintf(
                            __('Minimum order value is %1$s%2$s %3$s tax.', 'twoinc-payment-gateway'),
                            get_woocommerce_currency_symbol($platform_minimum['currency']),
                            number_format($platform_minimum['amount'], 2),
                            $platform_minimum['basis'] === 'gross' ? __('including', 'twoinc-payment-gateway') : __('excluding', 'twoinc-payment-gateway')
                        );
                    }
                }
                $order->add_order_note($error_message);
                WC_Twoinc_Helper::display_ajax_error($error_message);
                return self::payment_failure($error_message);
            }

            // Store the Twoinc Order Id for future use
            $order->update_meta_data(WC_Twoinc_Brand::prefixed_name('order_id'), $body['id']);
            $twoinc_meta = $this->get_save_twoinc_meta($order, $body['id']);
            try {
                [$twoinc_updated_order_hash, $twoinc_invoice_hash] = WC_Twoinc_Helper::hash_order_pair($order, $twoinc_meta);
            } catch (Exception $e) {
                // The Two order exists, so its id must be saved; an empty hash only makes the next save sync it.
                $twoinc_updated_order_hash = '';
                $twoinc_invoice_hash = '';
                if (function_exists('wc_get_logger')) {
                    wc_get_logger()->error(
                        sprintf('Order %s: created, but no change hash could be taken: %s', $order->get_id(), $e->getMessage()),
                        ['source' => 'twoinc-payment-gateway']
                    );
                }
            }
            $order->update_meta_data(WC_Twoinc_Brand::meta_key('req_body_hash'), $twoinc_updated_order_hash);
            $order->update_meta_data(WC_Twoinc_Brand::meta_key('invoice_hash'), $twoinc_invoice_hash);

            if (isset($body['state'])) {
                $order->update_meta_data(WC_Twoinc_Brand::meta_key('order_state'), $body['state']);
            }

            // The classic checkout resumes a failed order without setting it back to pending, as the block checkout
            // does. Left failed, an order the buyer verifies and never returns from would never reach the scheduled
            // check or the unpaid-order limit, which take pending orders only. Set pending only now the new Two order
            // id is stored: a create Two refuses or that errors leaves the order failed, never waiting on the earlier
            // Two order, which the scheduled check would close as failed a second time (TWO-27388).
            if ($order->get_status() === 'failed') {
                $order->update_status('pending');
            }

            $order->save();
            do_action('twoinc_order_created', $order, $body);

            // The cart is done; the order carries the company from here, and
            // the buyer never reaches the thankyou page on the redirect legs
            // below.
            WC_Twoinc_Checkout::forget_captured_company();

            if ($body['state'] == 'VERIFIED' && isset($body['merchant_urls']) && isset($body['merchant_urls']['merchant_confirmation_url'])) {
                return [
                    'result'    => 'success',
                    'redirect'  => $body['merchant_urls']['merchant_confirmation_url']
                ];
            } else {
                return [
                    'result'    => 'success',
                    'redirect'  => $body['payment_url']
                ];
            }
        }

        /**
         * Process the order refund
         *
         * @return void
         */

        public function process_refund($order_id, $amount = null, $reason = '')
        {
            $order = wc_get_order($order_id);

            if (!WC_Twoinc_Helper::is_twoinc_order($order)) {
                return;
            }

            $twoinc_order_id = $this->get_twoinc_order_id($order);
            if (!$twoinc_order_id) {
                $error_message = sprintf(__('Failed to request order refund with %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $error_reason = sprintf(__('Reason: Could not find %s order ID.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $order->add_order_note($error_message . ' ' . $error_reason);
                return new WP_Error(
                    'invalid_twoinc_refund',
                    sprintf(__('Could not find %s order ID', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'))
                );
            }

            $state = $order->get_meta(WC_Twoinc_Brand::meta_key('order_state'), true);
            if ($state === 'REFUNDED') {
                return new WP_Error(
                    'invalid_twoinc_refund',
                    sprintf(__('Order has already been fully refunded with %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'))
                );
            }

            $order_refunds = $order->get_refunds();
            $order_refund = null;
            // Need to loop instead of getting the last element because the last element is not always the latest refund
            foreach ($order_refunds as $refund) {
                if (!$refund->get_refunded_payment()) {
                    if (!$order_refund || $refund->get_date_created() > $order_refund->get_date_created()) {
                        $order_refund = $refund;
                    }
                }
            }

            if (!$order_refund) {
                return false;
            }

            $refund_amount = $order_refund->get_amount();
            if ($amount == null) {
                $amount = $refund_amount;
            } elseif ($amount != $refund_amount) {
                return new WP_Error(
                    'invalid_twoinc_refund',
                    sprintf(__('Could not initiate refund with %s', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'))
                );
            }

            try {
                $response = $this->make_order_request(
                    'refund',
                    'order_refund',
                    "/v1/order/{$twoinc_order_id}/refund",
                    WC_Twoinc_Helper::compose_twoinc_refund($order_refund, $amount, $order),
                    'POST',
                    $order,
                    $order_refund
                );
            } catch (WC_Twoinc_Order_Postprocessing_Exception $e) {
                $order->add_order_note($e->getMessage());
                return new WP_Error('invalid_twoinc_refund', $e->getMessage());
            }

            if (is_wp_error($response)) {
                $error_message = sprintf(__('Failed to request order refund with %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $order->add_order_note($error_message);
                return false;
            }

            $twoinc_err = WC_Twoinc_Helper::get_twoinc_error_msg($response);
            if ($twoinc_err) {
                $error_message = sprintf(__('Failed to request order refund with %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $contact_message = sprintf(__('Please contact %s support with order ID: %s', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'), $twoinc_order_id);
                $response_message = sprintf(__('Response: %s', 'twoinc-payment-gateway'), $twoinc_err);
                $order->add_order_note($error_message . " " . $contact_message . " " . $response_message);
                return new WP_Error(
                    'invalid_twoinc_refund',
                    sprintf(__('Could not initiate refund with %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'))
                );
            }

            $body = json_decode($response['body'], true);

            if (!$body['amount']) {
                $error_message = sprintf(__('Failed to request order refund with %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $contact_message = sprintf(__('Please contact %s support with order ID: %s', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'), $twoinc_order_id);
                $order->add_order_note($error_message . " " . $contact_message);
                return new WP_Error(
                    'invalid_twoinc_refund',
                    sprintf(__('Could not initiate refund with %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'))
                );
            }

            $state = "";
            $remaining_amt = $order->get_total() + (float) $body['amount'];
            if ($remaining_amt < 0.0001 && $remaining_amt > -0.0001) { // full refund, 0.0001 for float inaccuracy
                $order_note = sprintf(__('Invoice has been refunded and credit note has been sent by %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $state = "REFUNDED";
            } else { // partial refund
                $order_note = sprintf(__('Invoice has been partially refunded and credit note has been sent by %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $state = "PARTIALLY_REFUNDED";
            }
            $order->add_order_note($order_note);

            $order->update_meta_data(WC_Twoinc_Brand::meta_key('order_state'), $state);
            $order->save();

            do_action('twoinc_order_refunded', $order, $body);

            return [
                'result'    => 'success',
                'refresh'  => true
            ];
        }

        /**
         * Process the order confirmation, with redirection to confirmation/cancel page using response header
         *
         * @return void
         */
        public static function process_confirmation_header_redirect()
        {

            $wc_twoinc_instance = WC_Twoinc::get_instance();
            $redirect_url = $wc_twoinc_instance->process_confirmation();

            if (isset($redirect_url)) {
                wp_redirect($redirect_url);
                exit;
            }
        }

        /**
         * Process the order confirmation, with redirection to confirmation/cancel page using JS
         *
         * @return void
         */
        public static function process_confirmation_js_redirect()
        {

            $wc_twoinc_instance = WC_Twoinc::get_instance();
            $redirect_url = $wc_twoinc_instance->process_confirmation();

            if (isset($redirect_url)) {
                printf('<script>window.location.href = "%s";</script>', $redirect_url);
            }
        }

        /**
         * Set header to avoid 404 on confirmation page
         *
         * @return void
         */
        public static function before_process_confirmation()
        {

            $wc_twoinc_instance = WC_Twoinc::get_instance();
            if ($wc_twoinc_instance->is_confirmation_page()) {
                // Avoids a 404 on the confirmation page.
                status_header(200);
            }
        }

        /**
         * Check if current page is Two confirmation page
         *
         * @return bool
         */
        private function is_confirmation_page()
        {

            if (
                isset($_REQUEST['order_id'])
                && isset($_REQUEST[WC_Twoinc_Brand::prefixed_name('order_reference')])
                && WC_Twoinc_Brand::read_confirmation_csrf_token_param() !== null
            ) {
                return true;
                // Temporarily commented out until we find a solution for redirect plugins
                // $confirm_path = '/twoinc-payment-gateway/confirm';
                // $req_path = strtok($_SERVER["REQUEST_URI"], '?');
                // return strlen($req_path) >= strlen($confirm_path) && substr($req_path, -strlen($confirm_path)) === $confirm_path;
            }
            return false;
        }

        /**
         * Process the order confirmation
         *
         * @return void|string
         */
        private function process_confirmation()
        {

            if (!$this->is_confirmation_page()) {
                return;
            }

            if ($this->twoinc_process_confirmation_called) {
                return;
            }
            $this->twoinc_process_confirmation_called = true;

            // Avoid being mistaken as 404 by other plugins
            status_header(200);

            $order_id = sanitize_text_field($_REQUEST['order_id']);

            $order = wc_get_order($order_id);

            if (!WC_Twoinc_Helper::is_twoinc_order($order)) {
                return;
            }

            $order_reference = sanitize_text_field($_REQUEST[WC_Twoinc_Brand::prefixed_name('order_reference')]);

            if (!$order_reference || $order_reference !== $order->get_meta(WC_Twoinc_Brand::meta_key('order_reference'), true)) {
                wp_die(__('The security code is not valid.', 'twoinc-payment-gateway'));
            }

            if ($this->get_option('skip_confirm_auth') !== 'yes') {
                $csrf_token = sanitize_text_field(WC_Twoinc_Brand::read_confirmation_csrf_token_param() ?? '');

                if (!wp_verify_nonce($csrf_token, WC_Twoinc_Brand::prefixed_name('confirm_' . $order_id))) {
                    wp_die(__('The security code is not valid.', 'twoinc-payment-gateway'));
                }
            }

            $twoinc_order_id = $this->get_twoinc_order_id($order);
            if (!$twoinc_order_id) {
                $error_message = sprintf(__('Unable to retrieve %s order information.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $order->add_order_note($error_message);
                wp_die($error_message);
            }

            // The same resolver as the scheduled check and the admin action, under the same lock (TWO-26300).
            $result = WC_Twoinc_Pending_Recovery::resolve($this, (int) $order->get_id(), WC_Twoinc_Pending_Recovery::TRIGGER_BUYER_RETURN);
            switch ($result['outcome']) {
                case WC_Twoinc_Pending_Recovery::OUTCOME_CONFIRMED:
                case WC_Twoinc_Pending_Recovery::OUTCOME_PROCESSED:
                    return wp_specialchars_decode($order->get_checkout_order_received_url());
                case WC_Twoinc_Pending_Recovery::OUTCOME_READ_FAILED:
                    wp_die(sprintf(__('Unable to retrieve %s order information.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name')));
                    return;
                case WC_Twoinc_Pending_Recovery::OUTCOME_CANCELLED:
                case WC_Twoinc_Pending_Recovery::OUTCOME_DECLINED:
                case WC_Twoinc_Pending_Recovery::OUTCOME_UNVERIFIED:
                    // Two will not take payment for it: on to the decline return, which closes the order and sends
                    // the buyer to choose another payment method (TWO-27388).
                    return WC_Twoinc_Helper::decline_return_url($order, $order_reference);
            }
            // Busy, already settled, or a confirm Two refused or a state it reports that is not handled: the order
            // may still be paid, so the buyer is never told it was not approved.
            return $this->settled_return_url((int) $order->get_id());
        }

        /**
         * `template_redirect`: the buyer's return from a checkout Two did not approve, or that they left
         * (TWO-27388).
         *
         * @return void
         */
        public static function process_decline_return_redirect()
        {
            $redirect_url = WC_Twoinc::get_instance()->process_decline_return();
            if (isset($redirect_url)) {
                wp_redirect($redirect_url);
                exit;
            }
        }

        /**
         * Handles the URL WC_Twoinc_Helper::decline_return_url() builds. The click is never trusted: the order is
         * read from Two through the pending-order resolver, under its lock. A verified order is placed as on the
         * confirmation route. One Two cancelled, rejected or declined is closed as failed, and one the buyer left
         * unverified is cancelled with Two first. A link from an earlier checkout attempt changes nothing. The
         * buyer is then sent to choose another payment method.
         *
         * @return string|null where to send the buyer, or null when this is not the decline return
         */
        private function process_decline_return()
        {
            if (!isset($_GET[WC_Twoinc_Brand::prefixed_name('decline_return')], $_GET['order_id'])) {
                return null;
            }
            status_header(200);

            $order_id = absint($_GET['order_id']);
            $order = wc_get_order($order_id);
            $order_key = sanitize_text_field(wp_unslash($_GET[WC_Twoinc_Brand::prefixed_name('order_key')] ?? ''));
            if (!$order || $order_key === '' || !hash_equals((string) $order->get_order_key(), $order_key)) {
                wp_die(__('The security code is not valid.', 'twoinc-payment-gateway'));
            }
            $order_reference = sanitize_text_field(wp_unslash($_GET[WC_Twoinc_Brand::prefixed_name('order_reference')] ?? ''));

            $result = WC_Twoinc_Pending_Recovery::resolve(
                $this,
                $order_id,
                WC_Twoinc_Pending_Recovery::TRIGGER_DECLINE_RETURN,
                WC_Twoinc_Pending_Recovery::INTERACTIVE_LOCK_WAIT,
                $order_reference
            );
            switch ($result['outcome']) {
                case WC_Twoinc_Pending_Recovery::OUTCOME_CONFIRMED:
                case WC_Twoinc_Pending_Recovery::OUTCOME_PROCESSED:
                    return wp_specialchars_decode($order->get_checkout_order_received_url());
                case WC_Twoinc_Pending_Recovery::OUTCOME_STALE:
                    return wc_get_cart_url();
                case WC_Twoinc_Pending_Recovery::OUTCOME_BUSY:
                    return $this->settled_return_url($order_id);
                case WC_Twoinc_Pending_Recovery::OUTCOME_NOT_WAITING:
                    // Already closed (a second click) or cancelled: told again. Paid or otherwise settled: placed.
                    $order = WC_Twoinc_Pending_Recovery::fresh_order($order_id);
                    if ($order && !$order->has_status(['pending', 'failed', 'cancelled'])) {
                        return wp_specialchars_decode($order->get_checkout_order_received_url());
                    }
            }
            return $this->decline_landing_url($order_id);
        }

        /**
         * Where a buyer Two did not approve lands, told so (TWO-27388). In the browser that was paying this order
         * they go back to pay it another way, with Two still offered but no longer preselected: to checkout, which
         * resumes the failed order while the basket is unchanged, or to the pay-for-order page when that is where
         * they paid from. Anywhere else there is nothing to restore: they land on the cart. The message is left as
         * a one-shot marker for the landing page only (see arm_decline_notice()), and a session is started so it
         * survives the redirect.
         */
        private function decline_landing_url(int $order_id): string
        {
            $session = WC()->session ?? null;
            if (!$session) {
                return wc_get_cart_url();
            }
            if (method_exists($session, 'has_session') && !$session->has_session() && method_exists($session, 'set_customer_session_cookie')) {
                $session->set_customer_session_cookie(true);
            }
            $session->set(self::decline_notice_key(), sprintf(
                /* translators: %s is the brand product name (e.g. "Two") */
                __('%s could not approve this purchase. Please choose another payment method.', 'twoinc-payment-gateway'),
                WC_Twoinc_Brand::get('product_name')
            ));

            $cart = WC()->cart ?? null;
            // The classic checkout records the order it is paying as order_awaiting_payment, the block checkout as
            // store_api_draft_order, and process_payment() records one paid from the pay-for-order page.
            if ($cart && !$cart->is_empty() && in_array($order_id, [absint($session->get('order_awaiting_payment')), absint($session->get('store_api_draft_order'))], true)) {
                self::withdraw_preselection($session);
                return wc_get_checkout_url();
            }
            $order = wc_get_order($order_id);
            if ($order && absint($session->get(WC_Twoinc_Brand::prefixed_name('order_pay_order'))) === $order_id) {
                self::withdraw_preselection($session);
                return wp_specialchars_decode($order->get_checkout_payment_url());
            }
            return wc_get_cart_url();
        }

        private static function decline_notice_key(): string
        {
            return WC_Twoinc_Brand::prefixed_name('decline_notice');
        }

        /** The decline message armed for the page this request renders, or null. */
        private static $decline_notice = null;

        /**
         * `template_redirect`, after the plugin's own routes: takes the decline message out of the session on the
         * first page the buyer loads after the decline return, whatever it is, so it can never reach a later page.
         * It is kept for this request only when the page is the cart, checkout or pay-for-order page it was meant
         * for, and printed there by print_decline_notice() or prepend_decline_notice().
         */
        public static function arm_decline_notice()
        {
            $session = function_exists('WC') ? (WC()->session ?? null) : null;
            $message = $session ? $session->get(self::decline_notice_key()) : null;
            if (!$message) {
                return;
            }
            $session->set(self::decline_notice_key(), null);
            if ((function_exists('is_cart') && is_cart()) || (function_exists('is_checkout') && is_checkout())) {
                self::$decline_notice = (string) $message;
            }
        }

        /**
         * The classic cart, empty cart, checkout and pay-for-order templates: prints the armed message once.
         *
         * @return void
         */
        public static function print_decline_notice()
        {
            if (self::$decline_notice !== null) {
                wc_print_notice(esc_html(self::$decline_notice), 'error');
                self::$decline_notice = null;
            }
        }

        /** `render_block_woocommerce/cart` and `render_block_woocommerce/checkout`: the armed message, once. */
        public static function prepend_decline_notice($content)
        {
            if (self::$decline_notice === null) {
                return $content;
            }
            $notice = '<div class="woocommerce">' . wc_print_notice(esc_html(self::$decline_notice), 'error', [], true) . '</div>';
            self::$decline_notice = null;
            return $notice . $content;
        }

        /**
         * Two stays offered to a buyer who came back to pay another way, but is not chosen for them: the first other
         * payment method the checkout offers is, as WooCommerce would choose with Two not there. A choice of
         * another method is kept.
         */
        private static function withdraw_preselection($session): void
        {
            $id = WC_Twoinc_Brand::get('gateway_id');
            $chosen = (string) $session->get('chosen_payment_method');
            if ($chosen !== '' && $chosen !== $id) {
                return;
            }
            $others = array_values(array_diff(array_keys((array) WC()->payment_gateways()->get_available_payment_gateways()), [$id]));
            $session->set('chosen_payment_method', $others[0] ?? '');
        }

        /**
         * Where a returning buyer goes when another check holds the order or has already settled it (TWO-26300),
         * judged on the order as stored now. A cancelled order goes to the cart with WooCommerce's own
         * cancellation notice, as the cancel URL showed it. Any other order goes to the order-received page, which
         * also empties the cart, so a buyer whose order is still being confirmed cannot check out a second one;
         * until it is paid they are told it is still being confirmed.
         */
        private function settled_return_url(int $order_id): string
        {
            $order = WC_Twoinc_Pending_Recovery::fresh_order($order_id);
            if (!$order || $order->has_status('cancelled')) {
                wc_add_notice(
                    apply_filters('woocommerce_order_cancelled_notice', __('Your order was cancelled.', 'woocommerce')),
                    apply_filters('woocommerce_order_cancelled_notice_type', 'notice')
                );
                return wc_get_cart_url();
            }
            if (!$order->is_paid() && $order->needs_payment()) {
                /* translators: %s is the brand product name (e.g. "Two") */
                wc_add_notice(sprintf(__('We are still confirming your order with %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name')), 'notice');
            }
            return wp_specialchars_decode($order->get_checkout_order_received_url());
        }

        /**
         * Register Admin form fields
         *
         * @return void
         */
        public function init_form_fields()
        {
            $twoinc_form_fields = [
                // ── A. General ──────────────────────────────────────────
                'section_general' => [
                    'type'        => 'title',
                    'title'       => __('General', 'twoinc-payment-gateway')
                ],
                'enabled' => [
                    'title'       => __('Turn on/off', 'twoinc-payment-gateway'),
                    'type'        => 'checkbox',
                    'label'       => sprintf(__('Enable %s payments', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name')),
                    'default'     => 'yes'
                ],
                'checkout_env' => [
                    'type'        => 'select',
                    'title'       => __('Environment', 'twoinc-payment-gateway'),
                    'description' => __('Sandbox is for testing and moves no real money. Use the API key issued for the environment you select.', 'twoinc-payment-gateway'),
                    'default'     => WC_Twoinc_Helper::ENVIRONMENT_MODE_DEFAULT,
                    'options'     => $this->get_checkout_env_options(),
                ],
                'api_key' => [
                    'title'       => sprintf(__('%s API key', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name')),
                    'type'        => 'api_key_with_verification',
                    'description' => sprintf(
                        /* translators: %s is the contact email address for obtaining production API keys */
                        __('API key for the sandbox environment is available on your merchant portal (however please reach out to %s for access to production keys).', 'twoinc-payment-gateway'),
                        esc_html(WC_Twoinc_Brand::get('production_key_contact_email'))
                    ) . '<div id="api-key-status" style="margin-top: 5px;"></div>',
                ],
                'vendor_name' => [
                    'title'       => __('Vendor name (optional)', 'twoinc-payment-gateway'),
                    'type'        => 'text',
                    'description' => sprintf(
                        /* translators: %1$s and %2$s are both the brand product name (e.g. "Two") */
                        __('If this store represents one of several vendor sites sharing the same %1$s merchant account, enter a name here to identify this specific site/vendor on each order sent to %2$s. Leave blank if you only run a single site.', 'twoinc-payment-gateway'),
                        WC_Twoinc_Brand::get('product_name'),
                        WC_Twoinc_Brand::get('product_name')
                    ),
                ],
                // ── B. Checkout fields ──────────────────────────────────
                'section_checkout_fields' => [
                    'type'        => 'title',
                    'title'       => __('Checkout fields', 'twoinc-payment-gateway')
                ],
                'title' => [
                    'title'       => __('Title', 'twoinc-payment-gateway'),
                    'type'        => 'text',
                    // Nothing stored at install (TWO-27109): an empty title shows
                    // the brand's default in the shop's language.
                    'default'     => '',
                    'placeholder' => self::default_pay_title(),
                ],
                'payment_subtitle' => [
                    'title'       => __('Subtitle', 'twoinc-payment-gateway'),
                    'type'        => 'text',
                    'description' => __('Optional subtitle shown beneath the title at checkout.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'default'     => ''
                ],
                // TWO-25799: two keys, never one. The boolean decides whether
                // the message renders; the wording field is inert when empty,
                // meaning "use the default copy" rather than "off".
                'product_page_message_enabled' => [
                    'title'       => __('Show message on product pages', 'twoinc-payment-gateway'),
                    'description' => __('Shows a short promotional line on product pages, beneath the add to cart button. Off by default. Where it lands depends on your theme.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'label'       => ' ',
                    'type'        => 'checkbox',
                    'default'     => 'no'
                ],
                'product_page_message' => [
                    'title'       => __('Product page message', 'twoinc-payment-gateway'),
                    'type'        => 'text',
                    'description' => __('Optional. Empty uses the default wording. Avoid naming a number of days unless you are certain of the terms you offer: terms run from fulfilment, and the terms actually available come from your merchant record.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'default'     => ''
                ],
                // TWO-25800: a SEPARATE switch from the message above. A shop
                // may run either, both or neither.
                'product_page_button_enabled' => [
                    'title'       => __('Show buy button on product pages', 'twoinc-payment-gateway'),
                    'description' => __('Adds a button beside Add to cart that adds the item and opens checkout with this payment method already selected. It does not place the order. Off by default. Where it lands depends on your theme.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'label'       => ' ',
                    'type'        => 'checkbox',
                    'default'     => 'no'
                ],
                'merchant_minimum_order' => [
                    // The value is interpreted in the store currency, so
                    // the label says which one applies.
                    'title'       => sprintf(
                        __('Minimum order value, %s', 'twoinc-payment-gateway'),
                        get_option('woocommerce_currency')
                    ),
                    'type'        => 'text',
                    'default'     => '',
                    'description' => $this->get_merchant_minimum_order_description(),
                ],
                'merchant_minimum_order_basis' => [
                    'title'       => __('Minimum order value tax basis', 'twoinc-payment-gateway'),
                    'type'        => 'select',
                    'default'     => 'gross',
                    'options'     => [
                        'gross' => __('Including tax (gross)', 'twoinc-payment-gateway'),
                        'net'   => __('Excluding tax (net)', 'twoinc-payment-gateway'),
                    ],
                    'description' => __('Whether the basket is compared against the minimum including or excluding tax.', 'twoinc-payment-gateway'),
                ],
                'enable_order_intent' => [
                    'title'       => __('Pre-approve buyer during checkout', 'twoinc-payment-gateway'),
                    'description' => __('Approve buyer when phone and company name is filled out.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'label'       => ' ',
                    'type'        => 'checkbox',
                    'default'     => 'yes'
                ],
                'show_abt_link' => [
                    'title'       => sprintf(__('Show "What is %s" link in checkout', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name')),
                    'label'       => ' ',
                    'type'        => 'checkbox',
                    'default'     => 'yes'
                ],
                'display_tooltips' => [
                    'title'       => __('Display input tooltips', 'twoinc-payment-gateway'),
                    'label'       => ' ',
                    'type'        => 'checkbox',
                    'default'     => 'yes'
                ],
                // Optional checkout fields. ORDER IS LOAD-BEARING: WooCommerce's
                // WC_Settings_API renders form_fields in array order, so this
                // sequence is what the merchant reads top-to-bottom. It must match
                // the cross-plugin canonical order (invoice email, purchase order
                // number, project, department) and the checkout priorities in
                // WC_Twoinc_Checkout::update_company_fields(). The order note is
                // not listed here — WooCommerce core owns it (`order_comments`),
                // so the plugin has no toggle and no field of its own. TWO-25263.
                'add_field_invoice_email' => [
                    'title'       => __('Show invoice email field', 'twoinc-payment-gateway'),
                    'description' => __('Adds an input field where buyers can input optional additional email address to receive invoice.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'label'       => ' ',
                    'type'        => 'checkbox',
                    'default'     => 'yes'
                ],
                'add_field_purchase_order_number' => [
                    'title'       => __('Show PO number field', 'twoinc-payment-gateway'),
                    'description' => __('Adds an input field where buyers can input their purchase order number to display on the invoice.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'label'       => ' ',
                    'type'        => 'checkbox',
                    'default'     => 'yes'
                ],
                'add_field_project' => [
                    'title'       => __('Show project field', 'twoinc-payment-gateway'),
                    'description' => __('Adds an input field where buyers can input their project in the company to display on the invoice.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'label'       => ' ',
                    'type'        => 'checkbox',
                    'default'     => 'yes'
                ],
                'add_field_department' => [
                    'title'       => __('Show department field', 'twoinc-payment-gateway'),
                    'description' => __('Adds an input field where buyers can input their department to display on the invoice.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'label'       => ' ',
                    'type'        => 'checkbox',
                    'default'     => 'yes'
                ],
                // Company lookup — folded into Checkout Fields (no longer its
                // own section): both toggles govern how the checkout's company
                // fields behave, same as the rest of this section.
                'enable_company_search' => [
                    'title'       => __('Enable company search in address entry', 'twoinc-payment-gateway'),
                    'description' => __('When enabled, the buyer may search for their company within the address entry section of the checkout. Otherwise, company search will be visible within the payment method.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'label'       => ' ',
                    'type'        => 'checkbox',
                    'default'     => 'yes'
                ],
                'enable_address_lookup' => [
                    'title'       => __('Autofill company address', 'twoinc-payment-gateway'),
                    'description' => __('Enables automatically filling in the registered address from the national registry.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'label'       => ' ',
                    'type'        => 'checkbox',
                    'default'     => 'yes'
                ],
                // No sole-trader section: sole trader checkout is gated on the
                // registry's answer for the billing country alone, with no
                // merchant setting to configure (TWO-25163).
                // ── D. Payment terms ────────────────────────────────────
                'section_payment_terms' => [
                    'type'  => 'title',
                    'title' => __('Payment terms', 'twoinc-payment-gateway'),
                ],
                'payment_terms_type' => [
                    'title'       => __('Payment terms type', 'twoinc-payment-gateway'),
                    'description' => __('Standard counts the term days from the invoice date. End of month counts them from the end of the invoice month.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'type'        => 'select',
                    'options'     => [
                        'standard'     => __('Standard (from invoice date)', 'twoinc-payment-gateway'),
                        'end_of_month' => __('End of month', 'twoinc-payment-gateway'),
                    ],
                    'default'     => 'standard'
                ],
                'payment_terms_days' => [
                    'title'       => __('Payment terms', 'twoinc-payment-gateway'),
                    'description' => __('Select the payment term(s) you want to offer.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'type'        => 'two_payment_terms',
                ],
                'payment_terms_custom_days' => [
                    'title'   => __('Custom payment terms (days)', 'twoinc-payment-gateway'),
                    // Deprecated: rendered keep-or-remove, and hidden unless a value is stored.
                    'type'    => 'two_custom_payment_days',
                    'default' => ''
                ],
                'default_payment_term' => [
                    'title'       => __('Default payment terms', 'twoinc-payment-gateway'),
                    'description' => __('Select the payment term that will be automatically selected for your customer. Automatic leaves the choice to the checkout, which uses your own default term when you offer it.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'type'        => 'select',
                    'options'     => $this->get_offered_payment_term_options(),
                    'default'     => ''
                ],
                'surcharge_type' => [
                    'title'       => __('Surcharge method', 'twoinc-payment-gateway'),
                    'description' => __('Select a method to surcharge your customer.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'type'        => 'select',
                    'options'     => [
                        'none'                 => __('No surcharge applied', 'twoinc-payment-gateway'),
                        'percentage'           => __('Percentage', 'twoinc-payment-gateway'),
                        'fixed'                => __('Fixed fee', 'twoinc-payment-gateway'),
                        'fixed_and_percentage' => __('Fixed fee and percentage', 'twoinc-payment-gateway'),
                    ],
                    'default'     => 'none'
                ],
                'surcharge_differential' => [
                    'title'       => __('Surcharge calculation basis', 'twoinc-payment-gateway'),
                    'description' => __('Total fee charges the configured surcharge for the chosen term. Fee difference charges only the difference versus the default term (which then shows no surcharge).', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'type'        => 'select',
                    'options'     => [
                        '0' => __('Total fee for selected term', 'twoinc-payment-gateway'),
                        '1' => __('Fee difference vs default payment term', 'twoinc-payment-gateway'),
                    ],
                    'default'     => '0'
                ],
                'surcharge_line_description' => [
                    'title'       => __('Surcharge line description', 'twoinc-payment-gateway'),
                    'description' => __('Buyer-facing label for the surcharge line. Use %s for the term length in days. Leave blank to use the brand default.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'type'        => 'text',
                    'default'     => ''
                ],
                'surcharge_tax_treatment' => [
                    'title'       => __('Surcharge tax treatment', 'twoinc-payment-gateway'),
                    'desc_tip'    => __('How the surcharge line is taxed. Standard applies your store\'s default tax rules to the fee. Specific tax class taxes the fee under a WooCommerce tax class you select below — to leave the fee untaxed, create a tax class with a 0% rate and select it here.', 'twoinc-payment-gateway'),
                    // Visible (non-tooltip) description: carries the loud
                    // never-taxed error when the stored treatment is one this
                    // plugin no longer offers, empty otherwise (TWO-25279).
                    // Same shape as surcharge_tax_class below.
                    'description' => $this->get_surcharge_never_taxed_notice(),
                    'type'        => 'select',
                    // Built by the shared option builder, not inline, so the
                    // dropdown cannot drift from what the validators refuse.
                    'options'     => $this->get_surcharge_tax_treatment_options(),
                    // Deliberately no pre-selected default: how a fee is
                    // taxed must be an explicit merchant decision, so the
                    // field starts on the placeholder until the merchant
                    // picks a mode. This default only feeds get_option()
                    // for shops that never saved this field — a persisted
                    // settings-row value (including a legacy 'standard')
                    // is returned as-is, never migrated or reset. Save-time
                    // enforcement lives in validate_surcharge_type_field /
                    // validate_surcharge_tax_treatment_field.
                    'default'     => ''
                ],
                'surcharge_tax_class' => [
                    'title'       => __('Surcharge tax class', 'twoinc-payment-gateway'),
                    'desc_tip'    => __('The WooCommerce tax class applied to the surcharge when the tax treatment is "Specific tax class". Manage tax classes under WooCommerce → Settings → Tax.', 'twoinc-payment-gateway'),
                    // Visible (non-tooltip) description: carries the stale-
                    // selection warning when the stored class has been
                    // deleted, empty otherwise.
                    'description' => $this->get_surcharge_tax_class_stale_notice(),
                    'type'        => 'select',
                    'options'     => $this->get_surcharge_tax_class_options(),
                    'default'     => ''
                ],
                'surcharge_grid' => [
                    'title'       => __('Payment surcharge configuration', 'twoinc-payment-gateway'),
                    // No 'description': the grid's help text is the
                    // surcharge-method-keyed copy that
                    // generate_two_surcharge_grid_html() renders below the
                    // table, matching the Magento plugin's copy. A
                    // 'description' set by a wc_two_form_fields filter is
                    // still rendered, also below the table.
                    'type'        => 'two_surcharge_grid',
                ],
                'surcharge_rounding_basis' => [
                    'title'       => __('Surcharge rounding', 'twoinc-payment-gateway'),
                    'description' => __('Snap the buyer surcharge line to a clean increment. Select None for standard two-decimal amounts.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'type'        => 'select',
                    'options'     => [
                        'none'     => __('None', 'twoinc-payment-gateway'),
                        'up'       => __('Up', 'twoinc-payment-gateway'),
                        'down'     => __('Down', 'twoinc-payment-gateway'),
                        'standard' => __('Standard', 'twoinc-payment-gateway'),
                    ],
                    'default'     => 'none'
                ],
                'surcharge_rounding_step' => [
                    'title'       => __('Rounding step', 'twoinc-payment-gateway'),
                    'description' => __('Increment the surcharge is rounded to (e.g. 1 = whole units, 0.50 = nearest half). Applies only when a rounding direction is selected.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'type'        => 'select',
                    'options'     => $this->get_rounding_step_options(),
                    'default'     => ''
                ],
                // ── E. Order management: status mapping, then tax ───────
                'section_order_management' => [
                    'type'  => 'title',
                    'title' => __('Order management', 'twoinc-payment-gateway'),
                ],
                'fulfilment_trigger_statuses' => [
                    'title'       => __('Fulfilment trigger statuses', 'twoinc-payment-gateway'),
                    'type'        => 'multiselect',
                    'class'       => 'wc-enhanced-select',
                    'css'         => 'width: 400px;',
                    'options'     => $this->get_order_status_options(),
                    'default'     => ['completed'],
                    'description' => sprintf(
                        /* translators: %1$s and %2$s are both the brand product name (e.g. "Two") */
                        __('Which order status(es) tell %1$s an order is fulfilled. Defaults to "Completed" — add another status here (e.g. a custom status from another plugin) if your workflow never sets an order to Completed, otherwise %2$s is never notified and the order is left un-fulfilled indefinitely.', 'twoinc-payment-gateway'),
                        WC_Twoinc_Brand::get('product_name'),
                        WC_Twoinc_Brand::get('product_name')
                    ),
                    'desc_tip'    => true,
                ],
                'section_tax' => [
                    'type'  => 'title',
                    'title' => __('Tax', 'twoinc-payment-gateway'),
                ],
                'enable_tax_subtotals' => [
                    'title'       => __('Validate tax subtotals', 'twoinc-payment-gateway'),
                    'label'       => ' ',
                    'type'        => 'checkbox',
                    'description' => __('When checked, a per-tax-rate tax_subtotals breakdown is sent with orders, order updates and refunds, for validation against the order lines. When unchecked, tax_subtotals is omitted from all of them.', 'twoinc-payment-gateway'),
                    'desc_tip'    => true,
                    'default'     => 'yes'
                ],
                'tax_code_map' => [
                    'title'       => __('Tax codes for 0% lines', 'twoinc-payment-gateway'),
                    'type'        => 'two_tax_code_map',
                    'default'     => [],
                ],
                // ── F. Diagnostics ──────────────────────────────────────
                'section_diagnostics' => [
                    'type'  => 'title',
                    'title' => __('Diagnostics', 'twoinc-payment-gateway'),
                ],
                'disable_rate_limiting' => [
                    'title'       => __('Disable checkout rate limiting', 'twoinc-payment-gateway'),
                    'label'       => __('Serve the checkout AJAX endpoints unmetered', 'twoinc-payment-gateway'),
                    'type'        => 'checkbox',
                    'description' => __('The checkout AJAX endpoints spend your API key, so each client address is allowed a fixed number of requests per minute. Turn this on only if legitimate buyers are being refused — that happens when the store sits behind a reverse proxy or CDN and every buyer reaches PHP as the same address, which collapses the per-buyer allowance into a store-wide one. The lasting fix is to list the proxy below.', 'twoinc-payment-gateway'),
                    'default'     => 'no'
                ],
                'trusted_proxies' => [
                    'title'       => __('Trusted proxy addresses', 'twoinc-payment-gateway'),
                    'type'        => 'textarea',
                    'description' => __('Addresses of your own reverse proxies, load balancers or CDN egress, as IPs or CIDR ranges, separated by commas or new lines. These IP addresses will be exempt from rate limiting.', 'twoinc-payment-gateway'),
                    'placeholder' => "10.0.0.0/8\n2001:db8::/32",
                    'default'     => ''
                ],
                'custom_headers' => [
                    'title'       => __('Custom request headers', 'twoinc-payment-gateway'),
                    'type'        => 'two_custom_headers',
                    'description' => sprintf(
                        /* translators: %s is the brand product name (e.g. "Two") */
                        __('If your IT administrator asks you to add headers to the calls your store makes to the %s API (for example a firewall token), add them here. Every header listed is sent on all calls your store makes from your server.', 'twoinc-payment-gateway'),
                        WC_Twoinc_Brand::get('product_name')
                    ),
                ],
                'disable_ssl_verify' => [
                    'title'       => __('Disable SSL verification', 'twoinc-payment-gateway'),
                    'label'       => __('Skip SSL certificate verification on outbound API requests', 'twoinc-payment-gateway'),
                    'type'        => 'checkbox',
                    'description' => __('WARNING: this is unsafe for production and only intended for local/dev debugging behind a corporate proxy with custom SSL certificates. Applies in every environment, including Production, while enabled.', 'twoinc-payment-gateway'),
                    'default'     => 'no'
                ],
                'enable_api_logging' => [
                    'title'       => __('Enable debug logging', 'twoinc-payment-gateway'),
                    'label'       => __('Log API requests/responses and other diagnostic detail', 'twoinc-payment-gateway'),
                    'type'        => 'checkbox',
                    'description' => sprintf(
                        __('If enabled, API interactions and other diagnostic detail (e.g. surcharge/FX rounding) are logged. This can be useful for debugging. You can view the logs <a href="%s">here</a>.', 'twoinc-payment-gateway'),
                        admin_url('admin.php?page=wc-status&tab=logs&source=twoinc-payment-gateway')
                    ),
                    'default'     => 'yes',
                ],
                'view_error_log' => [
                    'title' => __('Error log', 'twoinc-payment-gateway'),
                    'type'  => 'two_view_log_link',
                ],
                'skip_confirm_auth' => [
                    'title'       => __('Skip user validation at order confirmation', 'twoinc-payment-gateway'),
                    'label'       => __('Accept the confirmation callback without a valid WordPress security token', 'twoinc-payment-gateway'),
                    'type'        => 'checkbox',
                    'description' => __('The confirmation callback always checks the order\'s unique 64-character order reference; this option skips only the additional WordPress security token, which typically expires 12 to 24 hours after the order was placed — and, for a signed-in customer, when their session changes — so a buyer who comes back to a legitimately authorised order can be rejected. The order reference must still match, so the callback is not left open, but the security token\'s protection against a cross-site request is gone; leave this off unless you are seeing those false rejections.', 'twoinc-payment-gateway'),
                    'default'     => 'no'
                ],
                'clear_options_on_uninstall' => [
                    'title'       => __('Clear settings on uninstall of plug-in', 'twoinc-payment-gateway'),
                    'label'       => ' ',
                    'type'        => 'checkbox',
                    'default'     => 'no'
                ],
                'plugin_version' => [
                    'title' => __('Plugin version', 'twoinc-payment-gateway'),
                    'type'  => 'two_plugin_version',
                ],
                'health_checklist' => [
                    'title' => __('Install health checklist', 'twoinc-payment-gateway'),
                    'type'  => 'two_health_checklist',
                ],
                'refresh_merchant_record' => [
                    'title' => __('Merchant profile', 'twoinc-payment-gateway'),
                    'type'  => 'two_refresh_merchant_record',
                ],
            ];

            // Offered only to shops already on it (TWO-25656); raw row read — get_option() on a missing key recurses.
            $saved = get_option($this->get_option_key(), null);
            if (!is_array($saved) || ($saved['payment_terms_type'] ?? '') !== 'end_of_month') {
                unset($twoinc_form_fields['payment_terms_type']);
            }

            $twoinc_form_fields = $this->apply_allowed_fields($twoinc_form_fields);

            $this->form_fields = apply_filters('wc_two_form_fields', $twoinc_form_fields);
        }

        /**
         * Keeps only the base fields the brand's `allowed_fields` lists
         * (TWO-26610), plus `enabled`, which is always shown. null shows every field. An unlisted field moves to
         * $withheld_form_fields: it leaves the form, so WooCommerce neither
         * renders nor saves it, but get_option() still resolves its stored
         * value or declared default. A title row goes when no field under it
         * survives. Runs before wc_two_form_fields, so a merchant's own
         * fields are never withheld.
         *
         * @param array $fields base form fields, in render order
         *
         * @return array
         */
        private function apply_allowed_fields(array $fields)
        {
            $this->withheld_form_fields = [];
            $allowed = WC_Twoinc_Brand::get('allowed_fields');
            if ($allowed === null) {
                return $fields;
            }
            // Anything but a list is read as an empty one, so a malformed key withholds loudly, not silently.
            $allowed = is_array($allowed) ? array_flip(array_map('strval', $allowed)) : [];
            // The gateway's own on/off switch is core's, not a brand choice: WC_Payment_Gateway
            // reads it straight from the stored row, so a withheld one would read off on a fresh install.
            $allowed['enabled'] = true;

            $kept = [];
            // Base fields kept beyond the gateway switch.
            $listed = 0;
            // A title row waits here until the first field under it survives.
            $pending_title = [];
            foreach ($fields as $key => $field) {
                if (($field['type'] ?? '') === 'title') {
                    $pending_title = [$key => $field];
                } elseif (isset($allowed[$key])) {
                    $kept += $pending_title;
                    $pending_title = [];
                    $kept[$key] = $field;
                    $listed += $key === 'enabled' ? 0 : 1;
                } else {
                    $this->withheld_form_fields[$key] = $field;
                }
            }
            // Empty, not a list, or naming no base field beyond the gateway switch: almost certainly a mistake.
            if ($listed === 0 && !self::$empty_allowlist_logged) {
                self::$empty_allowlist_logged = true;
                wc_get_logger()->warning(
                    'Brand allowed_fields names no base settings field, so every one but the gateway switch is withheld from the admin form.',
                    ['source' => 'twoinc-payment-gateway']
                );
            }
            return $kept;
        }

        /**
         * WooCommerce falls back to a field's default only while the field
         * is on the form, so a withheld field resolves its own here. The
         * default is not memoised into $settings: a later update_option()
         * would otherwise persist it, freezing a value the merchant cannot
         * edit.
         *
         * @param string $key
         * @param mixed  $empty_value
         *
         * @return mixed
         */
        public function get_option($key, $empty_value = null)
        {
            if ($key === 'checkout_env' && $this->environment_under_judgement !== null) {
                return $this->environment_under_judgement;
            }
            if (isset($this->withheld_form_fields[$key])) {
                if (empty($this->settings)) {
                    $this->init_settings();
                }
                if (!isset($this->settings[$key])) {
                    $default = $this->get_field_default($this->withheld_form_fields[$key]);
                    return (!is_null($empty_value) && '' === $default) ? $empty_value : $default;
                }
            }
            return parent::get_option($key, $empty_value);
        }

        /**
         * @return false|string
         */
        public function generate_api_key_with_verification_html($key, $data)
        {
            $field_key = $this->get_field_key($key);
            $defaults  = array(
                'title'             => '',
                'disabled'          => false,
                'class'             => '',
                'css'               => '',
                'placeholder'       => '',
                'type'              => 'password',
                'desc_tip'          => false,
                'description'       => '',
                'custom_attributes' => array(),
            );

            $data = wp_parse_args($data, $defaults);

            ob_start();
            ?>
            <tr valign="top">
                <th scope="row" class="titledesc">
                    <label for="<?php echo esc_attr($field_key); ?>"><?php echo wp_kses_post($data['title']); ?> <?php echo $this->get_tooltip_html($data); // WPCS: XSS ok.
                    ?></label>
                </th>
                <td class="forminp">
                    <fieldset>
                        <legend class="screen-reader-text"><span><?php echo wp_kses_post($data['title']); ?></span></legend>
                        <div style="position: relative; display: inline-block;">
                            <input class="input-text regular-input <?php echo esc_attr($data['class']); ?>" type="password" name="<?php echo esc_attr($field_key); ?>" id="<?php echo esc_attr($field_key); ?>" style="<?php echo esc_attr($data['css']); ?> padding-right: 35px;" value="" autocomplete="new-password" placeholder="<?php echo esc_attr($data['placeholder']); ?>" <?php disabled($data['disabled'], true); ?> <?php echo $this->get_custom_attribute_html($data); // WPCS: XSS ok.
                            ?> />
                            <span id="api-key-verification-icon" style="position: absolute; right: 8px; top: 50%; transform: translateY(-50%); display: none; pointer-events: none; z-index: 10;">
                                <span class="dashicons dashicons-yes-alt" style="color: #46b450; display: none; font-size: 18px;" id="api-key-valid"></span>
                                <span class="dashicons dashicons-dismiss" style="color: #dc3232; display: none; font-size: 18px;" id="api-key-invalid"></span>
                                <span class="dashicons dashicons-update" style="color: #0073aa; display: none; animation: rotation 1s infinite linear; font-size: 18px;" id="api-key-loading"></span>
                            </span>
                        </div>
                        <?php // The saved key is never sent back to the browser (TWO-27109). ?>
                        <?php if ((string) $this->get_option($key) !== '') : ?>
                            <p class="description twoinc-api-key-saved"><?php esc_html_e('A key is saved. Leave this blank to keep it.', 'twoinc-payment-gateway'); ?></p>
                        <?php endif; ?>
                        <?php
                            $merchant_id = $this->get_option('api_key') ? $this->get_merchant_id() : '';
                            $merchant_short_name = $merchant_id ? (string) $this->get_option('merchant_short_name') : '';
                        ?>
                        <?php // Merchant identity — populated server-side on load and refreshed live by admin.js when the key is (re)validated. ?>
                        <div id="twoinc-merchant-info" style="margin-top: 8px; color: #666; font-size: 13px;<?php echo $merchant_id ? '' : ' display: none;'; ?>">
                            <strong><?php _e('Merchant ID:', 'twoinc-payment-gateway'); ?></strong>
                            <span id="twoinc-merchant-id"><?php echo esc_html($merchant_id); ?></span><span id="twoinc-merchant-short-name"><?php echo $merchant_short_name !== '' ? ' &middot; ' . esc_html($merchant_short_name) : ''; ?></span>
                        </div>
                        <div id="twoinc-signup-prompt" style="margin-top: 8px; color: #666; font-size: 13px;<?php echo $merchant_id ? ' display: none;' : ''; ?>">
                            <strong><?php printf(__('Don\'t have an API key? Get one by signing up <a href=\'%s\'>here</a>.', 'twoinc-payment-gateway'), esc_url(WC_Twoinc_Helper::get_merchant_portal_signup_url($this))); ?></strong>
                        </div>
                        <?php // Hidden by default; populated + shown by admin.js when the live re-verification on page load (or on typing a new key) cannot confirm the key. Text is set dynamically per failure category (invalid key vs Two service error vs unreachable), so an admin isn't stuck guessing "is my key wrong or is Two down" (TWO-25326 follow-up). The colour lives in admin.css so an inconclusive verdict can be toned down rather than reddened. ?>
                        <div id="twoinc-merchant-invalid-notice" class="twoinc-merchant-notice" style="margin-top: 8px; font-size: 13px; display: none;"></div>
                        <?php echo $this->get_description_html($data); // WPCS: XSS ok.
                        ?>
                    </fieldset>
                </td>
            </tr>
            <style>
                @keyframes rotation {
                    from {
                        transform: rotate(0deg);
                    }

                    to {
                        transform: rotate(359deg);
                    }
                }
            </style>
            <?php

            return ob_get_clean();
        }

        /**
         * Repeatable name/value/send-from-browser table. Server render is the
         * template contract admin.js clones: <tr class="twoinc-custom-header-row">
         * with inputs named <field_key>[<i>][name|value|send_from_browser].
         *
         * @return false|string
         */
        public function generate_two_custom_headers_html($key, $data)
        {
            $field_key = $this->get_field_key($key);
            $data = wp_parse_args($data, ['title' => '', 'description' => '']);
            $rows = $this->classify_custom_headers();

            ob_start();
            ?>
            <tr valign="top">
                <th scope="row" class="titledesc">
                    <label><?php echo wp_kses_post($data['title']); ?></label>
                </th>
                <td class="forminp">
                    <table class="widefat twoinc-custom-headers" data-field-key="<?php echo esc_attr($field_key); ?>">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Header name', 'twoinc-payment-gateway'); ?></th>
                                <th><?php esc_html_e('Value', 'twoinc-payment-gateway'); ?></th>
                                <th><?php esc_html_e('Also send from browser', 'twoinc-payment-gateway'); ?></th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $i => $row) : ?>
                                <?php
                                $name = $row['name'];
                                $value = $row['value'];
                                $browser = $row['send_from_browser'];
                                ?>
                                <tr class="twoinc-custom-header-row">
                                    <td>
                                        <input type="text" class="input-text regular-input" name="<?php echo esc_attr($field_key); ?>[<?php echo (int) $i; ?>][name]" value="<?php echo $row['name_unholdable'] ? '' : self::escape_header_field($name); ?>" placeholder="X-WAF-TOKEN" />
                                        <?php if ($row['name_unholdable']) : ?>
                                            <p class="description twoinc-custom-header-unholdable"><?php esc_html_e('This entry contains characters this field cannot hold, so it is not shown and is not being sent. Enter it again.', 'twoinc-payment-gateway'); ?></p>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <input type="text" class="input-text regular-input" name="<?php echo esc_attr($field_key); ?>[<?php echo (int) $i; ?>][value]" value="<?php echo $row['value_unholdable'] ? '' : self::escape_header_field($value); ?>" />
                                        <?php if ($row['value_unholdable']) : ?>
                                            <p class="description twoinc-custom-header-unholdable"><?php esc_html_e('This entry contains characters this field cannot hold, so it is not shown and is not being sent. Enter it again.', 'twoinc-payment-gateway'); ?></p>
                                        <?php endif; ?>
                                        <?php if (!$row['sent'] && !$row['discarded']) : ?>
                                            <p class="description twoinc-custom-header-unsendable"><?php esc_html_e('This row is not being sent, and the settings cannot be saved until it is corrected or removed.', 'twoinc-payment-gateway'); ?></p>
                                        <?php endif; ?>
                                    </td>
                                    <td><input type="checkbox" name="<?php echo esc_attr($field_key); ?>[<?php echo (int) $i; ?>][send_from_browser]" value="1" <?php checked($browser); ?> /></td>
                                    <td><button type="button" class="button twoinc-custom-header-remove"><?php esc_html_e('Remove', 'twoinc-payment-gateway'); ?></button></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p><button type="button" class="button twoinc-custom-header-add"><?php esc_html_e('Add header', 'twoinc-payment-gateway'); ?></button></p>
                    <p class="description"><?php echo esc_html($data['description']); ?></p>
                    <p class="description"><?php esc_html_e("Tick \"Also send from browser\" only if your IT administrator requires the header on calls from the buyer's browser as well as those from your server. Its value will be published to the buyer's browser and may be read by anyone.", 'twoinc-payment-gateway'); ?></p>
                </td>
            </tr>
            <?php
            return ob_get_clean();
        }

        /**
         * Validate + normalise the posted header table. Blank rows are
         * dropped; an invalid or reserved name, or a value carrying anything
         * but printable ASCII, refuses the save.
         *
         * @return array<int, array{name: string, value: string, send_from_browser: string}>
         */
        public function validate_two_custom_headers_field($key, $value)
        {
            $clean = [];
            $seen = [];
            foreach (is_array($value) ? $value : [] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                // Replaces a WC validator, so it must unslash like one.
                $name = trim(self::unslash_scalar($row['name'] ?? ''));
                // Untrimmed: an accepted value reaches the wire byte-identical.
                $header_value = self::unslash_scalar($row['value'] ?? '');
                if ($name === '' && $header_value === '') {
                    continue;
                }
                if ($name === '') {
                    throw new Exception(__('Every custom request header needs a name.', 'twoinc-payment-gateway'));
                }
                if (!self::is_valid_header_name($name)) {
                    throw new Exception(sprintf(
                        /* translators: %s: the rejected header name */
                        __('"%s" is not a valid HTTP header name. Use letters, digits and hyphens.', 'twoinc-payment-gateway'),
                        $name
                    ));
                }
                $lower = strtolower($name);
                if (in_array($lower, self::reserved_header_names(), true)) {
                    throw new Exception(sprintf(
                        /* translators: %s: the rejected header name */
                        __('The header "%s" is reserved and cannot be set from this table.', 'twoinc-payment-gateway'),
                        $name
                    ));
                }
                if (!self::is_valid_header_value($header_value) || trim($header_value) === '') {
                    throw new Exception(sprintf(
                        /* translators: %s: the header name whose value was rejected */
                        __('The value of "%s" must be printable ASCII text and cannot be blank.', 'twoinc-payment-gateway'),
                        $name
                    ));
                }
                if (isset($seen[$lower])) {
                    throw new Exception(sprintf(
                        /* translators: %s: the duplicated header name */
                        __('The header "%s" is listed more than once.', 'twoinc-payment-gateway'),
                        $name
                    ));
                }
                $seen[$lower] = true;
                $clean[] = [
                    'name'              => $name,
                    'value'             => $header_value,
                    // Stored as yes/no to match every other stored boolean here.
                    'send_from_browser' => empty($row['send_from_browser']) ? 'no' : 'yes',
                ];
            }
            return $clean;
        }

        /**
         * @return false|string
         */
        public function generate_radio_html($key, $data)
        {
            $field_key = $this->get_field_key($key);
            $defaults  = array(
                'title'             => '',
                'label'             => '',
                'disabled'          => false,
                'class'             => '',
                'css'               => '',
                'type'              => 'text',
                'desc_tip'          => false,
                'description'       => '',
                'custom_attributes' => array(),
                'checked'           => false
            );

            $data = wp_parse_args($data, $defaults);

            if (! $data['label']) {
                $data['label'] = $data['title'];
            }

            ob_start();
            ?>
            <tr valign="top">
                <td class="forminp" colspan="2">
                    <fieldset>
                        <legend class="screen-reader-text"><span><?php echo wp_kses_post($data['title']); ?></span></legend>
                        <label for="<?php echo esc_attr($field_key); ?>">
                            <input <?php disabled($data['disabled'], true); ?> class="<?php echo esc_attr($data['class']); ?>" type="radio" name="<?php echo esc_attr($field_key); ?>" id="<?php echo esc_attr($field_key); ?>" style="<?php echo esc_attr($data['css']); ?>" value="1" <?php checked($data['checked'] === true, true); ?> <?php echo $this->get_custom_attribute_html($data); // WPCS: XSS ok.
                            ?> /> <?php echo wp_kses_post($data['label']); ?></label><br />
                        <?php echo $this->get_description_html($data); // WPCS: XSS ok.
                        ?>
                    </fieldset>
                </td>
            </tr>
            <?php

            return ob_get_clean();
        }

        public function generate_logo_html($field_key, $data)
        {
            $image_id = $this->get_option($field_key);
            $image = $image_id ? wp_get_attachment_image_src($image_id, 'full') : null;
            $image_src = $image ? $image[0] : null;
            ob_start();
            ?>
            <tr valign="top">
                <th scope="row" class="titledesc">
                    <label for="<?php echo esc_attr($field_key); ?>"><?php echo wp_kses_post($data['title']); ?></label>
                </th>
                <td class="forminp">
                    <fieldset>
                        <input type="hidden" name="woocommerce_<?php echo esc_attr($this->id); ?>_<?php echo $field_key; ?>" id="<?php echo esc_attr($field_key); ?>" class="logo_id" value="<?php echo $image_id; ?>" />
                        <div class="image-container woocommerce-twoinc-image-container">
                            <?php if ($image_src) : ?>
                                <img src="<?php echo $image_src; ?>" alt="" />
                            <?php endif; ?>
                        </div>
                        <button class="button-secondary woocommerce-twoinc-logo" type="button"><?php _e('Select image', 'twoinc-payment-gateway'); ?></button>
                    </fieldset>
                </td>
            </tr>
            <?php
            return ob_get_clean();
        }

        /**
         * Read-only link to WooCommerce's own log viewer, filtered to this
         * plugin's log source (TWO-25386). Errors are logged unconditionally
         * at several call sites regardless of the "Enable debug logging"
         * setting above, so this link is useful even when that setting is off.
         */
        public function generate_two_view_log_link_html($key, $data)
        {
            $url = admin_url('admin.php?page=wc-status&tab=logs&source=twoinc-payment-gateway');
            ob_start();
            ?>
            <tr valign="top">
                <th scope="row" class="titledesc"><?php echo wp_kses_post($data['title']); ?></th>
                <td class="forminp">
                    <a href="<?php echo esc_url($url); ?>" class="button" target="_blank" rel="noopener">
                        <?php esc_html_e('View error log', 'twoinc-payment-gateway'); ?>
                    </a>
                    <p class="description">
                        <?php esc_html_e('Opens the WooCommerce log viewer filtered to this plugin\'s log entries.', 'twoinc-payment-gateway'); ?>
                    </p>
                </td>
            </tr>
            <?php
            return ob_get_clean();
        }

        /**
         * Read-only display of the installed plugin version (TWO-25386,
         * ported from Magento/PrestaShop).
         */
        public function generate_two_plugin_version_html($key, $data)
        {
            ob_start();
            ?>
            <tr valign="top">
                <th scope="row" class="titledesc"><?php echo wp_kses_post($data['title']); ?></th>
                <td class="forminp">
                    <?php echo esc_html(get_twoinc_plugin_version()); ?>
                </td>
            </tr>
            <?php
            return ob_get_clean();
        }

        /** On-demand refresh; admin.js reports the outcome inline. */
        public function generate_two_refresh_merchant_record_html($key, $data)
        {
            ob_start();
            ?>
            <tr valign="top">
                <th scope="row" class="titledesc"><?php echo wp_kses_post($data['title']); ?></th>
                <td class="forminp">
                    <button type="button" class="button" id="twoinc-refresh-merchant-record">
                        <?php esc_html_e('Refresh merchant profile', 'twoinc-payment-gateway'); ?>
                    </button>
                    <?php
                    // After a refresh the page reloads here (TWO-26153), so the tax code section is rendered afresh.
                    $refreshed = !empty($_GET['twoinc_refreshed']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
                    $merchant = trim((string) $this->get_option('merchant_short_name') . ' - ' . (string) $this->get_option('merchant_id'), ' -');
                    ?>
                    <span id="twoinc-refresh-merchant-record-status" class="description"<?php echo $refreshed ? ' style="color:#2a7f2a;"' : ''; ?>><?php
                    if ($refreshed) {
                        echo esc_html(trim(__('Merchant profile refreshed.', 'twoinc-payment-gateway') . ' ' . $merchant));
                    }
                    ?></span>
                    <p class="description">
                        <?php echo esc_html(sprintf(
                            /* translators: %s is the brand product name (e.g. "Two") */
                            __('Your offerable payment terms, buyer-surcharge cap, minimum order value and default term are read from %s and cached. They are refreshed every night and whenever the API key or environment is saved; use this to pull a change through now. The nightly refresh runs on WP-Cron. With WP-Cron disabled, the next request more than 24 hours after the last refresh re-reads it, and while a re-read keeps failing one request a minute retries it.', 'twoinc-payment-gateway'),
                            WC_Twoinc_Brand::get('product_name')
                        )); ?>
                    </p>
                </td>
            </tr>
            <?php
            return ob_get_clean();
        }

        /**
         * Read-only install health summary (TWO-25386, cross-platform parity):
         * API key status, environment, SSL verification state, the PHP curl
         * extension WooCommerce's own HTTP API needs, and the merchant profile
         * the offerable term set comes from. A row reporting "OK"
         * when it isn't is worse than no row, so these read the same live
         * state the rest of the gateway acts on rather than a cached snapshot.
         */
        public function generate_two_health_checklist_html($key, $data)
        {
            $api_key = (string) $this->get_option('api_key');
            $api_key_present = $api_key !== '';
            $stored_environment = $this->get_option('checkout_env');
            $environment = WC_Twoinc_Helper::recognise_environment_mode($stored_environment);
            $environment_labels = [
                'production' => __('Production', 'twoinc-payment-gateway'),
                'sandbox'    => __('Sandbox', 'twoinc-payment-gateway'),
                'staging'    => __('Staging', 'twoinc-payment-gateway'),
            ];
            if ($environment === null) {
                $environment_value = __('Not recognised: Sandbox is in use. Select an environment and save.', 'twoinc-payment-gateway');
            } elseif ($environment === 'staging' && !WC_Twoinc_Helper::is_internal_environments_enabled()) {
                $environment_value = sprintf(
                    /* translators: %s: brand name */
                    __('Staging (%s internal test environment). Select Sandbox or Production.', 'twoinc-payment-gateway'),
                    WC_Twoinc_Brand::get('product_name')
                );
            } else {
                $environment_value = $environment_labels[$environment];
            }
            $ssl_disabled = $this->should_disable_ssl_verify();
            $curl_present = extension_loaded('curl');
            $terms = $this->get_merchant_terms_state();

            $rows = [
                [
                    'label' => __('API key', 'twoinc-payment-gateway'),
                    'value' => $api_key_present ? __('Configured', 'twoinc-payment-gateway') : __('Not configured', 'twoinc-payment-gateway'),
                    'ok'    => $api_key_present,
                ],
                [
                    'label' => __('Environment', 'twoinc-payment-gateway'),
                    'value' => $environment_value,
                    'ok'    => WC_Twoinc_Helper::is_environment_mode_healthy($stored_environment),
                ],
                [
                    'label' => __('SSL verification', 'twoinc-payment-gateway'),
                    'value' => $ssl_disabled ? __('Disabled', 'twoinc-payment-gateway') : __('Enabled', 'twoinc-payment-gateway'),
                    'ok'    => !$ssl_disabled,
                ],
                [
                    'label' => __('PHP curl extension', 'twoinc-payment-gateway'),
                    'value' => $curl_present ? __('Present', 'twoinc-payment-gateway') : __('Missing', 'twoinc-payment-gateway'),
                    'ok'    => $curl_present,
                ],
                [
                    'label' => __('Payment terms', 'twoinc-payment-gateway'),
                    'value' => self::summarise_merchant_terms_state($terms),
                    'ok'    => $terms['state'] === 'resolved' && !$terms['stale'],
                ],
                [
                    'label' => __('Merchant profile last read', 'twoinc-payment-gateway'),
                    'value' => self::describe_merchant_record_age($terms),
                    'ok'    => $terms['checked_on'] > 0 && !$terms['stale'],
                ],
                $this->checkout_visibility_row(),
            ];

            ob_start();
            ?>
            <tr valign="top">
                <th scope="row" class="titledesc"><?php echo wp_kses_post($data['title']); ?></th>
                <td class="forminp">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:6px 16px;">
                        <?php foreach ($rows as $row) : ?>
                            <div>
                                <strong><?php echo esc_html($row['label']); ?>:</strong>
                                <span style="color:<?php echo $row['ok'] ? '#2a7f2a' : '#a94442'; ?>;">
                                    <?php echo esc_html($row['value']); ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($environment === 'production' && $ssl_disabled) : ?>
                        <p class="description" style="color:#a94442;">
                            <?php esc_html_e('SSL verification is disabled while the environment is not production-hardened; re-check the "Disable SSL verification" setting.', 'twoinc-payment-gateway'); ?>
                        </p>
                    <?php endif; ?>
                </td>
            </tr>
            <?php
            return ob_get_clean();
        }

        private function get_save_twoinc_meta($order, $optional_order_id = null)
        {

            $twoinc_order_id = $this->get_twoinc_order_id($order);
            if (!$twoinc_order_id) {
                if ($optional_order_id) {
                    $twoinc_order_id = $optional_order_id;
                } else {
                    $order->add_order_note(__('Unable to retrieve the order information.', 'twoinc-payment-gateway'));
                    return;
                }
            }

            $order_reference = $order->get_meta(WC_Twoinc_Brand::meta_key('order_reference')) ?? $order->get_meta('_tillit_order_reference');
            $merchant_id = $order->get_meta(WC_Twoinc_Brand::meta_key('merchant_id'));
            if (!$merchant_id) {
                $merchant_id = $order->get_meta('_tillit_merchant_id') ?? $this->get_merchant_id();
                $order->update_meta_data(WC_Twoinc_Brand::meta_key('merchant_id'), $merchant_id);
                $order->save();
            }

            $vendor_name = $order->get_meta('vendor_name');
            if (!$vendor_name) {
                $vendor_name = $this->get_option('vendor_name');
                $order->update_meta_data('vendor_name', $vendor_name);
                $order->save();
            }

            $company_id = $order->get_meta('company_id');
            if ($company_id) {
                $department = $order->get_meta('department');
                $project = $order->get_meta('project');
                $purchase_order_number = $order->get_meta('purchase_order_number');
                $invoice_emails = $order->get_meta('_invoice_emails', true);
            } else {
                $response = $this->make_request("/v1/order/{$twoinc_order_id}", [], 'GET');

                if (is_wp_error($response)) {
                    $order->add_order_note(__('Unable to retrieve the order information.', 'twoinc-payment-gateway'));
                    return;
                }

                $twoinc_err = WC_Twoinc_Helper::get_twoinc_error_msg($response);
                if ($twoinc_err) {
                    $order->add_order_note(__('Unable to retrieve the order payment information', 'twoinc-payment-gateway'));
                    return;
                }

                $body = json_decode($response['body'], true);
                if (!$body || !$body['buyer'] || !$body['buyer']['company'] || !$body['buyer']['company']['organization_number']) {
                    $error_message = __('Missing company ID.', 'twoinc-payment-gateway');
                    $contact_message = sprintf(__('Please contact %s support with order ID: %s', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'), $twoinc_order_id);
                    $order->add_order_note($error_message . ' ' . $contact_message);
                    return;
                }
                $company_id = $body['buyer']['company']['organization_number'];
                $department = $body['buyer_department'];
                $project = $body['buyer_project'];
                $purchase_order_number = $body['buyer_purchase_order_number'];
                $invoice_emails = $body['invoice_details']['invoice_emails'];
                $order->update_meta_data('company_id', $company_id);
                $order->update_meta_data('department', $department);
                $order->update_meta_data('project', $project);
                $order->update_meta_data('purchase_order_number', $purchase_order_number);
                $order->update_meta_data('_invoice_emails', $invoice_emails);
                $order->save();
            }

            return array(
                'order_reference' => $order_reference,
                'merchant_id' => $merchant_id,
                'company_id' => $company_id,
                'department' => $department,
                'project' => $project,
                'purchase_order_number' => $purchase_order_number,
                'twoinc_order_id' => $twoinc_order_id,
                'payment_reference_message' => $order->get_meta('payment_reference_message'),
                'payment_reference_ocr' => $order->get_meta('payment_reference_ocr'),
                'payment_reference' => $order->get_meta('payment_reference'),
                'payment_reference_type' => $order->get_meta('payment_reference_type'),
                'vendor_name' => $vendor_name,
                'invoice_emails' => $invoice_emails
            );
        }

        /**
         * The Two API only accepts order edits before fulfilment, so once
         * the order has reached a fulfilled/terminal state this is a no-op:
         * without the gate, any post-completion change that lands in the
         * composed body (most commonly a tracking number added after the
         * order was marked completed) would poison the change hash and
         * make every subsequent admin save fire an edit request the API is
         * guaranteed to reject, each leaving a "contact support" order
         * note (TWO-24762 review).
         *
         * An admin edit to what the invoice bills in such a state is not
         * sent, so the order is marked the first time one is seen
         * (TWO-26171).
         *
         * @return boolean true when the remote order is in sync (updated,
         *                 or no update needed), false when an update was
         *                 attempted and failed or the state forbids edits.
         */
        private function process_update_twoinc_order($order, $twoinc_meta, $forced_reload = false, $trigger = 'admin_edit')
        {
            $state = $order->get_meta(WC_Twoinc_Brand::meta_key('order_state'), true);
            if (in_array($state, self::TERMINAL_ORDER_STATES)) {
                if ($trigger === 'admin_edit') {
                    $this->run_hook_on_refused_edit($order, $twoinc_meta);
                    $this->mark_refused_edit($order, $twoinc_meta);
                }
                return false;
            }

            // Compose-time validation (e.g. the negative-discount guard,
            // TWO-25097) throws to fail checkout loud. This path is fired
            // from non-checkout hooks (admin order save, status
            // transitions, fulfilment sync) — contain the failure to the
            // Two sync: note + log it and abort the update, but do not
            // crash the surrounding save/transition.
            try {
                $twoinc_order_hash = $order->get_meta(WC_Twoinc_Brand::meta_key('req_body_hash'));
                [$twoinc_updated_order_hash, $twoinc_invoice_hash] = WC_Twoinc_Helper::hash_order_pair($order, $twoinc_meta);
                $updated = true;
                if (!$twoinc_order_hash || $twoinc_order_hash != $twoinc_updated_order_hash) {
                    $updated = $this->update_twoinc_order($order, $twoinc_meta, $trigger);
                    if ($updated) {
                        $order->update_meta_data(WC_Twoinc_Brand::meta_key('req_body_hash'), $twoinc_updated_order_hash);
                        $order->update_meta_data(WC_Twoinc_Brand::meta_key('invoice_hash'), $twoinc_invoice_hash);
                        $order->save();
                    } elseif ($updated === null) {
                        // Two may have applied the edit, so the stored hash may no longer be what Two holds: an
                        // edit back to it must still be sent (TWO-26662). The last accepted key stays, so the
                        // next edit chains as before.
                        $order->update_meta_data(WC_Twoinc_Brand::meta_key('req_body_hash'), '');
                        $order->save();
                        $updated = false;
                    }
                    if ($forced_reload) {
                        WC_Twoinc_Helper::append_admin_force_reload();
                    }
                }
            } catch (Exception $e) {
                $order->add_order_note(sprintf(
                    __('Could not update the order with %s. Reason: %s', 'twoinc-payment-gateway'),
                    WC_Twoinc_Brand::get('product_name'),
                    $e->getMessage()
                ));
                if (function_exists('wc_get_logger')) {
                    wc_get_logger()->error(
                        'Order update sync failed for order ' . $order->get_id() . ': ' . $e->getMessage(),
                        ['source' => 'twoinc-payment-gateway']
                    );
                }
                return false;
            }
            return $updated;
        }

        /**
         * An admin edit Two would refuse is built as the order_update it would have been, so
         * `twoinc_order_postprocessing` runs on it, and is not sent (TWO-26309). Only
         * an edit that changed what was last sent: an unchanged order would send nothing either. A failure is logged
         * and never stops the save.
         */
        private function run_hook_on_refused_edit($order, $twoinc_meta)
        {
            $twoinc_order_id = $this->get_twoinc_order_id($order);
            if (!$twoinc_order_id || !is_array($twoinc_meta)) {
                return;
            }
            try {
                $hash = WC_Twoinc_Helper::hash_order_pair($order, $twoinc_meta)[0];
                if ($hash === $order->get_meta(WC_Twoinc_Brand::meta_key('req_body_hash'))) {
                    return;
                }
                $this->postprocess_order_payload(
                    'order_update',
                    'admin_edit',
                    "/v1/order/{$twoinc_order_id}",
                    WC_Twoinc_Helper::compose_twoinc_edit_order(
                        $order,
                        $twoinc_meta['department'] ?? '',
                        $twoinc_meta['project'] ?? '',
                        $twoinc_meta['purchase_order_number'] ?? ''
                    ),
                    $order
                );
            } catch (Exception $e) {
                // The hook's own failure is already logged with its code; a refusal or a build failure is logged here.
                if (!$e instanceof WC_Twoinc_Order_Postprocessing_Exception && function_exists('wc_get_logger')) {
                    wc_get_logger()->warning(
                        sprintf('Order %s: the order_update for an edit %s would refuse was not built: %s', $order->get_id(), WC_Twoinc_Brand::get('product_name'), $e->getMessage()),
                        ['source' => 'twoinc-payment-gateway']
                    );
                }
            }
        }

        /**
         * Whether what the order's invoice bills differs from what Two last
         * accepted (TWO-27374). An order with no invoice hash, or one that
         * cannot be hashed, has none pending: the change hash still syncs it
         * on its next save, as before.
         */
        private function invoice_edit_pending($order, $twoinc_meta): bool
        {
            $sent_invoice_hash = $order->get_meta(WC_Twoinc_Brand::meta_key('invoice_hash'));
            if (!$sent_invoice_hash) {
                return false;
            }
            try {
                return WC_Twoinc_Helper::hash_order_pair($order, $twoinc_meta)[1] !== $sent_invoice_hash;
            } catch (Exception $e) {
                return false;
            }
        }

        /**
         * Mark the order, once, when what its invoice bills differs from
         * what Two last accepted (TWO-26171). The marker lasts, so
         * later saves add no further note. An order without an invoice hash
         * (created before it existed) takes its baseline on this save, so
         * only its later changes are marked.
         */
        private function mark_refused_edit($order, $twoinc_meta)
        {
            $marker_key = WC_Twoinc_Brand::meta_key('not_sent_at');
            if ($order->get_meta($marker_key)) {
                return;
            }
            try {
                $invoice_hash = WC_Twoinc_Helper::hash_order_pair($order, $twoinc_meta)[1];
            } catch (Exception $e) {
                if (function_exists('wc_get_logger')) {
                    wc_get_logger()->error(
                        'Order ' . $order->get_id() . ': could not check a refused edit: ' . $e->getMessage(),
                        ['source' => 'twoinc-payment-gateway']
                    );
                }
                return;
            }
            $sent_invoice_hash = $order->get_meta(WC_Twoinc_Brand::meta_key('invoice_hash'));
            if ($sent_invoice_hash === $invoice_hash) {
                return;
            }
            if (!$sent_invoice_hash) {
                $order->update_meta_data(WC_Twoinc_Brand::meta_key('invoice_hash'), $invoice_hash);
            } else {
                $order->update_meta_data($marker_key, gmdate('Y-m-d H:i'));
                $order->add_order_note(sprintf(
                    __('This change was saved in WooCommerce but was not sent to %1$s, which no longer accepts edits to this order. The %1$s invoice does not include it.', 'twoinc-payment-gateway'),
                    WC_Twoinc_Brand::get('product_name')
                ));
            }
            $order->save();
        }

        /**
         * @param $twoinc_meta Optional pre-fetched meta from
         *                     get_save_twoinc_meta, to spare a duplicate
         *                     fetch (which can itself cost a remote GET)
         *                     on hot paths like fulfilment.
         *
         * @return bool|null true when Two accepted the edit, false when it was not sent or Two refused it, null
         *                   when its outcome is unknown (no answer, or a 5xx) and Two may have applied it
         */
        private function update_twoinc_order($order, $twoinc_meta = null, $trigger = 'admin_edit')
        {

            $twoinc_order_id = $this->get_twoinc_order_id($order);
            if (!$twoinc_order_id) {
                $error_message = sprintf(__('Could not edit the order with %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $error_reason = sprintf(__('Reason: Could not find %s order ID.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $order->add_order_note($error_message . ' ' . $error_reason);
                return false;
            }

            // 1. Get information from the current order
            if (!$twoinc_meta) {
                $twoinc_meta = $this->get_save_twoinc_meta($order);
            }
            if (!$twoinc_meta) {
                return false;
            }

            // 2. Edit the order
            $order = wc_get_order($order->get_id());
            $response = $this->make_order_request(
                'order_update',
                $trigger,
                "/v1/order/{$twoinc_order_id}",
                WC_Twoinc_Helper::compose_twoinc_edit_order(
                    $order,
                    $twoinc_meta['department'],
                    $twoinc_meta['project'],
                    $twoinc_meta['purchase_order_number']
                ),
                'PUT',
                $order
            );

            if (is_wp_error($response)) {
                $error_message = sprintf(__('Could not edit the order with %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $order->add_order_note($error_message);
                return null;
            }

            $twoinc_err = WC_Twoinc_Helper::get_twoinc_error_msg($response);
            if ($twoinc_err) {
                $error_message = sprintf(__('Could not edit the order with %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
                $contact_message = sprintf(__('Please contact %s support with order ID: %s', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'), $twoinc_order_id);
                $response_message = sprintf(__('Response: %s', 'twoinc-payment-gateway'), $twoinc_err);
                $order->add_order_note($error_message . ' ' . $contact_message . ' ' . $response_message);
                return (int) wp_remote_retrieve_response_code($response) >= 500 ? null : false;
            }

            $gross_amount = null;
            if ($response && $response['body']) {
                $body = json_decode($response['body'], true);
                if ($body['gross_amount']) {
                    $gross_amount = $body['gross_amount'];
                }
            }

            // The next edit chains on this one (TWO-26658).
            $order->update_meta_data(WC_Twoinc_Brand::meta_key(self::LAST_EDIT_KEY_META), $this->last_order_idempotency_key);
            $order->save();

            $order_note = sprintf(__('The order edit request has been accepted by %s.', 'twoinc-payment-gateway'), WC_Twoinc_Brand::get('product_name'));
            if ($gross_amount) {
                $order_note = $order_note . " " . sprintf(__('Order value is now %s.', 'twoinc-payment-gateway'), strval($gross_amount));
            }
            $order->add_order_note($order_note);

            return true;
        }

        public function get_twoinc_order_id($order)
        {

            $twoinc_order_id = $order->get_meta(WC_Twoinc_Brand::prefixed_name('order_id'));

            if (!$twoinc_order_id) {
                $twoinc_order_id = $order->get_meta('tillit_order_id');
            }

            return $twoinc_order_id;
        }

        /**
         * Whether outbound API requests should skip SSL certificate
         * verification (TWO-25386). Merchants behind a corporate proxy
         * that terminates TLS with its own certificate need this in any
         * environment, so it applies unconditionally whenever the admin
         * toggle is on.
         *
         * @return bool
         */
        private function should_disable_ssl_verify()
        {
            return 'yes' === $this->get_option('disable_ssl_verify');
        }

        /**
         * The "Enable debug logging" toggle: gates API request/response
         * logging (make_request()) and other diagnostic-only log lines
         * (e.g. WC_Twoinc_Payment_Terms's surcharge/FX rounding notices).
         * Does not gate error-level logging, which stays unconditional
         * (see view_error_log's field comment).
         *
         * @return bool
         */
        public function is_debug_logging_enabled()
        {
            return 'yes' === $this->get_option('enable_api_logging');
        }

        /**
         * The configured custom request headers, as name/value/send_from_browser.
         * A row can arrive around the form (a direct DB edit, another plugin),
         * so one the form would refuse is dropped here rather than repaired.
         *
         * @return array<int, array{name: string, value: string, send_from_browser: bool}>
         */
        public function get_custom_headers()
        {
            $clean = [];
            foreach ($this->classify_custom_headers() as $row) {
                if ($row['sent']) {
                    $clean[] = [
                        'name'              => $row['name'],
                        'value'             => $row['value'],
                        'send_from_browser' => $row['send_from_browser'],
                    ];
                }
            }
            return $clean;
        }

        /**
         * Every stored row, tagged with whether it is sent and whether the
         * form can show each of its two fields.
         *
         * @return array<int, array{name: string, value: string, send_from_browser: bool, sent: bool, name_unholdable: bool, value_unholdable: bool, discarded: bool}>
         */
        private function classify_custom_headers(): array
        {
            $rows = $this->custom_headers_override !== null
                ? $this->custom_headers_override
                : $this->get_option('custom_headers');
            if (!is_array($rows)) {
                return [];
            }
            $classified = [];
            $seen = [];
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $name = is_scalar($row['name'] ?? null) ? trim((string) $row['name']) : '';
                $value = is_scalar($row['value'] ?? null) ? (string) $row['value'] : '';
                $lower = strtolower($name);
                $name_unholdable = !self::survives_the_form($name);
                $value_unholdable = !self::survives_the_form($value);
                $sent = self::is_valid_header_name($name)
                    && self::is_valid_header_value($value)
                    && trim($value) !== ''
                    && !in_array($lower, self::reserved_header_names(), true)
                    && !isset($seen[$lower]);
                if ($sent) {
                    $seen[$lower] = true;
                }
                $classified[] = [
                    'name'              => $name,
                    'value'             => $value,
                    'send_from_browser' => self::is_browser_flag_set($row['send_from_browser'] ?? null),
                    'sent'              => $sent,
                    'name_unholdable'   => $name_unholdable,
                    'value_unholdable'  => $value_unholdable,
                    // Mirrors the save's blank-row skip: it drops such a row.
                    'discarded'         => ($name_unholdable || $name === '')
                        && ($value_unholdable || $value === ''),
                ];
            }
            return $classified;
        }

        /**
         * Stored as 'yes'/'no', so the stored 'no' must not read as truthy.
         *
         * @param mixed $raw
         */
        private static function is_browser_flag_set($raw): bool
        {
            if (is_bool($raw)) {
                return $raw;
            }
            return is_scalar($raw) && in_array(strtolower((string) $raw), ['yes', '1', 'true'], true);
        }

        /**
         * The subset published to the buyer's browser, as name => value.
         *
         * @return array<string, string>
         */
        public function get_browser_custom_headers()
        {
            $map = [];
            foreach ($this->get_custom_headers() as $row) {
                if ($row['send_from_browser']) {
                    $map[$row['name']] = $row['value'];
                }
            }
            return $map;
        }

        /** Double-encodes: esc_attr would show "&" for a stored "&amp;" and store that back. */
        private static function escape_header_field(string $field): string
        {
            return htmlspecialchars($field, ENT_QUOTES, 'UTF-8');
        }

        /** Whether the form can show a field: the escape is its own inverse for all else. */
        private static function survives_the_form(string $field): bool
        {
            return ($field === '' || self::escape_header_field($field) !== '')
                && preg_match('/[\r\n\x00]/', $field) !== 1;
        }

        /** Undo WP's magic quotes on one posted scalar. */
        private static function unslash_scalar($raw): string
        {
            return is_scalar($raw) ? (string) wp_unslash((string) $raw) : '';
        }

        /** RFC 7230 field-name token, so a name can never break the request. */
        private static function is_valid_header_name(string $name): bool
        {
            // /D: without it $ also matches before a trailing newline.
            return (bool) preg_match('/^[A-Za-z0-9!#$%&\'*+.^_`|~-]+$/D', $name);
        }

        /** Printable ASCII only: bars request splitting, log injection and encoding ambiguity. */
        private static function is_valid_header_value(string $value): bool
        {
            return (bool) preg_match('/^[\x20-\x7E]+$/D', $value);
        }

        /**
         * Names a custom row may not take: composed by make_request(), set by
         * the HTTP client, proxy identity, an RFC 7230 hop-by-hop control, a
         * transport handshake, or a credential the plugin carries itself.
         */
        private static function reserved_header_names(): array
        {
            return [
                'host',
                'content-type',
                'content-length',
                'accept',
                'accept-encoding',
                'accept-language',
                'x-api-key',
                'idempotency-key',
                'x-idempotency-key',
                'two-delegated-authority-token',
                'x-forwarded-for',
                'x-real-ip',
                'http_x_cloud_trace_context',
                'connection',
                'keep-alive',
                'proxy-authenticate',
                'proxy-authorization',
                'te',
                'trailer',
                'transfer-encoding',
                'upgrade',
                'expect',
                'authorization',
                'cookie',
            ];
        }

        /**
         * Runs `twoinc_order_postprocessing` on an order request's payload and returns what it left (TWO-26092). On
         * an update or a refund with a merchant handler registered, the order is read from Two first, so the
         * handler's context carries order_lines and order_refunds (TWO-26309); without one, no extra request is made.
         *
         * @return array
         * @throws WC_Twoinc_Order_Postprocessing_Exception when a subscriber failed
         */
        private function postprocess_order_payload($request_type, $trigger, $endpoint, array $payload, $order, $refund = null)
        {
            $two_order = null;
            if (in_array($request_type, ['order_update', 'refund'], true) && WC_Twoinc_Helper::has_merchant_order_postprocessing_handler()) {
                $two_order = $this->get_two_order_for_hook($order);
            }
            $context = WC_Twoinc_Helper::order_postprocessing_context($request_type, $trigger, $endpoint, $order, $refund, $two_order);
            return WC_Twoinc_Helper::postprocess_order_request($payload, $context);
        }

        /**
         * The order as Two's GET /v1/order/{id} returns it, or null when it has no Two order id or the read failed
         * (logged): the hook then runs with order_lines and order_refunds null.
         *
         * @return array|null
         */
        private function get_two_order_for_hook($order)
        {
            $twoinc_order_id = $this->get_twoinc_order_id($order);
            if (!$twoinc_order_id) {
                return null;
            }
            $response = $this->make_request("/v1/order/{$twoinc_order_id}", [], 'GET', [], null, 10);
            $status = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
            $body = $status >= 200 && $status < 300 ? json_decode((string) wp_remote_retrieve_body($response), true) : null;
            if (!is_array($body)) {
                if (function_exists('wc_get_logger')) {
                    wc_get_logger()->warning(
                        sprintf('Could not read order %s from %s for the order postprocessing hook (HTTP %d); order_lines and order_refunds are null.', $order->get_id(), WC_Twoinc_Brand::get('product_name'), $status),
                        ['source' => 'twoinc-payment-gateway']
                    );
                }
                return null;
            }
            return $body;
        }

        /**
         * Every order request is sent through here, so `twoinc_order_postprocessing` sees each one (TWO-26092). A
         * request the API refuses has the API's own reason logged; the caller's order note carries it too, through
         * WC_Twoinc_Helper::get_twoinc_error_msg().
         *
         * @param WC_Order             $order  the order, or for an intent the unsaved order built from the cart
         * @param WC_Order_Refund|null $refund
         *
         * @return WP_Error|array
         * @throws WC_Twoinc_Order_Postprocessing_Exception when a subscriber failed
         */
        public function make_order_request($request_type, $trigger, $endpoint, array $payload, $method, $order, $refund = null)
        {
            $payload = $this->postprocess_order_payload($request_type, $trigger, $endpoint, $payload, $order, $refund);
            $idempotency_key = $this->order_idempotency_key($request_type, $payload, $order, $refund);
            $this->last_order_idempotency_key = $idempotency_key;
            $response = $this->make_request($endpoint, $payload, $method, [], null, 30, $idempotency_key);
            $status = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
            if ($status < 400 && $request_type !== 'order_intent' && function_exists('wc_get_logger')) {
                // Every order write names its key whatever the outcome and the debug setting, so support can
                // match it with Two's records (TWO-26658). An intent is too frequent to log unless refused.
                wc_get_logger()->{$status ? 'info' : 'error'}(
                    sprintf(
                        '%s request for order %s sent with Idempotency-Key %s: %s',
                        $request_type,
                        $order->get_id(),
                        $idempotency_key,
                        $status ? 'HTTP ' . $status : 'no response (' . (is_wp_error($response) ? $response->get_error_message() : 'unknown') . ')'
                    ),
                    ['source' => 'twoinc-payment-gateway']
                );
            }
            if ($status >= 400 && function_exists('wc_get_logger')) {
                // An intent is refused routinely (no order yet, a rate limit), so it is only a warning.
                $level = $request_type === 'order_intent' ? 'warning' : 'error';
                wc_get_logger()->$level(
                    sprintf(
                        '%s request%s refused by the API (HTTP %d, Idempotency-Key %s): %s',
                        $request_type,
                        $order->get_id() ? ' for order ' . $order->get_id() : '',
                        $status,
                        $idempotency_key ?? 'none',
                        WC_Twoinc_Helper::get_api_rejection_reason($response)
                    ),
                    ['source' => 'twoinc-payment-gateway']
                );
            }
            return $response;
        }

        /** Order meta holding the key of the last edit Two accepted (TWO-26658). */
        public const LAST_EDIT_KEY_META = 'last_edit_idempotency_key';

        /** The key of the order request make_order_request() sent last. */
        private $last_order_idempotency_key = null;

        /** One per checkout attempt: the order reference the attempt minted, hashed. */
        private static function create_idempotency_key($order): string
        {
            return WC_Twoinc_Helper::idempotency_key('create', [$order->get_id()], (string) $order->get_meta(WC_Twoinc_Brand::meta_key('order_reference'), true));
        }

        /**
         * The Idempotency-Key for an order request (TWO-26658), one per logical operation. An order create is one
         * per checkout attempt: process_payment() mints a fresh order reference for every attempt and saves it on
         * the order before sending, so a new attempt (another company, a retry after a refusal) gets a new key.
         * The reference is hashed because it also authorises the confirmation redirect.
         *
         * @param array                $payload what is sent, after the postprocessing hook
         * @param WC_Order_Refund|null $refund
         *
         * @return string|null null only for an intent with no shopper session to tell buyers apart
         */
        private function order_idempotency_key(string $request_type, array $payload, $order, $refund = null): ?string
        {
            $two_order_id = (string) $this->get_twoinc_order_id($order);
            switch ($request_type) {
                case 'order_create':
                    return self::create_idempotency_key($order);
                case 'order_intent':
                    // Keyed on the shopper's session so two buyers never share a key; with none, it goes unkeyed.
                    $session = function_exists('WC') && WC()->session ? (string) WC()->session->get_customer_id() : '';
                    return $session === '' ? null : WC_Twoinc_Helper::idempotency_key('intent', [], [$session, $payload]);
                case 'order_update':
                    // Chained on the last accepted edit's key, or the create key before the first, so every edit
                    // in a sequence differs (A, B, A, B: four keys) while a retry, with nothing accepted since,
                    // repeats its own.
                    $previous = (string) $order->get_meta(WC_Twoinc_Brand::meta_key(self::LAST_EDIT_KEY_META), true);
                    return WC_Twoinc_Helper::idempotency_key('edit', [$two_order_id], [$previous ?: self::create_idempotency_key($order), $payload]);
                case 'order_confirm':
                    return WC_Twoinc_Helper::idempotency_key('confirm', [$two_order_id]);
                case 'capture':
                    return WC_Twoinc_Helper::idempotency_key('fulfil', [$two_order_id]);
                case 'cancel':
                    return WC_Twoinc_Helper::idempotency_key('cancel', [$two_order_id]);
                case 'refund':
                    if ($refund) {
                        return WC_Twoinc_Helper::idempotency_key('refund', [$two_order_id, $refund->get_id()]);
                    }
            }
            return WC_Twoinc_Helper::idempotency_key($request_type, [$two_order_id], $payload);
        }

        /**
         * A write (anything but a GET) carries the Idempotency-Key its caller built (TWO-26658); a write with
         * none is sent without one.
         *
         * @param string      $method
         * @param string|null $idempotency_key
         *
         * @return WP_Error|array
         */
        public function make_request($endpoint, $payload = [], $method = 'POST', $params = array(), $api_key_override = null, $timeout = 30, $idempotency_key = null)
        {
            $params = array_merge($params, self::get_api_client_params());
            # If api_key_override is defined, use that key instead of the saved key
            $api_key = $api_key_override ?: $this->get_option('api_key');
            $headers = [
                'Accept-Language' => WC_Twoinc_Helper::get_locale(),
                'Content-Type' => 'application/json; charset=utf-8',
                'X-API-Key' => $api_key
            ];
            $custom_headers = $this->get_custom_headers();
            foreach ($custom_headers as $row) {
                $headers[$row['name']] = $row['value'];
            }
            $trace = is_scalar($_SERVER['HTTP_X_CLOUD_TRACE_CONTEXT'] ?? null)
                ? (string) $_SERVER['HTTP_X_CLOUD_TRACE_CONTEXT']
                : '';
            if (self::is_valid_header_value($trace)) {
                $headers['HTTP_X_CLOUD_TRACE_CONTEXT'] = $trace;
            }
            // Never a key the caller did not build: a fallback could be shared between buyers.
            if ($idempotency_key !== null && $idempotency_key !== '' && strtoupper((string) $method) !== 'GET') {
                $headers['Idempotency-Key'] = $idempotency_key;
            }
            $log_key = isset($headers['Idempotency-Key']) ? " (Idempotency-Key {$headers['Idempotency-Key']})" : '';
            $response = wp_remote_request(sprintf('%s%s?%s', $this->get_twoinc_checkout_host(), $endpoint, http_build_query($params)), [
                'method' => $method,
                'headers' => $headers,
                'timeout' => $timeout,
                'body' => empty($payload) ? '' : json_encode(WC_Twoinc_Helper::utf8ize($payload)),
                'data_format' => 'body',
                'sslverify' => !$this->should_disable_ssl_verify()
            ]);

            if ($this->is_debug_logging_enabled()) {
                $logger = wc_get_logger();
                // Redacted only when actually sent, so the log does not imply
                // a header is configured when none is.
                $redacted_headers = array_merge($headers, ['X-API-Key' => '[REDACTED]']);
                foreach ($custom_headers as $row) {
                    $redacted_headers[$row['name']] = '[REDACTED]';
                }
                $context = [
                    "source" => "twoinc-payment-gateway",
                    "request" => [
                        "body" => $payload,
                        "headers" => $redacted_headers,
                        "params" => $params
                    ],
                    "response" => [
                        "body" => null,
                        "headers" => null,
                        "status_code" => null
                    ]
                ];
                if (is_wp_error($response)) {
                    $logger->error("$method $endpoint$log_key: WP_Error: " . $response->get_error_message(), $context);
                } else {
                    $raw_body = wp_remote_retrieve_body($response);
                    $decoded_body = json_decode($raw_body, true);
                    $response_context = [
                        "body" => (json_last_error() === JSON_ERROR_NONE) ? $decoded_body : $raw_body,
                        "headers" => (array) wp_remote_retrieve_headers($response)->getAll(),
                        "status_code" => (int) wp_remote_retrieve_response_code($response)
                    ];
                    $log_message = "$method $endpoint$log_key";
                    $context["response"] = $response_context;
                    if ($response_context["status_code"] >= 400) {
                        $logger->error($log_message, $context);
                    } else {
                        $logger->info($log_message, $context);
                    }
                }
            }

            return $response;
        }

        /**
         * @return void
         */
        public function twoinc_account_init_notice()
        {
            global $pagenow;

            // Do not show on the Two plugin's own settings page
            if (
                $pagenow === 'admin.php' &&
                isset($_GET['page'], $_GET['tab'], $_GET['section']) &&
                $_GET['page'] === 'wc-settings' &&
                $_GET['tab'] === 'checkout' &&
                $_GET['section'] === $this->id
            ) {
                return;
            }

            // Only show notice if either API key or merchant ID is missing
            if ($this->get_option('api_key') && $this->get_merchant_id()) {
                return;
            }
            $product_name = WC_Twoinc_Brand::get('product_name');
            $headline = sprintf(__('Grow your B2B sales with Buy Now, Pay Later using %s!', 'twoinc-payment-gateway'), $product_name);
            $benefits = sprintf(__('%s credit approves 90%% of business buyers, pays you upfront and minimise your risk. To offer %s in your checkout, you need to signup. It is quick, easy and gives you immediate access to the %s Merchant Portal.', 'twoinc-payment-gateway'), $product_name, $product_name, $product_name);
            $setup_account = __('Set up my account', 'twoinc-payment-gateway');
            $setup_url = admin_url('admin.php?page=wc-settings&tab=checkout&section=' . $this->id);
            echo '
            <div id="twoinc-account-init-notice" class="notice notice-info is-dismissible" style="background-image: url(\'' . WC_TWOINC_PLUGIN_URL . 'assets/images/banner.png\');background-size: cover;border-left-width: 0;background-color: #e2e0ff;padding: 20px;display: flex;">
                <div style="width:60%;padding-right:40px;">
                    <img style="width: 100px;" src="' . esc_url($this->icon) . '">
                    <p style="color: #ffffff;font-size: 1.3em;text-align: justify;font-weight:700;">' . $headline . '</p>
                    <p style="color: #ffffff;font-size: 1.3em;text-align: justify;">' . $benefits . '</p>
                </div>
                <div>
                    <div style="position: absolute;top: 50%;transform: translateY(-50%);right: 40px;">
                        <a href="' . $setup_url . '" target="_blank" class="button" style="margin-left: 20px;background: #edf3ff;font-size: 1.1em;font-weight: 600;color: #4848e6;padding: 7px 30px;border-color: #edf3ff;border-radius: 12px;">' . $setup_account . '</a>
                    </div>
                </div>
            </div>

            <script type="text/javascript">
                jQuery(document).ready(function($){
                    jQuery("#dismiss-twoinc-notice").click(function(){
                        jQuery("#twoinc-account-init-notice").slideUp();
                    });
                });
            </script>
            ';
        }

        /**
         * @return void
         */
        public function on_deactivate_plugin()
        {
            // The recurring FX refresh must not keep firing (listener-less)
            // while the plugin is deactivated; it is re-registered on init
            // when the plugin comes back (WC_Twoinc_FX::maybe_schedule_refresh).
            // Settings are NOT touched here — "Clear settings on uninstall of
            // plug-in" fires on uninstall (see maybe_clear_settings_on_uninstall(),
            // called from uninstall.php), matching magento-plugin/prestashop-plugin;
            // a merchant who deactivates to troubleshoot must not lose their config.
            if (class_exists('WC_Twoinc_FX') && function_exists('as_unschedule_all_actions')) {
                as_unschedule_all_actions(WC_Twoinc_FX::refresh_hook());
                as_unschedule_all_actions(WC_Twoinc_Pending_Recovery::hook());
            }
            wp_clear_scheduled_hook(self::merchant_record_refresh_hook());
        }

        /**
         * Uninstall-time settings wipe, gated on "Clear settings on uninstall
         * of plug-in". Called from uninstall.php, which WordPress includes
         * directly — the plugin's own plugins_loaded hook (load_twoinc_classes)
         * never fires for an uninstall, since uninstalling requires the plugin
         * to already be deactivated. Static and option-only (no gateway
         * instantiation) for that reason.
         *
         * @return void
         */
        public static function maybe_clear_settings_on_uninstall(): void
        {
            $gateway_id = WC_Twoinc_Brand::get('gateway_id');
            $settings_option = 'woocommerce_' . $gateway_id . '_settings';
            $settings = get_option($settings_option, []);
            $clear = is_array($settings) && ($settings['clear_options_on_uninstall'] ?? 'no') === 'yes';
            if (!$clear) {
                return;
            }
            delete_option($settings_option);
            delete_option(WC_Twoinc_Brand::prefixed_name(self::SHIPPING_TAX_FROM_SHOP_RATES_OPTION));
            delete_option(self::key_verdicts_option());
            // The merchant-record caches (terms, days-on-invoice, platform
            // minimum) live outside the settings blob in dedicated
            // wp_options — clear them too, or "clear settings on uninstall"
            // leaves orphaned rows behind.
            self::invalidate_merchant_record_caches();
            if (class_exists('WC_Twoinc_FX')) {
                WC_Twoinc_FX::purge();
            }
        }

        /**
         * Append plugin/platform version info below the settings form,
         * mirroring the version panels in the Magento and PrestaShop
         * plugins - the support team's first question is always
         * "what version are you on".
         */
        public function admin_options()
        {
            parent::admin_options();
            $components = [sprintf(
                /* translators: 1: base plugin provenance, e.g. "2.23.9 (eb7bf92cec07, deployed 2026-07-08 11:35 UTC)" */
                __('Plugin: %s', 'twoinc-payment-gateway'),
                self::describe_component_provenance(WC_TWOINC_PLUGIN_PATH . 'tillit-payment-gateway.php', get_twoinc_plugin_version())
            )];
            $overlay = self::get_brand_overlay_main_file();
            if ($overlay !== null) {
                $overlay_data = function_exists('get_plugin_data') ? get_plugin_data($overlay, false, false) : [];
                $components[] = sprintf(
                    /* translators: 1: overlay plugin slug, 2: overlay provenance */
                    __('Brand overlay: %1$s %2$s', 'twoinc-payment-gateway'),
                    basename(dirname($overlay)),
                    self::describe_component_provenance($overlay, isset($overlay_data['Version']) ? $overlay_data['Version'] : '?')
                );
            }
            echo '<p><small class="description">' . esc_html(sprintf(
                /* translators: 1: plugin (and overlay) provenance fragments, 2: WooCommerce version, 3: WordPress version */
                __('%1$s | WooCommerce: %2$s | WordPress: %3$s', 'twoinc-payment-gateway'),
                implode(' | ', $components),
                defined('WC_VERSION') ? WC_VERSION : '?',
                get_bloginfo('version')
            )) . '</small></p>';
        }

        /**
         * Human version line for one deployed component: plugin version,
         * plus — when the plugin dir was materialised from a git-sync
         * worktree — the deployed commit and timestamp. A worktree copy
         * carries a plain .git FILE whose gitdir path ends in the commit
         * SHA (git-sync names worktree dirs by commit), and the deployer
         * stamps a fresh mtime on the copied tree. Released (wp.org)
         * installs have neither and show the bare version.
         *
         * @param string $main_file plugin main file path
         * @param string $version   version header value
         *
         * @return string e.g. "2.23.9 (eb7bf92cec07, deployed 2026-07-08 11:35 UTC)"
         */
        private static function describe_component_provenance($main_file, $version)
        {
            $detail = [];
            $commit = self::resolve_component_commit(dirname($main_file));
            if ($commit !== null) {
                $detail[] = substr($commit, 0, 12);
            }
            $mtime = is_readable($main_file) ? filemtime($main_file) : false;
            if ($detail && $mtime) {
                $detail[] = sprintf(
                    /* translators: %s: UTC timestamp the code was deployed */
                    __('deployed %s UTC', 'twoinc-payment-gateway'),
                    gmdate('Y-m-d H:i', $mtime)
                );
            }
            return $detail ? sprintf('%s (%s)', $version, implode(', ', $detail)) : $version;
        }

        /**
         * Deployed commit SHA for one component directory, or null when it
         * cannot be established. Two sources, in precedence order:
         *
         *  1. The `.git` gitlink FILE of a git-sync worktree copy, whose
         *     gitdir path ends in the commit SHA. This reflects what is
         *     checked out RIGHT NOW, so it wins: on a live git-synced shop
         *     a stamped tree can later be checked out over, at which point
         *     the sidecar is frozen at the build that produced it and lies.
         *  2. `.two-deployed-commit` — a sidecar written by the release
         *     workflow and shipped inside the zip, so wp.org / released
         *     installs (which carry no git metadata at all) still know
         *     which commit they were built from.
         *
         * Each source falls THROUGH to the next when it is absent,
         * unreadable, empty or malformed — neither short-circuits to null.
         * Never throws.
         *
         * @param string $dir component directory (no trailing slash needed)
         *
         * @return string|null lowercase hex SHA, 7-40 chars
         */
        private static function resolve_component_commit($dir)
        {
            $dir = rtrim((string) $dir, '/');

            $git_pointer = $dir . '/.git';
            if (is_file($git_pointer) && is_readable($git_pointer)) {
                $pointer = @file_get_contents($git_pointer);
                if (is_string($pointer) && preg_match('#gitdir:\s*.*/([0-9a-f]{7,40})\s*$#i', trim($pointer), $m)) {
                    return strtolower($m[1]);
                }
            }

            $stamp = $dir . '/.two-deployed-commit';
            if (is_file($stamp) && is_readable($stamp)) {
                $raw = @file_get_contents($stamp);
                if (is_string($raw) && preg_match('/^[0-9a-f]{7,40}$/i', trim($raw))) {
                    return strtolower(trim($raw));
                }
            }

            return null;
        }

        /**
         * Value of the `client_v` API query param: the plugin version,
         * suffixed with `+<7-char sha>` only when the deployed commit
         * resolves. Never emits a bare trailing `+`.
         *
         * @return string
         */
        private static function client_version()
        {
            $version = get_twoinc_plugin_version();
            $commit = self::resolve_component_commit(WC_TWOINC_PLUGIN_PATH);
            return $commit === null ? $version : $version . '+' . substr($commit, 0, 7);
        }

        /**
         * The `client`/`client_v` pair make_request() attaches server-side,
         * exposed for the one browser-direct call (fetchCurrentBuyer in
         * twoinc.js) that has no server hop to attach them from.
         *
         * @return array{client: string, client_v: string}
         */
        public static function get_api_client_params(): array
        {
            return [
                'client' => 'wp',
                'client_v' => self::client_version(),
            ];
        }

        /**
         * Main plugin file of the installed brand overlay, or null on a
         * vanilla (Two-brand) install. Derived from the brand file the
         * overlay registered: <overlay>/brands/<code>.php.
         *
         * @return string|null
         */
        private static function get_brand_overlay_main_file()
        {
            $brand_file = apply_filters('twoinc_brand_file', null);
            if (!is_string($brand_file) || $brand_file === '') {
                return null;
            }
            $overlay_dir = dirname(dirname($brand_file));
            $main = $overlay_dir . '/' . basename($overlay_dir) . '.php';
            return is_file($main) ? $main : null;
        }

        public function process_admin_options()
        {
            $post_data = $this->get_post_data();
            $custom_headers_field = 'woocommerce_' . $this->id . '_custom_headers';
            // Removing every row posts no field key, so absence means cleared.
            // A withheld field is never posted, so its stored rows stand.
            try {
                if (!isset($this->withheld_form_fields['custom_headers'])) {
                    $this->custom_headers_override = $this->validate_two_custom_headers_field(
                        'custom_headers',
                        $post_data[$custom_headers_field] ?? null
                    );
                }
            } catch (Exception $e) {
                // The row notice promises the whole save is refused — halt before anything persists or authenticates.
                WC_Admin_Settings::add_error($e->getMessage());
                return;
            }
            $custom_days_field = 'woocommerce_' . $this->id . '_payment_terms_custom_days';
            $refusal = array_key_exists($custom_days_field, $post_data)
                ? $this->custom_payment_term_refusal($post_data[$custom_days_field])
                : null;
            if ($refusal !== null) {
                // Refused before anything persists: the field's own notice says the value still stands.
                WC_Admin_Settings::add_error($refusal);
                return;
            }
            $this->identity_before_save = [
                'api_key' => (string) $this->get_option('api_key'),
                'checkout_env' => (string) $this->get_option('checkout_env'),
            ];
            $post_data = $this->judge_key_and_environment($post_data);
            // Save all settings, with the key and environment kept as a pair when the judgement says so.
            $_POST = $post_data;
            parent::process_admin_options();
            // WooCommerce re-instantiates every gateway after the save action, so this object's own
            // error bucket never reaches the page; WC_Admin_Settings' is static and its
            // show_messages() prints errors instead of core's unconditional success notice.
            foreach ($this->get_errors() as $error) {
                WC_Admin_Settings::add_error($error);
            }
            $this->refetch_merchant_record_on_identity_save();
        }

        /**
         * The API key and environment are saved as one pair or not at all
         * (TWO-27109). An empty key field keeps the saved key. A changed pair
         * is checked against the environment it would be saved with: a pair
         * Two accepts is saved, one Two rejects keeps both saved halves, and
         * one Two could not judge never replaces a saved pair whose last
         * definitive answer was ok. Other fields save either way.
         *
         * @param array $post_data the posted settings
         *
         * @return array the posted settings, with the pair to save
         */
        private function judge_key_and_environment(array $post_data): array
        {
            $key_field = $this->get_field_key('api_key');
            $env_field = $this->get_field_key('checkout_env');
            $stored_key = trim((string) $this->get_option('api_key'));
            $stored_env = WC_Twoinc_Helper::normalise_environment_mode($this->get_option('checkout_env'));
            $typed = isset($post_data[$key_field]) && is_scalar($post_data[$key_field])
                ? trim(wp_unslash((string) $post_data[$key_field]))
                : '';
            $key = $typed !== '' ? $typed : $stored_key;
            $post_data[$key_field] = $key;
            $posted_env = $post_data[$env_field] ?? null;
            // A refused environment is never stored, so it is not part of the pair (TWO-26604).
            $env = WC_Twoinc_Helper::is_environment_mode_save_allowed($posted_env, $this->get_stored_checkout_env())
                ? WC_Twoinc_Helper::normalise_environment_mode($posted_env)
                : $stored_env;

            if ($key === '' || ($key === $stored_key && $env === $stored_env)) {
                return $post_data;
            }

            $status = $this->verify_key_for_environment($key, $env)['status'];
            $product_name = WC_Twoinc_Brand::get('product_name');
            $keep = false;
            if ($status === 'ok') {
                WC_Admin_Settings::add_message(sprintf(__('%s API key verified.', 'twoinc-payment-gateway'), $product_name));
            } elseif ($status === 'invalid_key') {
                $keep = true;
                WC_Admin_Settings::add_error(sprintf(
                    /* translators: %s: the payment method's product name */
                    __('%s rejected that API key for the selected environment, so the previously saved API key and environment were kept.', 'twoinc-payment-gateway'),
                    $product_name
                ));
            } elseif ($stored_key !== '' && $this->last_definitive_key_verdict($stored_key, $stored_env) === 'ok') {
                $keep = true;
                WC_Admin_Settings::add_error(sprintf(
                    /* translators: %s: the payment method's product name */
                    __('%s could not check the new API key and environment, so the previously saved ones, which it last accepted, were kept. Save again once it can be reached.', 'twoinc-payment-gateway'),
                    $product_name
                ));
            } elseif ($status === 'unreachable') {
                // A fresh install has no saved pair, so refusing an unverifiable one locks the merchant out of saving the one that would work.
                WC_Admin_Settings::add_message(sprintf(__('API key saved, but %s could not be reached to verify it.', 'twoinc-payment-gateway'), $product_name));
            } elseif ($status === 'not_configured') {
                WC_Admin_Settings::add_message(__('API key saved, but it could not be verified because no environment is configured.', 'twoinc-payment-gateway'));
            } else {
                WC_Admin_Settings::add_message(sprintf(__('API key saved, but %s returned an error while verifying it.', 'twoinc-payment-gateway'), $product_name));
            }

            if ($keep) {
                $post_data[$key_field] = (string) $this->get_option('api_key');
                // An environment not posted is left as stored by its own validator.
                unset($post_data[$env_field]);
            }
            return $post_data;
        }

        /**
         * The settings page's live check of a key (TWO-27300), against the
         * environment chosen on the form, saved or not: switching environment
         * and typing that environment's key is one admin action, as the save
         * treats it. Only a mode the save would accept (the dropdown's options)
         * is used; anything else checks the saved environment.
         *
         * @param mixed $posted_mode the Environment dropdown's value, if posted
         *
         * @return array{status: string, code: int|null, body: array|null}
         */
        public function verify_key_for_live_check(string $api_key, $posted_mode): array
        {
            if (WC_Twoinc_Helper::is_environment_mode_save_allowed($posted_mode, $this->get_stored_checkout_env())) {
                return $this->verify_key_for_environment($api_key, $posted_mode);
            }
            return $this->cache_verification_result($api_key, $this->verify_api_key($api_key));
        }

        /** The environment a verification is judged against, while one is judged; null otherwise. */
        private ?string $environment_under_judgement = null;

        /**
         * Verify a key against an environment that may not be the saved one,
         * recording the verdict for that pair.
         *
         * @return array{status: string, code: int|null, body: array|null}
         */
        private function verify_key_for_environment(string $key, string $env): array
        {
            $this->environment_under_judgement = $env;
            try {
                return $this->cache_verification_result($key, $this->verify_api_key($key));
            } finally {
                $this->environment_under_judgement = null;
            }
        }

        /** Option holding the last definitive verdict ('ok' or 'invalid') per key and environment. */
        private static function key_verdicts_option(): string
        {
            return WC_Twoinc_Brand::prefixed_name('api_key_verdicts');
        }

        /** A pair's slot: the key with the environment it resolves to, so a legacy spelling shares its canonical slot. */
        private static function key_verdict_slot(string $key, $env): string
        {
            return md5(trim($key) . '|' . WC_Twoinc_Helper::normalise_environment_mode($env));
        }

        /** Verdicts kept, newest last; enough for the saved pair and a few attempts at replacing it. */
        private const KEY_VERDICTS_KEPT = 8;

        private function record_definitive_key_verdict(string $key, string $status): void
        {
            if ($status !== 'ok' && $status !== 'invalid_key') {
                return;
            }
            $verdicts = get_option(self::key_verdicts_option(), []);
            $verdicts = is_array($verdicts) ? $verdicts : [];
            $slot = self::key_verdict_slot($key, $this->get_option('checkout_env'));
            unset($verdicts[$slot]);
            $verdicts[$slot] = $status === 'ok' ? 'ok' : 'invalid';
            $kept = array_slice($verdicts, -self::KEY_VERDICTS_KEPT, null, true);
            // The saved pair's verdict is what an outage save relies on, so other keys never push it out.
            $saved = self::key_verdict_slot((string) $this->get_option('api_key'), $this->get_stored_checkout_env());
            if (isset($verdicts[$saved]) && !isset($kept[$saved])) {
                $kept = [$saved => $verdicts[$saved]] + $kept;
            }
            update_option(self::key_verdicts_option(), $kept, false);
        }

        /**
         * The last answer Two gave that judged this key in this environment:
         * 'ok', 'invalid' or null. A shop upgraded from a build without the
         * per-pair record, until its first verdict is recorded, falls back to
         * the key's cached verification, which was taken against the saved
         * environment.
         */
        private function last_definitive_key_verdict(string $key, string $env): ?string
        {
            $verdicts = get_option(self::key_verdicts_option(), null);
            if (is_array($verdicts)) {
                return $verdicts[self::key_verdict_slot($key, $env)] ?? null;
            }
            $cached = get_transient(self::verification_cache_key($key));
            $status = is_array($cached) ? ($cached['status'] ?? null) : null;
            if ($status === 'ok') {
                return 'ok';
            }
            return $status === 'invalid_key' ? 'invalid' : null;
        }

        /** After the save, so the refetch authenticates with the persisted key and a re-resolved merchant_id. */
        private function refetch_merchant_record_on_identity_save(): void
        {
            $changed = $this->identity_changing_in_save();
            $this->identity_before_save = null;
            if (!$changed) {
                return;
            }
            self::invalidate_merchant_record_caches();
            // Capped: three calls run in series in one admin POST. Cached, so checkout
            // judges the saved pair rather than the key in its previous environment.
            $this->cache_verification_result((string) $this->get_option('api_key'), $this->verify_api_key(null, 10));
            $this->refresh_merchant_record_caches(true);
        }

        /**
         * @return string
         */
        public function get_icon()
        {
            $icon_html = '<img src="' . esc_url($this->icon) . '" alt="' . esc_attr($this->title) . '" class="mollie-gateway-icon" />';
            return apply_filters('woocommerce_gateway_icon', $icon_html, $this->id);
        }
    }
}
