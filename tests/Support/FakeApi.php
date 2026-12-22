<?php

declare(strict_types=1);

namespace HsrcpayWp\Tests\Support;

use HsrcpayWp\Connection\ApiClients;
use HsrcpayWp\Vendor\GuzzleHttp\Psr7\Response;
use HsrcpayWp\Vendor\Hsrcpay\HsrcpayClient;
use HsrcpayWp\Vendor\Psr\Http\Client\ClientInterface;
use HsrcpayWp\Vendor\Psr\Http\Message\RequestInterface;
use HsrcpayWp\Vendor\Psr\Http\Message\ResponseInterface;

/** The real SDK client over a transport that answers by "METHOD /path" and records each call. */
final class FakeApi implements ApiClients, ClientInterface
{
    /** @var list<array{string, array<string, mixed>, string}> route, JSON body, query */
    public array $calls = [];
    /** @var array<string, list<array{int, array<string, mixed>}>> */
    private array $answers = [];

    /** Queues an answer for a route; the last one repeats. @param array<string, mixed> $body */
    public function on(string $route, array $body, int $status = 200): self
    {
        $this->answers[$route][] = [$status, $body];

        return $this;
    }

    public function client(): HsrcpayClient
    {
        return HsrcpayClient::withAccessToken('token', ['http_client' => $this, 'max_retries' => 0]);
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $route = $request->getMethod().' '.rtrim($request->getUri()->getPath(), '/');
        $this->calls[] = [$route, json_decode((string) $request->getBody(), true) ?? [], $request->getUri()->getQuery()];
        $queue = $this->answers[$route] ?? throw new \LogicException("No answer for {$route}");
        [$status, $body] = $queue[0];
        if (\count($queue) > 1) {
            array_shift($this->answers[$route]);
        }

        return new Response($status, ['Content-Type' => 'application/json'], json_encode($status < 400 ? ['data' => $body] : $body, \JSON_THROW_ON_ERROR));
    }

    /** @return list<string> */
    public function routes(): array
    {
        return array_column($this->calls, 0);
    }

    /** @return array<string, mixed> the body of the last call of the route */
    public function body(string $route): array
    {
        $found = array_values(array_filter($this->calls, static fn (array $call): bool => $call[0] === $route));

        return end($found)[1] ?? throw new \LogicException("{$route} was not called");
    }
}
