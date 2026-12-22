<?php
// wordpress-plugin/quickpick-ai/quickpick-ai.php
/**
 * Plugin Name: QuickPick AI for WooCommerce
 * Plugin URI: https://quickpick.ai
 * Description: Connects your WooCommerce store to QuickPick AI: a guided shopping assistant widget. Requires a QuickPick account (SaaS) — this plugin loads a script from app.quickpick.ai and exchanges store data with the QuickPick API to power the widget. See the "Privacy / External services" section of the readme for details.
 * Version: 1.0.3
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * WC requires at least: 8.0
 * Author: QuickPick
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: quickpick-ai-for-woocommerce
 * Requires Plugins: woocommerce
 */

if (!defined('ABSPATH')) exit;

define('QUICKPICK_PLUGIN_VERSION', '1.0.3');
define('QUICKPICK_PLUGIN_FILE', __FILE__);
define('QUICKPICK_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('QUICKPICK_APP_BASE', apply_filters('quickpick_app_base', 'https://app.quickpick.ai'));

require_once QUICKPICK_PLUGIN_DIR . 'includes/class-connect.php';
require_once QUICKPICK_PLUGIN_DIR . 'includes/class-settings.php';
require_once QUICKPICK_PLUGIN_DIR . 'includes/class-feed.php';
require_once QUICKPICK_PLUGIN_DIR . 'includes/class-feed-endpoint.php';
require_once QUICKPICK_PLUGIN_DIR . 'includes/class-widget.php';
require_once QUICKPICK_PLUGIN_DIR . 'includes/class-orders.php';

register_activation_hook(__FILE__, ['QuickPick_Feed', 'activate']);
register_deactivation_hook(__FILE__, ['QuickPick_Feed', 'deactivate']);

add_action('plugins_loaded', function () {
    QuickPick_Connect::init();
    QuickPick_Settings::init();
    QuickPick_Feed::init();
    QuickPick_Feed_Endpoint::init();
    QuickPick_Widget::init();
    if (class_exists('WooCommerce')) QuickPick_Orders::init();
});
