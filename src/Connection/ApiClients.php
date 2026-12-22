<?php

declare(strict_types=1);

namespace HsrcpayWp\Connection;

use HsrcpayWp\Vendor\Hsrcpay\HsrcpayClient;

/** Gives the services an API client that is ready to call. */
interface ApiClients
{
    /**
     * @throws ConnectionException when the site is not connected or the installation was revoked
     */
    public function client(): HsrcpayClient;
}
