<?php
// wordpress-plugin/quickpick-ai/includes/class-orders.php
if (!defined('ABSPATH')) exit;

/**
 * Revenue attribution. The widget sets a first-party `qp_attr` cookie (the
 * shopper's session id) when they click a recommended product. We copy it onto
 * the order at checkout, then report the order to the app once it is paid so
 * the merchant's dashboard can show orders and revenue from the assistant.
 */
class QuickPick_Orders {

    const COOKIE = 'qp_attr';
    const META_SESSION = '_quickpick_session';
    const META_REPORTED = '_quickpick_reported';

    public static function init(): void {
        add_action('woocommerce_checkout_create_order', [__CLASS__, 'capture_session'], 10, 1);
        add_action('woocommerce_store_api_checkout_order_processed', [__CLASS__, 'capture_session'], 10, 1);
        add_action('woocommerce_payment_complete', [__CLASS__, 'report_by_id'], 10, 1);
        add_action('woocommerce_order_status_processing', [__CLASS__, 'report_by_id'], 10, 1);
        add_action('woocommerce_order_status_completed', [__CLASS__, 'report_by_id'], 10, 1);
        add_action('woocommerce_order_status_cancelled', [__CLASS__, 'report_cancelled'], 10, 1);
        add_action('woocommerce_order_status_refunded', [__CLASS__, 'report_cancelled'], 10, 1);
    }

    /** Copies the attribution cookie onto the order, if it looks like ours. */
    public static function capture_session($order): void {
        if (!$order instanceof WC_Order) return;
        if (empty($_COOKIE[self::COOKIE])) return;
        $session = sanitize_text_field(wp_unslash($_COOKIE[self::COOKIE]));
        if (!preg_match('/^qp_[a-z0-9]{4,64}$/', $session)) return;
        $order->update_meta_data(self::META_SESSION, $session);
        // The classic hook runs before the order is saved; the Store API one after.
        if ($order->get_id()) $order->save();
    }

    public static function report_by_id($order_id): void {
        if (!QuickPick_Connect::is_connected()) return;
        $order = wc_get_order($order_id);
        if (!$order) return;

        $session = (string) $order->get_meta(self::META_SESSION);
        if ($session === '' || $order->get_meta(self::META_REPORTED)) return;

        $response = wp_remote_post(trailingslashit(QUICKPICK_APP_BASE) . 'api/plugin/order', [
            'headers' => [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . QuickPick_Connect::scoped_key(),
            ],
            'body' => wp_json_encode([
                'order_id' => (string) $order->get_id(),
                'session_id' => $session,
                'total' => (float) $order->get_total(),
                'currency' => $order->get_currency(),
            ]),
            'timeout' => 5,
        ]);

        // Only mark reported on a definitive answer; a network error or 5xx is
        // retried on the next status change. The endpoint is idempotent anyway.
        if (!is_wp_error($response)) {
            $code = wp_remote_retrieve_response_code($response);
            if ($code === 200 || $code === 400) {
                $order->update_meta_data(self::META_REPORTED, '1');
                $order->save();
            }
        }
    }

    /**
     * A cancelled or fully refunded order must stop counting as revenue. Runs
     * for any order that carried an attribution cookie, even one never reported
     * as paid: the store script may already have reported it from the
     * thank-you page. Clearing META_REPORTED lets the order be reported again
     * if it is later moved back to a paid status.
     */
    public static function report_cancelled($order_id): void {
        if (!QuickPick_Connect::is_connected()) return;
        $order = wc_get_order($order_id);
        if (!$order) return;
        if ((string) $order->get_meta(self::META_SESSION) === '') return;

        $response = wp_remote_post(trailingslashit(QUICKPICK_APP_BASE) . 'api/plugin/order/cancel', [
            'headers' => [
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . QuickPick_Connect::scoped_key(),
            ],
            'body' => wp_json_encode(['order_id' => (string) $order->get_id()]),
            'timeout' => 5,
        ]);

        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $order->delete_meta_data(self::META_REPORTED);
            $order->save();
        }
    }
}
