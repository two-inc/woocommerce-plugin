<?php

if (!class_exists('WC_Twoinc_Buyer_State')) {
    /**
     * Checkout choices one buyer records from a wc-ajax call (the payment term, the company they picked), each in
     * a transient named after their WooCommerce session customer id (TWO-27633).
     *
     * Not the WooCommerce session. When a request changes any session key, WooCommerce writes the whole session
     * back as the request ends, including the customer address it loaded at the start. A wc-ajax call that
     * overlaps update_order_review can then put back the address the buyer has just changed, and the order intent
     * prices the cart for the old country (TWO-26173). A transient holds its one value and writes nothing else.
     *
     * A lost value costs the buyer a re-pick, never a wrong order: the order is composed from the posted checkout
     * fields.
     */
    class WC_Twoinc_Buyer_State
    {
        public const TERM = 'selected_term';
        public const CAPTURED_COMPANY = 'captured_company';

        /** A guest session's default lifetime, which is how long the session held these before TWO-27633. */
        private const TTL = 2 * 24 * 60 * 60;

        /** @return mixed|null Null when nothing is held, or when the browser has no WooCommerce session. */
        public static function get(string $name)
        {
            $key = self::key($name, self::customer_id());
            $value = $key === '' ? false : get_transient($key);
            return $value === false ? null : $value;
        }

        /** Null forgets the value. Nothing is kept for a browser with no WooCommerce session, as before. */
        public static function set(string $name, $value): void
        {
            $key = self::key($name, self::customer_id());
            if ($key === '') {
                return;
            }
            if ($value === null) {
                delete_transient($key);
                return;
            }
            set_transient($key, $value, self::TTL);
        }

        /** Moves a guest's choices to the id WooCommerce switches their session to when they log in or register. */
        public static function carry(string $from, string $to): void
        {
            foreach ([self::TERM, self::CAPTURED_COMPANY] as $name) {
                $from_key = self::key($name, $from);
                $to_key = self::key($name, $to);
                $value = $from_key === '' || $to_key === '' ? false : get_transient($from_key);
                if ($value !== false) {
                    set_transient($to_key, $value, self::TTL);
                    delete_transient($from_key);
                }
            }
        }

        private static function customer_id(): string
        {
            $session = function_exists('WC') ? (WC()->session ?? null) : null;
            if (!$session || (method_exists($session, 'has_session') && !$session->has_session())) {
                return '';
            }
            return (string) $session->get_customer_id();
        }

        private static function key(string $name, string $customer_id): string
        {
            return $customer_id === '' ? '' : WC_Twoinc_Brand::prefixed_name($name . '_') . md5($customer_id);
        }
    }
}
