=== BBA Gift Options for WooCommerce ===
Contributors: amitworx
Tags: woocommerce, gift, gift message, gift wrap, checkout
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Gift messages, gift wrap and gift receipts for the WooCommerce Cart and Checkout blocks.

== Description ==

BBA Gift Options adds a complete gift flow to WooCommerce: a "This is a gift" option with recipient name and gift message, gift wrap with an optional fee, and a gift receipt without prices. It is built for the Cart and Checkout blocks first and also supports the classic checkout.

* **Gift details at checkout:** "This is a gift", the recipient's name and a gift message, on the Checkout block and the classic checkout. Labels and the message length are yours to set.
* **Gift wrap:** as many wrap styles as you like, each with a name, an image, a price and a tax class. The fee and total update at once, and past orders keep the wrap they were placed with.
* **Gift receipt:** a printable receipt without prices, for customers in My Account and for staff on the order screen.
* **Order display:** gift details show once in the admin order screen, order emails, the thank-you page and My Account.
* **Privacy:** gift recipients and messages are part of WordPress personal data export and erasure.
* **AI tools (optional, off by default):** AI agents and MCP clients can read and change the gift settings through the WordPress Abilities API, only when you allow it.
* Accessible (WCAG 2.2 AA), translation ready, HPOS compatible.

Free means free: every feature in this plugin is free, with no limits, no upgrade notices and no tracking.

Requires WooCommerce 10.1 or later.

== Screenshots ==

1. Checkout block: "This is a gift", recipient, gift message and the gift wrap choice with images and prices.
2. Choosing a wrap adds its fee to the order summary at once.
3. The classic checkout offers the same gift options and wrap choice.
4. WooCommerce → Settings → Gift options: labels, message length, gift receipt and as many wrap styles as you like.
5. The order screen shows the gift details and a Gift receipt button.
6. The printable gift receipt: recipient, message, items and wrap, without prices.

== Frequently Asked Questions ==

= What happens to my data if I delete BBA Gift Options? =

Deactivating BBA Gift Options removes nothing. Deleting it keeps your BBA Gift Options settings unless you turn on "Delete BBA Gift Options settings when the plugin is deleted" in WooCommerce → Settings → Gift options. Orders are never changed: gift messages, recipients and wrap choices stay on past orders.

= Can AI tools such as Claude configure BBA Gift Options? =

Yes, through the WordPress Abilities API (WordPress 6.9 or later). BBA Gift Options offers six abilities: get the settings, update the settings, and list, create, update or delete wrap styles. MCP clients reach them through the WordPress MCP Adapter plugin or a Jetpack / WordPress.com connection that supports abilities.

This is off by default. Turn on "Allow AI tools to read and change BBA Gift Options settings" in WooCommerce → Settings → Gift options → AI tools. Only users who can manage WooCommerce (administrators and shop managers) can use the abilities. They never see orders, gift messages or recipients, and they cannot change the AI tools switch or the uninstall setting. Each change is written to WooCommerce → Status → Logs (source "giftwell-abilities") with the user and the settings that changed.

To connect safely: use HTTPS, create a separate user with the Shop manager role for the AI tool, give the tool an application password for that user (Users → Profile → Application Passwords), and revoke it there when you no longer need it. Turning the switch off stops the abilities at once. BBA Gift Options itself makes no remote connections.

== Source code and build ==

The block editor and Checkout block scripts in `build/checkout-wrap/` are compiled. Their human-readable source ships with the plugin in `assets/src/checkout-wrap/`, together with `package.json` and `package-lock.json`. To rebuild them with Node.js 20 or later:

1. `npm ci`
2. `npm run build`

The build uses `@wordpress/scripts` (webpack), as listed in `package.json`. All other JavaScript and CSS in the plugin (`assets/js/`, `assets/css/`) is not compiled.

== Changelog ==

= 1.0.1 =
* Renamed to BBA Gift Options for WooCommerce (slug and text domain bba-gift-options). Settings and order data carry over unchanged.
* Fixed: no inline style or script tags; the gift wrap block renders its own escaped markup; the human-readable source of the block scripts ships in the plugin.

= 1.0.0 =
* First release: gift details, gift wrap with any number of styles, gift receipt, order display, privacy export and erasure, and optional AI tools through the WordPress Abilities API. Works on the Checkout block and the classic checkout.

== Upgrade Notice ==

= 1.0.1 =
First release on WordPress.org under the new name. Settings carry over; if you used Giftwell 1.0.0, deactivate it before activating this plugin.

= 1.0.0 =
First release.
