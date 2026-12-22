<?php

declare(strict_types=1);

namespace HsrcpayWp\Tests\Unit;

use HsrcpayWp\Config;
use HsrcpayWp\Connection\Secrets;
use HsrcpayWp\Tests\Support\FakeApi;
use HsrcpayWp\Tests\Support\FakeSite;
use HsrcpayWp\Webhooks\WebhookRegistrar;
use PHPUnit\Framework\TestCase;

final class WebhookRegistrarTest extends TestCase
{
    private FakeApi $api;
    private WebhookRegistrar $registrar;

    protected function setUp(): void
    {
        FakeSite::reset();
        $this->api = (new FakeApi())
            ->on('POST /v1/webhooks', ['id' => 'wh_1'])
            ->on('GET /v1/webhooks/wh_1/secret', ['secret' => 'whsec_1']);
        $this->registrar = new WebhookRegistrar($this->api, new Secrets(static fn (): string => 'salt'));
    }

    public function testRegistersOnceAndKeepsTheSecret(): void
    {
        self::assertTrue($this->registrar->ensure('ac_1'));
        self::assertTrue($this->registrar->ensure('ac_1'));
        self::assertCount(2, $this->api->calls);
        self::assertSame(Config::WEBHOOK_EVENTS, $this->api->body('POST /v1/webhooks')['enabled_events']);
        self::assertSame('whsec_1', $this->registrar->secretFor('ac_1'));
    }

    public function testAnUpdateChangesTheEventsOfTheRegisteredWebhook(): void
    {
        $this->registrar->ensure('ac_1');
        FakeSite::$options[WebhookRegistrar::OPTION]['ac_1']['events'] = ['payment.succeeded'];
        $this->api->on('PATCH /v1/webhooks/wh_1', ['id' => 'wh_1'])->on('PUT /v1/webhooks/wh_1', ['id' => 'wh_1']);

        $this->registrar->ensure('ac_1');

        self::assertSame(['enabled_events' => Config::WEBHOOK_EVENTS], end($this->api->calls)[1]);
        self::assertSame('whsec_1', $this->registrar->secretFor('ac_1'));
    }
}
