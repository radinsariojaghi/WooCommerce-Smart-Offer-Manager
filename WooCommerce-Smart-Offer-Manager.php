<?php
/**
 * Plugin Name: WooCommerce Smart Offer Manager
 * Description: Create and manage discount campaigns in WooCommerce.
 * Version: 1.0.0
 * Author: Radsar
 * Text Domain: wcsom
 * Requires Plugins: woocommerce
 * Requires at least: 6.2
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

define('WCSOM_VERSION', '1.0.0');
define('WCSOM_PATH', plugin_dir_path(__FILE__));
define('WCSOM_URL', plugin_dir_url(__FILE__));

/**
 * Load plugin classes.
 */
function wcsom_load_classes() {

    require_once WCSOM_PATH . 'includes/class-wcsom-campaign.php';

    require_once WCSOM_PATH . 'includes/class-wcsom-admin.php';

    require_once WCSOM_PATH . 'includes/class-wcsom-discounts.php';

}

/**
 * Initialize the plugin.
 */
function wcsom_initialize() {

    if (!class_exists('WooCommerce')) {
        return;
    }

    wcsom_load_classes();

    $admin = new WCSOM_Admin();
    $admin->init();

    $discounts = new WCSOM_Discounts();
    $discounts->init();

}

add_action('plugins_loaded', 'wcsom_initialize');
