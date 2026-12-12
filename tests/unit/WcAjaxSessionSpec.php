<?php

declare(strict_types=1);

/**
 * No checkout wc-ajax handler writes the WooCommerce session (TWO-27633, the rule TWO-26173 set).
 *
 * When a request changes any session key, WooCommerce writes the whole session back as the request ends, including
 * the customer address it loaded at the start. A wc-ajax call that overlaps update_order_review can then put back the
 * address the buyer has just changed, and the order intent prices the cart for the old country. Every handler the
 * plugin registers is read from the plugin file, so a new one is held to the rule without a change here.
 */
final class WcAjaxSessionSpec
{
    public static function runAll(): void
    {
        self::testNoCheckoutWcAjaxHandlerWritesTheSession();
        self::testTheBuyersChoicesFollowAGuestWhoLogsIn();
        print("WcAjaxSessionSpec passed.\n");
    }

    private static function testNoCheckoutWcAjaxHandlerWritesTheSession(): void
    {
        preg_match_all(
            "/add_action\\('wc_ajax_(\\w+)',\\s*\\['(\\w+)',\\s*'(\\w+)'\\]\\)/",
            (string) file_get_contents(WC_TWOINC_PLUGIN_PATH . 'tillit-payment-gateway.php'),
            $registered,
            PREG_SET_ORDER
        );
        TinyAssert::true(count($registered) >= 10, 'the wc-ajax registrations were found in the plugin file');

        $intent = json_encode(['buyer' => ['company' => ['country_prefix' => 'NO', 'organization_number' => '923456789']]]);
        // [action => [what the browser posts, what the handler records outside the session or null]]. The order
        // intent composes its order from the cart, so it gets the intent cart; every other handler the fee cart.
        $cases = [
            'two_select_term' => [['days' => '60'], static function () {
                return WC_Twoinc_Payment_Terms::held_term() === 60;
            }],
            'two_remember_company' => [['company_id' => '923456789', 'company_name' => 'Buyer AS', 'country' => 'NO'], static function () {
                return WC_Twoinc_Checkout::remembered_company()['company_id'] === '923456789';
            }],
            'two_order_intent' => [['intent' => $intent, WC_Twoinc_Payment_Terms::SESSION_KEY => '60'], null],
            'two_term_fees' => [[], null],
            'two_sole_trader_availability' => [['country' => 'NO'], null],
            'two_sole_trader_tokens' => [[], null],
            'two_company_search' => [['country' => 'NO', 'q' => 'Buyer'], null],
            'two_company_by_id' => [['country' => 'NO', 'id' => '923456789'], null],
            'two_payment_terms' => [['buyer_organization_number' => '923456789', 'country_prefix' => 'NO'], null],
            'two_supported_countries' => [[], null],
        ];

        $gateway = self::gateway();
        $instance = new ReflectionProperty(WC_Twoinc::class, 'instance');
        $instance->setAccessible(true);
        $instance->setValue(null, $gateway);
        $saved = [$_POST, WC()->session ?? null, WC()->cart ?? null];
        try {
            foreach ($registered as [, $action, $class, $method]) {
                [$post, $recorded] = $cases[$action] ?? [[], null];
                WC_Twoinc_Payment_Terms::reset_fee_cache();
                WC()->session = new StubSession();
                WC()->cart = $action === 'two_order_intent' ? new StubIntentCart() : new StubFeeCart();
                $_POST = $post + ['csrf_token' => 'token'];
                $GLOBALS['__twoinc_test_ajax_json'] = null;

                $class::$method();

                TinyAssert::same([], WC()->session->writes, "wc_ajax_$action writes no WooCommerce session key");
                if ($recorded !== null) {
                    WC_Twoinc_Payment_Terms::reset_fee_cache();
                    TinyAssert::true($recorded(), "wc_ajax_$action still records the buyer's choice");
                }
            }
        } finally {
            $instance->setValue(null, null);
            [$_POST, WC()->session, WC()->cart] = $saved;
            WC_Twoinc_Payment_Terms::reset_fee_cache();
        }
    }

    /** The session followed a guest who logged in or registered at checkout, so what replaced it does too. */
    private static function testTheBuyersChoicesFollowAGuestWhoLogsIn(): void
    {
        $company = ['company_id' => '923456789', 'company_name' => 'Buyer AS', 'country' => 'NO'];
        // [session the choices were made in, session it switches to, choices the new session holds, description]
        $cases = [
            ['t_guest', '7', [60, $company], 'a guest who logs in keeps the term and the company'],
            ['5', '7', [null, null], 'a signed-in user switching accounts takes nothing across'],
        ];
        $saved = WC()->session ?? null;
        try {
            foreach ($cases as [$from, $to, $expected, $description]) {
                $GLOBALS['__twoinc_test_transients'] = [];
                WC()->session = new StubSession();
                $GLOBALS['__twoinc_test_session_customer'] = $from;
                WC_Twoinc_Buyer_State::set(WC_Twoinc_Buyer_State::TERM, 60);
                WC_Twoinc_Buyer_State::set(WC_Twoinc_Buyer_State::CAPTURED_COMPANY, $company);

                WC_Twoinc::carry_intent_verdicts($from, $to);

                $GLOBALS['__twoinc_test_session_customer'] = $to;
                $held = [
                    WC_Twoinc_Buyer_State::get(WC_Twoinc_Buyer_State::TERM),
                    WC_Twoinc_Buyer_State::get(WC_Twoinc_Buyer_State::CAPTURED_COMPANY),
                ];
                TinyAssert::same($expected, $held, $description);
            }
        } finally {
            unset($GLOBALS['__twoinc_test_session_customer']);
            WC()->session = $saved;
        }
    }

    private static function gateway(): WC_Twoinc
    {
        return new class () extends WC_Twoinc {
            public $icon = '';

            public function __construct()
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->enabled = 'yes';
            }

            public function get_merchant_id()
            {
                return 'mid';
            }

            public function get_option($key, $empty_value = null)
            {
                $options = [
                    'api_key' => 'key',
                    'payment_terms_days' => ['30', '60', '90'],
                    'default_payment_term' => '30',
                    'payment_terms_type' => 'standard',
                ];
                return $options[$key] ?? $empty_value ?? '';
            }

            public function get_merchant_available_terms(): array
            {
                return [30, 60, 90];
            }
        };
    }
}
