# MousePlayer for WooCommerce

Session replay and heatmaps for WooCommerce: consent, masked checkout, the ecommerce funnel, and every order linked with its recording.

- Adds the MousePlayer snippet to the shop once a Channel ID is entered and tracking is switched on
- Waits for consent: blocking by your consent tool, the WP Consent API or automatic detection; Global Privacy Control means no recording
- Masks checkout, order confirmation, order tracking and My Account in the browser before anything is sent (classic and block pages); typing in shop forms is not recorded
- Sends `view_item_list`, `select_item`, `view_item`, `add_to_cart`, `begin_checkout` and `purchase` for the Standard Ecommerce Funnel; `purchase` once per order and not for failed or cancelled orders
- Excludes logged-in team members, single pages ("Do not record") and paths; masks any block with "Mask in MousePlayer recordings" or the block "Masked content"
- Setup score, setup steps, data flow diagram and a connection check without reloading the page; Site Health tests, dashboard widget, admin bar status and WP-CLI (`wp mouseplayer`)
- Optional `view_cart` and `remove_from_cart`, purchase statuses to choose, page context that follows the chosen variation, and CSS selectors of the shop elements for MousePlayer
- Orders linked with their recording (optional): "Watch the recording" on the order, in the order list and the preview, with retention, export and erasure
- Page inspector in the admin bar: a dry run that explains why a page is recorded and what a visit sends
- Cache-safe rules: content types, product categories, production only, end date; Global Privacy Control, Do Not Track, bots and an opt-out block decided in the browser
- Optional checkout and browsing events (shipping and payment, checkout errors, coupons, search, filters, checkout steps)
- Presets, change log with undo, settings search, Ctrl+S, record of processing draft, snippet preview, CSP sources, block editor panel, bulk actions, `wp mouseplayer doctor`
- Loads mp.js only from `https://www.mouseplayer.com/mp.js`; helps with domain verification and the privacy policy (suggested text, privacy link block and shortcode)

Needs a MousePlayer account (free plan available). Requires WordPress 6.5 and PHP 7.4; the ecommerce events need WooCommerce. Details in [readme.txt](readme.txt).

## License

GPL-2.0-or-later, see [LICENSE](LICENSE).
