<?php

namespace htrxuan\hdbis;

if (!defined('ABSPATH')) {
    exit;
}

class HDBIS_Ajax
{

    private static $instance = null;

    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_action('wp_ajax_hdbis_subscribe', array($this, 'subscribe'));
        add_action('wp_ajax_nopriv_hdbis_subscribe', array($this, 'subscribe'));
    }

    /** Caps sign-ups per visitor, so the form cannot be used to enter lists of other people's addresses. */
    private static function rate_limited()
    {
        $max  = (int) apply_filters('hdbis_max_signups_per_hour', 10);
        $ip   = class_exists('\\WC_Geolocation') ? \WC_Geolocation::get_ip_address() : (isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '');
        $key  = 'hdbis_rl_' . md5($ip . '|' . gmdate('YmdH'));
        $hits = (int) get_transient($key) + 1;
        set_transient($key, $hits, HOUR_IN_SECONDS);

        return $max > 0 && $hits > $max;
    }

    public function subscribe()
    {
        check_ajax_referer('hdbis_frontend_nonce', 'nonce');

        if (self::rate_limited()) {
            wp_send_json_error(array('message' => __('Too many sign-ups from this connection. Please try again later.', 'hdwebmobile-back-in-stock-waitlist')), 429);
        }

        $product_id   = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        $variation_id = isset($_POST['variation_id']) ? absint($_POST['variation_id']) : 0;
        $email        = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $name         = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';

        if (!$product_id || !is_email($email)) {
            wp_send_json_error(array('message' => __('Please enter a valid email address.', 'hdwebmobile-back-in-stock-waitlist')));
        }

        $target = wc_get_product($variation_id ?: $product_id);

        if ($target && $variation_id && $target->get_parent_id() !== $product_id) {
            wp_send_json_error(array('message' => __('Something went wrong. Please try again.', 'hdwebmobile-back-in-stock-waitlist')));
        }

        if (!$target || $target->is_in_stock()) {
            wp_send_json_error(array('message' => __('This item is already in stock.', 'hdwebmobile-back-in-stock-waitlist')));
        }

        $result = HDBIS_Repository::add_subscriber($product_id, $variation_id, $email, $name);

        if ('duplicate' === $result) {
            wp_send_json_error(array('message' => __("You're already on the waitlist for this item.", 'hdwebmobile-back-in-stock-waitlist')));
        }

        wp_send_json_success(array('message' => __("You're on the list! We'll email you when it's back.", 'hdwebmobile-back-in-stock-waitlist')));
    }
}
