=== MousePlayer for WooCommerce ===
Contributors: lwitsolutions
Tags: woocommerce, session replay, heatmaps, conversion funnel, analytics
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Session replay and heatmaps for WooCommerce: consent, masked checkout, the ecommerce funnel, and every order linked with its recording.

== Description ==

[MousePlayer](https://www.mouseplayer.com/) records how visitors use a website and lets you watch the sessions back, with heatmaps, funnels and a timeline of what happened. This plugin connects a WooCommerce shop to MousePlayer without editing the theme, and brings the recordings to where you work: open an order and watch the visit that led to it.

**Highlights**

* **Watch the recording of an order.** Optional: the order, the order list (column and filter) and the order preview show "Watch the recording". The link is removed after a retention you choose and is part of the WordPress personal data export and erasure.
* **Page inspector** in the admin bar: why a page is recorded or not, what this browser would do, which events and context a visitor's visit sends, and what is masked, highlighted on the page. A dry run: nothing is loaded from MousePlayer and nothing is sent.
* **Checkout insight:** shipping and payment choice, checkout errors (field names only) and the checkout sections as MousePlayer steps, so you see where buyers stop.
* **Rules that work with any page cache:** content types, product categories, production only, an end date, Global Privacy Control, Do Not Track, bots, and an opt-out button for visitors.
* **Presets, change log with old and new values, undo (also of a reset), search, keyboard save** and a draft record of processing (Art. 30 GDPR) that follows your settings.

**What the plugin does**

* **Adds the MousePlayer snippet** to every page of the shop once you enter the Channel ID of your MousePlayer project and switch tracking on.
* **Waits for consent.** The MousePlayer script, loaded from mouseplayer.com, waits for a positive consent signal before it starts recording, and the plugin hands shop events to it only after that. Choose how the signal comes: your consent tool blocks the snippet until the visitor agrees (Consented.eu, Usercentrics, Cookiebot, OneTrust, consentmanager, Borlabs Cookie, Complianz), the WP Consent API, or automatic detection and your own banner. The MousePlayer script treats a Global Privacy Control signal of the browser as no consent (see the MousePlayer privacy policy).
* **Masks checkout, order confirmation, order tracking and My Account.** The content of these pages is replaced by asterisks in the browser before the recording is sent, so names, addresses and email addresses shown there are not part of the recording. Shop events such as `purchase` are sent separately, see External services. Optionally the cart page as well. Works with the classic shortcodes and with the cart, checkout and order confirmation blocks.
* **Keeps typing out of the recording.** Typing in checkout, address and account fields (classic and block checkout, login, registration, account details, addresses, order tracking) is not recorded at all. Independently of this plugin, the MousePlayer script replaces what is typed into password and payment fields with asterisks before it is sent (see the MousePlayer privacy policy), and card fields of payment services such as Stripe or PayPal usually run in their own frames.
* **Sends the six ecommerce events** that make up the Standard Ecommerce Funnel in MousePlayer: `view_item_list`, `select_item`, `view_item`, `add_to_cart`, `begin_checkout` and `purchase`, with prices, order value and currency if you want. `add_to_cart` works on product pages, with AJAX buttons and with the product blocks. `purchase` is sent once per order, only for the order statuses you choose (by default processing, completed and on hold), never for cancelled, failed, refunded or unpaid pending orders.
* **Optional extra events:** `view_cart` and `remove_from_cart` (off by default), shown in the event timeline of a session.
* **Sends the page context** (page type, product ID, category, stock status, cart size; with prices switched on also product price, cart value and currency), which MousePlayer uses to describe sessions. On variable products the context follows the chosen variation.
* **Marks the shop elements** of WooCommerce (prices, buttons, product images, variations, coupons, filters) for MousePlayer with CSS selectors, so that clicks and heatmaps name them correctly.
* **Excludes your team, pages and paths.** Logged-in users with the roles you choose (by default administrators and shop managers) are never recorded. Single pages, posts and products can be set to "Do not record" in the editor, in the admin bar or with a bulk action in the lists, and whole paths (for example `/wholesale/`), content types and product categories (with their subcategories) can be excluded in the settings.
* **Records when you want:** only on the production site (WP_ENVIRONMENT_TYPE) and, if you like, until an end date.
* **Respects the browser of the visitor:** with Global Privacy Control (on by default) or Do Not Track (optional) the MousePlayer script is not even loaded; bots, link previews and test robots are skipped. Visitors can opt out with the block "MousePlayer opt-out" or the shortcode `[mouseplayer_opt_out]`, and your team excludes its own browsers in the admin bar. All of this is decided in the browser, so it works with page caches.
* **Optional checkout and browsing events:** `add_shipping_info`, `add_payment_info`, `checkout_error`, `coupon_applied`, `coupon_removed`, `search` and `filter_products`, the checkout sections as steps, and whether a buyer is a new or returning customer. All off by default; coupon codes and search terms are sent only if you switch them on separately.
* **Masks parts of any page:** the block "Masked content" (optionally also keeping typing out), the switch "Mask in MousePlayer recordings" on every block, the CSS classes `mouseplayer-mask` and `mouseplayer-ignore` for any page builder, the shortcode `[mouseplayer_masked]`, CSS selectors in the settings, and the names of reviewers on product pages (on by default).
* **Shows the status** of the setup with a setup score, four setup steps and a diagram of where data goes, and checks the connection on request without reloading the page. With a read-only API key (Business and Enterprise plans) the check confirms the project, its domain and the latest recording.
* **Fits into WordPress:** Site Health tests, a dashboard widget (with the latest recordings on click, if you saved an API key), a status item and the page inspector in the admin bar, a MousePlayer box on orders, a panel in the block editor, bulk actions in the lists, WP-CLI commands (`wp mouseplayer`), presets, a change log with undo, export, import and reset of the settings, and an optional daily connection check.
* **For developers:** `mouseplayer_wc_track_event( 'name', $params )` in PHP and `mouseplayerWc.track( 'name', { … } )` in JavaScript send your own events after consent; the filters `mouseplayer_wc_event_params`, `mouseplayer_wc_page_context` and `mouseplayer_wc_mask_selectors`, the actions `mouseplayer_wc_order_linked` and `mouseplayer_wc_settings_changed`, and the DOM events `mouseplayer_wc:event` and `mouseplayer_wc:exit_risk`.
* **Helps with the domain verification** of MousePlayer by adding the verification meta element to the home page.
* **Helps with your privacy policy**: a suggested text in Settings > Privacy > Policy guide that follows your settings, and the block "MousePlayer privacy link" or the shortcode `[mouseplayer_privacy_link]`, which link visitors to the MousePlayer page that shows the data recorded about their browser.

You need a MousePlayer account and a project for the domain of your shop. A free plan is available; the optional API key for the connection check needs a paid Business or Enterprise plan. Plans are listed on https://www.mouseplayer.com/.

== External services ==

This plugin connects your shop to **MousePlayer**, a session replay and analytics service operated by LW IT Solutions Company Lukas Wójcik, Łódź, Poland (www.mouseplayer.com). It is needed for the purpose of the plugin: recording sessions and showing them to you in MousePlayer.

**What is sent and when**

* No visitor data is sent while tracking is switched off or no Channel ID is set. The only request to MousePlayer then is "Check connection", and only when you click it (see below).
* When tracking is on, every front-end page of the shop loads the MousePlayer script from `https://www.mouseplayer.com/mp.js`, unless the visitor is a logged-in user with an excluded role, the page is excluded by a rule, or the browser of the visitor opted out, sends Global Privacy Control (or Do Not Track, if you switch that on) or is a bot (with "Skip bots" on). A small loader script of the plugin decides this in the browser and then adds mp.js. The address is fixed; there is no setting, constant or filter to load the script from elsewhere. Loading the script transmits the visitor's IP address and browser information to MousePlayer. If you choose the blocking option, the browser loads the script only after the visitor has agreed in your consent tool; with the WP Consent API and with automatic detection the script loads with the page and waits for a consent signal before it records.
* After the visitor has consented, the script sends the recording to MousePlayer: page addresses, the content of the pages as the visitor sees them (masked areas replaced by asterisks), clicks, taps, scrolling, mouse movements, window size, browser and device characteristics, the referrer, and a random visitor ID stored in the browser's local storage. Depending on your settings the plugin hands it the shop events (the six funnel events and, if switched on, `view_cart`, `remove_from_cart`, `add_shipping_info` and `add_payment_info` with the key of the method, `checkout_error` with the number of errors and the names of the fields, `coupon_applied` and `coupon_removed`, `search` with the number of results, `filter_products` with the sort key and the number of filters, and the checkout sections as steps) with product IDs, SKUs, variation IDs, brands, categories, product names, the name of the product list or category, quantities and numbers of items, prices, order number, order value and currency, the page context (with prices switched on including product price, cart value and currency, on variable products for the chosen variation), CSS selectors of the shop elements (with "Mark the shop elements" switched on; no content of the page), a pseudonymous customer ID for logged-in customers (derived from the user ID and a secret key of your site, never the email address), and only if you switch them on separately: coupon codes, search terms, and whether the buyer is a new or returning customer. Events of other plugins or your theme sent with `mouseplayer_wc_track_event()` or `mouseplayerWc.track()` follow the same consent. Once events have been handed over, the plugin keeps their IDs in the browser's session storage (key `mouseplayer_wc_sent`, until the tab is closed) so that none is sent twice.
* "Link orders with their recording" (off by default): after consent, the checkout page sends the MousePlayer session ID to your own site (admin-ajax.php), not to MousePlayer, and the new order keeps it as order meta until the retention you choose (90 days by default). The links "Watch the recording" open `https://www.mouseplayer.com/player` in your browser, where you need to be logged in to MousePlayer. The WordPress personal data export and erasure tools include this link.
* When you click "Check connection" on the settings page (or run `wp mouseplayer check`), your server sends a HEAD request to `https://www.mouseplayer.com/mp.js` to see whether the script is reachable. If you saved an API key, it also calls the MousePlayer REST API (`/api/v1/projects` and `/api/v1/projects/<channel ID>/sessions`) with that key and your Channel ID. Like every request WordPress makes, these carry your site address in the user agent. No visitor data is sent by this check. With "Check the connection once a day" switched on (off by default), your server runs the same check once a day by WP-Cron.
* With an API key saved, "Show the latest recordings" on the settings page and the dashboard widget calls `/api/v1/projects/<channel ID>/sessions` of the MousePlayer REST API, only when you click it, and shows the start time, duration, country and device of the latest sessions.
* mp.js is the recording runtime of the MousePlayer service and talks to the MousePlayer servers, so it is loaded from www.mouseplayer.com and not shipped with the plugin. The settings page, the event bridge, the block editor script and the privacy link script are files of the plugin; no other code, stylesheet or font is loaded from outside. The event bridge reads pending cart events from the cart fragments of your own shop; that request stays on your site.
* Site Health, the dashboard widget (except "Show the latest recordings"), the admin bar items, the page inspector, the setup score, the presets, the change log and all WP-CLI commands except `wp mouseplayer check` work with the saved settings only and send no request to MousePlayer. With the blocking option the plugin prints a small inline snippet that adds mp.js, because consent tools can only release blocked inline elements.
* The block "MousePlayer opt-out" and the shortcode `[mouseplayer_opt_out]` store the choice of the visitor only in the local storage of the browser (key `mouseplayer_wc_opt_out`); nothing is sent.
* The block "MousePlayer privacy link" and the shortcode `[mouseplayer_privacy_link]` link to `https://www.mouseplayer.com/my-data`. Once the MousePlayer script has started a recording, the link carries the random visitor ID of this browser, so that the page can show the data recorded about it; without a recording it leads to the general data access page. The visitor's browser opens it only when the visitor clicks the link.

Terms of service: https://www.mouseplayer.com/en/company/terms-of-service
Privacy policy: https://www.mouseplayer.com/en/company/privacy-policy

You are responsible for a legal basis for this processing (usually the visitor's consent) and for describing it in your own privacy policy.

== Installation ==

1. Install and activate the plugin. WooCommerce must be active.
2. In MousePlayer, create a project for the domain of your shop and copy its Channel ID (Project > Code).
3. Go to WooCommerce > MousePlayer, paste the Channel ID and choose how consent is given. With the default "Automatic detection or my own banner" and no supported consent tool, nothing is recorded until your own banner calls `MousePlayer.setConsent(true)` (see the FAQ).
4. Tick "Record sessions on this shop" and save.
5. Open the shop in a private window, accept the consent banner and click around. The session then appears in your MousePlayer project.

= How to use =

* WooCommerce > MousePlayer starts with the setup score, the setup steps (until all four are done) and the Status card: tiles for connection, consent, privacy and shop events, a list of what is set up, the "Check connection" button, the latest recordings (with an API key, on click) and a diagram of where data goes. "Presets" applies a tested combination (Maximum privacy, Balanced, Full insight) after showing what changes. Below, each settings section is a card that can be collapsed; "Search settings" (shortcut /) filters the rows, "Save Changes" (or Ctrl+S / Cmd+S) saves all of them, and the save bar names the unsaved changes.
* Connection: "Record sessions on this shop" switches tracking on, "Channel ID" connects the project; you can paste the whole MousePlayer snippet and only the Channel ID is kept. "API key (optional)" takes a read-only key (mp_ro_…) of a Business or Enterprise plan. Then "Check connection" tests whether the MousePlayer script is reachable and, with a key, confirms the project, its domain and the latest recording.
* Consent: choose "How consent is given"; with the blocking option also pick the "Consent tool". The time line under the options shows when the script loads and when recording starts.
* Privacy: "Do not record" lists the roles that are never recorded, "Masking" switches the masked pages and the recording of typing, "More masking" masks reviewer names and search fields, "Mask by CSS selector" takes one selector per line, "Browser signals" decides about Global Privacy Control, Do Not Track and bots, "Customer accounts" links recordings of logged-in customers with a pseudonym.
* Where and when: "Excluded paths" takes one path per line, "Content types not recorded" and "Product categories not recorded" exclude whole areas, "Recording period" limits recording to the production site and up to an end date.
* Orders and recordings: "Link orders with their recording" and the retention of the link.
* Shop events: "Events" switches the six funnel events, "More events" switches `view_cart` and `remove_from_cart`, "Checkout events" and "Browsing events" switch the optional events, "Counts as a purchase" picks the order statuses, "Data sent with events" decides whether prices, the page context and the element selectors are sent.
* Domain verification: paste the "Verification token" only if MousePlayer asks you to verify the domain (pasting the whole meta element works too).
* Testing: "Browser console" logs what the plugin hands to MousePlayer, for a test in a private window.
* Tools: copy the setup summary for a support request, the change log (open an entry for the old and new values) with "Undo the last save", the record of processing (copy or download), the snippet preview, the Content Security Policy sources, the settings as WP-CLI commands, export, import (paste or read a file) or reset the settings.
* On the shop: the admin bar item "MousePlayer" has "Inspect this page", "Do not record this page" and "Exclude this browser".
* Orders: the MousePlayer box, the column "Recording", the filter "With recording" and the order preview.
* In the block editor: the blocks "Masked content", "MousePlayer opt-out" and "MousePlayer privacy link", the switch "Mask in MousePlayer recordings" under Advanced of every block, and the panel "MousePlayer" with "Do not record this page" in the document settings (a box in the classic editor). In the lists of pages, posts and products: bulk actions and an optional column.
* WP-CLI: `wp mouseplayer status`, `doctor [--url=<url>]`, `enable`, `disable`, `get <key>`, `set <key> <value>`, `preset <name> [--dry-run]`, `undo`, `log`, `order <id>`, `check`, `export`, `import <file>` and `reset`.
* For your privacy policy, see Settings > Privacy > Policy guide, the block "MousePlayer privacy link" and the shortcode `[mouseplayer_privacy_link]`.

== Frequently Asked Questions ==

= Why do I not see my own visits? =

Logged-in administrators and shop managers are excluded by default. Test in a private window without logging in, and accept the consent banner there.

= Nothing is recorded. What should I check? =

First the status box on WooCommerce > MousePlayer, then "Check connection". The most common causes: no consent signal arrives (choose the right consent option, and in your consent tool make sure MousePlayer belongs to the category the visitor accepted), the MousePlayer project is registered for another domain, or the browser sends a Global Privacy Control signal.

= Which consent tools are supported? =

Blocking until consent is prepared for Consented.eu, Usercentrics, Cookiebot, OneTrust, consentmanager, Borlabs Cookie and Complianz. Automatic detection reads the decision from the same tools. Consent plugins that support the WP Consent API work through the statistics category. With your own banner, call `MousePlayer.setConsent(true)` after consent and `MousePlayer.setConsent(false)` on withdrawal, or push `['consent', true]` to `window.mp_q`.

= Are payment details or passwords recorded? =

The MousePlayer script replaces what is typed into password and payment fields with asterisks before it is sent. Card fields of payment services such as Stripe or PayPal usually run in frames of the payment service and are not part of the recording. With the default settings the checkout and account pages are masked and typing in shop forms is not recorded at all.

= Can I mask other parts of the shop? =

Yes. Put content into the block "Masked content", or switch on "Mask in MousePlayer recordings" under Advanced of any block. In templates, add the attribute `data-mp-mask` to any element to replace its content with asterisks in the recording, and `data-mp-ignore` to a form field to keep its input out of the recording.

= Can I keep MousePlayer off some pages completely? =

Yes. Tick "Do not record this page" in the box "MousePlayer" of a page, post or product, or add paths such as `/wholesale/` under Where and when > Excluded paths. On these pages the MousePlayer script is not loaded and no shop events are sent.

= Can I load mp.js from another address? =

No. The MousePlayer script is always loaded from `https://www.mouseplayer.com/mp.js`. The filter `mouseplayer_wc_script_attributes` only accepts `type`, `class` and `data-*` attributes that consent tools use; attributes that could name another script source are dropped.

= Will reloading the order confirmation page count the order twice? =

No. Each order is marked when its confirmation page is shown for the first time, and a reload does not send the purchase again. If the visitor has not consented on that first view, the purchase is not sent at all. Failed, cancelled, refunded and unpaid pending orders are not reported. By default orders on hold (for example bank transfer) count as purchases; under Shop events > Counts as a purchase you choose the statuses, and the filter `mouseplayer_wc_purchase_statuses` can change the list further.

= Does it work with page caching? =

Yes for product, category and other public pages. All rules of the settings depend only on the page, and the browser signals and the opt-out are checked in the browser, so cached pages stay correct. Cart, checkout and the order confirmation must not be cached, which is the default of WooCommerce and of common caching plugins.

= Does it work with the block checkout and HPOS? =

Yes. The plugin declares compatibility with the cart and checkout blocks and with order tables (HPOS).

= How can I switch tracking off for some requests? =

Use the filter `mouseplayer_wc_is_active`, for example `add_filter( 'mouseplayer_wc_is_active', '__return_false' );` on a staging site, or run `wp mouseplayer disable`.

= Can I watch the session in which an order was placed? =

Yes, with "Link orders with their recording" under Orders and recordings. After the buyer has consented, the checkout page reports the MousePlayer session ID to your shop, and the order shows "Watch the recording". Orders of buyers who did not consent have no link. Describe it in your privacy policy (the suggested text follows the setting).

= Why does a page not record? =

Open the page while logged in and choose MousePlayer > Inspect this page in the admin bar. The inspector names the reason (a rule, the page setting, the role, the browser) and shows what a visitor's visit would send. `wp mouseplayer doctor --url=<address>` explains it on the command line.

= Does Global Privacy Control stop recording? =

Yes. The MousePlayer script treats the signal as no consent, and with "Respect Global Privacy Control" (on by default) the plugin does not even load the script, so the IP address of these visitors does not reach mouseplayer.com.

= How do I test the setup? =

Use MousePlayer > Inspect this page in the admin bar for a dry run, or switch on Testing > Browser console, open the shop in a private window, accept the consent banner and open the developer tools: every shop event and page context the plugin hands to MousePlayer is logged with the prefix `[MousePlayer for WooCommerce]`. When logged in, the admin bar shows on every shop page whether it is recorded. Switch the console log off again after testing.

== Screenshots ==

1. Setup score, setup steps and the status with the connection check and the diagram of where data goes.
2. Consent options with the time line, and privacy with the masking preview.
3. Shop events with the funnel, purchase statuses and the example of the data sent.
4. Block editor: the block "Masked content", a paragraph with "Mask in MousePlayer recordings" and the privacy link block.
5. Dashboard widget with the setup score.
6. Page inspector in the admin bar: why a page is recorded and what a visit sends.
7. Order list with the column "Recording" and the filter.
8. Presets with the number of settings each one changes.
9. Tools: setup summary, change log with old and new values and undo, and the record of processing.

== Changelog ==

= 1.5.0 =
* Change log: each save can be opened and shows the old and the new value of every changed setting. A reset is logged, so "Undo the last save" brings the settings back (the API key is not kept).
* Masking preview: also lists reviewer names, typing in search fields and the number of your own CSS selectors, and follows these fields.
* Import: an exported file can be read in the browser (nothing is uploaded); empty input and invalid JSON get their own message.
* Settings page: setup steps lead to the first field of their section, "/" moves to the settings search, the search result uses the plural forms of every language, unsaved changes are marked in the browser tab, the connection check explains why it is not available without a Channel ID, event switches are named "Event …" in the change log and the save bar, the section bar no longer lets text shine through.
* Accessibility: descriptions are linked with their fields, links that open in a new tab say so to screen readers, unique IDs for the buttons and security fields of the page, Cmd+S named next to Ctrl+S, the setup score of the dashboard widget is read as a sentence, the version is labelled.
* Product categories: subcategories show their parent, up to 500 categories, product counts for screen readers.
* Setup notice: the X hides it for good, like the link.
* Inspector: copying shows an error if the browser does not allow it; Esc returns the focus to its button also when it opened by itself; empty states for shop elements; the same bot list as the loader (also GoogleOther and Google-InspectionTool); Do Not Track "yes" counts as in the loader.
* Opt-out button: if the browser blocks the local storage, the box says so instead of a button that cannot keep the choice; a note without JavaScript.
* Latest recordings: a failed request shows a message.
* Site Health: Info shows translated values (the copied report stays in English); a failed daily check is "recommended", not "critical".
* Blocks have previews in the inserter; the opt-out block uses the privacy icon.
* Robustness: form and query values that are not text are ignored, texts are cut without breaking multibyte characters, CookieYes is detected by its class as well.
* Latest recordings need the same right as the pages that show them (manage_options).
* Author URI points to the author's site.

= 1.4.0 =
* Orders and recordings (off by default): the session ID of the checkout is stored with the order; order box, order list column, filter and order preview link to the replay. Retention clean-up, personal data export and erasure, action mouseplayer_wc_order_linked.
* Page inspector in the admin bar (dry run, nothing loaded or sent), "Do not record this page" and "Exclude this browser" in the admin bar.
* Rules: content types, product categories with subcategories, production only, end date; Site Health test and doctor command explain them.
* Browser signals decided in the browser (cache-safe): Global Privacy Control (on), Do Not Track (off), bots and test robots (on); opt-out block and shortcode for visitors. mp.js is added by a small loader script of the plugin from the same fixed address.
* Optional events: add_shipping_info, add_payment_info, checkout_error (field names only), coupon_applied, coupon_removed, search, filter_products, checkout sections as steps, new or returning customer. Coupon codes and search terms only with their own switch. Items carry brand and variant.
* Masking: reviewer names (on), search fields, CSS selectors, the classes mouseplayer-mask and mouseplayer-ignore, the shortcode [mouseplayer_masked], "Also keep typing out" in the block "Masked content".
* Settings page: presets with a list of changes, settings search, collapsible sections, Ctrl+S, the save bar names the changes, detected consent plugins with "Use this setting", change log with undo, record of processing (Art. 30 GDPR) as a draft, snippet preview, CSP sources, settings as WP-CLI commands, latest recordings on click (API key), toasts, logical CSS properties for right-to-left languages, forced colors.
* Block editor panel "MousePlayer" in the document settings; bulk actions and an optional column in the lists of pages, posts and products.
* WP-CLI: doctor, preset, undo, log, order.
* Optional daily connection check by WP-Cron.
* For developers: mouseplayer_wc_track_event() and mouseplayerWc.track(), filters for event parameters, page context and mask selectors, DOM events mouseplayer_wc:event and mouseplayer_wc:exit_risk.
* The suggested privacy policy text and uninstall cover the new options.

= 1.3.0 =
* The MousePlayer script is always loaded from www.mouseplayer.com: the "Tracking host" field is removed and a saved value is ignored.
* Settings page: setup score, four setup steps, a replay animation in the head, a diagram of where data goes, the connection check without reloading the page, an "unsaved changes" save bar, and pasting the whole snippet or meta element keeps only the Channel ID or token.
* Tools: copy a setup summary (without the API key), export, import and reset the settings; confirmations in the plugin's own dialog.
* Blocks: "Masked content", "MousePlayer privacy link" and the switch "Mask in MousePlayer recordings" on every block.
* "Do not record this page" for pages, posts and products, and excluded paths; cart events from these pages are not handed over either.
* Purchase statuses can be chosen in the settings; a MousePlayer box on orders shows when the purchase was handed over.
* Optional events view_cart and remove_from_cart (off by default); add_to_cart from product blocks is handed over right away.
* The page context follows the chosen variation of variable products.
* "Mark the shop elements for MousePlayer": CSS selectors of WooCommerce prices, buttons, images, variations, coupons and filters (on by default; no page content is read).
* Only a read-only API key (mp_ro_) can be saved.
* In a network, super admins count as administrators on every site.
* Site Health tests and Info section, dashboard widget, admin bar status, setup notice, WP-CLI commands, browser console log for testing.
* The suggested privacy policy text follows the settings.
* Tested up to WordPress 7.2 and WooCommerce 11.3.

= 1.2.2 =
* Notices of the settings page no longer appear twice on the very first save.
* Texts about consent and payment fields describe what the MousePlayer script does instead of absolute promises.
* Readme: a "How to use" section, the plans, on-hold orders and why mp.js is loaded from MousePlayer. No change to what is sent.

= 1.2.1 =
* The Connection tile shows the result of the last connection check when that check found a problem, instead of "OK" next to a red check.
* The example of the data sent with events is valid JavaScript: commas between the keys and closed calls.
* Checkbox labels that wrap continue under the first line of the label, not under the checkbox.
* Typography: en dash instead of a hyphen in the page introduction and the funnel label. No change to what is sent.

= 1.2.0 =
* Consent: a time line per consent option shows when the MousePlayer script loads (and with it the IP address and browser information) and when recording starts.
* Privacy: a preview of what a recording shows of the checkout and the cart follows the masking options, including typing that is not recorded.
* Do not record: every role shows its number of user accounts, and a bar counts the accounts that are never recorded. The checkbox has room again and the text has the size of the rest of the page.
* Data sent with events: an example of a product page view shows which keys are sent and which are left out with the current settings.
* Funnel: a click on a step switches its event, a tooltip names the event and where it is sent, and the bars grow once when they come into view (not with reduced motion).
* Select fields no longer put their arrow right next to the text. No change to what is sent.

= 1.1.0 =
* Settings page: a status badge next to the title, tiles for connection, consent, privacy and shop events, and a section menu that stays in view.
* Every settings section is a card with an icon; the save button stays reachable at the bottom while scrolling.
* Shop events: a funnel diagram of the six steps that follows the checkboxes and shows which steps are switched off.
* Consent options as selectable cards, tracking as a switch, roles as chips; the Channel ID is checked while typing with the rule used on saving.
* Results of the connection check are coloured by status and show how long ago the check ran; the button shows that the check is running.
* Layout for phones and keyboard focus improved. No change to what is sent.

= 1.0.1 =
* Readme and settings texts describe exactly what is sent and when: which requests the MousePlayer script makes, what the plugin hands to it, and that Check connection contacts MousePlayer on click.
* mp.js is loaded with wp_enqueue_script (async) unless a consent tool has to block the snippet.
* Typing is kept out of the recording in all checkout and account forms, also without masking.
* Event IDs are kept in the session storage only after the event has been handed to MousePlayer.
* Answers of the MousePlayer API and add to cart data are sanitized where they are read.
* The API key is stored in its own option that is not autoloaded. Uninstalling cleans every site of a network and all order marks.

= 1.0.0 =
* First release.
* Consent options: blocking by the consent tool, WP Consent API, automatic detection.
* Masking of checkout, order confirmation, order tracking and My Account (classic and block), optional for the cart.
* Typing in shop forms is not recorded.
* Six ecommerce funnel events; add_to_cart also for AJAX buttons and product blocks; purchase once per order and not for failed or cancelled orders.
* Page context for MousePlayer.
* Excluded roles, status box, connection check with optional API key, domain verification, privacy policy text and privacy link shortcode.

== Upgrade Notice ==

= 1.5.0 =
Change log with old and new values, undo after a reset, file import, clearer masking preview and many accessibility fixes. Nothing new is sent to MousePlayer.

= 1.4.0 =
Orders linked with their recording, page inspector, cache-safe rules and browser signals, presets with undo. New data flows are off until you switch them on; Global Privacy Control is now respected before the script loads, and reviewer names are masked.

= 1.3.0 =
Fixed MousePlayer address, setup score and steps, blocks for masking, page and path exclusion, purchase statuses, Site Health and WP-CLI. New: element selectors for MousePlayer (on); view_cart and remove_from_cart stay off until you switch them on.

= 1.2.2 =
Notices on the first save appear once; clearer texts. No change to what is sent.

= 1.2.1 =
The Connection tile follows the last connection check, a valid event example and tidier checkbox labels. No change to what is sent.

= 1.2.0 =
Consent time line, masking preview, event example and account counts per role. No change to what is sent.

= 1.1.0 =
Clearer settings page with status tiles and a funnel diagram. No change to what is sent.

= 1.0.1 =
Exact texts about what is sent and when, mp.js loaded through wp_enqueue_script, typing kept out of all checkout and account forms. Your settings are kept.

= 1.0.0 =
First release.
