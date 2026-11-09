<?php
// wordpress-plugin/quickpick-ai/includes/class-widget.php
if (!defined('ABSPATH')) exit;

/**
 * Enqueues the QuickPick widget script site-wide on the front end when the
 * store is connected and the widget toggle is on. No other logic — theming
 * and behavior are entirely server-driven via the app's widget-config
 * endpoint.
 */
class QuickPick_Widget {

    public static function init(): void {
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue']);
    }

    public static function enqueue(): void {
        if (is_admin()) return;
        if (!QuickPick_Connect::is_connected()) return;
        if (!QuickPick_Settings::widget_enabled()) return;

        wp_enqueue_script(
            'quickpick-widget',
            trailingslashit(QUICKPICK_APP_BASE) . 'widget.js',
            [],
            QUICKPICK_PLUGIN_VERSION,
            true,
        );
        wp_script_add_data('quickpick-widget', 'async', true);
        add_filter('script_loader_tag', [__CLASS__, 'add_attributes'], 10, 2);
    }

    public static function add_attributes(string $tag, string $handle): string {
        if ($handle !== 'quickpick-widget') return $tag;
        return str_replace(
            ' src=',
            ' data-tenant-id="' . esc_attr(QuickPick_Connect::tenant_id()) . '" src=',
            $tag,
        );
    }
}
