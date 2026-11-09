<?php
// wordpress-plugin/quickpick-ai/includes/class-feed-endpoint.php
if (!defined('ABSPATH')) exit;

/**
 * Serves the cached feed file: a REST route, with a `?quickpick_feed=`
 * query-var fallback for sites where the REST API is disabled or blocked.
 */
class QuickPick_Feed_Endpoint {

    public static function init(): void {
        add_action('rest_api_init', [__CLASS__, 'register_route']);
        add_filter('query_vars', [__CLASS__, 'add_query_var']);
        add_action('template_redirect', [__CLASS__, 'maybe_serve_fallback']);
    }

    public static function register_route(): void {
        register_rest_route('quickpick/v1', '/feed/(?P<token>[a-zA-Z0-9]+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'serve'],
            'permission_callback' => '__return_true',
            'args' => [
                'token' => ['required' => true],
            ],
        ]);
    }

    public static function add_query_var(array $vars): array {
        $vars[] = 'quickpick_feed';
        return $vars;
    }

    public static function maybe_serve_fallback(): void {
        $token = get_query_var('quickpick_feed');
        if (empty($token)) return;
        self::stream((string) $token);
        exit;
    }

    public static function serve(WP_REST_Request $request) {
        self::stream((string) $request->get_param('token'));
        exit;
    }

    private static function stream(string $token): void {
        $expected = QuickPick_Feed::token();
        if (empty($expected) || !hash_equals($expected, $token)) {
            status_header(404);
            exit;
        }

        QuickPick_Feed::ensure_fresh();

        $path = QuickPick_Feed::feed_path();
        if (!file_exists($path)) {
            status_header(404);
            exit;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        WP_Filesystem();
        global $wp_filesystem;

        header('Content-Type: application/xml; charset=UTF-8');
        header('Cache-Control: public, max-age=3600');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- streaming the raw XML feed file verbatim, not HTML.
        echo $wp_filesystem->get_contents($path);
    }
}
