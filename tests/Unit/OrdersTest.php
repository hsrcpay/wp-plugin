<?php

declare(strict_types=1);

namespace HsrcpayWp\Tests\Unit;

use HsrcpayWp\Settings;
use HsrcpayWp\Support\SystemClock;
use HsrcpayWp\Tests\Support\FakeApi;
use HsrcpayWp\Tests\Support\FakeSite;
use HsrcpayWp\WooCommerce\Customers;
use HsrcpayWp\WooCommerce\Orders;
use HsrcpayWp\WooCommerce\RefundSync;
use PHPUnit\Framework\TestCase;

final class OrdersTest extends TestCase
{
    private const CREATE = 'POST /v1/checkout-sessions';
    private const CUSTOMERS = '/v1/customers';

    private FakeApi $api;
    private Orders $orders;
    private \WC_Order $order;

    protected function setUp(): void
    {
        FakeSite::reset();
        FakeSite::$options[Settings::OPTION] = ['account_id' => 'ac_1'];
        $this->api = new FakeApi();
        $this->orders = new Orders($this->api, new Settings(), new Customers($this->api), new RefundSync($this->api, new SystemClock()));
        $this->order = new \WC_Order();
    }

    public function testAGuestOrderOpensACheckoutWithoutACustomer(): void
    {
        $this->api->on(self::CREATE, $this->session('cs_1'));

        self::assertSame('https://checkout.example/cs_1', $this->orders->startCheckout($this->order));

        self::assertSame([self::CREATE], $this->api->routes());
        $body = $this->api->body(self::CREATE);
        self::assertSame(10000, $body['amount']);
        self::assertArrayNotHasKey('customer_id', $body);
        self::assertSame('cs_1', $this->order->get_meta(Orders::META_SESSION));
    }

    public function testASignedInShopperIsLinkedOnceToACustomer(): void
    {
        $this->order->customerId = 42;
        $this->api->on('GET '.self::CUSTOMERS, [])
            ->on('POST '.self::CUSTOMERS, ['id' => 'cus_1'])
            ->on(self::CREATE, $this->session('cs_1'));

        $this->orders->startCheckout($this->order);
        $second = new \WC_Order(16);
        $second->customerId = 42;
        $this->orders->startCheckout($second);

        self::assertSame('wordpress:shop.example:42', $this->api->body('POST '.self::CUSTOMERS)['external_reference']);
        self::assertSame('cus_1', $this->api->body(self::CREATE)['customer_id']);
        self::assertCount(1, array_keys($this->api->routes(), 'POST '.self::CUSTOMERS, true));
    }

    public function testACustomerProblemNeverBlocksThePayment(): void
    {
        $this->order->customerId = 42;
        $this->api->on('GET '.self::CUSTOMERS, ['message' => 'no'], 403)->on(self::CREATE, $this->session('cs_1'));
        self::assertSame('https://checkout.example/cs_1', $this->orders->startCheckout($this->order));

        FakeSite::$userMeta[42][Customers::META] = ['ac_1' => 'cus_deleted'];
        $retry = new FakeApi();
        $retry->on(self::CREATE, ['message' => 'Customer not found'], 404)->on(self::CREATE, $this->session('cs_2', 16));
        $orders = new Orders($retry, new Settings(), new Customers($retry), new RefundSync($retry, new SystemClock()));
        $second = new \WC_Order(16);
        $second->customerId = 42;
        self::assertSame('https://checkout.example/cs_2', $orders->startCheckout($second));
        self::assertArrayNotHasKey('customer_id', $retry->body(self::CREATE));
        self::assertSame([], FakeSite::$userMeta[42][Customers::META]);
    }

    public function testASecondAttemptClosesTheFirstCheckout(): void
    {
        $this->order->meta[Orders::META_SESSION] = 'cs_1';
        $this->api->on('GET /v1/checkout-sessions/cs_1', $this->session('cs_1'))
            ->on(self::CREATE, $this->session('cs_2'))
            ->on('POST /v1/checkout-sessions/cs_1/expire', $this->session('cs_1', status: 'EXPIRED'));

        $this->orders->startCheckout($this->order);

        self::assertSame(['GET /v1/checkout-sessions/cs_1', self::CREATE, 'POST /v1/checkout-sessions/cs_1/expire'], $this->api->routes());
        self::assertSame('pending', $this->order->status);
    }

    public function testAPaidEarlierAttemptIsNotChargedAgain(): void
    {
        $this->order->meta[Orders::META_SESSION] = 'cs_1';
        $this->api->on('GET /v1/checkout-sessions/cs_1', $this->session('cs_1', status: 'COMPLETED'));

        self::assertSame('https://shop.example/thanks', $this->orders->startCheckout($this->order));
        self::assertSame('processing', $this->order->status);
        self::assertSame('pay_cs_1', $this->order->transactionId);
    }

    public function testALatePaymentOfAnEarlierCheckoutIsNotLost(): void
    {
        $this->order->meta[Orders::META_SESSION] = 'cs_2';
        $this->api->on('GET /v1/checkout-sessions/cs_1', $this->session('cs_1', status: 'COMPLETED'));
        $this->orders->handleWebhook($this->event('checkout_session.captured', $this->session('cs_1')));
        self::assertSame('pay_cs_1', $this->order->transactionId);

        $this->api->on('GET /v1/checkout-sessions/cs_3', $this->session('cs_3', status: 'COMPLETED'));
        $this->orders->handleWebhook($this->event('checkout_session.captured', $this->session('cs_3')));
        $this->orders->handleWebhook($this->event('checkout_session.captured', $this->session('cs_3')));
        $double = array_filter($this->order->notes, static fn (string $note): bool => str_contains($note, 'paid twice'));
        self::assertCount(1, $double);
        self::assertStringContainsString('pay_cs_3', (string) reset($double));
    }

    public function testAnotherShopOnTheSameAccountNeverPaysThisOrder(): void
    {
        $this->order->meta[Orders::META_SESSION] = 'cs_1';
        $foreign = $this->session('cs_9', status: 'COMPLETED');
        $foreign['metadata']['site_url'] = 'https://other.example';
        $this->api->on('GET /v1/checkout-sessions/cs_9', $foreign);
        $this->orders->handleWebhook($this->event('checkout_session.captured', $foreign));
        self::assertSame('pending', $this->order->status);
    }

    public function testAnExpiredCheckoutCancelsAWaitingOrder(): void
    {
        $this->order->meta[Orders::META_SESSION] = 'cs_1';
        $this->order->status = 'on-hold';
        $this->api->on('GET /v1/checkout-sessions/cs_1', $this->session('cs_1', status: 'EXPIRED'));
        $this->orders->sync($this->order);
        self::assertSame('cancelled', $this->order->status);
    }

    public function testADifferentPaidAmountPutsTheOrderOnHold(): void
    {
        $this->order->meta[Orders::META_SESSION] = 'cs_1';
        $this->order->total = '150.00';
        $this->api->on('GET /v1/checkout-sessions/cs_1', $this->session('cs_1', status: 'COMPLETED'));
        $this->orders->sync($this->order);
        self::assertSame('on-hold', $this->order->status);
        self::assertSame('', $this->order->transactionId);
    }

    public function testAPartialRefundSendsItsAmount(): void
    {
        $this->order->transactionId = 'pay_1';
        $this->api->on('POST /v1/payments/pay_1/refund', ['id' => 'pay_1', 'refunded_amount' => 2550]);
        $this->orders->refund($this->order, '25.50', 'damaged');
        $body = $this->api->body('POST /v1/payments/pay_1/refund');
        self::assertSame(2550, $body['amount']);
        self::assertSame('damaged', $body['reason_other']);
        self::assertStringContainsString('25.50 TRY', $this->order->notes[0]);
    }

    public function testADashboardRefundAppearsOnTheOrderOnce(): void
    {
        $this->paid();
        $this->order->refunded = 10.0;
        $this->api->on('GET /v1/payments/pay_1', ['id' => 'pay_1', 'refunded_amount' => 3000]);
        $event = $this->event('payment.updated', ['object' => 'payment', 'id' => 'pay_1', 'checkout_session_id' => 'cs_1', 'refunded_amount' => 3000]);

        $this->orders->handleWebhook($event);
        $this->orders->handleWebhook($event);

        self::assertCount(1, FakeSite::$refunds);
        self::assertSame('20.00', FakeSite::$refunds[0]['amount']);
        self::assertFalse(FakeSite::$refunds[0]['refund_payment']);
        self::assertSame([Settings::OPTION], array_keys(FakeSite::$options), 'the lock is released');
    }

    public function testAPaymentUpdateWithoutARefundCallsNothing(): void
    {
        $this->paid();
        $this->orders->handleWebhook($this->event('payment.updated', ['object' => 'payment', 'id' => 'pay_1', 'checkout_session_id' => 'cs_1', 'refunded_amount' => 0]));
        self::assertSame([], $this->api->calls);
    }

    public function testARefundedOrderIsNotPaidAgain(): void
    {
        $this->paid();
        $this->order->status = 'refunded';
        $this->api->on('GET /v1/checkout-sessions/cs_1', $this->session('cs_1', status: 'COMPLETED'));
        $this->orders->sync($this->order);
        self::assertSame('refunded', $this->order->status);
        self::assertSame([], $this->order->notes);
    }

    private function paid(): void
    {
        $this->order->meta[Orders::META_SESSION] = 'cs_1';
        $this->order->status = 'processing';
        $this->order->transactionId = 'pay_1';
    }

    /** @return array<string, mixed> */
    private function session(string $id, int $orderId = 15, string $status = 'PENDING'): array
    {
        return [
            'object' => 'checkout_session',
            'id' => $id,
            'status' => $status,
            'currency' => 'TRY',
            'final_amount' => 10000,
            'payment_id' => 'pay_'.$id,
            'checkout_url' => 'https://checkout.example/'.$id,
            'metadata' => ['wc_order_id' => (string) $orderId, 'site_url' => 'https://shop.example'],
        ];
    }

    /**
     * @param array<string, mixed> $object
     *
     * @return array<string, mixed>
     */
    private function event(string $type, array $object): array
    {
        return ['id' => 'evt_1', 'event' => $type, 'data' => ['object' => $object]];
    }
}
