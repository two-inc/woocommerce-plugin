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
     * A transient, unlike the intent verdicts (WC_Twoinc_Intent_Verdicts), whose loss would let a declined company
     * through. Losing one of these to a cache eviction costs less: the company replay only saves a re-pick, and both
     * checkouts post the chosen term with the order, and both price the order's fee from that posted term
     * (WC_Twoinc_Payment_Terms::hold_store_api_checkout_term for the block checkout). After a loss only the
     * displayed total falls back to the default term until the buyer picks again.
     */
    class WC_Twoinc_Buyer_State
    {
        public const TERM = 'selected_term';
        public const CAPTURED_COMPANY = 'captured_company';

        /**
         * The session keys these were held under before TWO-27633, read when nothing is held here.
         * TWO-27633: remove one release after it ships, with FORGOTTEN.
         */
        private const LEGACY_SESSION_KEYS = [self::TERM => 'two_selected_term', self::CAPTURED_COMPANY => 'twoinc_captured_company'];

        /** Held in place of a forgotten value, so the legacy session read cannot bring it back. */
        private const FORGOTTEN = '';

        /**
         * A checkout wc-ajax handler calls this first. Its request can overlap update_order_review, and saving the
         * session as it ends would put back the address that update has just saved (TWO-26173). WooCommerce hooks
         * the save to shutdown at priority 20.
         */
        public static function leave_session_unsaved(): void
        {
            $session = function_exists('WC') ? (WC()->session ?? null) : null;
            if ($session) {
                remove_action('shutdown', [$session, 'save_data'], 20);
            }
        }

        /** @return mixed|null Null when nothing is held, or when the browser has no WooCommerce session. */
        public static function get(string $name)
        {
            $session = self::session();
            $key = $session ? self::key($name, (string) $session->get_customer_id()) : '';
            if ($key === '') {
                return null;
            }
            $value = get_transient($key);
            if ($value === false) {
                // WC_Session::get() only reads: it never marks the session for saving.
                $value = $session->get(self::LEGACY_SESSION_KEYS[$name], null);
            }
            return $value === self::FORGOTTEN ? null : $value;
        }

        /** Null forgets the value. Nothing is kept for a browser with no WooCommerce session, as before. */
        public static function set(string $name, $value): void
        {
            $session = self::session();
            if (!$session || !self::has_real_session($session)) {
                return;
            }
            $key = self::key($name, (string) $session->get_customer_id());
            if ($key === '') {
                return;
            }
            if ($value === null && $session->get(self::LEGACY_SESSION_KEYS[$name], null) === null) {
                // Nothing the legacy read could bring back, so no marker is needed.
                delete_transient($key);
                return;
            }
            set_transient($key, $value ?? self::FORGOTTEN, self::ttl());
        }

        /**
         * A guest's choices move to the id WooCommerce switches their session to when they log in or register.
         * WooCommerce replaces the account's session with the guest's, so with $replace the account's own choices
         * that the guest has no counterpart for go too. The session-migration hook moves only: it fires after the
         * login hooks, which have already moved everything.
         */
        public static function carry(string $from, string $to, bool $replace): void
        {
            foreach (array_keys(self::LEGACY_SESSION_KEYS) as $name) {
                $from_key = self::key($name, $from);
                $to_key = self::key($name, $to);
                if ($from_key === '' || $to_key === '') {
                    continue;
                }
                $value = get_transient($from_key);
                if ($value !== false) {
                    set_transient($to_key, $value, self::ttl());
                    delete_transient($from_key);
                } elseif ($replace) {
                    delete_transient($to_key);
                }
            }
        }

        /** On wp_logout, which passes the user id: WooCommerce ends the session there, and these went with it. */
        public static function forget_user($user_id): void
        {
            foreach (array_keys(self::LEGACY_SESSION_KEYS) as $name) {
                $key = self::key($name, (string) $user_id);
                if ($key !== '' && (string) $user_id !== '0') {
                    delete_transient($key);
                }
            }
        }

        /** On uninstall: the transients' option rows, which nothing reads once the plugin is gone. */
        public static function delete_all(): void
        {
            global $wpdb;
            foreach (array_keys(self::LEGACY_SESSION_KEYS) as $name) {
                foreach (['_transient_', '_transient_timeout_'] as $option_prefix) {
                    $wpdb->query($wpdb->prepare(
                        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                        $wpdb->esc_like($option_prefix . WC_Twoinc_Brand::prefixed_name($name . '_')) . '%'
                    ));
                }
            }
        }

        /** WooCommerce's own session lifetime, so a merchant's wc_session_expiration filter applies here too. */
        private static function ttl(): int
        {
            $default = is_user_logged_in() ? 7 * 24 * 60 * 60 : 2 * 24 * 60 * 60;
            return (int) apply_filters('wc_session_expiration', $default) ?: $default;
        }

        /** @return object|null */
        private static function session()
        {
            $session = function_exists('WC') ? (WC()->session ?? null) : null;
            if (!$session || (method_exists($session, 'has_session') && !$session->has_session())) {
                return null;
            }
            return $session;
        }

        /**
         * Whether the browser sent the cookie of the session WooCommerce has loaded. Without one, WooCommerce keeps
         * an account's own session at login. After logout the old cookie is still in the request while the session
         * has moved to a new id. A session handler with no cookie is taken at its word.
         *
         * @param object|null $session Defaults to the current WooCommerce session.
         */
        public static function has_session_cookie($session = null): bool
        {
            $session = $session ?? (function_exists('WC') ? (WC()->session ?? null) : null);
            if (!$session) {
                return false;
            }
            if (!method_exists($session, 'get_session_cookie')) {
                return true;
            }
            $cookie = $session->get_session_cookie();
            return is_array($cookie) && (string) ($cookie[0] ?? '') === (string) $session->get_customer_id();
        }

        /**
         * A signed-in user, or a guest whose session cookie WooCommerce accepted. Any cookie of the right name
         * makes has_session() true, so a junk one would otherwise get rows written under a throwaway id.
         */
        private static function has_real_session($session): bool
        {
            return is_user_logged_in() || self::has_session_cookie($session);
        }

        private static function key(string $name, string $customer_id): string
        {
            return $customer_id === '' ? '' : WC_Twoinc_Brand::prefixed_name($name . '_') . md5($customer_id);
        }
    }
}
