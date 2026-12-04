<?php

namespace RtTests\OctopusAPITests\Unit;

use Rt\OctopusAPI\Dto\AccountDto;
use Rt\OctopusAPI\Exception\OctopusApiException;
use Rt\OctopusAPI\OctopusApiSingleton;
use Rt\OctopusAPI\OctopusGraphQL;

class OctopusApiSingletonTest extends UnitTestCase
{
    public function testGetInstanceReturnsSameInstance(): void
    {
        $this->assertSame(OctopusApiSingleton::getInstance(), OctopusApiSingleton::getInstance());
    }

    public function testResetInstance(): void
    {
        $first = OctopusApiSingleton::getInstance();
        OctopusApiSingleton::resetInstance();
        $this->assertNotSame($first, OctopusApiSingleton::getInstance());
    }

    public function testSettersAndGetters(): void
    {
        $api = $this->mockApi([]);
        $this->assertSame('test@example.com', $api->getEmail());
        $this->assertSame('password', $api->getPassword());
        $this->assertSame('A-AAAA1111', $api->getAccountNumber());
        $this->assertSame('sk_live_test', $api->getApiKey());
        $this->assertSame('1000000000000', $api->getMpan());
        $this->assertSame('21E0000000', $api->getSerialNumber());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function getterProvider(): array
    {
        return [
            ['getEmail'], ['getPassword'], ['getAccountNumber'], ['getApiKey'], ['getMpan'], ['getSerialNumber'],
        ];
    }

    /**
     * @dataProvider getterProvider
     */
    public function testUnsetValuesThrowAClearException(string $getter): void
    {
        $this->expectException(OctopusApiException::class);
        $this->expectExceptionMessage('has not been set');
        OctopusApiSingleton::getInstance()->{$getter}();
    }

    public function testGetAccount(): void
    {
        $api = $this->mockApi([self::json(self::fixture('account.json'))]);

        $account = $api->getAccount();

        $this->assertInstanceOf(AccountDto::class, $account);
        $this->assertSame('A-AAAA1111', $account->getNumber());
        $request = $this->request(0);
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('https://api.octopus.energy/v1/accounts/A-AAAA1111/', (string)$request->getUri());
        $this->assertSame('Basic ' . base64_encode('sk_live_test:'), $request->getHeaderLine('Authorization'));
    }

    public function testGetAccountRequiresApiKey(): void
    {
        $api = OctopusApiSingleton::getInstance()->setAccountNumber('A-1')->setHttpClient($this->mockClient([]));
        $this->expectException(OctopusApiException::class);
        $this->expectExceptionMessage('API key');
        $api->getAccount();
    }

    public function testGraphQlIsCachedAndLazy(): void
    {
        $api = $this->mockApi([]);
        $graphQl = $api->getOctopusGraphQL();
        $this->assertInstanceOf(OctopusGraphQL::class, $graphQl);
        $this->assertSame($graphQl, $api->getOctopusGraphQL());
        $this->assertCount(0, $this->history);
    }

    public function testGraphQlIsRebuiltWhenCredentialsChange(): void
    {
        $api = $this->mockApi([]);
        $graphQl = $api->getOctopusGraphQL();
        $api->setPassword('changed');
        $this->assertNotSame($graphQl, $api->getOctopusGraphQL());
    }

    public function testGraphQlCanAuthenticateWithApiKeyOnly(): void
    {
        $api = OctopusApiSingleton::getInstance()
            ->setAccountNumber('A-AAAA1111')
            ->setApiKey('sk_live_test')
            ->setHttpClient($this->mockClient([
                self::json(['data' => ['obtainKrakenToken' => ['token' => 'tok', 'payload' => ['exp' => time() + 3600]]]]),
            ]));

        $this->assertSame('tok', $api->getOctopusGraphQL()->getToken());
        $this->assertStringContainsString('APIKey', self::graphQlBody($this->request(0))['query']);
    }

    public function testGraphQlRequiresCredentials(): void
    {
        $api = OctopusApiSingleton::getInstance()->setAccountNumber('A-1');
        $this->expectException(OctopusApiException::class);
        $api->getOctopusGraphQL();
    }

    public function testElectricityServiceIsCached(): void
    {
        $api = $this->mockApi([]);
        $this->assertSame($api->getElectricityService(), $api->getElectricityService());
    }
}
