<?php

declare(strict_types=1);

/**
 * The payment term the buyer chose reaches the order Two is asked to create (ABN-621).
 *
 * Drives the whole chain with nothing stubbed on it: the select-term AJAX
 * (WC_Twoinc_Payment_Terms::ajax_select_term, which records the selection in
 * the session) or the hidden checkout field posted with the submit, then
 * WC_Twoinc::process_payment(), the real get_order_payload_terms() /
 * compose_twoinc_order(), and the real make_request(). The body is read at
 * wp_remote_request(), the lowest seam the offline suite has: it is the exact
 * JSON that would be serialised onto POST /v1/order. Only the answers on the
 * wire are canned.
 *
 * A default-only test cannot see a dropped selection, because a dropped
 * selection and the default look identical on the wire. Hence the offered set
 * {30, 60, 90} with 30 the default, and a row per non-default term.
 */
final class OrderTermWireSpec
{
    private const COMPANY_ID = '912345678';

    public static function runAll(): void
    {
        self::testSelectedTermIsWhatTheOrderBodyCarries();
        self::testTermThatIsNotOfferedIsRefusedAndNeverReplacedByTheDefault();
        print("OrderTermWireSpec passed.\n");
    }

    /**
     * A gateway whose settings are fixed and nothing else: make_request() and
     * make_order_request() are the real ones.
     */
    private static function gateway(string $termType, array $offered = [30, 60, 90]): WC_Twoinc
    {
        return new class ($termType, $offered) extends WC_Twoinc {
            public $icon = '';
            private $termType;
            private $offered;

            public function __construct(string $termType, array $offered)
            {
                $this->id = WC_Twoinc_Brand::get('gateway_id');
                $this->termType = $termType;
                $this->offered = $offered;
            }

            public function get_merchant_id()
            {
                return 'mid';
            }

            public function get_option($key, $empty_value = null)
            {
                $options = [
                    'api_key' => 'key',
                    'payment_terms_days' => array_map('strval', $this->offered),
                    'default_payment_term' => '30',
                    'payment_terms_type' => $this->termType,
                ];
                return $options[$key] ?? $empty_value ?? '';
            }

            public function get_merchant_available_terms(): array
            {
                return $this->offered;
            }

            public function get_merchant_default_term(): ?int
            {
                return 30;
            }

            public function get_supported_buyer_countries()
            {
                return null;
            }
        };
    }

    private static function order()
    {
        $order = new class extends StubOrder {
            public function update_meta_data($key, $value)
            {
                $this->meta[$key] = $value;
            }

            public function save()
            {
            }

            public function set_billing_country($value)
            {
            }

            public function set_billing_company($value)
            {
            }

            public function set_billing_phone($value)
            {
            }
        };
        $order->payment_method = WC_Twoinc_Brand::get('gateway_id');

        return $order;
    }

    /**
     * The buyer chooses a term and places the order.
     *
     * @param string $channel 'ajax' records the selection through the select-term AJAX and posts no term with the
     *                        submit; 'posted' leaves the session on $sessionTerm (the default unless a test says otherwise) and posts the hidden field with the submit;
     *                        'session' finds the term already in the session (recorded earlier, since withdrawn by the
     *                        merchant) and posts no term with the submit; 'payment_data' holds nothing for the buyer
     *                        and posts the term as the block checkout's payment data
     *
     * @return array{0:array,1:?array,2:object,3:mixed,4:mixed} the select-term reply (ajax only), the POST /v1/order
     *                                                  body (null when none was sent), the order, process_payment()'s
     *                                                  result, and the session's recorded term after it all
     */
    private static function placeOrderSelecting(string $channel, int $selectedDays, string $termType, int $sessionTerm = 30): array
    {
        $gateway = self::gateway($termType);
        $order = self::order();
        $GLOBALS['__twoinc_test_wc_orders'] = [42 => $order];
        $GLOBALS['__twoinc_test_notices'] = [];
        $GLOBALS['__twoinc_test_logs'] = [];
        $GLOBALS['__twoinc_test_http_calls'] = [];
        $GLOBALS['__twoinc_test_http_response'] = [
            'response' => ['code' => 200],
            'body' => '{"id":"two-1","status":"APPROVED","state":"VERIFIED","payment_url":"https://pay.example/1","merchant_urls":{"merchant_confirmation_url":"https://shop.example/thanks"}}',
            'headers' => [],
        ];
        WC()->session = new StubSession();
        WC()->cart = new StubCart(150.0, 21.0, false);
        $_POST = [];
        $_REQUEST = [];

        $instance = new ReflectionProperty(WC_Twoinc::class, 'instance');
        $instance->setAccessible(true);
        $instance->setValue(null, $gateway);
        $reply = [];
        try {
            if ($channel === 'ajax') {
                // 1. The buyer picks a chip: the checkout posts it and the plugin records it for this buyer.
                $_POST = ['days' => (string) $selectedDays];
                $GLOBALS['__twoinc_test_ajax_json'] = null;
                WC_Twoinc_Payment_Terms::ajax_select_term();
                $reply = (array) $GLOBALS['__twoinc_test_ajax_json'];
                $_POST = [];
            } elseif ($channel === 'session') {
                WC_Twoinc_Buyer_State::set(WC_Twoinc_Buyer_State::TERM, $selectedDays);
            } elseif ($channel === 'payment_data') {
                // The block checkout's submit: the Store API posts only the payment data, and nothing is held for
                // the buyer (never recorded, or evicted from the cache) (TWO-27633).
                $_POST = [WC_Twoinc_Payment_Terms::TERM_FIELD => (string) $selectedDays];
            } else {
                // The session has not caught up with the chip: the hidden field is the only signal on the submit.
                WC_Twoinc_Buyer_State::set(WC_Twoinc_Buyer_State::TERM, $sessionTerm);
                $_POST = [WC_Twoinc_Payment_Terms::TERM_FIELD => (string) $selectedDays];
            }

            // 2. The buyer submits payment.
            $_POST += ['company_id' => self::COMPANY_ID, 'company_name' => 'Buyer AS', WC_Twoinc::TERMS_CONSENT_FIELD => '1'];
            $result = $gateway->process_payment(42);
        } finally {
            $instance->setValue(null, null);
            $_POST = [];
        }

        $bodies = [];
        foreach ($GLOBALS['__twoinc_test_http_calls'] as $call) {
            $path = (string) parse_url($call['url'], PHP_URL_PATH);
            if (($call['args']['method'] ?? '') === 'POST' && $path === '/v1/order') {
                $bodies[] = json_decode((string) $call['args']['body'], true);
            }
        }
        TinyAssert::true(count($bodies) <= 1, 'at most one POST /v1/order reached the wire');

        return [$reply, $bodies[0] ?? null, $order, $result, WC_Twoinc_Buyer_State::get(WC_Twoinc_Buyer_State::TERM)];
    }

    private static function testSelectedTermIsWhatTheOrderBodyCarries(): void
    {
        // [channel, selected days, term type, expected duration_days, expected calculated_from, description]
        $cases = [
            ['ajax', 30, 'standard', 30, null, 'the default recorded through the AJAX is sent as 30 (control)'],
            ['ajax', 60, 'standard', 60, null, 'a non-default 60 recorded through the AJAX is sent as 60, not the 30-day default'],
            ['ajax', 90, 'standard', 90, null, 'a non-default 90 recorded through the AJAX is sent as 90, not the 30-day default'],
            ['ajax', 60, 'end_of_month', 60, 'END_OF_MONTH', 'an end-of-month 60 recorded through the AJAX is sent as 60 with END_OF_MONTH'],
            ['ajax', 90, 'end_of_month', 90, 'END_OF_MONTH', 'an end-of-month 90 recorded through the AJAX is sent as 90 with END_OF_MONTH'],
            ['posted', 30, 'standard', 30, null, 'the default posted with the submit is sent as 30 (control)'],
            ['posted', 60, 'standard', 60, null, 'a non-default 60 posted with the submit is sent as 60 while the session still holds 30'],
            ['posted', 90, 'standard', 90, null, 'a non-default 90 posted with the submit is sent as 90 while the session still holds 30'],
            ['posted', 60, 'end_of_month', 60, 'END_OF_MONTH', 'an end-of-month 60 posted with the submit is sent as 60 with END_OF_MONTH'],
            ['payment_data', 60, 'standard', 60, null, 'a 60 in the block checkout payment data is sent as 60 with nothing held for the buyer'],
        ];
        foreach ($cases as [$channel, $selected, $termType, $expectedDays, $expectedFrom, $description]) {
            [, $body, $order, $result] = self::placeOrderSelecting($channel, $selected, $termType);

            TinyAssert::same('success', $result['result'] ?? null, $description . ': the order was placed: ' . json_encode($result));
            TinyAssert::true(is_array($body), $description . ': POST /v1/order reached the wire');
            $terms = $body['terms'] ?? null;
            TinyAssert::true(is_array($terms), $description . ': the body carries a terms object');
            TinyAssert::same('NET_TERMS', $terms['type'] ?? null, $description . ': terms.type');
            TinyAssert::same($expectedDays, $terms['duration_days'] ?? null, $description . ': terms.duration_days');
            TinyAssert::same($expectedFrom, $terms['duration_days_calculated_from'] ?? null, $description . ': terms.duration_days_calculated_from');
            TinyAssert::same($expectedDays, $order->meta[WC_Twoinc_Brand::meta_key('selected_term_days')] ?? null, $description . ': the order records the term it was sent with');
        }
    }

    /**
     * A term the merchant does not offer is refused, never replaced by the
     * default (ABN-621), whichever way it arrives:
     *
     * - Posted with the submit: process_payment() stops before POST /v1/order
     *   and tells the buyer the term is no longer available.
     * - Recorded through the select-term AJAX: the AJAX answers an error and
     *   stores nothing, so there is no substituted term to be sent later.
     * - Already in the session, then withdrawn by the merchant: a submit with
     *   no posted term is refused before POST /v1/order rather than booked as
     *   the default, and the stale choice is dropped so a retry books what the
     *   reloaded checkout shows.
     *
     * The AJAX's refusal carries the live offered set and selected term, which
     * the classic checkout re-reads after a failed submit.
     *
     * An offered term posted with the submit still wins over a stale session
     * term, and a buyer who never chose a term still gets the default.
     */
    private static function testTermThatIsNotOfferedIsRefusedAndNeverReplacedByTheDefault(): void
    {
        $refusal = WC_Twoinc_Payment_Terms::unoffered_term_message();
        // [channel, selected days, session term after, description]
        $cases = [
            ['posted', 45, 30, 'a 45 posted with the submit is not offered: the submit is refused before POST /v1/order'],
            ['session', 45, null, 'a 45 already in the session is not offered: the submit is refused before POST /v1/order and the stale choice is dropped'],
        ];
        foreach ($cases as [$channel, $selected, $sessionAfter, $description]) {
            [, $body, , $result, $session] = self::placeOrderSelecting($channel, $selected, 'standard');

            TinyAssert::same('failure', $result['result'] ?? null, $description . ': the submit fails');
            TinyAssert::same(null, $body, $description . ': nothing is sent to POST /v1/order');
            TinyAssert::same($sessionAfter, $session, $description . ': the session term afterwards');
        }

        // The AJAX refuses outright: an error reply and nothing recorded. With nothing
        // recorded, the buyer has made no choice, so a submit without a posted term books
        // the default, as it does for any buyer who never chose.
        [$reply, $body, , $result, $session] = self::placeOrderSelecting('ajax', 45, 'standard');
        $description = 'a 45 recorded through the AJAX is refused';
        TinyAssert::same(false, $reply['success'] ?? null, $description . ': the AJAX answers an error, not success');
        TinyAssert::same($refusal, $reply['data']['message'] ?? null, $description . ': the AJAX answers the refusal, not a substituted term');
        TinyAssert::same([30, 60, 90], $reply['data']['terms'] ?? null, $description . ': the refusal carries the live offered set');
        TinyAssert::same(30, $reply['data']['selected'] ?? null, $description . ': the refusal carries the term the server holds');
        TinyAssert::same(null, $session, $description . ': nothing is recorded in the session');
        TinyAssert::same(30, $body['terms']['duration_days'] ?? null, $description . ': a buyer who then never chose a term gets the default');

        // Day 0 is the checkout's resync probe after a failed submit: never offered, so always this refusal.
        [$reply] = self::placeOrderSelecting('ajax', 0, 'standard');
        TinyAssert::same(false, $reply['success'] ?? null, 'day 0 is refused');
        TinyAssert::same([30, 60, 90], $reply['data']['terms'] ?? null, 'day 0 answers with the live offered set');

        // A stale session term does not override an offered term posted with the submit.
        [, $body, , $result] = self::placeOrderSelecting('posted', 60, 'standard', 45);
        $description = 'a 60 posted with the submit while the session holds a withdrawn 45';
        TinyAssert::same('success', $result['result'] ?? null, $description . ': the order is placed');
        TinyAssert::same(60, $body['terms']['duration_days'] ?? null, $description . ': terms.duration_days is the posted offered term');

        // An empty offered set is the submit's deliberate fail-open: no term is offered, so none can be unoffered.
        $emptyGateway = self::gateway('standard', []);
        WC()->session = new StubSession();
        WC_Twoinc_Buyer_State::set(WC_Twoinc_Buyer_State::TERM, 45);
        $_POST = [];
        TinyAssert::same(0, WC_Twoinc_Payment_Terms::get_unoffered_chosen_term($emptyGateway), 'with no term offered at all, a recorded 45 is not refused');
        $_POST = [WC_Twoinc_Payment_Terms::TERM_FIELD => '45'];
        TinyAssert::same(0, WC_Twoinc_Payment_Terms::get_unoffered_chosen_term($emptyGateway), 'with no term offered at all, a posted 45 is not refused');
        $_POST = [];
    }
}
