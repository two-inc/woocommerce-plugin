<?php

declare(strict_types=1);

/**
 * No checkout wc-ajax handler writes or saves the WooCommerce session (TWO-27633, the rule TWO-26173 set).
 *
 * When a request changes any session key, WooCommerce writes the whole session back as the request ends, including
 * the customer address it loaded at the start. A wc-ajax call that overlaps update_order_review can then put back the
 * address the buyer has just changed, and the order intent prices the cart for the old country. Every wc_ajax_
 * registration in the plugin file and class/ is run here; one this spec cannot resolve to a class method fails it.
 */
final class WcAjaxSessionSpec
{
    private const GUEST = 't_guest';
    private const USER = '7';

    public static function runAll(): void
    {
        self::testEveryCheckoutWcAjaxHandlerLeavesTheSessionUnwrittenAndUnsaved();
        self::testValuesHeldInTheSessionBeforeTheUpgradeAreReadNotWritten();
        self::testTheTermAndCompanyFollowTheSessionThroughLoginAndLogout();
        self::testTheyLiveAsLongAsWooCommerceKeepsASession();
        self::testNothingIsKeptForACookieWooCommerceDidNotIssue();
        self::testUninstallDeletesThemWhateverWooCommerceIsDoing();
        print("WcAjaxSessionSpec passed.\n");
    }

    private static function testEveryCheckoutWcAjaxHandlerLeavesTheSessionUnwrittenAndUnsaved(): void
    {
        $intent = json_encode(['buyer' => ['company' => ['country_prefix' => 'NO', 'organization_number' => '923456789']]]);
        // [action => [what the browser posts, what the handler records outside the session or null]]
        $cases = [
            'two_select_term' => [['days' => '60'], static function () {
                return WC_Twoinc_Payment_Terms::held_term() === 60;
            }],
            'two_remember_company' => [['company_id' => '923456789', 'company_name' => 'Buyer AS', 'country' => 'NO'], static function () {
                return WC_Twoinc_Checkout::remembered_company()['company_id'] === '923456789';
            }],
            'two_order_intent' => [['intent' => $intent, WC_Twoinc_Payment_Terms::TERM_FIELD => '60'], null],
            'two_term_fees' => [[], null],
            'two_sole_trader_availability' => [['country' => 'NO'], null],
            'two_sole_trader_tokens' => [['country' => 'NO'], null],
            'two_company_search' => [['country' => 'NO', 'q' => 'Buyer'], null],
            'two_company_by_id' => [['lookup_id' => '923456789'], null],
            'two_payment_terms' => [['buyer_organization_number' => '923456789', 'country_prefix' => 'NO'], null],
            'two_supported_countries' => [[], null],
        ];
        $registered = self::registeredWcAjaxHandlers();
        TinyAssert::same([], array_values(array_diff(array_keys($registered), array_keys($cases))), 'every wc_ajax_ handler has a case here');

        $gateway = self::gateway();
        $instance = new ReflectionProperty(WC_Twoinc::class, 'instance');
        $instance->setAccessible(true);
        $instance->setValue(null, $gateway);
        $saved = [$_POST, $_REQUEST, WC()->session ?? null, WC()->cart ?? null];
        try {
            foreach ($registered as $action => $callback) {
                [$post, $recorded] = $cases[$action];
                WC_Twoinc_Payment_Terms::reset_fee_cache();
                $GLOBALS['__twoinc_test_transients'] = [];
                $session = new StubSession();
                WC()->session = $session;
                // As WooCommerce does when it starts the session.
                add_action('shutdown', [$session, 'save_data'], 20);
                // The order intent composes its order from the cart; every other handler gets the fee cart.
                WC()->cart = $action === 'two_order_intent' ? new StubIntentCart() : new StubFeeCart();
                $_POST = $post + ['csrf_token' => 'token'];
                $_REQUEST = $_POST;
                $GLOBALS['__twoinc_test_ajax_json'] = null;

                call_user_func($callback);

                $reply = $GLOBALS['__twoinc_test_ajax_json'];
                TinyAssert::true(self::succeeded($reply), "wc_ajax_$action answered " . json_encode($reply));
                TinyAssert::same([], $session->writes, "wc_ajax_$action writes no WooCommerce session key");
                TinyAssert::same(false, self::hooked('shutdown', [$session, 'save_data']), "wc_ajax_$action leaves the session unsaved");
                unset($GLOBALS['__twoinc_test_filters']['shutdown']);
                if ($recorded !== null) {
                    WC_Twoinc_Payment_Terms::reset_fee_cache();
                    TinyAssert::true($recorded(), "wc_ajax_$action still records the buyer's choice");
                }
            }
        } finally {
            $instance->setValue(null, null);
            [$_POST, $_REQUEST, WC()->session, WC()->cart] = $saved;
            WC_Twoinc_Payment_Terms::reset_fee_cache();
        }
    }

    /** TWO-27633: remove with the legacy session read, one release after it ships. */
    private static function testValuesHeldInTheSessionBeforeTheUpgradeAreReadNotWritten(): void
    {
        // [the session holds 60 from before the upgrade, held since, then forgotten, what is read, anything left
        //  in the transients, description]
        $cases = [
            [true, null, false, 60, false, 'a term only the session holds is read from it'],
            [true, 30, false, 30, true, 'a term held since the upgrade wins'],
            [true, null, true, null, true, 'a forgotten term is not read back from the session'],
            [false, 30, true, null, false, 'forgetting a term the session never held leaves nothing behind'],
        ];
        $saved = WC()->session ?? null;
        try {
            foreach ($cases as [$legacy, $held, $forgotten, $expected, $left, $description]) {
                $GLOBALS['__twoinc_test_transients'] = [];
                $session = new StubSession();
                WC()->session = $session;
                if ($legacy) {
                    (function () {
                        $this->data['two_selected_term'] = 60;
                    })->call($session);
                }
                if ($held !== null) {
                    WC_Twoinc_Buyer_State::set(WC_Twoinc_Buyer_State::TERM, $held);
                }
                if ($forgotten) {
                    WC_Twoinc_Buyer_State::set(WC_Twoinc_Buyer_State::TERM, null);
                }
                TinyAssert::same($expected, WC_Twoinc_Buyer_State::get(WC_Twoinc_Buyer_State::TERM), $description);
                TinyAssert::same([], $session->writes, "$description: the session is only read");
                TinyAssert::same($left, $GLOBALS['__twoinc_test_transients'] !== [], "$description: what is left behind");
            }
        } finally {
            WC()->session = $saved;
        }
    }

    /**
     * When the browser has a guest session, WooCommerce replaces an account's session with it at login. It ends the
     * session at logout, and the term and company pick went with it. The login hooks fire before the session
     * migration, which then moves only. A login with no session cookie keeps the account's own session.
     */
    private static function testTheTermAndCompanyFollowTheSessionThroughLoginAndLogout(): void
    {
        $plugin = (string) file_get_contents(WC_TWOINC_PLUGIN_PATH . 'tillit-payment-gateway.php');
        TinyAssert::true(
            strpos($plugin, "add_action('wp_logout', ['WC_Twoinc_Buyer_State', 'forget_user']);") !== false,
            'logout forgets the term and the company pick'
        );
        $guest = [60, ['company_id' => '923456789']];
        $user = [90, ['company_id' => '999888777']];
        $none = [null, null];
        // [guest's picks, account's picks, what happens in order, account's picks after, description]
        $cases = [
            [$guest, $user, ['login'], $guest, 'a guest who logs in brings their picks'],
            [$none, $user, ['login'], $none, 'a guest with no picks logs in: the account keeps none, as its session went'],
            [$guest, $user, ['login without a cookie'], $user, "a login with no session cookie keeps the account's picks, as WooCommerce keeps its session"],
            [$guest, $user, ['login', 'migrate'], $guest, 'the session migration after a login keeps what the login moved'],
            [$none, $user, ['migrate'], $user, 'the session migration alone only moves'],
            [$none, $user, ['logout'], $none, 'logging out drops the term and the company pick'],
            [$none, $user, ['logout', 'login'], $none, 'logging out and back in within their lifetime replays nothing'],
        ];
        $saved = WC()->session ?? null;
        try {
            foreach ($cases as [$guest_picks, $user_picks, $steps, $expected, $description]) {
                $GLOBALS['__twoinc_test_transients'] = [];
                WC()->session = new StubSession();
                self::pick(self::USER, $user_picks);
                self::pick(self::GUEST, $guest_picks);
                foreach ($steps as $step) {
                    if ($step === 'login') {
                        $GLOBALS['__twoinc_test_session_customer'] = self::GUEST;
                        WC()->session = self::sessionWithCookie([self::GUEST, 0, 0, 'hash']);
                        WC_Twoinc::carry_session_guest_state_to(self::USER);
                    } elseif ($step === 'login without a cookie') {
                        $GLOBALS['__twoinc_test_session_customer'] = 't_fresh';
                        WC()->session = self::sessionWithCookie(false);
                        WC_Twoinc::carry_session_guest_state_to(self::USER);
                    } elseif ($step === 'migrate') {
                        WC_Twoinc::carry_guest_state(self::GUEST, self::USER);
                    } else {
                        WC_Twoinc_Buyer_State::forget_user((int) self::USER);
                    }
                }
                TinyAssert::same($expected, self::picks(self::USER), $description);
            }
        } finally {
            unset($GLOBALS['__twoinc_test_session_customer']);
            WC()->session = $saved;
        }
    }

    private static function testTheyLiveAsLongAsWooCommerceKeepsASession(): void
    {
        // [signed in, what the wc_session_expiration filter answers or null for none, lifetime, description]
        $cases = [
            [false, null, 2 * 24 * 60 * 60, 'a guest: two days, as WooCommerce keeps a guest session'],
            [true, null, 7 * 24 * 60 * 60, 'a signed-in user: a week, as WooCommerce keeps theirs'],
            [false, 3600, 3600, "a merchant's shorter session lifetime applies"],
            [false, 0, 2 * 24 * 60 * 60, 'a lifetime of 0 falls back to the default, as in WooCommerce'],
        ];
        $saved = WC()->session ?? null;
        try {
            foreach ($cases as [$logged_in, $filtered, $expected, $description]) {
                $GLOBALS['__twoinc_test_transients'] = [];
                $GLOBALS['__twoinc_test_transient_ttls'] = [];
                $GLOBALS['__twoinc_test_logged_in'] = $logged_in;
                if ($filtered !== null) {
                    add_filter('wc_session_expiration', static function () use ($filtered) {
                        return $filtered;
                    });
                }
                WC()->session = new StubSession();
                WC_Twoinc_Buyer_State::set(WC_Twoinc_Buyer_State::TERM, 60);
                TinyAssert::same([$expected], array_values($GLOBALS['__twoinc_test_transient_ttls']), $description);
                unset($GLOBALS['__twoinc_test_filters']['wc_session_expiration']);
            }
        } finally {
            unset($GLOBALS['__twoinc_test_logged_in'], $GLOBALS['__twoinc_test_filters']['wc_session_expiration']);
            WC()->session = $saved;
        }
    }

    private static function testNothingIsKeptForACookieWooCommerceDidNotIssue(): void
    {
        // [signed in, the cookie WooCommerce read back or false for none it accepted, kept, description]
        $cases = [
            [false, ['t_issued', 0, 0, 'hash'], true, 'a guest whose cookie WooCommerce issued'],
            [false, false, false, 'a cookie WooCommerce did not issue'],
            [false, ['t_before_logout', 0, 0, 'hash'], false, 'the cookie of a session WooCommerce has replaced, as at logout'],
            [true, false, true, 'a signed-in user, who needs no cookie'],
        ];
        $saved = WC()->session ?? null;
        try {
            $GLOBALS['__twoinc_test_session_customer'] = 't_issued';
            foreach ($cases as [$logged_in, $cookie, $kept, $description]) {
                $GLOBALS['__twoinc_test_transients'] = [];
                $GLOBALS['__twoinc_test_logged_in'] = $logged_in;
                WC()->session = self::sessionWithCookie($cookie);
                WC_Twoinc_Buyer_State::set(WC_Twoinc_Buyer_State::TERM, 60);
                TinyAssert::same($kept, $GLOBALS['__twoinc_test_transients'] !== [], $description);
            }
        } finally {
            unset($GLOBALS['__twoinc_test_logged_in'], $GLOBALS['__twoinc_test_session_customer']);
            WC()->session = $saved;
        }
    }

    /** A session whose browser sent $cookie, as WooCommerce reads it back: false when it accepted none. */
    private static function sessionWithCookie($cookie): StubSession
    {
        return new class ($cookie) extends StubSession {
            private $cookie;

            public function __construct($cookie)
            {
                parent::__construct();
                $this->cookie = $cookie;
            }

            public function get_session_cookie()
            {
                return $this->cookie;
            }
        };
    }

    private static function testUninstallDeletesThemWhateverWooCommerceIsDoing(): void
    {
        $uninstall = (string) file_get_contents(WC_TWOINC_PLUGIN_PATH . 'uninstall.php');
        $deletes = strpos($uninstall, 'WC_Twoinc_Buyer_State::delete_all();');
        TinyAssert::true(
            $deletes !== false && $deletes < (int) strpos($uninstall, "if (!class_exists('WC_Payment_Gateway'))"),
            'uninstall deletes them, also when WooCommerce has gone'
        );
        $term = WC_Twoinc_Brand::prefixed_name(WC_Twoinc_Buyer_State::TERM . '_') . md5('t_guest');
        $company = WC_Twoinc_Brand::prefixed_name(WC_Twoinc_Buyer_State::CAPTURED_COMPANY . '_') . md5('7');
        // [option name, kept by uninstall, description]
        $rows = [
            ['_transient_' . $term, false, 'a held term'],
            ['_transient_timeout_' . $term, false, "a held term's expiry"],
            ['_transient_' . $company, false, 'a held company pick'],
            ['_transient_timeout_' . $company, false, "a held company pick's expiry"],
            ['_transient_' . WC_Twoinc_Brand::prefixed_name('other'), true, "another of the plugin's transients"],
        ];
        $GLOBALS['__twoinc_test_options'] = array_fill_keys(array_column($rows, 0), 'x');
        WC_Twoinc_Buyer_State::delete_all();
        foreach ($rows as [$name, $kept, $description]) {
            TinyAssert::same($kept, array_key_exists($name, $GLOBALS['__twoinc_test_options']), $description);
        }
        $GLOBALS['__twoinc_test_options'] = [];
    }

    /**
     * Action => callback for every wc_ajax_ registration in the plugin file and class/. One that is not a static
     * class method (a closure, a variable action name) cannot be run here, so it fails the count instead.
     *
     * @return array<string, callable>
     */
    private static function registeredWcAjaxHandlers(): array
    {
        $files = array_merge([WC_TWOINC_PLUGIN_PATH . 'tillit-payment-gateway.php'], glob(WC_TWOINC_PLUGIN_PATH . 'class/*.php'));
        $handlers = [];
        $count = 0;
        foreach ($files as $file) {
            $source = (string) file_get_contents($file);
            $count += preg_match_all("/add_action\\(\\s*['\"]wc_ajax_/", $source);
            preg_match_all(
                "/add_action\\(\\s*'wc_ajax_(\\w+)',\\s*\\[\\s*(?:'(\\w+)'|(\\w+)::class)\\s*,\\s*'(\\w+)'\\s*\\]/",
                $source,
                $found,
                PREG_SET_ORDER
            );
            foreach ($found as $match) {
                $handlers[$match[1]] = [$match[2] !== '' ? $match[2] : $match[3], $match[4]];
            }
        }
        TinyAssert::same($count, count($handlers), 'every wc_ajax_ registration resolves to a class method this spec runs');
        return $handlers;
    }

    private static function succeeded($reply): bool
    {
        if (!is_array($reply)) {
            return false;
        }
        if (array_key_exists('relayed', $reply)) {
            return $reply['status'] >= 200 && $reply['status'] < 300;
        }
        return ($reply['success'] ?? null) === true;
    }

    private static function hooked(string $tag, array $callback): bool
    {
        foreach ($GLOBALS['__twoinc_test_filters'][$tag] ?? [] as $entry) {
            if ($entry['cb'] === $callback) {
                return true;
            }
        }
        return false;
    }

    private static function pick(string $customer_id, array $picks): void
    {
        $GLOBALS['__twoinc_test_session_customer'] = $customer_id;
        WC_Twoinc_Buyer_State::set(WC_Twoinc_Buyer_State::TERM, $picks[0]);
        WC_Twoinc_Buyer_State::set(WC_Twoinc_Buyer_State::CAPTURED_COMPANY, $picks[1]);
        if ($picks === [null, null]) {
            // Never picked, rather than forgotten: nothing held at all.
            foreach ([WC_Twoinc_Buyer_State::TERM, WC_Twoinc_Buyer_State::CAPTURED_COMPANY] as $name) {
                unset($GLOBALS['__twoinc_test_transients'][WC_Twoinc_Brand::prefixed_name($name . '_') . md5($customer_id)]);
            }
        }
    }

    private static function picks(string $customer_id): array
    {
        $GLOBALS['__twoinc_test_session_customer'] = $customer_id;
        return [
            WC_Twoinc_Buyer_State::get(WC_Twoinc_Buyer_State::TERM),
            WC_Twoinc_Buyer_State::get(WC_Twoinc_Buyer_State::CAPTURED_COMPANY),
        ];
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

            /** Every call Two answers with a 200, carrying the token header the sole-trader mint reads. */
            public function make_request($endpoint, $payload = [], $method = 'POST', $params = [], $api_key_override = null, $timeout = 30, $idempotency_key = null)
            {
                return [
                    'response' => ['code' => 200],
                    'body' => '{"approved":true}',
                    'headers' => ['two-delegated-authority-token' => 'token'],
                ];
            }
        };
    }
}
