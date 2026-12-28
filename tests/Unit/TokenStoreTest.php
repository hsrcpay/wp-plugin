<?php

declare(strict_types=1);

namespace HsrcpayWp\Tests\Unit;

use HsrcpayWp\Connection\Connection;
use HsrcpayWp\Connection\ConnectionState;
use HsrcpayWp\Connection\Secrets;
use HsrcpayWp\Connection\TokenStore;
use HsrcpayWp\Settings;
use HsrcpayWp\Support\SystemClock;
use HsrcpayWp\Tests\Support\FakeSite;
use PHPUnit\Framework\TestCase;

final class TokenStoreTest extends TestCase
{
    private TokenStore $store;

    protected function setUp(): void
    {
        FakeSite::reset();
        $this->store = new TokenStore(new Secrets(static fn (): string => 'salt-a'), new SystemClock());
    }

    public function testRoundTripStoresTheConnectionId(): void
    {
        $state = new ConnectionState('con_1', 'access', 'refresh', 1000, ['ac_1']);
        $this->store->save($state);

        self::assertSame('con_1', FakeSite::$options[TokenStore::OPTION]['connection_id']);
        self::assertEquals($state, $this->store->load());
    }

    public function testATokenAnswerIsStored(): void
    {
        $connection = new Connection($this->store, new Settings(), new SystemClock());
        $answer = ['connection_id' => 'con_1', 'access_token' => 'access', 'refresh_token' => 'refresh', 'expires_in' => 60, 'accounts' => [['account_id' => 'ac_1']]];
        (new \ReflectionMethod($connection, 'store'))->invoke($connection, $answer);

        self::assertSame('con_1', $this->store->load()?->connectionId);
        self::assertSame('refresh', $this->store->load()?->refreshToken);
    }
}
