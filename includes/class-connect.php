<?php
// wordpress-plugin/quickpick-ai/includes/class-connect.php
if (!defined('ABSPATH')) exit;

/**
 * Authorization-code connect flow: builds the redirect to the app's /connect
 * page, handles the callback, and exchanges the one-time code for a scoped
 * key server-to-server (never through the merchant's browser).
 */
class QuickPick_Connect {

    const OPTION_TENANT_ID = 'quickpick_tenant_id';
    const OPTION_SCOPED_KEY = 'quickpick_scoped_key';
    const OPTION_STATE = 'quickpick_connect_state';

    public static function init(): void {
        add_action('admin_post_quickpick_connect_start', [__CLASS__, 'handle_start']);
        add_action('admin_post_quickpick_connect_callback', [__CLASS__, 'handle_callback']);
        add_action('admin_post_quickpick_disconnect', [__CLASS__, 'handle_disconnect']);
        add_filter('allowed_redirect_hosts', [__CLASS__, 'allow_app_redirect_host']);
    }

    /** Lets wp_safe_redirect() send the merchant's browser to the app's /connect screen. */
    public static function allow_app_redirect_host(array $hosts): array {
        $host = wp_parse_url(QUICKPICK_APP_BASE, PHP_URL_HOST);
        if ($host) $hosts[] = $host;
        return $hosts;
    }

    public static function is_connected(): bool {
        return (bool) get_option(self::OPTION_TENANT_ID) && (bool) get_option(self::OPTION_SCOPED_KEY);
    }

    public static function scoped_key(): string {
        return (string) get_option(self::OPTION_SCOPED_KEY, '');
    }

    public static function tenant_id(): string {
        return (string) get_option(self::OPTION_TENANT_ID, '');
    }

    /** Redirects the admin's browser to the app's /connect approval screen. */
    public static function handle_start(): void {
        if (!current_user_can('manage_woocommerce')) wp_die('Insufficient permissions.');
        check_admin_referer('quickpick_connect_start');

        $state = wp_generate_password(32, false);
        update_option(self::OPTION_STATE, $state, false);

        $callback = admin_url('admin-post.php?action=quickpick_connect_callback');
        $url = add_query_arg(
            [
                'site' => rawurlencode(home_url()),
                'callback' => rawurlencode($callback),
                'state' => rawurlencode($state),
            ],
            trailingslashit(QUICKPICK_APP_BASE) . 'connect',
        );

        wp_safe_redirect($url);
        exit;
    }

    /** Handles the redirect back from the app with ?code=&state= (or ?error=). */
    public static function handle_callback(): void {
        if (!current_user_can('manage_woocommerce')) wp_die('Insufficient permissions.');

        $settings_url = admin_url('options-general.php?page=quickpick-ai');

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below via hash_equals() against a server-stored one-time state value, not a nonce.
        $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
        $expected_state = get_option(self::OPTION_STATE, '');
        delete_option(self::OPTION_STATE);

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the state check above is this callback's CSRF protection; this just reads the app's own error code.
        if (isset($_GET['error'])) {
            wp_safe_redirect(add_query_arg('quickpick_error', 'access_denied', $settings_url));
            exit;
        }
        if (empty($state) || empty($expected_state) || !hash_equals($expected_state, $state)) {
            wp_safe_redirect(add_query_arg('quickpick_error', 'state_mismatch', $settings_url));
            exit;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the state check above is this callback's CSRF protection.
        $code = isset($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '';
        if (empty($code)) {
            wp_safe_redirect(add_query_arg('quickpick_error', 'missing_code', $settings_url));
            exit;
        }

        $response = wp_remote_post(trailingslashit(QUICKPICK_APP_BASE) . 'api/plugin/exchange', [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => wp_json_encode(['code' => $code]),
            'timeout' => 15,
        ]);
        // Logged via error_log() (PHP's default log, captured by most hosts
        // even without WP_DEBUG_LOG) because the failure reason otherwise
        // never reaches anyone who can act on it — a merchant only sees a
        // generic "could not connect" and we'd be debugging blind.
        if (is_wp_error($response)) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional: only the PHP error log surfaces this failure reason to whoever can act on it.
            error_log('[QuickPick] /connect exchange request failed: ' . $response->get_error_message());
            wp_safe_redirect(add_query_arg('quickpick_error', 'exchange_network_error', $settings_url));
            exit;
        }
        $status_code = wp_remote_retrieve_response_code($response);
        if ($status_code !== 200) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional: only the PHP error log surfaces this failure reason to whoever can act on it.
            error_log(sprintf(
                '[QuickPick] /connect exchange returned HTTP %d: %s',
                $status_code,
                wp_remote_retrieve_body($response),
            ));
            wp_safe_redirect(add_query_arg('quickpick_error', 'exchange_failed', $settings_url));
            exit;
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($data['tenant_id']) || empty($data['scoped_key'])) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional: only the PHP error log surfaces this failure reason to whoever can act on it.
            error_log('[QuickPick] /connect exchange returned a malformed body: ' . wp_remote_retrieve_body($response));
            wp_safe_redirect(add_query_arg('quickpick_error', 'exchange_failed', $settings_url));
            exit;
        }

        update_option(self::OPTION_TENANT_ID, sanitize_text_field($data['tenant_id']), false);
        update_option(self::OPTION_SCOPED_KEY, sanitize_text_field($data['scoped_key']), false);

        QuickPick_Feed::register_with_app();

        // A brand-new QuickPick workspace has no language, platform or support
        // contact yet. Send the merchant (still signed in to the app in this
        // browser) through the setup wizard instead of leaving them in WordPress.
        if (!empty($data['needs_setup'])) {
            wp_safe_redirect(trailingslashit(QUICKPICK_APP_BASE) . 'onboarding/setup?step=config');
            exit;
        }

        wp_safe_redirect(add_query_arg('quickpick_connected', '1', $settings_url));
        exit;
    }

    public static function handle_disconnect(): void {
        if (!current_user_can('manage_woocommerce')) wp_die('Insufficient permissions.');
        check_admin_referer('quickpick_disconnect');

        self::revoke_with_app();

        delete_option(self::OPTION_TENANT_ID);
        delete_option(self::OPTION_SCOPED_KEY);

        wp_safe_redirect(admin_url('options-general.php?page=quickpick-ai&quickpick_disconnected=1'));
        exit;
    }

    /**
     * Best-effort server-to-server call telling the app to revoke this
     * connection (and drop this site from the tenant's allowed_domains).
     * Never blocks local disconnect/uninstall on the network call succeeding.
     */
    public static function revoke_with_app(): void {
        $scoped_key = self::scoped_key();
        if (empty($scoped_key)) return;

        wp_remote_post(trailingslashit(QUICKPICK_APP_BASE) . 'api/plugin/revoke', [
            'headers' => ['Authorization' => 'Bearer ' . $scoped_key],
            'timeout' => 10,
            'blocking' => false,
        ]);
    }
}
