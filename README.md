# HSRC Pay for WordPress

One plugin for every WordPress site:

- **Any site:** the "HSRC Pay payment button" block and the `[hsrcpay_payment_link id="pml_..." label="Pay now"]`
  shortcode open an HSRC Pay payment link (`<api>/pml/<id>`, a hosted checkout).
- **WooCommerce (loaded only when WooCommerce is active):** a payment method for the classic and the block checkout,
  order status synced from the API (shopper return + webhooks), full and partial refunds in both directions, the
  signed-in shopper linked to an HSRC Pay customer, HPOS compatible.

Built on the official PHP SDK ([`hsrcpay/hsrcpay-php`](https://github.com/hsrcpay/php-sdk)).

## How it connects

The site connects through OAuth 2.0 authorization code + PKCE under the fixed public client id
`hsrcpay_wordpress` (`src/Config.php`), the `wordpress` integration of HSRC Pay. No API key or client secret is ever
entered or stored. Settings > HSRC Pay > Connect sends the admin to the dashboard consent page; the redirect returns to
`wp-admin/admin-post.php?action=hsrcpay_oauth_callback`, whose origin is the site HSRC Pay records.

- Tokens live in `wp_options`, encrypted with a key derived from the site's auth salt (`src/Connection/Secrets.php`).
- Access tokens last 15 minutes; refresh tokens rotate on every use. Refreshes run under a database lock
  (`TokenStore::lock`), because reusing a refresh token revokes the installation.
- Test mode sends calls to a sandbox account (`ac_test_...`) of the connected live account.
- A webhook per used account points at `/wp-json/hsrcpay/v1/webhook` (https sites only). Verified events fire
  `hsrcpay_webhook_event` and `hsrcpay_webhook_{type}` actions.

`HSRCPAY_API_BASE_URL` and `HSRCPAY_DASHBOARD_URL` in `wp-config.php` point the plugin at another environment.

## Not built

- **Customer wallets** (pay with balance, refund to balance, top-up): the `wordpress` integration has no `wallet`
  permission at HSRC Pay.
- **Authorize now, capture later:** the integration has no payment `capture` permission.
- **Subscriptions and saved cards:** need off-session charges, which no live HSRC Pay provider supports yet.
- Coupons, taxes and line items are not sent: HSRC Pay gets the order total.

## Development

```sh
composer install   # also prefixes vendor namespaces into vendor-prefixed/ (Strauss)
composer test
composer build     # dist/hsrcpay.zip
```

The SDK and its Guzzle/PSR dependencies are prefixed to `HsrcpayWp\Vendor\...` so they never clash with another
plugin's copies: import SDK classes as `HsrcpayWp\Vendor\Hsrcpay\...`.

## Releases

- Conventional commits on `main`; release-please keeps a release PR (versions in `hsrcpay.php` and the block,
  `CHANGELOG.md`). Merging it tags `vX.Y.Z` and creates the GitHub release.
- The release workflow builds the plugin, runs WordPress Plugin Check on it and attaches `hsrcpay.zip` to the
  release. That zip installs in wp-admin and is the file to submit at
  <https://wordpress.org/plugins/developers/add/>. `readme.txt`'s `Stable tag` is stamped from the version at build.
- After WordPress.org approves the plugin: add the secrets `SVN_USERNAME` and `SVN_PASSWORD` and the repository
  variable `WPORG_DEPLOY=true`; every release then also deploys to the WordPress.org SVN
  (`10up/action-wordpress-plugin-deploy`). Store banners and icons go in `.wordpress-org/`.

## License

GPL-2.0-or-later. The bundled PHP SDK is MIT.
