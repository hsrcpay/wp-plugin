#!/bin/sh
# Prefixes the vendor namespaces into vendor-prefixed/ (HsrcpayWp\Vendor\...), so the Guzzle and PSR packages the SDK
# brings never clash with another plugin's copies. Strauss is pinned and downloaded once into bin/.
set -eu

STRAUSS_VERSION="0.32.0"
PHAR="$(dirname "$0")/strauss-${STRAUSS_VERSION}.phar"

if [ ! -f "$PHAR" ]; then
  curl -fsSL -o "$PHAR" "https://github.com/BrianHenryIE/strauss/releases/download/${STRAUSS_VERSION}/strauss.phar"
fi

php "$PHAR"
