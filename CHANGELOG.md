# Changelog

## [2.0.0](https://github.com/hsrcpay/wp-plugin/compare/v1.0.0...v2.0.0) (2026-12-28)


### ⚠ BREAKING CHANGES

* store connection_id and use PHP SDK 4 ([#11](https://github.com/hsrcpay/wp-plugin/issues/11))

### Features

* store connection_id and use PHP SDK 4 ([#11](https://github.com/hsrcpay/wp-plugin/issues/11)) ([bb9c815](https://github.com/hsrcpay/wp-plugin/commit/bb9c8158cd588fc9a4bfe8c9d20580bb3e981dec))

## [1.0.0](https://github.com/hsrcpay/wp-plugin/compare/v0.1.1...v1.0.0) (2026-12-22)


### ⚠ BREAKING CHANGES

* hsrcpay_webhook_* actions receive the event as an array.

### Features

* use the generated PHP SDK, partial refunds and linked customers ([#8](https://github.com/hsrcpay/wp-plugin/issues/8)) ([749f5a8](https://github.com/hsrcpay/wp-plugin/commit/749f5a8959ad7aa1425c0ff8e2da0c41e14858d2))

## [0.1.1](https://github.com/hsrcpay/wp-plugin/compare/v0.1.0...v0.1.1) (2026-12-11)


### Bug Fixes

* give the plugin its own Plugin URI, separate from the Author URI ([#5](https://github.com/hsrcpay/wp-plugin/issues/5)) ([b9cb536](https://github.com/hsrcpay/wp-plugin/commit/b9cb536440baf3159659ba7f21719801f6024a50))

## 0.1.0 (2026-12-11)


### Features

* HSRC Pay plugin for WordPress and WooCommerce ([a1026ef](https://github.com/hsrcpay/wp-plugin/commit/a1026efb873e6bcf205672f6379eb97b00af085e))
* HSRC Pay plugin for WordPress and WooCommerce ([62faa8a](https://github.com/hsrcpay/wp-plugin/commit/62faa8a999226f697a719f01655722a3c03aeee4))


### Bug Fixes

* escape exception messages and verify nonces inline for Plugin Check ([744e617](https://github.com/hsrcpay/wp-plugin/commit/744e617ea6a033e5af3dbab257d45c62428f3da9))
* mark the escaped OAuth exchange error for Plugin Check ([c243d00](https://github.com/hsrcpay/wp-plugin/commit/c243d002cbd9780e6cf7d773af0f6f8a2123bf7e))
