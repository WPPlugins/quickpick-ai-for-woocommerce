<?php
// wordpress-plugin/quickpick-ai/includes/class-settings.php
if (!defined('ABSPATH')) exit;

/**
 * Settings -> QuickPick AI admin page: connect button/status, feed source
 * choice, widget toggle, and a read-only status panel pulled from the app.
 */
class QuickPick_Settings {

    const OPTION_FEED_SOURCE = 'quickpick_feed_source'; // 'builtin' | 'custom'
    const OPTION_CUSTOM_FEED_URL = 'quickpick_custom_feed_url';
    const OPTION_WIDGET_ENABLED = 'quickpick_widget_enabled';
    const OPTION_CATEGORY_BLOCK = 'quickpick_category_block';

    public static function init(): void {
        add_action('admin_menu', [__CLASS__, 'add_menu']);
        add_action('admin_init', [__CLASS__, 'handle_save']);
    }

    public static function add_menu(): void {
        add_options_page(
            'QuickPick AI',
            'QuickPick AI',
            'manage_woocommerce',
            'quickpick-ai',
            [__CLASS__, 'render_page'],
        );
    }

    public static function feed_source(): string {
        $value = get_option(self::OPTION_FEED_SOURCE, 'builtin');
        return in_array($value, ['builtin', 'custom'], true) ? $value : 'builtin';
    }

    public static function widget_enabled(): bool {
        return get_option(self::OPTION_WIDGET_ENABLED, '1') === '1';
    }

    /**
     * The inline question block above the product grid on category pages.
     * 'off' (default) | 'preview' (only logged-in shop managers see it, so the
     * look can be checked on the real theme first) | 'on' (everyone).
     * Older installs stored '0' / '1'.
     */
    public static function category_block_mode(): string {
        $v = get_option(self::OPTION_CATEGORY_BLOCK, 'off');
        if ($v === '1' || $v === 'on') return 'on';
        if ($v === 'preview') return 'preview';
        return 'off';
    }

    public static function category_block_enabled(): bool {
        return self::category_block_mode() !== 'off';
    }

    public static function handle_save(): void {
        if (!isset($_POST['quickpick_settings_nonce'])) return;
        if (!current_user_can('manage_woocommerce')) return;
        check_admin_referer('quickpick_save_settings', 'quickpick_settings_nonce');

        $feed_source = (isset($_POST['feed_source']) && $_POST['feed_source'] === 'custom') ? 'custom' : 'builtin';
        update_option(self::OPTION_FEED_SOURCE, $feed_source);

        if ($feed_source === 'custom') {
            $custom_url = isset($_POST['custom_feed_url']) ? esc_url_raw(wp_unslash($_POST['custom_feed_url'])) : '';
            update_option(self::OPTION_CUSTOM_FEED_URL, $custom_url);
        }

        update_option(self::OPTION_WIDGET_ENABLED, isset($_POST['widget_enabled']) ? '1' : '0');
        $block_mode = isset($_POST['category_block']) ? sanitize_key(wp_unslash($_POST['category_block'])) : 'off';
        update_option(self::OPTION_CATEGORY_BLOCK, in_array($block_mode, ['preview', 'on'], true) ? $block_mode : 'off');

        $synced = QuickPick_Feed::register_with_app();

        wp_safe_redirect(add_query_arg('quickpick_saved', $synced ? '1' : 'sync_failed', admin_url('options-general.php?page=quickpick-ai')));
        exit;
    }

    public static function render_page(): void {
        if (!current_user_can('manage_woocommerce')) wp_die('Insufficient permissions.');

        $connected = QuickPick_Connect::is_connected();
        $status = $connected ? self::fetch_status() : null;
        $revoked_remotely = $connected && $status === 'unauthorized';
        ?>
        <div class="wrap">
            <h1>QuickPick AI</h1>

            <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag from a redirect URL, not a state-changing request. ?>
            <?php if (isset($_GET['quickpick_error'])) : ?>
                <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag from a redirect URL, not a state-changing request. ?>
                <div class="notice notice-error"><p><?php echo esc_html(self::connect_error_message(sanitize_text_field(wp_unslash($_GET['quickpick_error'])))); ?></p></div>
            <?php endif; ?>
            <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag from a redirect URL, not a state-changing request. ?>
            <?php if (isset($_GET['quickpick_connected'])) : ?>
                <div class="notice notice-success"><p><?php esc_html_e('Connected to QuickPick.', 'quickpick-ai-for-woocommerce'); ?></p></div>
            <?php endif; ?>
            <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag from a redirect URL, not a state-changing request. ?>
            <?php if (isset($_GET['quickpick_saved'])) : ?>
                <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag from a redirect URL. ?>
                <?php if ($_GET['quickpick_saved'] === 'sync_failed') : ?>
                    <div class="notice notice-warning"><p><?php esc_html_e('Settings saved, but QuickPick could not be reached to update your feed. Check the feed URL and click Save again.', 'quickpick-ai-for-woocommerce'); ?></p></div>
                <?php else : ?>
                    <div class="notice notice-success"><p><?php esc_html_e('Saved. Your feed has been sent to QuickPick and products will sync shortly.', 'quickpick-ai-for-woocommerce'); ?></p></div>
                <?php endif; ?>
            <?php endif; ?>

            <?php if (!$connected) : ?>
                <p><?php esc_html_e('Connect this store to your QuickPick account to enable the shopping assistant widget. No account yet? You can create one on the next screen.', 'quickpick-ai-for-woocommerce'); ?></p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="quickpick_connect_start" />
                    <?php wp_nonce_field('quickpick_connect_start'); ?>
                    <?php submit_button(__('Connect to QuickPick', 'quickpick-ai-for-woocommerce')); ?>
                </form>
            <?php else : ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php esc_html_e('Status', 'quickpick-ai-for-woocommerce'); ?></th>
                        <td>
                            <?php if ($revoked_remotely) : ?>
                                <p><strong><?php esc_html_e('Disconnected — please reconnect.', 'quickpick-ai-for-woocommerce'); ?></strong> <?php esc_html_e('QuickPick no longer recognizes this connection.', 'quickpick-ai-for-woocommerce'); ?></p>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <input type="hidden" name="action" value="quickpick_connect_start" />
                                    <?php wp_nonce_field('quickpick_connect_start'); ?>
                                    <?php submit_button(__('Connect to QuickPick', 'quickpick-ai-for-woocommerce')); ?>
                                </form>
                            <?php elseif (is_array($status)) : ?>
                                <p>
                                    <?php echo esc_html(sprintf(
                                        /* translators: 1: active/paused, 2: credit balance, 3: product count */
                                        __('Widget: %1$s · Credits: %2$d · Products indexed: %3$d', 'quickpick-ai-for-woocommerce'),
                                        $status['active'] ? __('active', 'quickpick-ai-for-woocommerce') : __('paused (out of credits or no products synced)', 'quickpick-ai-for-woocommerce'),
                                        (int) $status['credit_balance'],
                                        (int) $status['product_count'],
                                    )); ?>
                                </p>
                                <p>
                                    <?php echo esc_html(
                                        $status['last_sync_at']
                                            ? sprintf(
                                                /* translators: %s: date/time the feed was last synced */
                                                __('Last synced: %s', 'quickpick-ai-for-woocommerce'),
                                                $status['last_sync_at'],
                                            )
                                            : __('Not synced yet.', 'quickpick-ai-for-woocommerce'),
                                    ); ?>
                                </p>
                            <?php else : ?>
                                <p><?php esc_html_e('Could not load status from QuickPick.', 'quickpick-ai-for-woocommerce'); ?></p>
                            <?php endif; ?>
                            <p><a href="https://app.quickpick.ai" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Open QuickPick dashboard', 'quickpick-ai-for-woocommerce'); ?> &rarr;</a></p>
                        </td>
                    </tr>
                </table>

                <form method="post" action="">
                    <?php wp_nonce_field('quickpick_save_settings', 'quickpick_settings_nonce'); ?>
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><?php esc_html_e('Product feed', 'quickpick-ai-for-woocommerce'); ?></th>
                            <td>
                                <label>
                                    <input type="radio" name="feed_source" value="builtin" <?php checked(self::feed_source(), 'builtin'); ?> />
                                    <?php esc_html_e('Built-in QuickPick feed (generated from this store automatically)', 'quickpick-ai-for-woocommerce'); ?>
                                </label><br />
                                <label>
                                    <input type="radio" name="feed_source" value="custom" <?php checked(self::feed_source(), 'custom'); ?> />
                                    <?php esc_html_e('Custom feed URL', 'quickpick-ai-for-woocommerce'); ?>
                                </label>
                                <p id="quickpick-custom-url-row">
                                    <input type="url" name="custom_feed_url" class="regular-text" value="<?php echo esc_attr(get_option(self::OPTION_CUSTOM_FEED_URL, '')); ?>" placeholder="https://example.com/feed.xml" />
                                </p>
                                <p class="description">
                                    <?php esc_html_e('If you need real-time stock or custom field mapping, generate a feed with a dedicated plugin such as Product Feed PRO for WooCommerce (AdTribes) and paste its URL here.', 'quickpick-ai-for-woocommerce'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Widget', 'quickpick-ai-for-woocommerce'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="widget_enabled" <?php checked(self::widget_enabled()); ?> />
                                    <?php esc_html_e('Show the QuickPick widget on this site', 'quickpick-ai-for-woocommerce'); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Category pages', 'quickpick-ai-for-woocommerce'); ?></th>
                            <td>
                                <select name="category_block">
                                    <option value="off" <?php selected(self::category_block_mode(), 'off'); ?>><?php esc_html_e('Off', 'quickpick-ai-for-woocommerce'); ?></option>
                                    <option value="preview" <?php selected(self::category_block_mode(), 'preview'); ?>><?php esc_html_e('Preview: only shop managers who are logged in see it', 'quickpick-ai-for-woocommerce'); ?></option>
                                    <option value="on" <?php selected(self::category_block_mode(), 'on'); ?>><?php esc_html_e('On for everyone: a first question above the products', 'quickpick-ai-for-woocommerce'); ?></option>
                                </select>
                                <p class="description">
                                    <?php esc_html_e('Needs category questions switched on in your QuickPick dashboard (Settings, Where it opens). Start with Preview, look at a category page while logged in, then switch to On. To place it somewhere else, keep this Off and use the shortcode [quickpick_wizard]. Its width and spacing can be set with CSS (see the QuickPick help page).', 'quickpick-ai-for-woocommerce'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                    <p class="description"><?php esc_html_e('You are already connected. Changes below only take effect after you click the button.', 'quickpick-ai-for-woocommerce'); ?></p>
                    <?php submit_button(__('Save and sync feed', 'quickpick-ai-for-woocommerce')); ?>
                </form>
                <script>
                (function () {
                    var row = document.getElementById('quickpick-custom-url-row');
                    var radios = document.querySelectorAll('input[name="feed_source"]');
                    function sync() {
                        var custom = document.querySelector('input[name="feed_source"][value="custom"]').checked;
                        row.style.display = custom ? '' : 'none';
                    }
                    radios.forEach(function (r) { r.addEventListener('change', sync); });
                    sync();
                })();
                </script>

                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="quickpick_disconnect" />
                    <?php wp_nonce_field('quickpick_disconnect'); ?>
                    <?php submit_button(__('Disconnect', 'quickpick-ai-for-woocommerce'), 'delete'); ?>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Returns the decoded status payload on success, the string
     * 'unauthorized' when the app responded 401 (a revoked/invalid scoped
     * key — distinct from a generic failure so render_page() can prompt to
     * reconnect instead of showing "status unavailable"), or null for any
     * other failure (network error, non-200/401, malformed body).
     */
    /** Maps a ?quickpick_error= code to a merchant-facing message. */
    private static function connect_error_message(string $code): string {
        switch ($code) {
            case 'access_denied':
                return __('Connection was cancelled.', 'quickpick-ai-for-woocommerce');
            case 'state_mismatch':
                return __('Connection request expired or was tampered with — please try again.', 'quickpick-ai-for-woocommerce');
            case 'missing_code':
                return __('QuickPick did not send back a connection code — please try again.', 'quickpick-ai-for-woocommerce');
            case 'exchange_network_error':
                return __('Could not reach QuickPick from this server. Check that your host allows outbound HTTPS requests, then try again. (See your PHP error log for details.)', 'quickpick-ai-for-woocommerce');
            case 'exchange_failed':
                return __('QuickPick rejected the connection attempt. Please try again. (See your PHP error log for details.)', 'quickpick-ai-for-woocommerce');
            default:
                return __('Could not connect to QuickPick. Please try again.', 'quickpick-ai-for-woocommerce');
        }
    }

    private static function fetch_status() {
        $response = wp_remote_get(trailingslashit(QUICKPICK_APP_BASE) . 'api/plugin/status', [
            'headers' => ['Authorization' => 'Bearer ' . QuickPick_Connect::scoped_key()],
            'timeout' => 10,
        ]);
        if (is_wp_error($response)) return null;

        $code = wp_remote_retrieve_response_code($response);
        if ($code === 401) return 'unauthorized';
        if ($code !== 200) return null;

        $data = json_decode(wp_remote_retrieve_body($response), true);
        return is_array($data) ? $data : null;
    }
}
