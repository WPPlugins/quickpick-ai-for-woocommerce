=== QuickPick AI for WooCommerce ===
Contributors: quickpickai
Tags: woocommerce, ai, chatbot, product recommendations, shopping assistant
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 8.0
Stable tag: 1.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The chatbot that asks first: an AI shopping assistant that recommends products from your own WooCommerce catalog.

== Description ==

QuickPick AI asks shoppers a short multiple-choice diagnostic and recommends
1-3 products from your own catalog, grounded in your real inventory (no
hallucinated products, prices, or links).

This plugin:

* Adds the QuickPick chat widget to your storefront.
* Optionally shows a first question above the products on category pages (setting "Category pages", or the shortcode `[quickpick_wizard]`).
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

1. The chat button opens on your storefront with quick starting points for shoppers.
2. Asks first: a short question with answer options taken from your own catalog.
3. Recommends products from your catalog, with real names, prices and links.

== Installation ==

1. In WordPress, go to Plugins → Add New and search for "QuickPick AI for WooCommerce". Click Install Now, then Activate. (Or choose Upload Plugin and upload the plugin zip.)
2. Go to Settings → QuickPick AI and click "Connect to QuickPick".
3. Log in to QuickPick, or create a free account if you do not have one yet, and approve the connection. You return to WordPress connected.
4. The widget appears on your storefront automatically once connected.

== Changelog ==

= 1.0.3 =
* New: an optional question block above the products on category pages. Turn it on under Settings → QuickPick AI → Category pages (choose Preview first to see it only while logged in), or place it yourself with the `[quickpick_wizard]` shortcode. Developers can move it with the `quickpick_block_hook` filter. It needs category questions switched on in your QuickPick dashboard.
* New: products with options (size, power, colour) now send each variation in the feed with its own price, stock and link, so the assistant can recommend a specific one. Products with more than 30 variations are still sent as one item.

= 1.0.2 =
* New QuickPick accounts created while connecting are taken through store setup (language, platform, support contact) after connecting.
* Settings: the custom feed URL only shows when selected, the button is now "Save and sync feed", and you are told if the feed could not be sent to QuickPick.

= 1.0.1 =
* Connect screen now tells new merchants they can create an account during connection.
* Installation steps: install from the plugin directory first, zip upload as the alternative.

= 1.0.0 =
* Initial release.
