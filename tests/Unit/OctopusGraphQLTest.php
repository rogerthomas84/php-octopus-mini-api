<?php

namespace RtTests\OctopusAPITests\Unit;

use GuzzleHttp\Psr7\Response;
use Rt\OctopusAPI\Exception\OctopusApiException;
use Rt\OctopusAPI\OctopusGraphQL;

class OctopusGraphQLTest extends UnitTestCase
{
    private static function tokenResponse(string $token = 'token-1', ?int $exp = null): Response
    {
        return self::json(['data' => ['obtainKrakenToken' => [
            'token' => $token,
            'payload' => ['exp' => $exp ?? time() + 3600],
        ]]]);
    }

    private static function devicesResponse(array $deviceIds): Response
    {
        $devices = array_map(fn($id) => ['deviceId' => $id], $deviceIds);
        return self::json(['data' => ['account' => ['electricityAgreements' => [
            ['meterPoint' => ['meters' => [['smartDevices' => $devices]]]],
        ]]]]);
    }

    private static function telemetryResponse(array $readings): Response
    {
        return self::json(['data' => ['smartMeterTelemetry' => $readings]]);
    }

    private function graphQl(array $responses, ?string $email = 'test@example.com', ?string $password = 'password', ?string $apiKey = null): OctopusGraphQL
    {
        return new OctopusGraphQL($email, $password, 'A-AAAA1111', null, $this->mockClient($responses), $apiKey);
    }

    public function testConstructorMakesNoRequests(): void
    {
        $this->graphQl([]);
        $this->assertCount(0, $this->history);
    }

    public function testTokenWithEmailAndPassword(): void
    {
        $graphQl = $this->graphQl([self::tokenResponse('abc')]);

        $this->assertSame('abc', $graphQl->getToken());
        // Cached: no second request.
        $this->assertSame('abc', $graphQl->getToken());
        $this->assertCount(1, $this->history);

        $request = $this->request(0);
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame(OctopusGraphQL::URL, (string)$request->getUri());
        $this->assertFalse($request->hasHeader('Authorization'));
        $body = self::graphQlBody($request);
        $this->assertStringContainsString('obtainKrakenToken(input: {email: $email, password: $password})', $body['query']);
        $this->assertSame(['email' => 'test@example.com', 'password' => 'password'], $body['variables']);
    }

    public function testTokenWithApiKey(): void
    {
        $graphQl = $this->graphQl([self::tokenResponse('from-key')], null, null, 'sk_live_test');

        $this->assertSame('from-key', $graphQl->getToken());
        $body = self::graphQlBody($this->request(0));
        $this->assertStringContainsString('obtainKrakenToken(input: {APIKey: $apiKey})', $body['query']);
        $this->assertSame(['apiKey' => 'sk_live_test'], $body['variables']);
    }

    public function testExpiredTokenIsRenewed(): void
    {
        $graphQl = $this->graphQl([self::tokenResponse('old', time() + 30), self::tokenResponse('new')]);

        $this->assertSame('old', $graphQl->getToken());
        // Within the expiry margin, so a new token is requested.
        $this->assertSame('new', $graphQl->getToken());
        $this->assertCount(2, $this->history);
    }

    public function testProvidedTokenIsUsedWithoutAuthenticating(): void
    {
        $graphQl = new OctopusGraphQL(null, null, 'A-AAAA1111', 'given', $this->mockClient([]));
        $this->assertSame('given', $graphQl->getToken());
        $this->assertCount(0, $this->history);
    }

    public function testNoCredentialsThrows(): void
    {
        $graphQl = $this->graphQl([], null, null, null);
        $this->expectException(OctopusApiException::class);
        $graphQl->getToken();
    }

    public function testInvalidCredentialsThrowWithApiErrorDetails(): void
    {
        // Real shape of a failed login: HTTP 200 with an "errors" array and null data.
        $graphQl = $this->graphQl([self::json([
            'errors' => [[
                'message' => 'Invalid data.',
                'extensions' => ['errorCode' => 'KT-CT-1138', 'errorDescription' => 'Please make sure the credentials are correct.'],
            ]],
            'data' => ['obtainKrakenToken' => null],
        ])]);

        $this->expectException(OctopusApiException::class);
        $this->expectExceptionMessage('KT-CT-1138');
        $graphQl->getToken();
    }

    public function testMeterDeviceId(): void
    {
        $graphQl = $this->graphQl([self::tokenResponse('tok'), self::devicesResponse(['00-11-22-33-44-55-66-77'])]);

        $this->assertSame('00-11-22-33-44-55-66-77', $graphQl->getMeterDeviceId());
        $this->assertSame('00-11-22-33-44-55-66-77', $graphQl->getMeterDeviceId());
        $this->assertCount(2, $this->history);

        $request = $this->request(1);
        $this->assertSame('tok', $request->getHeaderLine('Authorization'));
        $this->assertSame(['accountNumber' => 'A-AAAA1111'], self::graphQlBody($request)['variables']);
    }

    public function testMeterDeviceIdNotFound(): void
    {
        $graphQl = $this->graphQl([self::tokenResponse(), self::devicesResponse([])]);
        $this->expectException(OctopusApiException::class);
        $this->expectExceptionMessage('No smart meter device');
        $graphQl->getMeterDeviceId();
    }

    public function testLiveConsumption(): void
    {
        $graphQl = $this->graphQl([
            self::tokenResponse(),
            self::devicesResponse(['device-1']),
            self::telemetryResponse([['readAt' => '2024-01-01T12:00:00+00:00', 'demand' => '653', 'consumption' => '100', 'consumptionDelta' => null, 'export' => '0']]),
        ]);

        $this->assertSame(653, $graphQl->getLiveConsumption());
        $this->assertSame(['meterDeviceId' => 'device-1'], self::graphQlBody($this->request(2))['variables']);
    }

    public function testLiveConsumptionWithExplicitDeviceIdSkipsLookup(): void
    {
        $graphQl = $this->graphQl([
            self::tokenResponse(),
            self::telemetryResponse([['readAt' => null, 'demand' => '-1200']]),
        ]);

        // Negative demand means exporting.
        $this->assertSame(-1200, $graphQl->getLiveConsumption('device-2'));
        $this->assertCount(2, $this->history);
    }

    public function testLiveTelemetryUsesLatestReading(): void
    {
        $graphQl = $this->graphQl([
            self::tokenResponse(),
            self::telemetryResponse([
                ['readAt' => '2024-01-01T12:00:00+00:00', 'demand' => '100'],
                ['readAt' => '2024-01-01T12:00:10+00:00', 'demand' => '200'],
            ]),
        ]);

        $this->assertSame(200, $graphQl->getLiveTelemetry('device-1')->getDemand());
    }

    public function testNoTelemetryThrows(): void
    {
        $graphQl = $this->graphQl([self::tokenResponse(), self::telemetryResponse([])]);
        $this->expectException(OctopusApiException::class);
        $graphQl->getLiveConsumption('device-1');
    }

    public function testMissingDemandThrows(): void
    {
        $graphQl = $this->graphQl([self::tokenResponse(), self::telemetryResponse([['readAt' => null, 'demand' => null]])]);
        $this->expectException(OctopusApiException::class);
        $graphQl->getLiveConsumption('device-1');
    }

    public function testEmptyVariablesAreSentAsAnObject(): void
    {
        $graphQl = $this->graphQl([self::tokenResponse(), self::json(['data' => ['viewer' => ['id' => '1']]])]);
        $graphQl->query('query { viewer { id } }');
        $this->assertStringContainsString('"variables":{}', (string)$this->request(1)->getBody());
    }

    public function testNonJsonResponseThrows(): void
    {
        $graphQl = $this->graphQl([new Response(200, [], '<html>oops</html>')]);
        $this->expectException(OctopusApiException::class);
        $graphQl->getToken();
    }
}
