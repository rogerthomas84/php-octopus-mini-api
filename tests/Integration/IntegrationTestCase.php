<?php

namespace RtTests\OctopusAPITests\Integration;

use PHPUnit\Framework\TestCase;
use Rt\OctopusAPI\OctopusApiSingleton;

/**
 * Base class for live tests against the Octopus API. Tests are skipped unless the required
 * OCTOPUS_* environment variables are set.
 */
abstract class IntegrationTestCase extends TestCase
{
    private const ENV_VARS = [
        'OCTOPUS_EMAIL',
        'OCTOPUS_PASSWORD',
        'OCTOPUS_ACCOUNT_NUMBER',
        'OCTOPUS_API_KEY',
        'OCTOPUS_MPAN',
        'OCTOPUS_SERIAL_NUMBER',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $missing = array_filter(self::ENV_VARS, fn($name) => empty(getenv($name)));
        if (!empty($missing)) {
            $this->markTestSkipped('Set ' . implode(', ', $missing) . ' to run the live integration tests.');
        }
    }

    protected function tearDown(): void
    {
        OctopusApiSingleton::resetInstance();
        parent::tearDown();
    }

    protected function getApi(): OctopusApiSingleton
    {
        return OctopusApiSingleton::getInstance()
            ->setEmail(getenv('OCTOPUS_EMAIL'))
            ->setPassword(getenv('OCTOPUS_PASSWORD'))
            ->setAccountNumber(getenv('OCTOPUS_ACCOUNT_NUMBER'))
            ->setApiKey(getenv('OCTOPUS_API_KEY'))
            ->setMpan(getenv('OCTOPUS_MPAN'))
            ->setSerialNumber(getenv('OCTOPUS_SERIAL_NUMBER'));
    }
}
