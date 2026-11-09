=== QuickPick AI for WooCommerce ===
Contributors: quickpickai
Tags: woocommerce, ai, chatbot, product recommendations, shopping assistant
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The chatbot that asks first: an AI shopping assistant that recommends products from your own WooCommerce catalog.

== Description ==

QuickPick AI asks shoppers a short multiple-choice diagnostic and recommends
1-3 products from your own catalog, grounded in your real inventory (no
hallucinated products, prices, or links).

This plugin:

* Adds the QuickPick chat widget to your storefront.
* Generates a product feed from your WooCommerce catalog so QuickPick can
  index it (or lets you point QuickPick at a feed from another plugin).
* Connects your store to your QuickPick account.

Requires a free or paid QuickPick account at https://quickpick.ai.

== Privacy / External services ==

This plugin connects your site to the QuickPick AI service (app.quickpick.ai):

* It loads a JavaScript widget from `https://app.quickpick.ai/widget.js` on
  your storefront pages, so shoppers' browsers make requests directly to
  QuickPick while using the widget.
* It sends your store's public product data (titles, descriptions, prices,
  images, stock status, category — the same information visible on your
  storefront) to the QuickPick API so it can be indexed for recommendations.
* On connecting, it shares your site's URL with QuickPick to link the
  connection to your account.

See QuickPick's terms of service and privacy policy at https://quickpick.ai/legal.

== Frequently Asked Questions ==

= Does it make up products or prices? =

No. Recommendations are copied from your own catalog: real names, prices and links. The AI only writes a short reason for each pick.

= Do I need a QuickPick account? =

Yes. The plugin connects your store to your QuickPick account at https://quickpick.ai/business. You can start on the free plan with no credit card.

= Can I use my own product feed? =

Yes. Use the built-in feed generated from WooCommerce, or paste the URL of a feed from another plugin under Settings → QuickPick AI.

= What happens when a shopper needs a person? =

The assistant answers delivery, returns and product questions from your store's own information, and hands the shopper over to your team when a person is needed.

== Screenshots ==

1. Asks first: a few short questions instead of a search box. (Illustrative example)
2. Recommends only products from your own catalog, with real prices and links. (Illustrative example)
3. Answers questions from your store information and hands over to your team when needed. (Illustrative example)

== Installation ==

1. Install and activate the plugin.
2. Go to Settings → QuickPick AI and click "Connect to QuickPick".
3. Log in to (or create) your QuickPick account and approve the connection.
4. The widget appears on your storefront automatically once connected.

== Changelog ==

= 1.0.0 =
* Initial release.
