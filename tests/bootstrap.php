<?php

/** Loads the plugin with in-memory stand-ins for the WordPress and WooCommerce functions the tested classes call. */

declare(strict_types=1);

require dirname(__DIR__).'/vendor-prefixed/autoload.php';
require dirname(__DIR__).'/vendor/autoload.php';
require __DIR__.'/Support/wordpress.php';
