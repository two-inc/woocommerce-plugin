<?php

/**
 * Minimal WordPress/WooCommerce stubs for unit-testing the brand config
 * layer and the compose-order extension hooks without a WP install.
 * Only what the exercised code paths touch is stubbed.
 */

declare(strict_types=1);

error_reporting(E_ALL);

define('WC_TWOINC_PLUGIN_PATH', dirname(__DIR__, 2) . '/');
// WordPress' own guard constant — the checkout/payment-method.php override
// bails without it.
define('ABSPATH', dirname(__DIR__, 2) . '/');

// Stands in for WooCommerce's own entry point; the template-override filter
// only replaces a path that resolved inside it.
define('WC_PLUGIN_FILE', '/srv/plugins/woocommerce/woocommerce.php');
define('WC_TWOINC_PLUGIN_URL', 'https://shop.example/wp-content/plugins/tillit-payment-gateway/');

// ── Tiny WP hook system ─────────────────────────────────────────────

$GLOBALS['__twoinc_test_filters'] = [];

/** WordPress keeps each hook's callbacks in $wp_filter as a WP_Hook; the plugin reads it to find who is registered. */
if (!class_exists('WP_Hook')) {
    class WP_Hook
    {
        /** @var array<int, array<int, array{function: mixed, accepted_args: int}>> */
        public $callbacks = [];
    }
}
$GLOBALS['wp_filter'] = [];

/** Mirrors the stub registry into $wp_filter, by priority, as WordPress holds it. */
function __twoinc_test_sync_wp_filter($tag): void
{
    $hook = new WP_Hook();
    foreach ($GLOBALS['__twoinc_test_filters'][$tag] ?? [] as $entry) {
        $hook->callbacks[$entry['priority']][] = ['function' => $entry['cb'], 'accepted_args' => $entry['args']];
    }
    ksort($hook->callbacks);
    if ($hook->callbacks === []) {
        unset($GLOBALS['wp_filter'][$tag]);
    } else {
        $GLOBALS['wp_filter'][$tag] = $hook;
    }
}

function add_filter($tag, $callback, $priority = 10, $accepted_args = 1)
{
    $GLOBALS['__twoinc_test_filters'][$tag][] = ['cb' => $callback, 'args' => $accepted_args, 'priority' => $priority];
    __twoinc_test_sync_wp_filter($tag);
    return true;
}

function remove_filter($tag, $callback, $priority = 10)
{
    $before = $GLOBALS['__twoinc_test_filters'][$tag] ?? [];
    $GLOBALS['__twoinc_test_filters'][$tag] = array_values(array_filter($before, static function ($entry) use ($callback, $priority) {
        return $entry['cb'] !== $callback || $entry['priority'] !== $priority;
    }));
    __twoinc_test_sync_wp_filter($tag);
    return count($before) !== count($GLOBALS['__twoinc_test_filters'][$tag]);
}

function add_action($tag, $callback, $priority = 10, $accepted_args = 1)
{
    return add_filter($tag, $callback, $priority, $accepted_args);
}

function remove_action($tag, $callback, $priority = 10)
{
    return remove_filter($tag, $callback, $priority);
}

function apply_filters($tag, $value, ...$extra)
{
    // By priority, then in the order added, as WordPress runs them.
    $entries = $GLOBALS['__twoinc_test_filters'][$tag] ?? [];
    usort($entries, static function ($a, $b) {
        return $a['priority'] <=> $b['priority'];
    });
    foreach ($entries as $entry) {
        $params = array_slice(array_merge([$value], $extra), 0, max(1, $entry['args']));
        $value = call_user_func_array($entry['cb'], $params);
    }
    return $value;
}

// A plain request is past wp_loaded, so specs start there; one that runs
// earlier unsets the entry.
$GLOBALS['__twoinc_test_actions_done'] = ['wp_loaded' => 1];

function did_action($tag)
{
    return $GLOBALS['__twoinc_test_actions_done'][$tag] ?? 0;
}

function do_action($tag, ...$args)
{
    $GLOBALS['__twoinc_test_actions_done'][$tag] = did_action($tag) + 1;
    foreach ($GLOBALS['__twoinc_test_filters'][$tag] ?? [] as $entry) {
        call_user_func_array($entry['cb'], array_slice($args, 0, max(1, $entry['args'])));
    }
}

function has_filter($tag)
{
    return !empty($GLOBALS['__twoinc_test_filters'][$tag]);
}

function remove_all_filters($tag)
{
    unset($GLOBALS['__twoinc_test_filters'][$tag]);
    __twoinc_test_sync_wp_filter($tag);
    return true;
}

// ── WooCommerce logger ──────────────────────────────────────────────
// The plugin logs through wc_get_logger() behind function_exists(), so a
// stub here is what makes "the error was reported" assertable. Every call
// is recorded as ['level' => …, 'message' => …, 'context' => …] in
// $GLOBALS['__twoinc_test_logs'] (cleared per test).

$GLOBALS['__twoinc_test_logs'] = [];

class StubWcLogger
{
    public function __call($level, $args)
    {
        $GLOBALS['__twoinc_test_logs'][] = [
            'level' => $level,
            'message' => (string) ($args[0] ?? ''),
            'context' => $args[1] ?? [],
        ];
    }
}

// The buyer-facing half of a refused checkout submission; recorded as
// ['message' => …, 'type' => …] in $GLOBALS['__twoinc_test_notices'].
$GLOBALS['__twoinc_test_notices'] = [];

function wc_add_notice($message, $notice_type = 'success', $data = [])
{
    $GLOBALS['__twoinc_test_notices'][] = ['message' => (string) $message, 'type' => $notice_type];
}

function wp_generate_password($length = 12, $special_chars = true, $extra_special_chars = false)
{
    static $calls = 0;
    $calls++;
    return substr(str_pad((string) $calls, (int) $length, 'a', STR_PAD_LEFT), 0, (int) $length);
}

function wc_get_logger()
{
    static $logger = null;
    if ($logger === null) {
        $logger = new StubWcLogger();
    }
    return $logger;
}

// ── WP/WC function stubs ────────────────────────────────────────────

function __($text, $domain = 'default')
{
    // Identity by default, so every other spec sees the untranslated source
    // string. A test that needs a specific msgid to come back "translated" —
    // e.g. to exercise a runtime catalogue whose placeholders do not match the
    // source — stands one in through this map; reset() clears it.
    return $GLOBALS['__twoinc_test_translations'][$text] ?? $text;
}

function esc_html($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES);
}

// Mirrors esc_attr: _wp_specialchars(..., $double_encode = false) leaves an
// existing entity alone, and wp_check_invalid_utf8() blanks invalid UTF-8.
function esc_attr($text)
{
    $text = (string) $text;
    if ($text !== '' && preg_match('//u', $text) !== 1) {
        return '';
    }
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8', false);
}

function esc_html_e($text, $domain = 'default')
{
    echo esc_html(__($text, $domain));
}

function _e($text, $domain = 'default')
{
    echo __($text, $domain);
}

function wp_kses_post($content)
{
    return $content;
}

function disabled($actual, $expected = true, $echo = true)
{
    $html = ((string) $actual === (string) $expected) ? ' disabled="disabled"' : '';
    if ($echo) {
        echo $html;
    }
    return $html;
}

function checked($actual, $expected = true, $echo = true)
{
    $html = ((string) $actual === (string) $expected) ? ' checked="checked"' : '';
    if ($echo) {
        echo $html;
    }
    return $html;
}

function wp_parse_args($args, $defaults = [])
{
    if (is_object($args)) {
        $args = get_object_vars($args);
    }
    return is_array($args) ? array_merge($defaults, $args) : $defaults;
}

/** WordPress's default is production; a spec sets the global for a developer's site. */
function wp_get_environment_type()
{
    return $GLOBALS['__twoinc_test_wp_environment_type'] ?? 'production';
}

function get_home_url()
{
    return $GLOBALS['test_home_url'] ?? 'https://shop.example';
}

function wp_create_nonce($action = -1)
{
    return 'testtoken:' . $action;
}

// Tied to wp_create_nonce like the real thing: a token only verifies against
// the exact action it was minted for. $GLOBALS['__twoinc_test_nonce_verify_result']
// overrides this for tests that need to force pass/fail regardless of the token.
function wp_verify_nonce($nonce, $action = -1)
{
    if (array_key_exists('__twoinc_test_nonce_verify_result', $GLOBALS)) {
        return $GLOBALS['__twoinc_test_nonce_verify_result'];
    }
    return $nonce === wp_create_nonce($action) ? 1 : false;
}

function wp_specialchars_decode($string, $quote_style = ENT_NOQUOTES)
{
    return $string;
}

function wc_get_price_decimals()
{
    // Overridable so a test can exercise a store configured for more price
    // precision than the pricing API accepts (TWO-25289).
    return isset($GLOBALS['__twoinc_test_price_decimals'])
        ? (int) $GLOBALS['__twoinc_test_price_decimals']
        : 2;
}

function wc_get_price_decimal_separator()
{
    return '.';
}

function wc_get_price_thousand_separator()
{
    return ',';
}

// A logged-out visitor by default; a spec that needs the saved-user prefill
// sets $GLOBALS['__twoinc_test_user_id'].

function wp_get_current_user()
{
    return new class () {
        public $ID;

        public function __construct()
        {
            $this->ID = (int) ($GLOBALS['__twoinc_test_user_id'] ?? 0);
        }
    };
}

function get_user_meta($user_id, $key = '', $single = false)
{
    return $GLOBALS['__twoinc_test_user_meta'][$user_id][$key] ?? '';
}

function update_user_meta($user_id, $key, $value, $prev_value = '')
{
    $GLOBALS['__twoinc_test_user_meta'][$user_id][$key] = $value;
    return true;
}

function delete_user_meta($user_id, $key, $meta_value = '')
{
    unset($GLOBALS['__twoinc_test_user_meta'][$user_id][$key]);
    return true;
}

function get_the_author_meta($key, $user_id = 0)
{
    return get_user_meta($user_id, $key, true);
}

/** The pay-for-order endpoint's order id, when a spec puts one here. */
function get_query_var($var, $default = '')
{
    return $GLOBALS['__twoinc_test_query_vars'][$var] ?? $default;
}

function determine_locale()
{
    return $GLOBALS['__twoinc_test_locale'] ?? 'en_US';
}

function is_admin()
{
    return !empty($GLOBALS['__twoinc_test_is_admin']);
}

function is_wc_endpoint_url($endpoint = false)
{
    return $endpoint === 'order-pay' && !empty($GLOBALS['__twoinc_test_is_order_pay']);
}

function get_woocommerce_currency()
{
    return $GLOBALS['__twoinc_test_currency'] ?? 'EUR';
}

function get_woocommerce_currency_symbol($currency = '')
{
    return $currency !== '' ? $currency . ' ' : '';
}

function wp_strip_all_tags($text, $remove_breaks = false)
{
    return strip_tags((string) $text);
}

/**
 * Shaped like the real wc_price(): entity-encoded symbol wrapped in the
 * WooCommerce price markup. Deliberately NOT built on the
 * get_woocommerce_currency_symbol() stub above, which returns the currency
 * CODE — the point of the callers under test is that they show the symbol.
 */
function wc_price($price, $args = [])
{
    $symbols = ['EUR' => '&euro;', 'GBP' => '&pound;', 'NOK' => 'kr'];
    $currency = strtoupper((string) ($args['currency'] ?? get_woocommerce_currency()));
    return '<span class="woocommerce-Price-amount amount"><bdi>'
        . '<span class="woocommerce-Price-currencySymbol">'
        . ($symbols[$currency] ?? $currency)
        . '</span>' . number_format((float) $price, 2, '.', ',')
        . '</bdi></span>';
}

function get_option($key, $default = false)
{
    if ($key === 'woocommerce_currency') {
        return $GLOBALS['__twoinc_test_store_currency'] ?? 'EUR';
    }
    if (!array_key_exists($key, $GLOBALS['__twoinc_test_options'] ?? [])) {
        return $default;
    }
    return $GLOBALS['__twoinc_test_options'][$key];
}

function update_option($key, $value, $autoload = null)
{
    // A key listed in $GLOBALS['__twoinc_test_option_write_fails'] throws: a fatal mid-write.
    if (in_array($key, $GLOBALS['__twoinc_test_option_write_fails'] ?? [], true)) {
        throw new RuntimeException("write of $key failed");
    }
    $GLOBALS['__twoinc_test_options'][$key] = $value;
    return true;
}

function add_option($key, $value = '', $deprecated = '', $autoload = 'yes')
{
    if (array_key_exists($key, $GLOBALS['__twoinc_test_options'] ?? [])) {
        return false;
    }
    return update_option($key, $value);
}

function delete_option($key)
{
    unset($GLOBALS['__twoinc_test_options'][$key]);
    return true;
}

function WC()
{
    static $wc = null;
    if ($wc === null) {
        $wc = new class () {
            public $countries;
            public $cart;
            public $customer;
            public $session;

            /** The gateways this checkout offers; a spec sets the global. */
            public function checkout()
            {
                return new WC_Checkout();
            }

            public function payment_gateways()
            {
                return new class () {
                    public function get_available_payment_gateways()
                    {
                        return $GLOBALS['__twoinc_test_available_gateways'] ?? [];
                    }
                };
            }

            public function __construct()
            {
                $this->countries = new class () {
                    public function get_base_country()
                    {
                        return $GLOBALS['__twoinc_test_base_country'] ?? 'NO';
                    }

                    public function get_countries()
                    {
                        return $GLOBALS['__twoinc_test_countries'] ?? [];
                    }
                };
            }
        };
    }
    return $wc;
}

class StubCart
{
    public $total;
    private $total_tax;
    private $is_empty;

    public function __construct($total, $total_tax = 0.0, $is_empty = false)
    {
        $this->total = $total;
        $this->total_tax = $total_tax;
        $this->is_empty = $is_empty;
    }

    public function get_total_tax()
    {
        return $this->total_tax;
    }

    public function is_empty()
    {
        return $this->is_empty;
    }
}

class StubSession
{
    private $data = [];

    /** False for a browser that has not started a WooCommerce session yet. */
    public $has_session = true;

    public function has_session()
    {
        return $this->has_session;
    }

    public function set_customer_session_cookie($set)
    {
        $this->has_session = (bool) $set;
    }

    /**
     * Every key set(), __set() or __unset() was called with, in order: each marks a WooCommerce session for
     * saving, so a checkout wc-ajax handler must leave this empty (TWO-27633).
     */
    public $writes = [];

    /** Each new session is a new shopper, so state kept per shopper outside the session starts empty too. */
    private $customer_id;

    private static $sessions = 0;

    public function __construct()
    {
        $this->customer_id = 't_stubshopper' . (++self::$sessions);
    }

    public function get_customer_id()
    {
        return $GLOBALS['__twoinc_test_session_customer'] ?? $this->customer_id;
    }

    public function get($key, $default = null)
    {
        return $this->data[$key] ?? $default;
    }

    public function set($key, $value)
    {
        $this->writes[] = $key;
        $this->data[$key] = $value;
    }

    // WC_Session's magic accessors: the setters mark the session for saving as set() does.
    public function __get($key)
    {
        return $this->get($key);
    }

    public function __isset($key)
    {
        return isset($this->data[$key]);
    }

    public function __set($key, $value)
    {
        $this->set($key, $value);
    }

    public function __unset($key)
    {
        $this->writes[] = $key;
        unset($this->data[$key]);
    }

    /** What WooCommerce hooks to shutdown at priority 20; the spec checks a wc-ajax handler unhooks it. */
    public function save_data()
    {
    }
}

function is_user_logged_in()
{
    return !empty($GLOBALS['__twoinc_test_logged_in']);
}

/**
 * WC_Tax stub: additional tax classes from
 * $GLOBALS['__twoinc_test_tax_classes'] (display names, as core stores
 * them); destination-matched rate rows per class slug from
 * $GLOBALS['__twoinc_test_tax_rates'] ('' = Standard). The rate rows
 * model what core's WC_Tax::get_matched_tax_rates() returns for the
 * current destination: a LIST of percentages (multi-rate jurisdictions
 * have several rows, applied additively), empty when nothing matches.
 */
class WC_Tax
{
    public static function get_tax_classes()
    {
        return $GLOBALS['__twoinc_test_tax_classes'] ?? [];
    }

    public static function get_tax_class_slugs()
    {
        return array_filter(array_map('sanitize_title', self::get_tax_classes()));
    }

    /** @return float[] matched rate percentages for a class slug */
    public static function get_rates_for_class($slug)
    {
        return $GLOBALS['__twoinc_test_tax_rates'][$slug] ?? [];
    }

    /**
     * Core's row shape for the current destination: keyed by rate id, each
     * row carrying at least 'rate'. Fed from the same per-class percentages
     * as get_rates_for_class(), so one fixture drives both the cart-fee and
     * the chip-display path and a divergence between them is a test failure.
     *
     * @return array<int,array{rate: float}>
     */
    public static function get_rates($tax_class = '', $customer = null)
    {
        $rows = [];
        foreach (self::get_rates_for_class((string) $tax_class) as $i => $percent) {
            $rows[$i + 1] = ['rate' => (float) $percent];
        }
        return $rows;
    }

    /**
     * Tax per rate row, applied additively. Exclusive-price arithmetic only:
     * $price_includes_tax is accepted for signature fidelity and asserted
     * false, because every caller under test hands core a net amount.
     *
     * @return array<int,float>
     */
    public static function calc_tax($price, $rates, $price_includes_tax = false, $suppress_rounding = false)
    {
        if ($price_includes_tax) {
            throw new RuntimeException('WC_Tax::calc_tax stub models exclusive prices only');
        }
        $taxes = [];
        foreach ((array) $rates as $id => $row) {
            $taxes[$id] = (float) $price * (float) ($row['rate'] ?? 0) / 100;
        }
        return $taxes;
    }

    /**
     * Address-aware rate lookup, unlike get_rates_for_class() above which
     * resolves against the current customer rather than an arbitrary
     * address. Row shape mirrors core: ['rate' => percent float,
     * 'shipping' => 'yes'|'no', 'compound' => 'yes'|'no', 'label' => ...].
     * Controlled by $GLOBALS['__twoinc_test_find_rates'], keyed by tax_class
     * ('' = Standard; core casts false to ''); absent/unset means no
     * matching rate, same as core with no rate table row for that
     * destination. The last args are recorded for location assertions.
     */
    public static function find_rates($args = [])
    {
        $GLOBALS['__twoinc_test_find_rates_args'] = $args;
        $class = (string) ($args['tax_class'] ?? '');
        return $GLOBALS['__twoinc_test_find_rates'][$class] ?? [];
    }

    /**
     * Every rate row of a tax class ('' = Standard), keyed by tax_rate_id, as objects carrying tax_rate_id, tax_rate,
     * tax_rate_country, tax_rate_state, tax_rate_name and, when set, postcode and city lists. Controlled by
     * $GLOBALS['__twoinc_test_class_rates'], keyed by class.
     *
     * @return array<int, object>
     */
    public static function get_rates_for_tax_class($tax_class)
    {
        $GLOBALS['__twoinc_test_class_rate_reads'] = ($GLOBALS['__twoinc_test_class_rate_reads'] ?? 0) + 1;
        $rows = [];
        foreach ($GLOBALS['__twoinc_test_class_rates'][(string) $tax_class] ?? [] as $id => $row) {
            $rows[$id] = (object) ($row + ['tax_rate_id' => $id, 'tax_rate_country' => '', 'tax_rate_state' => '', 'tax_rate_name' => '']);
        }
        return $rows;
    }

    /** Core's filter: only rows flagged for shipping. */
    public static function find_shipping_rates($args = [])
    {
        return array_filter(self::find_rates($args), static function ($rate) {
            return 'yes' === $rate['shipping'];
        });
    }
}

function sanitize_title($title)
{
    $title = strtolower(trim((string) $title));
    $title = preg_replace('/[^a-z0-9]+/', '-', $title);
    return trim($title, '-');
}

/**
 * Cart stub for the surcharge cart-fee hook. add_fee() records its exact
 * arguments (argc included, so tests can pin the 3-arg pre-feature call
 * shape) and computes fee tax the way core does:
 *
 *  - $taxable false → no tax, unconditionally (never consults rates).
 *  - a $tax_class that doesn't match a live class silently reverts to
 *    Standard (the WC_Cart_Fees::add_fee / WC_Tax::get_rates gotcha the
 *    plugin-side validation defends against — mirrored faithfully so a
 *    regression there shows up as the WRONG TAX, not a stub error).
 *  - matched rate rows apply additively (US state+local, CA GST+PST).
 */
class StubFeeCart
{
    public $fees = [];
    public $empty = false;

    /** WC_Cart::get_fees(): keyed by fee id, which add_fee() makes sanitize_title() of the name. */
    public function get_fees()
    {
        $fees = [];
        foreach ($this->fees as $fee) {
            $fees[sanitize_title($fee['name'])] = (object) ['id' => sanitize_title($fee['name']), 'name' => $fee['name']];
        }
        return $fees;
    }

    public function is_empty()
    {
        return $this->empty;
    }

    public function get_cart_contents_total()
    {
        return 100.0;
    }

    public function get_cart_contents_tax()
    {
        return 25.0;
    }

    public function get_shipping_total()
    {
        return 10.0;
    }

    public function get_shipping_tax()
    {
        return 2.5;
    }

    /** The shop's "display prices in the shop" setting, as core exposes it. */
    public function display_prices_including_tax()
    {
        return (bool) ($GLOBALS['__twoinc_test_display_incl_tax'] ?? false);
    }

    public function add_fee($name, $amount, $taxable = false, $tax_class = '')
    {
        $tax = 0.0;
        if ($taxable) {
            $class = (string) $tax_class;
            if ($class !== '' && !in_array($class, WC_Tax::get_tax_class_slugs(), true)) {
                $class = ''; // core's silent revert-to-Standard
            }
            foreach (WC_Tax::get_rates_for_class($class) as $percent) {
                $tax += (float) $amount * (float) $percent / 100;
            }
        }
        $this->fees[] = [
            'name' => $name,
            'amount' => $amount,
            'taxable' => $taxable,
            'tax_class' => $tax_class,
            'argc' => func_num_args(),
            'tax' => $tax,
        ];
    }
}

class StubCustomer
{
    private $country;

    private $shipping_country;

    public function __construct($country, $shipping_country = '')
    {
        $this->country = $country;
        $this->shipping_country = $shipping_country;
    }

    public function get_billing_country()
    {
        return $this->country;
    }

    public function get_shipping_country()
    {
        return $this->shipping_country;
    }
}

class WC_Payment_Gateway
{
    public $id;

    public $plugin_id = 'woocommerce_';

    // Defaults to disabled like core (not 'yes'), so is_available() below
    // isn't silently true in tests that never touch this.
    public $enabled = 'no';

    // Mirrors WC_Settings_API::get_post_data (the submitted settings form),
    // injectable per test for cross-field save validation.
    public $test_post_data = [];

    // Declared rather than left dynamic: get_option() below reads it for the
    // field defaults, and WC_Twoinc::init_form_fields() assigns it.
    public $form_fields = [];

    // Core's own payment-method surface, as checkout/payment-method.php
    // consumes it.
    public $chosen = false;

    public $order_button_text = '';

    public $title = '';

    public $description = '';

    public $has_fields = false;

    public function get_title()
    {
        return $this->title;
    }

    public function get_description()
    {
        return $this->description;
    }

    public function has_fields()
    {
        return (bool) $this->has_fields;
    }

    public function payment_fields()
    {
        echo $this->get_description();
    }

    // Enough for WC_Twoinc's override to call parent::is_available() safely;
    // core's cart-totals/needs_setup checks aren't reproduced (unused here).
    public function is_available()
    {
        return 'yes' === $this->enabled;
    }

    public function get_post_data()
    {
        return $this->test_post_data;
    }

    // Mirrors WC_Settings_API::get_option: the stored row wins, an absent key
    // falls back to the field's declared default (empty() => ''), and
    // $empty_value substitutes for ''; resolution is memoised into $settings.
    //
    // Three deliberate divergences from core, all in default-resolution:
    //  - does not lazily call init_settings() — a test that seeds
    //    $GLOBALS['__twoinc_test_options'] without calling init_settings()
    //    fails loudly on the field default instead of silently working.
    //  - resolves defaults from raw $form_fields, not get_form_fields(), so
    //    an overlay's suppression filter is not applied here.
    //  - collapses a falsy-but-non-empty default to '' (core preserves it).
    //    Only surcharge_differential declares such a default, compared
    //    against '1' by its one consumer.
    public function get_option($key, $empty_value = null)
    {
        if (!isset($this->settings[$key])) {
            $default = $this->form_fields[$key]['default'] ?? '';
            $this->settings[$key] = empty($default) ? '' : $default;
        }
        if ($this->settings[$key] === '' && !is_null($empty_value)) {
            $this->settings[$key] = $empty_value;
        }
        return $this->settings[$key];
    }

    // Mirrors WC_Settings_API::update_option: writes one field into the
    // settings blob and persists the whole blob, the same partial-update
    // surface WC_Twoinc::reconcile_custom_payment_term() relies on outside
    // the process_admin_options() save loop.
    public function update_option($key, $value = '')
    {
        $this->settings[$key] = $value;
        return update_option($this->get_option_key(), $this->settings, 'yes');
    }

    public function get_field_key($key)
    {
        return $this->plugin_id . $this->id . '_' . $key;
    }

    public function get_option_key()
    {
        return $this->plugin_id . $this->id . '_settings';
    }

    // Stored settings blob (mirrors WC_Settings_API::$settings). Unlike
    // core it does NOT merge form-field defaults over stored values — tests
    // that care about defaults read form_fields directly.
    public $settings = [];

    public function init_settings()
    {
        $stored = get_option($this->get_option_key(), []);
        $this->settings = is_array($stored) ? $stored : [];
    }

    // ── WC_Settings_API save + error surface (TWO-25289) ─────────────
    // Mirrors WC_Settings_API::$errors/add_error/get_errors/display_errors/
    // get_field_value/process_admin_options: each field validates
    // independently, a throwing validator skips only its own assignment,
    // and the error lands in a bucket core never prints — the partial save
    // + silent error these tests assert.

    /** @var string[] */
    public $errors = [];

    public function add_error($error)
    {
        $this->errors[] = $error;
    }

    public function get_errors()
    {
        return $this->errors;
    }

    // Core wraps the messages in <div id="woocommerce_errors" class="error
    // notice is-dismissible"> and one <p> per message, and prints NOTHING when
    // the bucket is empty. The empty case is load-bearing: it is why a gateway
    // can call this unconditionally on every settings pageload.
    public function display_errors()
    {
        if (!$this->get_errors()) {
            return;
        }
        echo '<div id="woocommerce_errors" class="error notice is-dismissible">';
        foreach ($this->get_errors() as $error) {
            echo '<p>' . wp_kses_post($error) . '</p>';
        }
        echo '</div>';
    }

    public function get_form_fields()
    {
        return $this->form_fields;
    }

    // Mirrors WC_Settings_API::get_field_default.
    public function get_field_default($field)
    {
        return empty($field['default']) ? '' : $field['default'];
    }

    // Mirrors WC_Settings_API::get_tooltip_html / get_description_html /
    // get_custom_attribute_html closely enough for the custom field
    // renderers under test: desc_tip true shows the description as a
    // tooltip instead of inline text, mirroring core's mutual exclusion.
    public function get_tooltip_html($data)
    {
        if (($data['desc_tip'] ?? false) === true) {
            $tip = $data['description'] ?? '';
        } elseif (!empty($data['desc_tip'])) {
            $tip = $data['desc_tip'];
        } else {
            $tip = '';
        }
        return $tip !== '' ? '<span class="woocommerce-help-tip" data-tip="' . esc_attr($tip) . '"></span>' : '';
    }

    public function get_description_html($data)
    {
        if (empty($data['description']) || ($data['desc_tip'] ?? false) === true) {
            return '';
        }
        return '<p class="description">' . wp_kses_post($data['description']) . '</p>';
    }

    public function get_custom_attribute_html($data)
    {
        $attributes = [];
        foreach ((array) ($data['custom_attributes'] ?? []) as $attribute => $value) {
            $attributes[] = esc_attr($attribute) . '="' . esc_attr($value) . '"';
        }
        return implode(' ', $attributes);
    }

    public function get_field_type($field)
    {
        return empty($field['type']) ? 'text' : $field['type'];
    }

    // Core's resolution order: sanitize_callback, then validate_<KEY>_field,
    // then validate_<TYPE>_field, then validate_text_field. Only the two the
    // plugin actually declares are reproduced; anything else passes the raw
    // posted value through, which is enough for the fields these tests post.
    public function get_field_value($key, $field, $post_data = [])
    {
        $field_key = $this->get_field_key($key);
        $value = array_key_exists($field_key, $post_data) ? $post_data[$field_key] : null;
        $by_key = 'validate_' . $key . '_field';
        if (is_callable([$this, $by_key])) {
            return $this->{$by_key}($key, $value);
        }
        $by_type = 'validate_' . $this->get_field_type($field) . '_field';
        if (is_callable([$this, $by_type])) {
            return $this->{$by_type}($key, $value);
        }
        return is_null($value) ? '' : $value;
    }

    // On a throw, $this->settings[$key] is NOT assigned (keeps the value
    // init_settings() read), while every non-throwing sibling still saves —
    // producing the partial save.
    public function process_admin_options()
    {
        $this->init_settings();
        // Real WC reads $_POST here, which the gateway rewrites before delegating.
        $post_data = !empty($_POST) ? $_POST : $this->get_post_data();
        foreach ($this->get_form_fields() as $key => $field) {
            if ($this->get_field_type($field) === 'title') {
                continue;
            }
            try {
                $this->settings[$key] = $this->get_field_value($key, $field, $post_data);
            } catch (Exception $e) {
                $this->add_error($e->getMessage());
            }
        }
        return update_option($this->get_option_key(), $this->settings, 'yes');
    }

    // Reduced to the table marker — tests only need WHERE the error notice
    // lands relative to the form, not what the form looks like.
    public function admin_options()
    {
        echo '<table class="form-table"></table>';
    }
}

class WC_HTTPS
{
    public static function force_https_url($url)
    {
        return $url;
    }
}

// ── Order stub for compose_twoinc_order ─────────────────────────────

/**
 * Product line item stub: WC_Order_Item_Product is ArrayAccess-backed,
 * and get_line_items() reads it both ways (['line_subtotal'] and
 * ->get_taxes()). Only what the exercised code paths touch is stubbed.
 */
class StubProductLineItem implements ArrayAccess
{
    private $data;

    public function __construct(array $data)
    {
        $this->data = array_merge(
            ['line_tax' => 0.0, 'quantity' => 1, 'data' => null],
            $data
        );
    }

    #[\ReturnTypeWillChange]
    public function offsetExists($offset)
    {
        return isset($this->data[$offset]);
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return $this->data[$offset] ?? null;
    }

    #[\ReturnTypeWillChange]
    public function offsetSet($offset, $value)
    {
        $this->data[$offset] = $value;
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset($offset)
    {
        unset($this->data[$offset]);
    }

    public function get_name()
    {
        return $this->data['name'] ?? 'Stub product';
    }

    public function get_taxes()
    {
        return ['total' => $this->data['taxes'] ?? []];
    }

    public function get_tax_status()
    {
        return $this->data['tax_status'] ?? 'taxable';
    }

    public function get_meta($key)
    {
        return $this->data['meta'][$key] ?? '';
    }

    public function get_product_id()
    {
        return $this->data['product_id'] ?? 0;
    }

    public function get_variation_id()
    {
        return $this->data['variation_id'] ?? 0;
    }
}

/** WC_Order_Item_Tax stub: one order-level tax row, read both as an object and via ['label']. */
class StubOrderTaxItem implements ArrayAccess
{
    private $rate_id;
    private $percent;
    private $compound;

    public function __construct(int $rate_id, float $percent, bool $compound = false)
    {
        $this->rate_id = $rate_id;
        $this->percent = $percent;
        $this->compound = $compound;
    }

    public function get_rate_id()
    {
        return $this->rate_id;
    }

    public function get_rate_percent()
    {
        return $this->percent;
    }

    public function get_compound()
    {
        return $this->compound;
    }

    #[\ReturnTypeWillChange]
    public function offsetExists($offset)
    {
        return $offset === 'label';
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return $offset === 'label' ? 'Tax ' . $this->rate_id : null;
    }

    #[\ReturnTypeWillChange]
    public function offsetSet($offset, $value)
    {
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset($offset)
    {
    }
}

/** WC_Order_Item_Shipping stub: $taxes is the per-rate-id 'total' map core stores on the item. */
class StubShippingItem
{
    public $meta;
    private $net;
    private $tax;
    private $taxes;
    private $tax_status;

    public function __construct(float $net, float $tax, array $taxes = [], array $meta = [], string $tax_status = 'taxable')
    {
        $this->net = $net;
        $this->tax = $tax;
        $this->taxes = $taxes;
        $this->meta = $meta;
        $this->tax_status = $tax_status;
    }

    public function get_name()
    {
        return 'Carrier';
    }

    public function get_total()
    {
        return $this->net;
    }

    public function get_total_tax()
    {
        return $this->tax;
    }

    public function get_taxes()
    {
        return ['total' => $this->taxes];
    }

    public function get_tax_status()
    {
        return $this->tax_status;
    }

    public function get_meta($key)
    {
        return $this->meta[$key] ?? '';
    }

    public function update_meta_data($key, $value)
    {
        $this->meta[$key] = $value;
    }
}

/** WC_Order_Refund stub: its own tax rows, as core's update_taxes() restamps them from the live rate table. */
class StubRefund
{
    private $items;
    private $taxes;

    public function __construct(array $items, array $taxes)
    {
        $this->items = $items;
        $this->taxes = $taxes;
    }

    public function get_items($type = 'line_item')
    {
        return $this->items[$type] ?? [];
    }

    public function get_taxes()
    {
        return $this->taxes;
    }

    public function get_id()
    {
        return 99;
    }

    public function get_parent_id()
    {
        return 7;
    }

    public function get_item_subtotal($item, $inc_tax = false, $round = true)
    {
        return $item['line_subtotal'];
    }
}

/** WC_Order stub for tax resolution: tax rows, meta, cart item classes, product count and items by id. */
class StubTaxOrder
{
    public $location = ['country' => 'NO', 'state' => '', 'postcode' => '0150', 'city' => 'Oslo'];
    private $taxes;
    private $meta;
    private $item_classes;
    private $products;
    private $items;

    public function __construct(array $taxes, array $meta = [], array $item_classes = [], int $products = 1, array $items = [])
    {
        $this->taxes = $taxes;
        $this->meta = $meta;
        $this->item_classes = $item_classes;
        $this->products = $products;
        $this->items = $items;
    }

    public function get_taxes()
    {
        return $this->taxes;
    }

    public function get_meta($key)
    {
        return $this->meta[$key] ?? '';
    }

    public function get_taxable_location()
    {
        return $this->location;
    }

    public function get_items_tax_classes()
    {
        return $this->item_classes;
    }

    public function get_items()
    {
        return array_fill(0, $this->products, null);
    }

    public function get_item($id)
    {
        return $this->items[$id] ?? false;
    }

    public function get_currency()
    {
        return 'EUR';
    }

    public function get_id()
    {
        return 7;
    }
}

function wc_tax_enabled()
{
    return $GLOBALS['__twoinc_test_tax_enabled'] ?? true;
}

class StubOrder
{
    // Meta store mirroring WC_Order::get_meta single-value behaviour.
    public $meta = [];

    public $order_key = 'wc_order_stubkey';

    public function get_order_key()
    {
        return $this->order_key;
    }

    public function get_item_subtotal($item, $inc_tax = false, $round = true)
    {
        $qty = max(1, (int) $item['quantity']);
        $subtotal = $item['line_subtotal'] / $qty;
        return $round ? round($subtotal, 2) : $subtotal;
    }

    public function get_meta($key, $single = true)
    {
        return $this->meta[$key] ?? '';
    }

    public function update_meta_data($key, $value)
    {
        $this->meta[$key] = $value;
    }

    public function delete_meta_data($key)
    {
        unset($this->meta[$key]);
    }

    public $saves = 0;

    public function save()
    {
        $this->saves++;
    }

    public function get_billing_company()
    {
        return 'Test Buyer AS';
    }

    public function get_billing_address_1()
    {
        return 'Testgata 1';
    }

    public function get_billing_address_2()
    {
        return '';
    }

    public function get_billing_postcode()
    {
        return '0150';
    }

    public function get_billing_city()
    {
        return 'Oslo';
    }

    public function get_billing_state()
    {
        return '';
    }

    public function get_billing_country()
    {
        return 'NO';
    }

    public function get_billing_email()
    {
        return 'buyer@example.com';
    }

    public function get_billing_first_name()
    {
        return 'Test';
    }

    public function get_billing_last_name()
    {
        return 'Buyer';
    }

    public function get_billing_phone()
    {
        return '+4712345678';
    }

    public function get_shipping_phone()
    {
        return '';
    }

    public function get_shipping_company()
    {
        return '';
    }

    public function get_shipping_address_1()
    {
        return '';
    }

    public function get_shipping_address_2()
    {
        return '';
    }

    public function get_shipping_postcode()
    {
        return '';
    }

    public function get_shipping_city()
    {
        return '';
    }

    public function get_shipping_state()
    {
        return '';
    }

    public function get_shipping_country()
    {
        return '';
    }

    public function get_currency()
    {
        return 'NOK';
    }

    public function get_total()
    {
        return 125.0;
    }

    public function get_total_tax()
    {
        return 25.0;
    }

    public function get_total_discount()
    {
        return 0.0;
    }

    public function get_customer_note()
    {
        return '';
    }

    public function get_items($type = 'line_item')
    {
        return [];
    }

    public function get_id()
    {
        return 42;
    }

    // Settable per test: '' means "not a Two order" (is_twoinc_order false).
    public $payment_method = '';

    public $type = 'shop_order';

    public function get_type()
    {
        return $this->type;
    }

    public function get_payment_method()
    {
        return $this->payment_method;
    }

    public $status = 'completed';

    public function get_status()
    {
        return $this->status;
    }

    /** @var string[] every status update_status() set, in order */
    public $status_updates = [];

    public function update_status($status, $note = '')
    {
        $this->status = $status;
        $this->status_updates[] = $status;
        $this->saves++;
    }

    public function get_checkout_payment_url($on_checkout = false)
    {
        return 'https://shop.example/pay/42';
    }

    public function has_status($status)
    {
        return in_array($this->status, (array) $status, true);
    }

    public function is_paid()
    {
        return $this->has_status(['processing', 'completed']);
    }

    /** As WooCommerce's: pending or failed, with something to pay. */
    public function needs_payment()
    {
        return $this->has_status(['pending', 'failed']) && $this->get_total() > 0;
    }

    public function get_checkout_order_received_url()
    {
        return 'https://shop.example/thanks';
    }

    public function get_refunds()
    {
        return [];
    }

    public function get_cancel_order_url()
    {
        return 'https://shop.example/cancel';
    }

    public $notes = [];

    public function add_order_note($note)
    {
        $this->notes[] = $note;
    }

    public function get_edit_order_url()
    {
        return 'https://shop.example/edit';
    }

    public function get_taxable_location()
    {
        return ['country' => 'NO', 'state' => '', 'postcode' => '0150', 'city' => 'Oslo'];
    }

    public function get_items_tax_classes()
    {
        return [];
    }
}

/**
 * The unsaved order WC_Checkout::set_data_from_cart() fills for an order intent (TWO-26092): unsaved, so id 0,
 * and items and totals are whatever the checkout stub sets.
 */
class WC_Order extends StubOrder
{
    public $items = [];
    public $props = [];

    public function __call($name, $args)
    {
        if (strpos($name, 'set_') === 0) {
            $this->props[substr($name, 4)] = $args[0];
            return;
        }
        throw new BadMethodCallException($name);
    }

    public function get_items($type = 'line_item')
    {
        return $this->items[$type] ?? [];
    }

    public function get_taxes()
    {
        return $this->items['tax'] ?? [];
    }

    public function get_id()
    {
        return 0;
    }

    public function get_currency()
    {
        return $this->props['currency'] ?? '';
    }

    public function get_total()
    {
        return $this->props['total'] ?? 0.0;
    }

    public function get_total_tax()
    {
        return ($this->props['cart_tax'] ?? 0.0) + ($this->props['shipping_tax'] ?? 0.0);
    }
}

/**
 * A live cart for the intent builder: $contents holds what core's checkout would copy onto the order.
 * The default is a plain cart, one product at 100.00 net plus 25% VAT.
 */
class StubIntentCart
{
    public $contents;
    public $calculated = 0;
    /** The buyer's term in the session when the totals (and so the surcharge fee) were calculated. */
    public $term_at_totals;

    public function __construct(?array $contents = null)
    {
        $this->contents = $contents ?? [
            'line_item' => [new StubProductLineItem(['name' => 'Widget', 'line_total' => 100.0, 'line_subtotal' => 100.0, 'line_tax' => 25.0, 'taxes' => [1 => 25.0]])],
            'tax' => [new StubOrderTaxItem(1, 25.0)],
            'total' => 125.0,
            'cart_tax' => 25.0,
            'shipping_tax' => 0.0,
        ];
    }

    public function is_empty()
    {
        return false;
    }

    public function calculate_totals()
    {
        $this->calculated++;
        $this->term_at_totals = WC_Twoinc_Payment_Terms::held_term() ?: null;
    }
}

class WC_Checkout
{
    public function set_data_from_cart(&$order)
    {
        /** @var StubIntentCart $cart */
        $cart = WC()->cart;
        $contents = $cart->contents;
        if (!empty($contents['throws'])) {
            throw new Exception('the cart could not be copied onto the order');
        }
        foreach (['line_item', 'shipping', 'fee', 'tax'] as $type) {
            $order->items[$type] = $contents[$type] ?? [];
        }
        $order->set_total($contents['total']);
        $order->set_cart_tax($contents['cart_tax']);
        $order->set_shipping_tax($contents['shipping_tax']);
    }
}

function wp_json_encode($data, $options = 0, $depth = 512)
{
    return json_encode($data, $options, $depth);
}

function is_wp_error($thing)
{
    return $thing instanceof WP_Error;
}

class WP_Error
{
    private $code;

    private $message;

    public function __construct($code = '', $message = '')
    {
        $this->code = $code;
        $this->message = $message;
    }

    public function get_error_code()
    {
        return $this->code;
    }

    public function get_error_message()
    {
        return $this->message;
    }
}

// The transport itself. Every outbound call funnels through make_request(),
// so this is where a test sees the URL, method and headers actually sent —
// recorded in $GLOBALS['__twoinc_test_http_calls']. The canned reply comes
// from $GLOBALS['__twoinc_test_http_response'] when a test sets one.

function wp_remote_request($url, $args = [])
{
    $GLOBALS['__twoinc_test_http_calls'][] = ['url' => $url, 'args' => $args];
    return $GLOBALS['__twoinc_test_http_response']
        ?? ['response' => ['code' => 200], 'body' => '{}', 'headers' => []];
}

// wp_remote_* accessors over the ['response' => ['code' => …], 'body' => …,
// 'headers' => …] response-array shape the gateway's make_request returns.

function wp_remote_retrieve_response_code($response)
{
    if (is_wp_error($response) || !is_array($response)) {
        return '';
    }
    return $response['response']['code'] ?? '';
}

function wp_remote_retrieve_body($response)
{
    if (is_wp_error($response) || !is_array($response)) {
        return '';
    }
    return $response['body'] ?? '';
}

// Response headers come back as WP's case-insensitive dictionary, not an
// array, and the API log reads them through its getAll().

class StubHttpHeaders
{
    private $headers;

    public function __construct(array $headers)
    {
        $this->headers = $headers;
    }

    public function getAll(): array
    {
        return $this->headers;
    }
}

function wp_remote_retrieve_headers($response)
{
    if (is_wp_error($response) || !is_array($response)) {
        return new StubHttpHeaders([]);
    }
    return new StubHttpHeaders((array) ($response['headers'] ?? []));
}

function wp_remote_retrieve_header($response, $header)
{
    if (is_wp_error($response) || !is_array($response)) {
        return '';
    }
    foreach (($response['headers'] ?? []) as $name => $value) {
        if (strtolower($name) === strtolower($header)) {
            return $value;
        }
    }
    return '';
}

// ── Admin-ajax handler stubs (invoice download gate tests) ─────────

function absint($maybeint)
{
    return abs((int) $maybeint);
}

function sanitize_text_field($str)
{
    return is_string($str) ? trim(strip_tags($str)) : '';
}

function sanitize_key($key)
{
    return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key));
}

// Mirrors WP's stripslashes_deep: the settings POST carries an array of rows.
function wp_unslash($value)
{
    if (is_array($value)) {
        return array_map('wp_unslash', $value);
    }
    return is_string($value) ? stripslashes($value) : $value;
}

function check_admin_referer($action = -1, $query_arg = '_wpnonce')
{
    // Record the action so tests can assert the token is scoped to the
    // resource it authorizes.
    $GLOBALS['__twoinc_test_referer_actions'][] = $action;
    return 1;
}

// Capability set via $GLOBALS['__twoinc_test_caps']. A meta-capability check
// against an object id resolves against $GLOBALS['__twoinc_test_object_caps']
// as "capability:object_id", distinguishing blanket vs per-object grants.
function current_user_can($capability, ...$args)
{
    if ($args !== []) {
        return in_array($capability . ':' . $args[0], $GLOBALS['__twoinc_test_object_caps'] ?? [], true);
    }
    return in_array($capability, $GLOBALS['__twoinc_test_caps'] ?? [], true);
}

function get_current_user_id()
{
    return $GLOBALS['__twoinc_test_user_id'] ?? 1;
}

// ── Transients (invoice-download one-shot notice) ───────────────────

function set_transient($key, $value, $expiration = 0)
{
    $GLOBALS['__twoinc_test_transients'][$key] = $value;
    $GLOBALS['__twoinc_test_transient_ttls'][$key] = $expiration;
    return true;
}

function get_transient($key)
{
    return $GLOBALS['__twoinc_test_transients'][$key] ?? false;
}

// Defaults to true: most tests exercising checkout-hooked methods do so
// AS IF on the checkout page, and only a test specifically about the
// is_checkout() guard needs to override it.
function is_checkout()
{
    return $GLOBALS['__twoinc_test_is_checkout'] ?? true;
}

function is_singular($post_types = '')
{
    return $GLOBALS['__twoinc_test_is_singular'] ?? false;
}

function wc_get_checkout_url()
{
    return $GLOBALS['__twoinc_test_checkout_url'] ?? 'https://shop.example/checkout/';
}

/**
 * The product the buy button (TWO-25800) asks about. A spec sets
 * $GLOBALS['__twoinc_test_product'] to a StubProduct, or leaves it unset for
 * "no product here", which is what a hook fired outside a product page sees.
 */
function wc_get_product($product = null)
{
    if ($product !== null && isset($GLOBALS['__twoinc_test_products'][$product])) {
        return $GLOBALS['__twoinc_test_products'][$product];
    }

    return $GLOBALS['__twoinc_test_product'] ?? null;
}


/**
 * What the script API was asked to emit. A typed recorder rather than a
 * $GLOBALS array: phpstan rejects `??` and `unset` on $GLOBALS offsets, and a
 * spec should not have to dodge that to read its own fixture.
 */
class StubScripts
{
    /** @var array<string, list<string>> inline code by handle */
    public static $inline = [];

    /** @var list<string> */
    public static $enqueued = [];

    public static function reset(): void
    {
        self::$inline = [];
        self::$enqueued = [];
    }

    /** @return list<string> */
    public static function inlineFor(string $handle): array
    {
        return array_key_exists($handle, self::$inline) ? self::$inline[$handle] : [];
    }

    public static function handles(): int
    {
        return count(self::$inline);
    }
}

function wp_register_script($handle, $src = '', $deps = [], $ver = false, $args = [])
{
    if (!array_key_exists($handle, StubScripts::$inline)) {
        StubScripts::$inline[$handle] = [];
    }
    return true;
}

function wp_enqueue_script($handle, $src = '', $deps = [], $ver = false, $args = [])
{
    StubScripts::$enqueued[] = $handle;
    return true;
}

function wp_add_inline_script($handle, $data, $position = 'after')
{
    StubScripts::$inline[$handle][] = $data;
    return true;
}

/** The product lookups the line builder makes for a product it was given (TWO-24877). */
function wp_get_post_terms($post_id, $taxonomy = 'post_tag', $args = [])
{
    return [];
}

function get_the_post_thumbnail_url($post = null, $size = 'post-thumbnail')
{
    return false;
}

class StubProduct
{
    private $purchasable;
    private $in_stock;
    private $type;
    private $id;

    public function __construct($purchasable = true, $in_stock = true, $type = 'simple', $id = 4242)
    {
        $this->purchasable = $purchasable;
        $this->in_stock = $in_stock;
        $this->type = $type;
        $this->id = $id;
    }

    public function is_purchasable()
    {
        return $this->purchasable;
    }

    public function is_in_stock()
    {
        return $this->in_stock;
    }

    public function get_type()
    {
        return $this->type;
    }

    public function get_id()
    {
        return $this->id;
    }

    public function get_permalink()
    {
        return 'https://shop.example/product/thing/';
    }

    /** Grouped parents hold their children here; every other type has none. */
    public function get_children()
    {
        return $GLOBALS['__twoinc_test_children'] ?? [];
    }
}

function has_block($block_name, $post = null)
{
    return in_array($block_name, $GLOBALS['__twoinc_test_page_blocks'] ?? [], true);
}

function wc_clear_notices()
{
    $GLOBALS['__twoinc_test_notices'] = [];
}

function delete_transient($key)
{
    unset($GLOBALS['__twoinc_test_transients'][$key]);
    return true;
}

// wp_safe_redirect must halt the handler (it is followed by exit, which
// would kill the test runner): surface it as an exception the test catches.
function wp_safe_redirect($location, $status = 302)
{
    throw new RuntimeException('redirect:' . $location);
}

function esc_url_raw($url, $protocols = null)
{
    return $url;
}

function esc_url($url, $protocols = null)
{
    return $url;
}

function admin_url($path = '')
{
    return 'https://shop.example/wp-admin/' . ltrim($path, '/');
}

// One argument means "the current request", as in WordPress.
/**
 * Core accepts BOTH signatures: add_query_arg(array $args, $url) and
 * add_query_arg($key, $value, $url). The stub used to model only the first,
 * so production code written against the second threw here and nowhere else.
 */
function add_query_arg($args, $url = null, $maybe_url = null)
{
    if (!is_array($args)) {
        $args = [$args => $url];
        $url = $maybe_url;
    }

    if ($url === null) {
        $url = $_SERVER['REQUEST_URI'] ?? '';
    }

    return $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query($args);
}

function remove_query_arg($keys, $url = null)
{
    if ($url === null) {
        $url = $_SERVER['REQUEST_URI'] ?? '';
    }
    list($path, $query) = array_pad(explode('?', $url, 2), 2, '');
    parse_str($query, $params);
    foreach ((array) $keys as $key) {
        unset($params[$key]);
    }
    return $params ? $path . '?' . http_build_query($params) : $path;
}

function wp_nonce_url($actionurl, $action = -1, $name = '_wpnonce')
{
    // Record the action so tests can assert mint-side scoping matches the
    // verify-side check_admin_referer action.
    $GLOBALS['__twoinc_test_token_url_actions'][] = $action;
    return add_query_arg([$name => 'testtoken'], $actionurl);
}

// wp_die must halt the handler: surface it as an exception the test catches.
function status_header($code)
{
}

function wp_die($message = '', $title = '', $args = [])
{
    throw new RuntimeException(is_string($message) ? $message : 'wp_die');
}

function wc_get_order($order_id)
{
    return $GLOBALS['__twoinc_test_wc_orders'][$order_id] ?? false;
}

/** Records the query arguments; answers each call in turn from $GLOBALS['__twoinc_test_wc_get_orders'] (lists of ids). */
function wc_get_orders($args)
{
    $GLOBALS['__twoinc_test_wc_get_orders_args'][] = $args;
    $GLOBALS['__twoinc_test_wc_get_orders'] = $GLOBALS['__twoinc_test_wc_get_orders'] ?? [];
    return array_shift($GLOBALS['__twoinc_test_wc_get_orders']) ?? [];
}

function clean_post_cache($post)
{
}

function wc_get_cart_url()
{
    return 'https://shop.example/cart';
}

function is_cart()
{
    return $GLOBALS['__twoinc_test_is_cart'] ?? false;
}

/** Prints, or returns with $return, the notice as `<notice type>: <message>`. */
function wc_print_notice($message, $notice_type = 'success', $data = [], $return = false)
{
    $html = $notice_type . ': ' . $message;
    if ($return) {
        return $html;
    }
    echo $html;
}

/** Records the orders whose held stock is released, in $GLOBALS['__twoinc_test_stock_released']. */
function wc_release_stock_for_order($order)
{
    $GLOBALS['__twoinc_test_stock_released'][] = $order->get_id();
}

/**
 * The MySQL named locks the pending-order resolver takes (TWO-26300): GET_LOCK answers 1 unless the name is in
 * $held, and every query is recorded.
 */
class StubWpdb
{
    public $dbname = 'wordpress';
    public $prefix = 'wp_';
    public $queries = [];
    public $held = [];

    public function prepare($query, ...$args)
    {
        return vsprintf(str_replace(['%s', '%d'], ["'%s'", '%d'], $query), $args);
    }

    public function get_var($query)
    {
        $this->queries[] = $query;
        if ($this->option_rows_sql($query, $result)) {
            return $result;
        }
        foreach ($this->held as $name) {
            if (strpos($query, "GET_LOCK('$name'") !== false) {
                return '0';
            }
        }
        return '1';
    }

    public function query($query)
    {
        $this->queries[] = $query;
        return $this->option_rows_sql($query, $result) ? $result : 1;
    }

    public $options = 'wp_options';

    public function esc_like($text)
    {
        return addcslashes($text, '_%\\');
    }

    /**
     * The order intent verdict rows' SQL (WC_Twoinc_Intent_Verdicts) against the stubbed options: a row read,
     * an upsert, and a delete by name prefix, optionally only of rows whose "<expiry>|" lead is due.
     * Answers whether it handled the query.
     */
    private function option_rows_sql(string $query, &$result): bool
    {
        $options = &$GLOBALS['__twoinc_test_options'];
        if (preg_match("/^SELECT option_value FROM wp_options WHERE option_name = '([^']*)' LIMIT 1$/", $query, $m)) {
            $result = $options[$m[1]] ?? null;
        } elseif (preg_match("/^INSERT INTO wp_options \(option_name, option_value, autoload\) VALUES \('([^']*)', '([^']*)', 'no'\) ON DUPLICATE KEY UPDATE option_value = VALUES\(option_value\)$/", $query, $m)) {
            $options[$m[1]] = $m[2];
            $result = 1;
        } elseif (preg_match("/^DELETE FROM wp_options WHERE option_name LIKE '([^']*)%'(?: AND CAST\(SUBSTRING_INDEX\(option_value, '\|', 1\) AS UNSIGNED\) <= (\d+))?$/", $query, $m)) {
            $result = 0;
            foreach (array_keys($options ?? []) as $name) {
                $due = !isset($m[2]) || (int) explode('|', (string) $options[$name], 2)[0] <= (int) $m[2];
                if (strpos((string) $name, stripcslashes($m[1])) === 0 && $due) {
                    unset($options[$name]);
                    $result++;
                }
            }
        } else {
            return false;
        }
        return true;
    }
}

$GLOBALS['wpdb'] = new StubWpdb();

// A minimal but representative status list — enough for the fulfilment-
// trigger multiselect options builder (TWO-25386) to run during
// init_form_fields() without a full WC install.
function wc_get_order_statuses()
{
    return [
        'wc-pending'    => 'Pending payment',
        'wc-processing' => 'Processing',
        'wc-on-hold'    => 'On hold',
        'wc-completed'  => 'Completed',
        'wc-cancelled'  => 'Cancelled',
        'wc-refunded'   => 'Refunded',
        'wc-failed'     => 'Failed',
    ];
}

// ── wc-ajax handler stubs (sole-trader availability / token minting) ─
// The real wp_send_json_* die; these record the outcome instead, which is
// enough because every handler returns immediately after calling them.
// $GLOBALS['__twoinc_test_ajax_referer_ok'] drives the token branch and
// $GLOBALS['__twoinc_test_ajax_json'] holds the last response.

function check_ajax_referer($action = -1, $query_arg = false, $stop = true)
{
    $GLOBALS['__twoinc_test_ajax_referer_actions'][] = $action;
    return $GLOBALS['__twoinc_test_ajax_referer_ok'] ?? true;
}

function wp_send_json_success($data = null, $status_code = null, $flags = 0)
{
    $GLOBALS['__twoinc_test_ajax_json'] = ['success' => true, 'data' => $data];
}

function wp_send_json_error($data = null, $status_code = null, $flags = 0)
{
    $GLOBALS['__twoinc_test_ajax_json'] = ['success' => false, 'data' => $data, 'status' => $status_code];
}

// The API proxies relay the upstream body and status verbatim rather than
// wrapping them in the {success, data} envelope, so their outcome is recorded
// under its own keys.

function wp_send_json($data, $status_code = null, $flags = 0)
{
    $GLOBALS['__twoinc_test_ajax_json'] = ['relayed' => $data, 'status' => $status_code];
}

// The settings-page notice surface the API-key save writes to.

class WC_Admin_Settings
{
    public static function add_message($text)
    {
        $GLOBALS['__twoinc_test_admin_messages'][] = $text;
    }

    public static function add_error($text)
    {
        $GLOBALS['__twoinc_test_admin_errors'][] = $text;
    }
}

class WC_AJAX
{
    public static function get_endpoint($request)
    {
        return 'https://shop.example.test/?wc-ajax=' . $request;
    }
}

// ── Action Scheduler stubs (FX recurring refresh, TWO-25104) ────────
// Minimal: enough to exercise WC_Twoinc_FX::maybe_schedule_refresh's
// has-scheduled-action guard and the $unique argument it passes, without
// a real Action Scheduler install. Calls recorded in
// $GLOBALS['__twoinc_test_as_schedule_calls'] for assertions.

function as_has_scheduled_action($hook, $args = null, $group = '')
{
    return !empty($GLOBALS['__twoinc_test_as_scheduled'][$hook]);
}

function as_schedule_recurring_action($timestamp, $interval, $hook, $args = [], $group = '', $unique = false)
{
    $GLOBALS['__twoinc_test_as_schedule_calls'][] = [
        'hook' => $hook,
        'unique' => $unique,
        'timestamp' => $timestamp,
        'interval' => $interval,
    ];
    $GLOBALS['__twoinc_test_as_scheduled'][$hook] = true;
    return 1;
}

function as_enqueue_async_action($hook, $args = [], $group = '', $unique = false)
{
    $GLOBALS['__twoinc_test_as_schedule_calls'][] = ['hook' => $hook, 'unique' => $unique, 'async' => true];
    $GLOBALS['__twoinc_test_as_scheduled'][$hook] = true;
    return 1;
}

function as_unschedule_all_actions($hook, $args = [], $group = '')
{
    unset($GLOBALS['__twoinc_test_as_scheduled'][$hook]);
    return true;
}

// WP-Cron: $GLOBALS['__twoinc_test_cron'] holds hook => ['timestamp', 'recurrence'].

function wp_next_scheduled($hook, $args = [])
{
    return isset($GLOBALS['__twoinc_test_cron'][$hook])
        ? $GLOBALS['__twoinc_test_cron'][$hook]['timestamp']
        : false;
}

function wp_schedule_event($timestamp, $recurrence, $hook, $args = [], $wp_error = false)
{
    $GLOBALS['__twoinc_test_cron'][$hook] = ['timestamp' => $timestamp, 'recurrence' => $recurrence];
    return true;
}

function wp_clear_scheduled_hook($hook, $args = [], $wp_error = false)
{
    unset($GLOBALS['__twoinc_test_cron'][$hook]);
    return 1;
}

function wp_timezone()
{
    return new DateTimeZone($GLOBALS['__twoinc_test_timezone'] ?? 'UTC');
}

function wp_date($format, $timestamp = null, $timezone = null)
{
    return (new DateTimeImmutable('@' . ($timestamp ?? time())))
        ->setTimezone($timezone ?? wp_timezone())
        ->format($format);
}

// The real one lives in tillit-payment-gateway.php, which the suite does
// not load (it bootstraps WordPress hooks on include). Tests that care
// override $GLOBALS['__twoinc_test_plugin_version'].
function get_twoinc_plugin_version()
{
    return isset($GLOBALS['__twoinc_test_plugin_version'])
        ? $GLOBALS['__twoinc_test_plugin_version']
        : '2.23.9';
}

// The real one lives in tillit-payment-gateway.php (not loaded, see above);
// this mirrors its filemtime-with-fallback logic exactly so the asset-cache
// -busting tests exercise the real behaviour against the real files on disk.
function twoinc_get_asset_version($relative_path)
{
    $path = WC_TWOINC_PLUGIN_PATH . ltrim($relative_path, '/');
    $mtime = file_exists($path) ? @filemtime($path) : false;

    return $mtime !== false ? (string) $mtime : get_twoinc_plugin_version();
}

// Read by admin_options() for the provenance footer. Only 'version' is asked
// for; anything else returns '' rather than guessing at WordPress semantics.
function get_bloginfo($show = '', $filter = 'raw')
{
    return $show === 'version' ? '6.8' : '';
}

/**
 * Core's template locator, reduced to what the about-control fallback asks of
 * it: the path checkout would load once every override filter has run. The
 * starting point is core's own copy unless a test names a theme's.
 */
function wc_locate_template($template_name, $template_path = '', $default_path = '')
{
    $located = $GLOBALS['__twoinc_test_located_template']
        ?? dirname(WC_PLUGIN_FILE) . '/templates/' . $template_name;

    return apply_filters('woocommerce_locate_template', $located, $template_name, $template_path);
}

require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Brand.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Helper.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_FX.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Rate_Limiter.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Intent_Verdicts.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Buyer_State.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Surcharge_Method_Exception.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Order_Postprocessing_Exception.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Shop_Match_Exception.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Stored_Term.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Tax_Code_Section.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Payment_Terms.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Sole_Trader.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Postcode_Format.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Api_Proxy.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Checkout.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Storefront_Gate.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Product_Promo.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Product_Button.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc.php';
require WC_TWOINC_PLUGIN_PATH . 'class/WC_Twoinc_Pending_Recovery.php';

// Snapshotted before any spec resets the hook registry: loading
// WC_Twoinc_Checkout is what registers the cart-ending hooks, and that is the
// registration CaptureMemorySpec fires.
$GLOBALS['__twoinc_test_filters_at_load'] = $GLOBALS['__twoinc_test_filters'];
