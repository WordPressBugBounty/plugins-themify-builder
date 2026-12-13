<?php
/** Native WooCommerce settings required by Themify demo content. */
defined('ABSPATH') || exit;

class Themify_WooCommerce_Settings {

    public static function enable_ajax_add_to_cart(): bool {
        $option = 'woocommerce_enable_ajax_add_to_cart';
        if (get_option($option) !== 'yes') {
            update_option($option, 'yes');
        }
        return get_option($option) === 'yes';
    }

    public static function plugin_activated(string $plugin): void {
        if ($plugin === 'woocommerce/woocommerce.php') {
            self::enable_ajax_add_to_cart();
        }
    }

    /** WooCommerce consumes this flag on a subsequent request, after registration. */
    public static function queue_demo_rewrite_flush(): bool {
        if (!themify_is_woocommerce_active()) {
            return true;
        }
        if (!current_user_can('manage_options')) {
            return false;
        }
        $option = 'woocommerce_queue_flush_rewrite_rules';
        if (get_option($option) !== 'yes') {
            update_option($option, 'yes');
        }
        return get_option($option) === 'yes';
    }

    public static function enable_for_demo(): bool {
        if (!themify_is_woocommerce_active()) {
            return true;
        }
        return current_user_can('manage_options') && self::enable_ajax_add_to_cart();
    }
}
