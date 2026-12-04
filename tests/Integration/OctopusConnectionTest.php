<?php

namespace RtTests\OctopusAPITests\Integration;

use District5\Date\Date;
use Rt\OctopusAPI\OctopusGraphQL;

class OctopusConnectionTest extends IntegrationTestCase
{
    public function testGettingTokenWithEmailAndPassword(): void
    {
        $token = $this->getApi()->getOctopusGraphQL()->getToken();
        $this->assertNotEmpty($token);
    }

    public function testGettingTokenWithApiKey(): void
    {
        $graphQl = new OctopusGraphQL(null, null, getenv('OCTOPUS_ACCOUNT_NUMBER'), null, null, getenv('OCTOPUS_API_KEY'));
        $this->assertNotEmpty($graphQl->getToken());
    }

    public function testGetMeterDeviceId(): void
    {
        $meterDeviceId = $this->getApi()->getOctopusGraphQL()->getMeterDeviceId();
        $this->assertNotEmpty($meterDeviceId);
    }

    public function testGetHalfHourlyReadings(): void
    {
        $readings = $this->getApi()->getElectricityService()->getHalfHourReadings(
            Date::modify(Date::nowUtc())->minus()->hours(72),
            Date::nowUtc()
        );
        $this->assertNotEmpty($readings);
        foreach ($readings as $reading) {
            $this->assertArrayHasKey('consumption', $reading);
            $this->assertArrayHasKey('interval_start', $reading);
            $this->assertArrayHasKey('interval_end', $reading);
            $this->assertIsNumeric($reading['consumption']);
        }
    }

    public function testGetDailyReadings(): void
    {
        $readings = $this->getApi()->getElectricityService()->getHalfHourReadings(
            Date::modify(Date::nowUtc())->minus()->days(10),
            Date::nowUtc(),
            100,
            'period',
            'day'
        );
        $this->assertNotEmpty($readings);
        $this->assertLessThanOrEqual(11, count($readings));
    }

    public function testGetLiveConsumption(): void
    {
        $graphQl = $this->getApi()->getOctopusGraphQL();
        // Demand can be zero or negative (e.g. when exporting), so only the type is checked.
        $this->assertIsInt($graphQl->getLiveConsumption());

        $telemetry = $graphQl->getLiveTelemetry();
        $this->assertNotNull($telemetry->getReadAt());
    }
}
