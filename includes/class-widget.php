<?php
// wordpress-plugin/quickpick-ai/includes/class-widget.php
if (!defined('ABSPATH')) exit;

/**
 * Enqueues the QuickPick widget script site-wide on the front end when the
 * store is connected and the widget toggle is on. Theming and behavior are
 * entirely server-driven via the app's widget-config endpoint.
 *
 * Also places the inline question block: the [quickpick_wizard] shortcode, and
 * (setting "Category pages") the same placeholder above the product grid on
 * product category pages. The placeholder is an empty div; widget.js draws
 * into it only when the store and that category have category questions on.
 */
class QuickPick_Widget {

    public static function init(): void {
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue']);
        add_shortcode('quickpick_wizard', [__CLASS__, 'shortcode']);
        // Registered late (template_redirect) so a theme's functions.php can filter the hook first:
        //   add_filter('quickpick_block_hook', fn() => 'woocommerce_archive_description');
        add_action('template_redirect', [__CLASS__, 'register_auto_insert']);
    }

    public static function register_auto_insert(): void {
        $hook = (string) apply_filters('quickpick_block_hook', 'woocommerce_before_shop_loop');
        $priority = (int) apply_filters('quickpick_block_priority', 5);
        add_action($hook, [__CLASS__, 'auto_insert'], $priority);
    }

    /** True once the placeholder was printed on this page, so a shortcode and the setting never show two. */
    private static bool $placed = false;

    private static function placeholder(): string {
        if (self::$placed) return '';
        self::$placed = true;
        // Inline display: some themes hide empty divs (div:empty{display:none}) and the widget fills this one later.
        return '<div data-quickpick-block style="display:block"></div>';
    }

    private static function can_place(): bool {
        return !is_admin() && QuickPick_Connect::is_connected() && QuickPick_Settings::widget_enabled();
    }

    public static function shortcode(): string {
        if (!self::can_place()) return '';
        return self::placeholder();
    }

    /** "Category pages" setting: first page of a product category, above the grid. */
    public static function auto_insert(): void {
        if (!self::can_place() || !QuickPick_Settings::category_block_enabled()) return;
        // Preview: the public sees nothing until the store owner has checked it on the real theme.
        if (QuickPick_Settings::category_block_mode() === 'preview' && !current_user_can('manage_woocommerce')) return;
        if (!function_exists('is_product_category') || !is_product_category() || is_paged()) return;
        echo self::placeholder(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup, no input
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
