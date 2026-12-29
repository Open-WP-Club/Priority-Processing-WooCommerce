# WooCommerce Priority Processing

A WordPress plugin that adds a priority processing and express shipping option to WooCommerce checkout, allowing customers to pay an additional fee for faster order handling.

Current version: **1.11.0**

## Features

- **Priority Processing Option**: Add a checkbox at checkout for priority processing
- **Configurable Fee**: Set custom fee amounts with automatic cart updates
- **Fee Rules**: Fixed or percentage fee (with minimum/maximum), free above a subtotal, free for chosen roles or with a coupon, and excluded products/categories
- **Dispatch Schedule**: Working days and holidays move dispatch to the next working day, with an optional estimated dispatch date for customers
- **Handling Time Goal**: Overdue priority orders are flagged on the orders list with an admin warning, and the statistics compare completion times
- **Upgrade After Purchase**: Customers can add priority to a Processing/On hold order from My Account and pay the fee as a small separate order
- **Fee Refunds**: Removing priority from a paid order can refund the fee instead of only deleting the fee line
- **Flexible Display**: Customizable labels, descriptions, and section titles
- **Admin Integration**: Settings panel integrated with WooCommerce settings
- **Order Management**: Visual indicators for priority orders in admin
- **Motivational Messages**: Randomly rotated upsell messages on the cart page and product pages, with optional minimum order thresholds
- **Customer Account Badge**: Confirmation badge shown on the order view page in My Account for orders with priority processing
- **Modern Compatibility**: Supports both classic and block-based checkout
- **HPOS Ready**: Compatible with WooCommerce High-Performance Order Storage
- **Server-side Access Control**: Feature status, user permissions, and minimum order amount are enforced for classic AJAX, Store API, fees, and order creation
- **Scheduled Statistics**: Daily WooCommerce statistics refresh with transient caching

## Requirements

- WordPress 6.9+
- WooCommerce 9.0+ (tested up to 11.4)
- PHP 8.2+

## Installation

1. Upload the plugin files to `/wp-content/plugins/woocommerce-priority-processing/`
2. Activate the plugin through the WordPress admin
3. Go to **WooCommerce > Settings > Priority Processing** to configure settings

## Configuration

Navigate to **WooCommerce > Settings > Priority Processing** (sections: General, Fee Rules, Schedule, Order Handling, Access, Display, Messages, Badge, Statistics) to customize. The old **WooCommerce > Priority Processing** URL redirects there.

### Daily Limit & Cart Button

- **Daily Limit**: Cap the number of priority orders per day (0 = unlimited). Once reached the option is hidden for customers, the fee cannot be applied and a sold-out notice is shown. Orders already placed and manual admin changes are not affected.
- **Cart Page Button**: A one-click Add/Remove Priority Processing toggle on the classic cart and the Cart Block, with a footer fallback for themes/builders that bypass the WooCommerce hooks.
- **Order List**: A Priority filter (All / Priority only / Not priority) and bulk actions *Mark as priority* / *Remove priority* on the orders screen (HPOS and legacy storage).

### Fee Rules

- **Fee Type**: A fixed amount (General > Additional Fee) or a percentage of the products subtotal, with an optional minimum and maximum.
- **Free Above Subtotal**: Priority becomes free from this subtotal; below it the option shows a "Free for orders over …" hint.
- **Free for Roles**: Logged-in customers with these roles (e.g. wholesale, VIP) get priority for free.
- **Coupons**: Tick *Free priority processing* on a coupon's General tab to make priority free with that coupon.
- **Exclusions**: Tick *Exclude from priority processing* on a product's General tab, or choose **Excluded Categories** (subcategories included). The option is then hidden with a short explanation, and the server refuses the fee.
- **Fee Tax Status / Tax Class**: Charge the fee with or without tax, and choose its tax class (standard, reduced rate, …). Used for checkout, admin-added priority and upgrade orders.

A free priority order adds no fee line but is still flagged, counted in the statistics and in the daily limit.

### Schedule

- **Working Days** and **Holidays** (`YYYY-MM-DD` for one day, `MM-DD` for every year). Every day is a working day by default, so existing stores behave as before.
- After the same-day cutoff, on a day off or on a holiday the cutoff notice names the next working day ("Priority orders placed now ship on Monday, 28 December").
- **Show Dispatch Date**: Shows "Estimated dispatch with priority: today/tomorrow/…" at checkout and on the thank-you page. Every priority order stores its dispatch date, shown in the order's Priority box.

### Order Handling

- **Handling Time Goal (hours)**: Processing/On hold priority orders older than this are overdue. The orders list gets a *Priority* column ("Waiting 5 hours" / "Overdue: waiting 2 days"), an *Overdue priority* filter, and the dashboard, orders list and settings tab show a warning with a link to them.
- **Open Priority Orders First**: Lists Processing/On hold priority orders at the top of the orders list, unless you sort by a column.
- **Refund Fee on Removal**: Removing priority from a paid order creates a WooCommerce refund for the fee. The refund goes through the payment gateway when it supports refunds; otherwise it is recorded and an order note asks you to return the money manually. The paid fee line stays on the order. Unpaid orders lose the fee line as before.
- **Upgrade After Purchase**: Logged-in customers see a "Need it faster?" box on Processing/On hold orders in My Account, plus an *Add priority* action in their orders list. The fee is paid as a separate small order (only the fee line) on the standard "Pay for order" page, so the original payment is never changed. Once that order is paid, the original order becomes a priority order and the fee-only order is completed. If the fee rules make it free, priority is added straight away. Upgrades respect access roles, the daily limit and exclusions. Removing an upgraded priority with refunds on refunds the upgrade order.

The statistics add fee revenue this month, the priority rate over 30 days, average time to completion for priority and standard orders over 30 days, and the number of overdue orders.

Settings reference:

### Reports & Export

- **WooCommerce Analytics**: Analytics > Orders gets a *Priority* filter (All orders / Priority only / Not priority) that also applies to the charts, and a *Priority* column. The report's *Download* (CSV) includes the column.
- **Order export plugins**: *Advanced Order Export For WooCommerce* gets a *Priority* field (Yes/No).
- **WooCommerce Subscriptions**: Priority applies only to the order it was bought with; it is not copied to the subscription or its renewal orders.

### Basic Settings

- **Enable/Disable**: Toggle the priority processing feature
- **Fee Amount**: Set the additional charge (e.g., 5.00)
- **Section Title**: Customize the checkout section heading

### Display Options

- **Checkbox Label**: Text shown next to the checkbox
- **Description**: Help text displayed below the option
- **Fee Label**: How the fee appears in cart/order totals

### Motivational Messages

- **Cart Page Message**: Enable/disable an upsell message shown above the products table on the classic cart page or above the Cart Block
- **Product Page Message**: Enable/disable an upsell message shown under the "Add to cart" button on single product pages
- **Display Mode**: Show each message always, or only once the cart subtotal reaches a configurable minimum
- **Message Lists**: Enter one message per line for each location; a random one is picked on every page load, so you can add several variants
- Supports classic product templates and WooCommerce Add to Cart blocks on single product pages
- Cart Block messages update when quantities change or the cart crosses the configured threshold
- Ships with example English messages, translated to Bulgarian out of the box

Messages are disabled by default. Enable the main feature and each message location,
check guest access and allowed roles, and enter at least one non-empty message.
In threshold mode the cart subtotal must reach the configured amount; the product
price alone does not count. Missing message options on upgraded stores use the
default copy; deliberately empty lists remain empty. Custom theme or builder templates
must retain the WooCommerce hooks or supported blocks. Exclude cart and checkout
from full-page caching; cached product pages can also retain visitor-specific or
threshold-dependent messages.

### Customer Account Badge

- **Enable/Disable**: Toggle a confirmation badge on the order details view in My Account
- **Badge Label & Message**: Fully editable text
- Shown only on orders with priority processing, when customers revisit the order later (the checkout thank-you page already shows its own confirmation message)

## How It Works

### For Customers

1. During checkout, customers see the priority processing option
2. When selected, the fee is immediately added to their order total
3. Order proceeds with priority status for faster handling

### For Store Owners

- Priority orders are marked with ⚡ lightning bolt indicators
- Easy identification in order lists and individual order pages
- All settings managed through familiar WooCommerce interface

## Technical Features

- **AJAX Updates**: Smooth checkout experience without page reloads
- **Session Management**: Reliable state handling across checkout process
- **Security**: Proper nonce verification and data sanitization
- **Compatibility**: Works with popular themes and checkout customizations
- **Performance**: Lightweight implementation with minimal overhead

## Local Testing

### Unit Tests

The PHPUnit suite covers settings sanitization, permissions, checkout state,
fees, shipping metadata, account messages, order operations, statistics, and
REST API permissions.

PHPUnit 13 requires PHP 8.4.1 or newer for development. This does not change
the plugin's PHP 8.2 runtime requirement.

```bash
composer install
composer test
```

### JavaScript Tests

Use Node.js 22.19+ and pnpm 12.30.1 (pinned in `package.json`). The pnpm configuration
allows the Playground filesystem extension to use its prebuilt native binary.

```bash
pnpm install --frozen-lockfile
pnpm run test:js
```

The Node.js suite checks Cart Block Store API updates, threshold and permission
visibility, empty carts, plain-text rendering, DOM initialization, and single
AJAX requests after repeated classic checkout refreshes.

### WordPress and WooCommerce Integration Test

Docker, Node.js 22.19+ and pnpm 12.30.1 are required. `wp-env` creates an isolated local
site using PHP 8.4 and installs the latest WordPress and WooCommerce releases.

```bash
pnpm install --frozen-lockfile
pnpm run env:start
pnpm run test:integration
```

The integration smoke test verifies:

- WooCommerce and Priority Processing activation
- Plugin service initialization
- Daily statistics cron scheduling
- Priority fee creation in a real WooCommerce cart
- WooCommerce order creation and CRUD persistence
- Priority and express-service order metadata
- Priority-order queries through the WooCommerce storage API, including HPOS-compatible access
- Real Cart Block message rendering and Store API message data
- Threshold changes after quantity updates and denied guest access
- Product block fallback messages and duplicate prevention
- Cleanup of temporary products, cart items, orders, session state, and modified options
- Fee rules, exclusions, refunds, the upgrade flow, overdue detection, the HPOS sorting SQL, the new statistics and settings saving (`tests/integration/extras.php`)

Open the local site at `http://localhost:8888` and sign in with `admin` /
`password`.

```bash
pnpm run env:stop   # Stop the containers and preserve their data.
pnpm run env:clean  # Reset the development database and environment.
```

### End-to-End Tests (Playwright)

The e2e suite drives a real Chromium browser against the same `wp-env` site,
so it needs the environment running first.

```bash
pnpm run env:start
pnpm run test:e2e:install   # once: downloads the Chromium build Playwright uses
pnpm run test:e2e           # headless run
pnpm run test:e2e:ui        # interactive Playwright UI for debugging
```

It covers, as a guest shopper and as the admin:

- Classic (shortcode) checkout: toggling the fee, placing priority and regular orders, the thank-you notice, the minimum order amount and the cutoff notice
- Checkout Block: toggling the fee, state after reload, placing a priority order, guest access off
- Cart page button on the classic cart and the Cart Block, carrying the choice to checkout, cart/product messages (always and threshold mode)
- Daily limit: sold-out notices, hidden button, and a refused crafted AJAX request
- Admin: the order meta box, completed-order lock, orders list marker/filter/bulk action, the settings tab and statistics refresh
- Fee rules: percentage fee and its min/max clamp, free above a subtotal (classic and block), a free-priority coupon, an excluded product, an excluded parent category
- Access: plugin switched off, guests off on the classic checkout, a customer outside the allowed roles (incl. a refused crafted AJAX request), free priority for a role
- Schedule: estimated dispatch date at checkout and on the thank-you page, a holiday today, the cutoff notice on a day off
- Order handling: overdue flags, warning and filter, open priority orders first, the fee refund, the new settings sections and statistics
- Upgrade after purchase: a customer adds priority from My Account and pays the fee on the "Pay for order" page
- My Account priority badge, the `wpp/v1` statistics REST endpoints (anonymous refused, admin refresh), and the Bulgarian (`bg_BG`) storefront strings

`tests/e2e/mu-plugins/wpp-e2e-env.php` is mapped into the local site only. It adds
admin-only REST routes that seed a product, classic cart/checkout pages and orders,
and reset the plugin options before every test. The site's orders are deleted between
tests, so do not run the suite against data you want to keep. Failure traces,
screenshots and videos are written to `artifacts/` (git-ignored).

For a complete local check, run all suites:

```bash
composer test
pnpm run test:js
pnpm run test:integration
pnpm run test:e2e
```

## Admin Features

- **Visual Indicators**: Priority orders clearly marked with ⚡ symbol
- **Order Integration**: Priority status shown in order details
- **Settings Integration**: Native WooCommerce settings interface
- **Fallback Support**: Separate admin page if needed

## Changelog

### 1.11.0

- New: a "Keep data when the plugin is deleted" setting. Tick it to keep the settings and data when the plugin is deleted; unticked, deleting it removes them as before.
- Admin output is escaped.
- Requires PHP 8.2.
- Plugin header completed: requirements, licence and links.

### 1.10.0

- New: fee rules: percentage fee with minimum/maximum, free above a subtotal (with a "free over" hint), free for chosen roles, free-priority coupons, and products/categories excluded from priority.
- New: dispatch schedule: working days and holidays, a cutoff notice that names the next working day, and an optional estimated dispatch date at checkout and on the thank-you page.
- New: handling time goal: overdue priority orders are flagged in a new *Priority* column, with an *Overdue priority* filter and an admin warning. Statistics add fee revenue this month, the 30-day priority rate and average completion times.
- New: customers can add priority after purchase from My Account and pay the fee as a separate small order.
- New: open priority orders can be listed first on the orders list.
- New: tax status and tax class settings for the priority fee.
- New: WooCommerce Subscriptions: priority is no longer copied to subscriptions, renewal and resubscribe orders, so renewals do not become free priority orders.
- New: WooCommerce Analytics > Orders gets a Priority filter (also for the charts) and a Priority column, included in the CSV download. Advanced Order Export For WooCommerce gets a Priority field.
- New: removing priority from a paid order can refund the fee (through the gateway when supported).
- Translations: the template was regenerated (it still listed strings of the settings page removed in 1.9) and all new strings are translated to Bulgarian.
- Fix: the Checkout Block never showed the priority option (its inner block was never rendered). It now renders in the order summary.
- Fix: orders placed through the Checkout Block paid the fee but were not flagged as priority (no admin badge, statistics or daily-limit count).
- Fix: toggling priority in the Checkout Block no longer reloads the whole cart. It uses the Store API, so the address the customer typed is kept.
- Fix: the orders list showed the ⚡ twice (also on the Preview link).
- Fix: statistics "today / this week / this month" and the refresh time use the store timezone instead of UTC.
- Fix: PHP 8.6 deprecation (class constant named `NAMESPACE` in the REST controller).
- Fix: uninstall also removes the daily limit, cart button and daily counter data.
- Perf: the Checkout Block script no longer depends on `wp-components`. The default settings are written once per version, not on every admin request. Store API responses no longer re-register the checkout hooks.
- Dev: PHPUnit 13.5, @wordpress/env 12, pnpm 12.30, newer GitHub Actions, and patched transitive dev dependencies. Added the Playwright e2e suite (`pnpm run test:e2e`).

### 1.9.2

- Hide the priority message inside the WoodMart sticky add-to-cart bar (mobile), where it broke the layout. The message under the main add-to-cart button is unchanged.
- Add tests for the theme compatibility styles.

### 1.9.1

- Fully translate the cart button labels into Bulgarian ("Добави приоритетна обработка" / "Премахни приоритетната обработка") instead of mixing English and Bulgarian.
- Add translation tests: every template string must be translated, placeholders must match the source, and the compiled `.mo` must match the `.po`.

### 1.9.0

- Move settings into a native **WooCommerce > Settings > Priority Processing** tab with sections; the old page redirects.
- Add a one-click priority toggle on the cart page (classic cart and Cart Block).
- Add a daily limit for priority orders with a sold-out notice in classic and block checkout.
- Add an orders list filter and *Mark as priority* / *Remove priority* bulk actions (HPOS and legacy).
- Fix a fatal error when saving a settings section while fields were missing from the request.
- Add unit tests for every new feature plus integration tests (`pnpm test:integration`) covering both order storage modes.
- Complete the Bulgarian translation, including the checkout form and JS messages (error notices, "added to shipping" label), which are now translated server-side.

### 1.8.2

- Show the same-day cutoff notice (with live countdown) in the WooCommerce Checkout Block, exposed through the Store API.
- Add a footer fallback that places cart and product messages when a theme or layout builder (e.g. WoodMart) bypasses the WooCommerce hooks and blocks.
- Add tests for the fallback and the block cutoff data.
- Regenerate the translation template and complete the Bulgarian translation (all 167 strings).

### 1.8.1

- Fix missing motivational messages in the WooCommerce Cart Block and block product templates.
- Refresh Cart Block messages through Store API data after cart changes, respecting permissions and thresholds.
- Use default message copy when options have not yet been created after an upgrade.
- Avoid duplicate product notices and duplicate classic checkout AJAX requests.
- Render AJAX errors as plain text.
- Migrate development tooling and CI from npm to pnpm 12.9.1.
- Update wp-env, PHPUnit and transitive dependencies; pin patched same-major overrides for dependencies pinned upstream.
- Verified on WordPress 7.1.2 and WooCommerce 11.1.2.

<!-- OPENWPCLUB_SPONSORS_START -->
## Open-source supporters

These companies help keep Open WP Club plugins free and maintained.

<a href="https://openwpclub.com/sponsors/"><picture><source media="(prefers-color-scheme: dark)" srcset="https://openwpclub.com/sponsorship/supporters-dark.png"><img src="https://openwpclub.com/sponsorship/supporters.png" alt="Open WP Club supporters" width="960"></picture></a>

## Sponsored placements

Clearly labelled promotional campaigns, separate from our supporters.

<a href="https://openwpclub.com/advertise/"><picture><source media="(prefers-color-scheme: dark)" srcset="https://openwpclub.com/sponsorship/repos/priority-processing-woocommerce/campaigns-dark.png"><img src="https://openwpclub.com/sponsorship/repos/priority-processing-woocommerce/campaigns.png" alt="Open WP Club sponsored placements" width="960"></picture></a>

[Support our work](https://openwpclub.com/sponsors/) · [Discuss a campaign](https://openwpclub.com/advertise/)
<!-- OPENWPCLUB_SPONSORS_END -->

## License

Licensed under the Apache License 2.0. See [LICENSE](LICENSE) for details.

## Author

Created by [OpenWPClub.com](https://openwpclub.com)
