<?php

declare(strict_types=1);

use HsrcpayWp\Tests\Support\FakeSite;

function __(string $text, string $domain = 'default'): string
{
    return $text;
}

function esc_html__(string $text, string $domain = 'default'): string
{
    return $text;
}

function esc_html(string $text): string
{
    return $text;
}

function home_url(): string
{
    return 'https://shop.example';
}

function rest_url(string $path): string
{
    return 'https://shop.example/wp-json/'.$path;
}

function is_email(string $email): string|false
{
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

function add_query_arg(array $args, string $url): string
{
    return $url.'?'.http_build_query($args);
}

function wp_cache_delete(string $key, string $group = ''): bool
{
    return true;
}

function get_option(string $name, mixed $default = false): mixed
{
    return FakeSite::$options[$name] ?? $default;
}

function add_option(string $name, mixed $value): bool
{
    if (isset(FakeSite::$options[$name])) {
        return false;
    }
    FakeSite::$options[$name] = $value;

    return true;
}

function update_option(string $name, mixed $value): bool
{
    FakeSite::$options[$name] = $value;

    return true;
}

function delete_option(string $name): bool
{
    unset(FakeSite::$options[$name]);

    return true;
}

function get_user_meta(int $userId, string $key): mixed
{
    return FakeSite::$userMeta[$userId][$key] ?? '';
}

function update_user_meta(int $userId, string $key, mixed $value): bool
{
    FakeSite::$userMeta[$userId][$key] = $value;

    return true;
}

function WC(): object
{
    return new class {
        public function api_request_url(string $endpoint): string
        {
            return 'https://shop.example/wc-api/'.$endpoint;
        }
    };
}

function wc_get_logger(): object
{
    return new class {
        public function warning(string $message): void
        {
            FakeSite::$log[] = $message;
        }
    };
}

function wc_get_order(int $id): WC_Order|false
{
    return FakeSite::$orders[$id] ?? false;
}

/** @return list<int> */
function wc_get_orders(array $query): array
{
    $wanted = $query['meta_query'][0];

    return array_keys(array_filter(FakeSite::$orders, static fn (WC_Order $order): bool => $order->get_meta($wanted['key']) === $wanted['value']));
}

function wc_create_refund(array $args): object
{
    FakeSite::$refunds[] = $args;
    FakeSite::$orders[$args['order_id']]->refunded += (float) $args['amount'];

    return new stdClass();
}

class WP_Error
{
}

class WC_Order
{
    public string $status = 'pending';
    public string $total = '100.00';
    public string $transactionId = '';
    public int $customerId = 0;
    public float $refunded = 0.0;
    /** @var array<string, string> */
    public array $meta = [];
    /** @var list<string> */
    public array $notes = [];

    public function __construct(private readonly int $id = 15)
    {
        FakeSite::$orders[$id] = $this;
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function get_order_number(): string
    {
        return (string) $this->id;
    }

    public function get_order_key(): string
    {
        return 'wc_order_key';
    }

    public function get_currency(): string
    {
        return 'TRY';
    }

    public function get_total(): string
    {
        return $this->total;
    }

    public function get_total_refunded(): float
    {
        return $this->refunded;
    }

    public function get_customer_id(): int
    {
        return $this->customerId;
    }

    public function get_billing_email(): string
    {
        return 'ada@example.com';
    }

    public function get_formatted_billing_full_name(): string
    {
        return 'Ada Lovelace';
    }

    public function get_billing_country(): string
    {
        return 'TR';
    }

    public function get_transaction_id(): string
    {
        return $this->transactionId;
    }

    public function get_checkout_payment_url(): string
    {
        return 'https://shop.example/pay';
    }

    public function get_checkout_order_received_url(): string
    {
        return 'https://shop.example/thanks';
    }

    public function get_cancel_order_url_raw(): string
    {
        return 'https://shop.example/cancel';
    }

    public function get_meta(string $key): string
    {
        return $this->meta[$key] ?? '';
    }

    public function update_meta_data(string $key, string $value): void
    {
        $this->meta[$key] = $value;
    }

    public function save(): void
    {
    }

    public function has_status(array|string $status): bool
    {
        return in_array($this->status, (array) $status, true);
    }

    public function is_paid(): bool
    {
        return $this->has_status(['processing', 'completed']);
    }

    public function update_status(string $status, string $note = ''): void
    {
        $this->status = $status;
        $this->notes[] = $note;
    }

    public function payment_complete(string $transactionId): void
    {
        $this->status = 'processing';
        $this->transactionId = $transactionId;
    }

    public function add_order_note(string $note): void
    {
        $this->notes[] = $note;
    }
}
