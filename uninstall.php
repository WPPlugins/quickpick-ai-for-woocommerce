<?php
// wordpress-plugin/quickpick-ai/uninstall.php
if (!defined('WP_UNINSTALL_PLUGIN')) exit;

// Best-effort: tell the app to revoke this connection (and drop this site
// from the tenant's allowed_domains) before the option holding the scoped
// key is deleted below. uninstall.php runs standalone — the plugin's main
// file (and its QUICKPICK_APP_BASE constant) is not loaded here — so read
// the key directly and never block uninstall on the network call succeeding.
$quickpick_scoped_key = get_option('quickpick_scoped_key');
if (!empty($quickpick_scoped_key)) {
    $quickpick_app_base = apply_filters('quickpick_app_base', 'https://app.quickpick.ai');
    wp_remote_post(trailingslashit($quickpick_app_base) . 'api/plugin/revoke', [
        'headers' => ['Authorization' => 'Bearer ' . $quickpick_scoped_key],
        'timeout' => 10,
        'blocking' => false,
    ]);
}

delete_option('quickpick_tenant_id');
delete_option('quickpick_scoped_key');
delete_option('quickpick_connect_state');
delete_option('quickpick_feed_token');
delete_option('quickpick_feed_source');
delete_option('quickpick_custom_feed_url');
delete_option('quickpick_widget_enabled');
delete_option('quickpick_category_block');

wp_clear_scheduled_hook('quickpick_rebuild_feed');

// Remove the cached feed file and its token-named directory.
$quickpick_upload_dir = wp_upload_dir();
$quickpick_feed_root = trailingslashit($quickpick_upload_dir['basedir']) . 'quickpick';
if (is_dir($quickpick_feed_root)) {
    require_once ABSPATH . 'wp-admin/includes/file.php';
    if (WP_Filesystem()) {
        global $wp_filesystem;
        $wp_filesystem->delete($quickpick_feed_root, true);
    }
}
