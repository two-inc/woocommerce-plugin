<?php

/**
 * Plugin Name: Two - BNPL for businesses
 * Plugin URI: https://two.inc
 * Description: Integration between WooCommerce and Two
 * Version: 4.2.0
 * Author: Two
 * Author URI: https://two.inc
 * Text Domain: twoinc-payment-gateway
 * Domain Path: /languages/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires Plugins: woocommerce
 * WC requires at least: 7.6
 */

// Make sure WooCommerce is active
// commented out because this will not work in multisites wordpress
// if (!in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) return;
$activeplugins =  apply_filters('active_plugins', get_option('active_plugins'));
$activesiteplugins = apply_filters('active_sitewide_plugins', get_site_option('active_sitewide_plugins'));
if ($activesiteplugins) {
    $activeplugins = array_merge($activeplugins, array_keys($activesiteplugins));
}
if (!in_array('woocommerce/woocommerce.php', $activeplugins)) {
    return;
}


define('WC_TWOINC_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WC_TWOINC_PLUGIN_PATH', plugin_dir_path(__FILE__));

add_filter('woocommerce_payment_gateways', 'wc_twoinc_add_to_gateways');
add_action('plugins_loaded', 'load_twoinc_classes');
add_action('before_woocommerce_init', 'twoinc_declare_feature_compatibility');

/**
 * Tell WooCommerce the plugin works with High-Performance Order Storage
 * and with the cart and checkout blocks, so its admin does not list it as
 * incompatible (TWO-26205).
 */
function twoinc_declare_feature_compatibility()
{
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
}

// Must be registered from the MAIN plugin file: register_deactivation_hook()
// keys the hook by this file's plugin basename. The old registration inside
// class/WC_Twoinc.php built the hook name from its own __FILE__, so it never
// fired and the "clear options on deactivation" setting was dead (TWO-25028).
register_deactivation_hook(__FILE__, 'twoinc_on_deactivate_plugin');

function twoinc_on_deactivate_plugin()
{
    // Deactivation runs after plugins_loaded, so load_twoinc_classes() has
    // already required the gateway class whenever WooCommerce is active.
    // If WooCommerce is inactive this file returns before registering the
    // hook at all, so cleanup only happens while WooCommerce is active.
    if (class_exists('WC_Twoinc')) {
        WC_Twoinc::get_instance()->on_deactivate_plugin();
    }
}

if (is_admin() && !defined('DOING_AJAX')) {
    add_filter("plugin_action_links_" . plugin_basename(__FILE__), 'twoinc_settings_link');
    add_filter('all_plugins', 'twoinc_rebrand_plugin_row');
    add_filter('plugins_api_result', 'twoinc_rebrand_dependency_api_name', 10, 3);
}

if (!is_admin() && !defined('DOING_AJAX')) {
    add_action('wp_enqueue_scripts', 'wc_twoinc_enqueue_styles');
    add_action('wp_enqueue_scripts', 'wc_twoinc_enqueue_scripts');
}


function load_twoinc_classes()
{
    init_twoinc_translation();

    add_action('wp_ajax_twoinc_verify_api_key', 'twoinc_ajax_verify_api_key');
    add_action('wp_ajax_twoinc_refresh_merchant_record', ['WC_Twoinc', 'ajax_refresh_merchant_record']);
    add_action('wp_ajax_twoinc_term_fees', 'twoinc_ajax_term_fees');

    require_once __DIR__ . '/class/WC_Twoinc_Brand.php';
    require_once __DIR__ . '/class/WC_Twoinc_Helper.php';
    require_once __DIR__ . '/class/WC_Twoinc_FX.php';
    require_once __DIR__ . '/class/WC_Twoinc_Rate_Limiter.php';
    require_once __DIR__ . '/class/WC_Twoinc_Intent_Verdicts.php';
    require_once __DIR__ . '/class/WC_Twoinc_Buyer_State.php';
    require_once __DIR__ . '/class/WC_Twoinc_Surcharge_Method_Exception.php';
    require_once __DIR__ . '/class/WC_Twoinc_Order_Postprocessing_Exception.php';
    require_once __DIR__ . '/class/WC_Twoinc_Shop_Match_Exception.php';
    require_once __DIR__ . '/class/WC_Twoinc_Stored_Term.php';
    require_once __DIR__ . '/class/WC_Twoinc_Tax_Code_Section.php';
    require_once __DIR__ . '/class/WC_Twoinc_Payment_Terms.php';
    require_once __DIR__ . '/class/WC_Twoinc_Sole_Trader.php';
    require_once __DIR__ . '/class/WC_Twoinc_Postcode_Format.php';
    require_once __DIR__ . '/class/WC_Twoinc_Api_Proxy.php';
    require_once __DIR__ . '/class/WC_Twoinc_Checkout.php';
    require_once __DIR__ . '/class/WC_Twoinc_Storefront_Gate.php';
    require_once __DIR__ . '/class/WC_Twoinc_Product_Promo.php';
    require_once __DIR__ . '/class/WC_Twoinc_Product_Button.php';
    // TWO-25799 and TWO-25800: both opt-in, so the hooks are registered but
    // neither renders anything until the merchant switches that one on.
    WC_Twoinc_Product_Promo::init();
    WC_Twoinc_Product_Button::init();
    require_once __DIR__ . '/class/WC_Twoinc.php';
    require_once __DIR__ . '/class/WC_Twoinc_Pending_Recovery.php';

    // The option name is resolved inside the callback: reading the brand here would cache it
    // before an overlay loading at this same priority has registered its own.
    add_filter('pre_update_option', ['WC_Twoinc', 'keep_stored_custom_payment_term'], 10, 3);
    add_filter('woocommerce_locate_template', ['WC_Twoinc', 'locate_payment_method_template'], 10, 2);
    // The default order postprocessing handler (TWO-26275): runs the shop-match checks unless a merchant handler
    // is registered on the hook, and then stands down. Last, so it sees the payload every other callback returned.
    add_filter(
        WC_Twoinc_Helper::ORDER_POSTPROCESSING_HOOK,
        ['WC_Twoinc_Helper', 'default_order_postprocessing'],
        PHP_INT_MAX,
        2
    );

    // Checkout AJAX endpoints (term-fee chips, term selection, sole-trader
    // availability/tokens). Registered here at plugins_loaded — NOT in the
    // gateway constructor — because a wc-ajax request is dispatched at
    // template_redirect priority 0, before WooCommerce instantiates the
    // payment gateways on demand. The constructor only runs on pages that
    // load the gateway (e.g. checkout), so handlers registered there are
    // absent on the standalone wc-ajax request and the action fires with no
    // listener (empty 200). The handlers are static and lazily fetch the
    // gateway via WC_Twoinc::get_instance(), so no instance is needed here.
    //
    // The surcharge cart fee is registered here for the same reason: on an
    // update_order_review recalc, calculate_totals() (which fires
    // woocommerce_cart_calculate_fees) can run before WooCommerce constructs
    // the gateway, so a constructor-registered hook is missed and the fee
    // never lands on the order total. apply_cart_fee is static and self-gates
    // (enabled + chosen-payment-method + selected-term), so registering it on
    // every request is safe.
    add_action('woocommerce_cart_calculate_fees', ['WC_Twoinc_Payment_Terms', 'apply_cart_fee']);
    // Marks the order item made from that fee, so it is sent as BUYER_FEE (TWO-26340).
    add_action('woocommerce_checkout_create_order_fee_item', ['WC_Twoinc_Payment_Terms', 'mark_buyer_fee_item'], 10, 3);

    // FX rate cache (TWO-25104): a recurring 6h Action Scheduler refresh
    // keeps the spot table warm so checkout conversions (min-order gates,
    // fixed-surcharge amounts) are served from cache. Both registrations
    // are deferred to init, in one closure, rather than resolved here at
    // plugins_loaded: WC_Twoinc_FX::refresh_hook() reads the brand prefix
    // on first call, which PERMANENTLY caches WC_Twoinc_Brand's config
    // (see its class header — an overlay's twoinc_brand_file filter must
    // be registered by plugins_loaded at default priority). Calling it
    // here, at plugins_loaded priority 10, would move that first read
    // earlier than the gateway construction it used to happen at,
    // narrowing the window a compliant same-priority overlay has to
    // register first. Action Scheduler's data stores are also not ready
    // at plugins_loaded, independent of the brand-timing concern.
    add_action('init', static function () {
        add_action(WC_Twoinc_FX::refresh_hook(), ['WC_Twoinc_FX', 'run_scheduled_refresh']);
        WC_Twoinc_FX::maybe_schedule_refresh();
    });

    // Deferred to init like the FX refresh above: WP-Cron's schedule store is not ready at plugins_loaded.
    add_action('init', static function () {
        add_action(WC_Twoinc::merchant_record_refresh_hook(), ['WC_Twoinc', 'run_scheduled_merchant_record_refresh']);
        WC_Twoinc::schedule_merchant_record_refresh();
    });

    // Orders the buyer verified but never returned from (TWO-26300): a check every 15 minutes, an order action
    // and a check before WooCommerce's unpaid-order time limit cancels one. Deferred to init like the FX refresh.
    add_action('init', static function () {
        add_action(WC_Twoinc_Pending_Recovery::hook(), ['WC_Twoinc_Pending_Recovery', 'run_scheduled_check']);
        add_action('woocommerce_order_action_' . WC_Twoinc_Pending_Recovery::order_action_key(), ['WC_Twoinc_Pending_Recovery', 'handle_order_action']);
        WC_Twoinc_Pending_Recovery::maybe_schedule();
    });
    add_filter('woocommerce_order_actions', ['WC_Twoinc_Pending_Recovery', 'add_order_action'], 10, 2);
    add_filter('woocommerce_cancel_unpaid_order', ['WC_Twoinc_Pending_Recovery', 'filter_cancel_unpaid'], WC_Twoinc_Pending_Recovery::UNPAID_FILTER_PRIORITY, 2);
    add_action('wc_ajax_two_term_fees', ['WC_Twoinc_Payment_Terms', 'ajax_term_fees']);
    add_action('wc_ajax_two_select_term', ['WC_Twoinc_Payment_Terms', 'ajax_select_term']);
    // The blocks checkout prices its order before payment_data reaches the gateway (TWO-27633).
    add_filter('rest_request_before_callbacks', ['WC_Twoinc_Payment_Terms', 'hold_store_api_checkout_term'], 10, 3);
    add_action('wc_ajax_two_sole_trader_availability', ['WC_Twoinc_Sole_Trader', 'ajax_availability']);
    add_action('wc_ajax_two_sole_trader_tokens', ['WC_Twoinc_Sole_Trader', 'ajax_tokens']);

    // Proxies for the checkout calls the browser used to make against the API
    // host itself, so the merchant's custom headers can be sent server-side.
    add_action('wc_ajax_two_company_search', ['WC_Twoinc_Api_Proxy', 'ajax_company_search']);
    add_action('wc_ajax_two_company_by_id', ['WC_Twoinc_Api_Proxy', 'ajax_company_by_id']);
    add_action('wc_ajax_two_order_intent', ['WC_Twoinc_Api_Proxy', 'ajax_order_intent']);
    // The intent's verdicts, the term and the company pick follow a guest who logs in or creates an
    // account at checkout, and expire with WooCommerce's sessions (TWO-27353, TWO-27633). The term and
    // the company pick end with the session at logout, as they did when the session held them.
    add_action('woocommerce_guest_session_to_user_id', ['WC_Twoinc', 'carry_guest_state'], 10, 2);
    add_action('woocommerce_created_customer', ['WC_Twoinc', 'carry_session_guest_state_to']);
    add_action('wp_login', ['WC_Twoinc', 'carry_session_guest_state_to'], 10, 2);
    add_action('wp_logout', ['WC_Twoinc_Buyer_State', 'forget_user']);
    add_action('woocommerce_cleanup_sessions', ['WC_Twoinc_Intent_Verdicts', 'delete_expired']);
    add_action('wc_ajax_two_payment_terms', ['WC_Twoinc_Api_Proxy', 'ajax_payment_terms']);
    add_action('wc_ajax_two_supported_countries', ['WC_Twoinc_Api_Proxy', 'ajax_supported_countries']);

    // Records the company the buyer captured against the cart this session holds.
    add_action('wc_ajax_two_remember_company', ['WC_Twoinc_Checkout', 'ajax_remember_company']);

    // WooCommerce 7.6's Checkout block reads its company row from its own
    // attribute, which defaults to hidden (TWO-27186). Registered here, not in
    // the gateway constructor: a block theme renders the page content before
    // anything has built the gateway, so the handler looks it up lazily.
    add_filter('render_block_data', ['WC_Twoinc_Checkout', 'reveal_blocks_company_attribute']);

    // The Checkout block posts back the HTML-escaped company the Store API
    // sent it, so a Two order would save "A &amp; B" (TWO-27368). Runs after
    // WooCommerce writes the addresses and before it saves the order.
    add_action('woocommerce_store_api_checkout_update_order_from_request', ['WC_Twoinc_Checkout', 'decode_store_api_company']);

    // A Blocks checkout builds its payment list from its own registry and
    // never reads woocommerce_payment_gateways.
    add_action('woocommerce_blocks_payment_method_type_registration', static function ($registry) {
        require_once __DIR__ . '/class/WC_Twoinc_Blocks_Support.php';
        if (class_exists('WC_Twoinc_Blocks_Support')) {
            $registry->register(new WC_Twoinc_Blocks_Support());
        }
    });

    // The buyer surcharge is a cart fee conditional on this gateway being the
    // chosen method, which a Blocks checkout otherwise names only at submit —
    // too late for the order summary. The fee itself stays in apply_cart_fee.
    add_action('woocommerce_blocks_loaded', static function () {
        if (!function_exists('woocommerce_store_api_register_update_callback')) {
            return;
        }
        woocommerce_store_api_register_update_callback([
            'namespace' => 'twoinc-payment-gateway',
            'callback'  => ['WC_Twoinc', 'set_blocks_chosen_method'],
        ]);
    });

    // Admin invoice / credit-note PDF download from the order edit screen:
    // streams the PDF, or redirects back with a notice after the
    // ORDER_NOT_FULFILLED state check (TWO-25041). A static handler
    // registered here at plugins_loaded like the wc-ajax endpoints above,
    // since an admin-ajax request does not construct the payment gateway.
    add_action('wp_ajax_twoinc_download_invoice', ['WC_Twoinc', 'ajax_download_invoice']);

    // The one-shot notice that handler parks must also be registered here,
    // not in the gateway constructor: on the order edit screen WooCommerce
    // constructs the gateway lazily during the order-data metabox render,
    // AFTER admin_notices has already fired — a constructor registration is
    // silently too late and the "invoice not ready yet" notice never
    // renders, so the button click looks like a no-op (TWO-25041 follow-up).
    add_action('admin_notices', ['WC_Twoinc', 'render_invoice_download_notice']);

    // One-time pointer at the Diagnostics rate-limiting settings. Deferred to
    // admin_init: these read the brand prefix, which permanently caches
    // WC_Twoinc_Brand's config, and an overlay may still be registering its
    // twoinc_brand_file filter at this plugins_loaded priority.
    add_action('admin_init', ['WC_Twoinc_Rate_Limiter', 'handle_upgrade_notice_click']);
    add_action('admin_init', ['WC_Twoinc_Rate_Limiter', 'maybe_raise_upgrade_notice']);
    add_action('admin_notices', ['WC_Twoinc_Rate_Limiter', 'render_upgrade_notice']);

    // The 0% rates behind the tax code rows are memoised per request (TWO-26153); a rate change in that request
    // must be seen.
    foreach (['woocommerce_tax_rate_added', 'woocommerce_tax_rate_updated', 'woocommerce_tax_rate_deleted'] as $tax_rate_action) {
        add_action($tax_rate_action, ['WC_Twoinc', 'reset_zero_tax_rates_memo'], 10, 0);
    }

    // Confirm order after returning from Two's hosted checkout page, DO NOT CHANGE HOOKS
    add_action('template_redirect', 'WC_Twoinc::process_confirmation_header_redirect');
    // A buyer Two did not approve comes back here to choose another payment method (TWO-27388).
    add_action('template_redirect', 'WC_Twoinc::process_decline_return_redirect');
    // Its message is shown on the page the buyer lands on and nowhere else, on classic and block pages alike.
    add_action('template_redirect', 'WC_Twoinc::arm_decline_notice', 30);
    foreach (['woocommerce_before_checkout_form', 'before_woocommerce_pay', 'woocommerce_before_cart', 'woocommerce_cart_is_empty'] as $decline_notice_hook) {
        add_action($decline_notice_hook, 'WC_Twoinc::print_decline_notice', 1, 0);
    }
    add_filter('render_block_woocommerce/cart', 'WC_Twoinc::prepend_decline_notice');
    add_filter('render_block_woocommerce/checkout', 'WC_Twoinc::prepend_decline_notice');
    // add_action('template_redirect', 'WC_Twoinc::before_process_confirmation');
    // add_action('get_header', 'WC_Twoinc::process_confirmation_header_redirect');
    // add_action('init', 'WC_Twoinc::process_confirmation_js_redirect'); // some theme does not call get_header()

    add_action('show_user_profile', 'WC_Twoinc::display_user_meta_edit', 10, 1);
    add_action('edit_user_profile', 'WC_Twoinc::display_user_meta_edit', 10, 1);
    add_action('personal_options_update', 'WC_Twoinc::save_user_meta', 10, 1);
    add_action('edit_user_profile_update', 'WC_Twoinc::save_user_meta', 10, 1);

    // Status changes reach Two through this one hook, which WooCommerce fires once per saved
    // transition; woocommerce_order_edit_status would send a manual change a second time (TWO-26291).
    add_action('woocommerce_order_status_changed', 'WC_Twoinc::on_order_status_changed', 10, 3);

    // Admin order-form save, on both the legacy and the HPOS order screen.
    // Priority 45: after WC_Meta_Box_Order_Data::save (40) has saved the
    // addresses. Registered here, not in the gateway constructor, which only
    // runs partway through that save (TWO-26175).
    add_action('woocommerce_process_shop_order_meta', 'WC_Twoinc::on_admin_order_save', 45, 1);

    // Priority 20: after WooCommerce's own handler (10) has changed the statuses.
    add_filter('handle_bulk_actions-edit-shop_order', 'WC_Twoinc::on_order_bulk_edit_action', 20, 3);
    add_action('admin_notices', 'WC_Twoinc::on_order_bulk_edit_notices');
}

function init_twoinc_translation()
{
    $plugin_rel_path = basename(dirname(__FILE__)) . '/languages/';
    load_plugin_textdomain('twoinc-payment-gateway', false, $plugin_rel_path);
}

function wc_twoinc_add_to_gateways($gateways)
{
    $gateways[] = 'WC_Twoinc';
    return $gateways;
}

function wc_twoinc_enqueue_styles()
{
    wp_enqueue_style('twoinc-payment-gateway-css', WC_TWOINC_PLUGIN_URL . '/assets/css/twoinc.css', false, twoinc_get_asset_version('assets/css/twoinc.css'));

    // The Checkout block's stylesheet sits on top of the one above, so it is
    // enqueued here, after it, where its dependency is always registered
    // (TWO-27181). WooCommerce asks the Blocks integration for its handles
    // during init on every request, admin included, where this never runs.
    if (class_exists('WC_Twoinc_Blocks_Support')) {
        $blocks_style = 'assets/css/blocks-checkout.css';
        wp_enqueue_style(
            'twoinc-blocks-checkout',
            WC_TWOINC_PLUGIN_URL . $blocks_style,
            ['twoinc-payment-gateway-css'],
            twoinc_get_asset_version($blocks_style)
        );
    }
}

function wc_twoinc_enqueue_scripts()
{
    // A dependency, not just an earlier enqueue, so `window.TwoCompanySearchPanel`
    // is guaranteed to exist before twoinc.js runs.
    $panel = 'assets/js/company-search-panel.js';
    $frontend = 'assets/js/twoinc.js';
    wp_enqueue_script(
        'twoinc-company-search-panel',
        WC_TWOINC_PLUGIN_URL . '/' . $panel,
        [],
        twoinc_get_asset_version($panel)
    );
    wp_enqueue_script(
        'twoinc-payment-gateway-js',
        WC_TWOINC_PLUGIN_URL . '/' . $frontend,
        ['jquery', 'twoinc-company-search-panel'],
        twoinc_get_asset_version($frontend)
    );
}

function twoinc_settings_link($links)
{
    // A brand overlay re-skins this same gateway under its own row — the
    // base plugin's own row is just the required library, so it carries
    // no independent Settings link when an overlay is active.
    if (apply_filters('twoinc_brand_file', null) !== null) {
        return $links;
    }
    $settings_link = '<a href="admin.php?page=wc-settings&tab=checkout&section=' . WC_Twoinc_Brand::get('gateway_id') . '">' . esc_html__('Settings', 'twoinc-payment-gateway') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}

/**
 * Rebrand the base plugin's own Plugins-list row when a brand overlay is
 * active, using the overlay's own provider name — overlay-agnostic, so
 * every overlay gets this via the twoinc_brand_file seam they already
 * implement, with no per-overlay duplication. Standalone installs (no
 * overlay) keep the base plugin's own caption untouched.
 */
function twoinc_rebrand_plugin_row($plugins)
{
    if (apply_filters('twoinc_brand_file', null) === null) {
        return $plugins;
    }
    $base = plugin_basename(__FILE__);
    if (isset($plugins[$base])) {
        $provider = WC_Twoinc_Brand::get('provider');
        // "Utility library for..." — sorts well below the brand's own row
        // in the (alphabetical) Plugins list, never above it.
        $plugins[$base]['Name'] = 'Utility library for ' . $provider;
        $plugins[$base]['Description'] = 'Common libraries for the ' . $provider . ' payment gateway';
        // PluginURI drives the "Version x.y.z" link WP renders in the row
        // meta line — clear it so the rebranded row carries no lingering
        // link back to two.inc.
        $plugins[$base]['PluginURI'] = '';
    }
    return $plugins;
}

/**
 * Whitelabel this plugin's name in Plugins API results when a brand overlay
 * is active. WP_Plugin_Dependencies renders the overlay row's "Requires:"
 * note from plugins_api('plugin_information') data for the dependency slug
 * — real wp.org data that bypasses the all_plugins rebrand above — so the
 * note would otherwise leak the base plugin's real name. Filtering the API
 * result keeps the note consistent with the rebranded row. The filtered
 * name is what WP caches (12h transient), so it sticks.
 */
function twoinc_rebrand_dependency_api_name($res, $action, $args)
{
    if ($action !== 'plugin_information') {
        return $res;
    }
    $slug = dirname(plugin_basename(__FILE__));
    if (!isset($args->slug) || $args->slug !== $slug) {
        return $res;
    }
    if (apply_filters('twoinc_brand_file', null) === null) {
        return $res;
    }
    if (is_object($res) && isset($res->name)) {
        $res->name = 'Utility library for ' . WC_Twoinc_Brand::get('provider');
    }
    return $res;
}

function get_twoinc_plugin_version()
{
    if (!function_exists('get_plugin_data')) {
        require_once(ABSPATH . 'wp-admin/includes/plugin.php');
    }

    $plugin_data = get_plugin_data(__FILE__);
    return $plugin_data['Version'];
}

/**
 * Cache-busting version for a single enqueued asset.
 *
 * The plugin version string only changes on a deliberate version bump, so an
 * asset deployed between bumps keeps the same `?ver=` query arg — CDNs and
 * browsers then keep serving the stale cached file after a deploy. Keying
 * the version to the asset's own last-modified time changes the URL on every
 * deploy that touches that file, busting both layers of cache automatically.
 *
 * Falls back to the plugin version if the file can't be stat'd (moved/
 * missing asset, restrictive filesystem) so enqueuing never emits a PHP
 * warning or an empty version argument.
 *
 * @param string $relative_path Asset path relative to the plugin root, e.g. 'assets/js/twoinc.js'.
 */
function twoinc_get_asset_version($relative_path)
{
    $path = WC_TWOINC_PLUGIN_PATH . ltrim($relative_path, '/');
    $mtime = file_exists($path) ? @filemtime($path) : false;

    return $mtime !== false ? (string) $mtime : get_twoinc_plugin_version();
}

function twoinc_ajax_verify_api_key()
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        wp_send_json_error('Invalid request method');
        return;
    }

    if (!isset($_POST['csrf_token']) || !isset($_POST['api_key'])) {
        wp_send_json_error('Missing required data');
        return;
    }

    if (!wp_verify_nonce($_POST['csrf_token'], 'twoinc_admin_csrf_token')) {
        wp_send_json_error('Security check failed');
        return;
    }

    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
        return;
    }

    $twoinc_instance = WC_Twoinc::get_instance();
    // The settings page never holds the saved key, so it asks for that one by reference (TWO-27109).
    $api_key = empty($_POST['stored'])
        ? trim(sanitize_text_field($_POST['api_key']))
        : trim((string) $twoinc_instance->get_option('api_key'));

    if (empty($api_key)) {
        wp_send_json_error('API key is required');
        return;
    }

    // Verify the key against the environment chosen on the form (TWO-27300).
    // The verdict also warms the checkout-side cache when that environment is
    // the saved one — this is the freshest live check this key has had, so a
    // merchant who just fixed it here shouldn't have to wait out the checkout
    // cache's TTL to see it take effect (TWO-25326 follow-up).
    $category = $twoinc_instance->verify_key_for_live_check($api_key, $_POST['mode'] ?? null);

    if ($category['status'] === 'ok') {
        // Echo the merchant identity back so the settings page can refresh the
        // displayed Merchant ID + short name as soon as validation completes,
        // without a reload (the key being typed is not persisted here).
        $body = isset($category['body']) && is_array($category['body']) ? $category['body'] : [];
        wp_send_json_success([
            'message' => 'API key is valid',
            'merchant_id' => isset($body['id']) ? (string) $body['id'] : '',
            'merchant_short_name' => isset($body['short_name']) ? (string) $body['short_name'] : '',
        ]);
    } else {
        // Surface the failure category + HTTP status so the settings page
        // can tell "key is wrong" apart from "Two is down" (TWO-25326
        // follow-up) — deliberately no response body/content here, only
        // the categorized status and code.
        wp_send_json_error([
            'message' => 'API key could not be verified',
            'status' => $category['status'],
            'code' => $category['code'],
            // Travels with the verdict rather than being re-listed in JS: the
            // categories live in exactly one place, and the admin
            // degrades nothing on a verdict that judged no key.
            'definitive' => WC_Twoinc::is_definitive_key_failure($category['status']),
        ]);
    }
}

/**
 * AJAX endpoint for the admin inline merchant-rate fees beside the payment-term
 * checkboxes. Resolves the merchant's per-term pricing rate (percentage +
 * fixed) so the config page can preview what Two charges the merchant for each
 * offered term, the same admin-side fee preview every platform exposes.
 *
 * Fail-soft: on any error returns success:false; the admin JS leaves the fee
 * spans empty so the config page never breaks on a pricing-API outage.
 */
function twoinc_ajax_term_fees()
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        wp_send_json_error('Invalid request method');
        return;
    }

    if (!isset($_POST['csrf_token']) || !wp_verify_nonce($_POST['csrf_token'], 'twoinc_admin_csrf_token')) {
        wp_send_json_error('Security check failed');
        return;
    }

    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
        return;
    }

    $raw_terms = isset($_POST['terms']) ? wp_unslash($_POST['terms']) : '';
    $decoded = is_string($raw_terms) ? json_decode($raw_terms, true) : $raw_terms;
    $terms = is_array($decoded) ? array_map('intval', $decoded) : [];
    if (
        count(array_filter($terms, static function ($d) {
            return $d > 0;
        })) === 0
    ) {
        wp_send_json_error('No terms');
        return;
    }

    $twoinc_instance = WC_Twoinc::get_instance();
    // No admin-side buyer-country config exists; use the shop base country as
    // a stand-in for the rate preview, as on every platform.
    $buyer_country = strtoupper((string) WC()->countries->get_base_country());

    $rates = WC_Twoinc_Payment_Terms::fetch_merchant_rates($twoinc_instance, $terms, $buyer_country);

    if (empty($rates['success'])) {
        wp_send_json_error('Could not fetch merchant rates');
        return;
    }

    wp_send_json_success([
        'currency' => $rates['currency'] ?? '',
        'fees' => $rates['fees'] ?? [],
    ]);
}
