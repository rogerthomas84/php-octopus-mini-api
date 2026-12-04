<?php

namespace RtTests\OctopusAPITests\Unit;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Rt\OctopusAPI\OctopusApiSingleton;

/**
 * Base class for offline tests. HTTP requests are answered from a queue of mocked responses and recorded so the
 * test can assert exactly what was sent to the Octopus API.
 */
abstract class UnitTestCase extends TestCase
{
    /**
     * @var array<int, array{request: RequestInterface}>
     */
    protected array $history = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->history = [];
        OctopusApiSingleton::resetInstance();
    }

    protected function tearDown(): void
    {
        OctopusApiSingleton::resetInstance();
        parent::tearDown();
    }

    /**
     * @param Response[] $responses
     * @return Client
     */
    protected function mockClient(array $responses): Client
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new Client(['handler' => $stack]);
    }

    /**
     * @param Response[] $responses
     * @return OctopusApiSingleton
     */
    protected function mockApi(array $responses): OctopusApiSingleton
    {
        return OctopusApiSingleton::getInstance()
            ->setEmail('test@example.com')
            ->setPassword('password')
            ->setAccountNumber('A-AAAA1111')
            ->setApiKey('sk_live_test')
            ->setMpan('1000000000000')
            ->setSerialNumber('21E0000000')
            ->setHttpClient($this->mockClient($responses));
    }

    /**
     * @param array $body
     * @param int $status
     * @return Response
     */
    protected static function json(array $body, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body));
    }

    /**
     * @param string $name
     * @return array
     */
    protected static function fixture(string $name): array
    {
        return json_decode(file_get_contents(__DIR__ . '/../Fixtures/' . $name), true);
    }

    /**
     * @param int $index
     * @return RequestInterface
     */
    protected function request(int $index): RequestInterface
    {
        $this->assertArrayHasKey($index, $this->history, 'Expected request #' . $index . ' to have been made');
        return $this->history[$index]['request'];
    }

    /**
     * @param RequestInterface $request
     * @return array
     */
    protected static function queryOf(RequestInterface $request): array
    {
        parse_str($request->getUri()->getQuery(), $query);
        return $query;
    }

    /**
     * @param RequestInterface $request
     * @return array
     */
    protected static function graphQlBody(RequestInterface $request): array
    {
        return json_decode((string)$request->getBody(), true);
    }

    /**
     * @param array $results
     * @param string|null $next
     * @return Response
     */
    protected static function page(array $results, ?string $next = null): Response
    {
        return self::json(['count' => count($results), 'next' => $next, 'previous' => null, 'results' => $results]);
    }

    /**
     * @param float $excVat
     * @param string|null $from
     * @param string|null $to
     * @return array
     */
    protected static function rate(float $excVat, ?string $from = '2024-01-01T00:00:00Z', ?string $to = null): array
    {
        return [
            'value_exc_vat' => $excVat,
            'value_inc_vat' => round($excVat * 1.05, 4),
            'valid_from' => $from,
            'valid_to' => $to,
            'payment_method' => 'DIRECT_DEBIT',
        ];
    }
}
