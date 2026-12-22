<?php
// wordpress-plugin/quickpick-ai/includes/class-feed.php
if (!defined('ABSPATH')) exit;

/**
 * Builds the Google Shopping-style XML feed from wc_get_products() and
 * writes it to a cached file under wp-content/uploads/quickpick/{token}/.
 * One row per parent product (v1: no per-variation rows — see the design
 * doc's "Feed contents" section); variation options reach the feed as the
 * parent's attribute values instead.
 */
class QuickPick_Feed {

    const OPTION_FEED_TOKEN = 'quickpick_feed_token';
    const CRON_HOOK = 'quickpick_rebuild_feed';
    const STALE_AFTER_SECONDS = 36 * HOUR_IN_SECONDS;

    public static function init(): void {
        add_action(self::CRON_HOOK, [__CLASS__, 'rebuild']);
    }

    public static function activate(): void {
        if (!get_option(self::OPTION_FEED_TOKEN)) {
            update_option(self::OPTION_FEED_TOKEN, wp_generate_password(32, false), false);
        }
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time(), 'daily', self::CRON_HOOK);
        }
    }

    public static function deactivate(): void {
        wp_clear_scheduled_hook(self::CRON_HOOK);
    }

    public static function token(): string {
        return (string) get_option(self::OPTION_FEED_TOKEN, '');
    }

    private static function feed_dir(): string {
        $upload_dir = wp_upload_dir();
        return trailingslashit($upload_dir['basedir']) . 'quickpick/' . self::token();
    }

    public static function feed_path(): string {
        return trailingslashit(self::feed_dir()) . 'feed.xml';
    }

    public static function feed_url(): string {
        return trailingslashit(rest_url('quickpick/v1')) . 'feed/' . self::token();
    }

    /** True if the cached feed is missing or older than the staleness window. */
    public static function needs_rebuild(): bool {
        $path = self::feed_path();
        if (!file_exists($path)) return true;
        return (time() - filemtime($path)) > self::STALE_AFTER_SECONDS;
    }

    public static function ensure_fresh(): void {
        if (self::needs_rebuild()) self::rebuild();
    }

    /** Regenerates the cached feed file from the current catalog. */
    public static function rebuild(): void {
        if (!class_exists('WooCommerce')) return;

        $xml = self::build_xml();
        $dir = self::feed_dir();
        if (!wp_mkdir_p($dir)) return;

        // index.html guards against directory listing on servers without one.
        if (!file_exists(trailingslashit($dir) . 'index.html')) {
            @file_put_contents(trailingslashit($dir) . 'index.html', '');
        }
        @file_put_contents(self::feed_path(), $xml);
    }

    public static function build_xml(): string {
        $products = wc_get_products([
            'status' => 'publish',
            'visibility' => 'catalog',
            'limit' => -1,
            'return' => 'objects',
        ]);

        $items = '';
        foreach ($products as $product) {
            if (!$product->is_purchasable()) continue;
            $items .= self::variation_items($product) ?: self::product_item($product);
        }

        return '<?xml version="1.0" encoding="UTF-8"?>' .
            '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel>' .
            '<title>' . self::cdata(get_bloginfo('name')) . '</title>' .
            '<link>' . esc_url(home_url()) . '</link>' .
            $items .
            '</channel></rss>';
    }

    /** Variable products with more variations than this stay one plain item (the app groups at most 30). */
    private const MAX_VARIATIONS = 30;

    /**
     * One item per visible, purchasable variation of a variable product, all
     * sharing g:item_group_id = the parent id, each with its own price, stock,
     * variant label ("3.5kW") and a link that preselects its options. Returns
     * '' (caller emits the plain parent item) for simple products, a variable
     * product with fewer than 2 or more than MAX_VARIATIONS usable variations.
     */
    private static function variation_items(WC_Product $product): string {
        if (!$product instanceof WC_Product_Variable) return '';
        $ids = $product->get_children();
        if (count($ids) < 2 || count($ids) > self::MAX_VARIATIONS) return '';

        $items = '';
        $count = 0;
        foreach ($ids as $id) {
            $variation = wc_get_product($id);
            if (!$variation instanceof WC_Product_Variation) continue;
            if (!$variation->variation_is_visible() || !$variation->is_purchasable()) continue;
            $items .= self::product_item($product, $variation);
            $count++;
        }
        return $count >= 2 ? $items : '';
    }

    /** "3.5kW" or "Red / M": the variation's chosen attribute values, in the store's own wording. */
    private static function variant_label(WC_Product_Variation $variation): string {
        $values = [];
        foreach ($variation->get_variation_attributes(false) as $name => $value) {
            if ($value === '') continue;
            $taxonomy = str_replace('attribute_', '', $name);
            $term = taxonomy_exists($taxonomy) ? get_term_by('slug', $value, $taxonomy) : false;
            $values[] = $term && !is_wp_error($term) ? $term->name : $value;
        }
        return implode(' / ', $values);
    }

    private static function product_item(WC_Product $product, ?WC_Product_Variation $variation = null): string {
        $source = $variation ?: $product;
        $price = $source->get_price();
        $currency = get_woocommerce_currency();
        $description = wp_strip_all_tags($product->get_short_description() ?: $product->get_description());
        $category = self::primary_category($product);
        // A variation's permalink carries its attribute_* query, so the shopper lands on that option.
        $link = add_query_arg('utm_source', 'quickpick_ai', $variation ? $variation->get_permalink() : get_permalink($product->get_id()));
        $image_id = $source->get_image_id() ?: $product->get_image_id();
        $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'full') : '';

        return '<item>' .
            '<g:id>' . self::cdata((string) $source->get_id()) . '</g:id>' .
            ($variation ? '<g:item_group_id>' . self::cdata((string) $product->get_id()) . '</g:item_group_id>' .
                '<g:variant_label>' . self::cdata(self::variant_label($variation)) . '</g:variant_label>' : '') .
            '<g:title>' . self::cdata($product->get_name()) . '</g:title>' .
            '<g:description>' . self::cdata($description) . '</g:description>' .
            '<g:link>' . self::cdata($link) . '</g:link>' .
            '<g:image_link>' . self::cdata((string) $image_url) . '</g:image_link>' .
            '<g:price>' . self::cdata($price !== '' ? $price . ' ' . $currency : '') . '</g:price>' .
            '<g:availability>' . self::cdata($source->is_in_stock() ? 'in stock' : 'out of stock') . '</g:availability>' .
            '<g:product_type>' . self::cdata($category) . '</g:product_type>' .
            self::brand_element($product) .
            self::attribute_details($product) .
            '</item>';
    }

    /**
     * Full category path ("Shoes > Running > Trail"). WordPress returns a
     * product's terms in no meaningful order, so take Yoast's primary category
     * when one is set, otherwise the deepest assigned category, skipping the
     * store's default "Uncategorized" unless it is the only one.
     */
    private static function primary_category(WC_Product $product): string {
        $terms = get_the_terms($product->get_id(), 'product_cat');
        if (!is_array($terms) || empty($terms)) return '';

        $primary_id = (int) get_post_meta($product->get_id(), '_yoast_wpseo_primary_product_cat', true);
        $default_id = (int) get_option('default_product_cat', 0);

        $best = null;
        $best_depth = -1;
        foreach ($terms as $term) {
            if ($term->term_id === $primary_id) {
                $best = $term;
                break;
            }
            if ($term->term_id === $default_id && count($terms) > 1) continue;
            $depth = count(get_ancestors($term->term_id, 'product_cat', 'taxonomy'));
            if ($depth > $best_depth) {
                $best = $term;
                $best_depth = $depth;
            }
        }
        if (!$best) return '';

        $names = [];
        foreach (array_reverse(get_ancestors($best->term_id, 'product_cat', 'taxonomy')) as $ancestor_id) {
            $ancestor = get_term($ancestor_id, 'product_cat');
            if ($ancestor && !is_wp_error($ancestor)) $names[] = $ancestor->name;
        }
        $names[] = $best->name;
        return implode(' > ', $names);
    }

    /** Brand taxonomies: WooCommerce core (9.6+), Perfect Brands, YITH Brands. */
    private static function brand_element(WC_Product $product): string {
        foreach (['product_brand', 'pwb-brand', 'yith_product_brand'] as $taxonomy) {
            if (!taxonomy_exists($taxonomy)) continue;
            $names = wp_get_post_terms($product->get_id(), $taxonomy, ['fields' => 'names']);
            if (is_array($names) && !empty($names)) {
                return '<g:brand>' . self::cdata(implode(', ', $names)) . '</g:brand>';
            }
        }
        return '';
    }

    /**
     * Product attributes (global pa_* and per-product ones) plus tags, as
     * Google's <g:product_detail> name/value pairs. A variable product's
     * variation attributes list every option, so "Size: 40, 41, 42" covers
     * the variations even though they are not separate feed rows.
     */
    private static function attribute_details(WC_Product $product): string {
        $details = '';
        foreach ($product->get_attributes() as $attribute) {
            if (!$attribute instanceof WC_Product_Attribute) continue;
            if (!$attribute->get_visible() && !$attribute->get_variation()) continue;

            $values = $attribute->is_taxonomy()
                ? wc_get_product_terms($product->get_id(), $attribute->get_name(), ['fields' => 'names'])
                : $attribute->get_options();
            $details .= self::detail(wc_attribute_label($attribute->get_name(), $product), $values);
        }

        $tags = wp_get_post_terms($product->get_id(), 'product_tag', ['fields' => 'names']);
        if (is_array($tags)) $details .= self::detail('Tags', $tags);

        return $details;
    }

    private static function detail(string $name, array $values): string {
        $values = array_slice(array_filter(array_map('trim', array_map('strval', $values))), 0, 30);
        if ($name === '' || empty($values)) return '';
        return '<g:product_detail>' .
            '<g:attribute_name>' . self::cdata($name) . '</g:attribute_name>' .
            '<g:attribute_value>' . self::cdata(implode(', ', $values)) . '</g:attribute_value>' .
            '</g:product_detail>';
    }

    private static function cdata(string $value): string {
        return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $value) . ']]>';
    }

    /** Tells the app which feed URL to sync from — the built-in one, or the merchant's custom URL. */
    public static function register_with_app(): bool {
        if (!QuickPick_Connect::is_connected()) return false;

        $feed_source = QuickPick_Settings::feed_source();
        $feed_url = $feed_source === 'custom'
            ? get_option(QuickPick_Settings::OPTION_CUSTOM_FEED_URL, '')
            : self::feed_url();
        if (empty($feed_url)) return false;

        $response = wp_remote_post(trailingslashit(QUICKPICK_APP_BASE) . 'api/plugin/register', [
            'headers' => [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . QuickPick_Connect::scoped_key(),
            ],
            'body' => wp_json_encode([
                'feed_url' => $feed_url,
                'site_url' => home_url(),
            ]),
            'timeout' => 15,
        ]);

        // This used to be fire-and-forget: the response was discarded, so a
        // rejected registration failed completely silently — the settings page
        // still said "saved" while the app never learned the feed URL and the
        // widget kept serving a stale catalog. Same reasoning as the /connect
        // exchange logging in class-connect.php.
        //
        // Failures worth surfacing: the app now validates feed_url/site_url as
        // http(s)-only, so a custom feed URL using another scheme (esc_url_raw
        // permits mailto:, feed:, ftp: and more) is a 400; a revoked or stale
        // scoped key is a 401; and site_url must match the origin approved at
        // connect time, which a changed home_url() (domain move, http->https)
        // will fail with a 400.
        if (is_wp_error($response)) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional: only the PHP error log surfaces this failure reason to whoever can act on it.
            error_log('[QuickPick] feed registration request failed: ' . $response->get_error_message());
            return false;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        if ($status_code < 200 || $status_code >= 300) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional: only the PHP error log surfaces this failure reason to whoever can act on it.
            error_log(sprintf(
                '[QuickPick] feed registration rejected (HTTP %d): %s (feed_url=%s, site_url=%s)',
                $status_code,
                wp_remote_retrieve_body($response),
                $feed_url,
                home_url()
            ));
            return false;
        }

        return true;
    }
}
