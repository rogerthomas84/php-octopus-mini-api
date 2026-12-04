<?php

namespace RtTests\OctopusAPITests\Unit;

use DateTime;
use DateTimeZone;
use GuzzleHttp\Exception\ClientException;
use InvalidArgumentException;
use Rt\OctopusAPI\Dto\ElectricityUnitRateDto;
use Rt\OctopusAPI\Dto\StandingChargeDto;
use Rt\OctopusAPI\Exception\OctopusApiException;
use Rt\OctopusAPI\OctopusApiSingleton;

class ElectricityServiceTest extends UnitTestCase
{
    private const BASE = 'https://api.octopus.energy/v1/';

    public function testStandardUnitRatesRequest(): void
    {
        $api = $this->mockApi([self::page([self::rate(24.5), self::rate(23.0)])]);

        $rates = $api->getElectricityService()->getStandardUnitRates(
            'E-1R-VAR-22-11-01-K',
            new DateTime('2024-01-01T00:00:00Z'),
            new DateTime('2024-02-01T00:00:00Z')
        );

        $this->assertCount(2, $rates);
        $this->assertContainsOnlyInstancesOf(ElectricityUnitRateDto::class, $rates);
        $this->assertSame(24.5, $rates[0]->getValueExcVat());

        $request = $this->request(0);
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame(
            self::BASE . 'products/VAR-22-11-01/electricity-tariffs/E-1R-VAR-22-11-01-K/standard-unit-rates/',
            (string)$request->getUri()->withQuery('')
        );
        $this->assertSame([
            'page_size' => '1500',
            'period_from' => '2024-01-01T00:00:00Z',
            'period_to' => '2024-02-01T00:00:00Z',
        ], self::queryOf($request));
        // Tariff endpoints are public; the API key must not be sent.
        $this->assertFalse($request->hasHeader('Authorization'));
    }

    public function testStandingChargesRequest(): void
    {
        $api = $this->mockApi([self::page([self::rate(50.0)])]);

        $charges = $api->getElectricityService()->getStandingCharges('E-1R-OE-FIX-12M-24-12-14-K');

        $this->assertCount(1, $charges);
        $this->assertContainsOnlyInstancesOf(StandingChargeDto::class, $charges);
        $request = $this->request(0);
        $this->assertSame(
            '/v1/products/OE-FIX-12M-24-12-14/electricity-tariffs/E-1R-OE-FIX-12M-24-12-14-K/standing-charges/',
            $request->getUri()->getPath()
        );
        // No dates given, so no period filter is sent.
        $this->assertSame(['page_size' => '1500'], self::queryOf($request));
    }

    public function testPaginationFollowsNextLinks(): void
    {
        $next = self::BASE . 'products/AGILE-24-10-01/electricity-tariffs/E-1R-AGILE-24-10-01-C/standard-unit-rates/?page=2&page_size=1500';
        $api = $this->mockApi([
            self::page([self::rate(1.0), self::rate(2.0)], $next),
            self::page([self::rate(3.0)]),
        ]);

        $rates = $api->getElectricityService()->getStandardUnitRates('E-1R-AGILE-24-10-01-C');

        $this->assertSame([1.0, 2.0, 3.0], array_map(fn($r) => $r->getValueExcVat(), $rates));
        $this->assertCount(2, $this->history);
        $this->assertSame($next, (string)$this->request(1)->getUri());
    }

    public function testPageSizeIsClampedToApiMaximum(): void
    {
        $api = $this->mockApi([self::page([]), self::page([])]);

        $api->getElectricityService()->getStandardUnitRates('E-1R-VAR-22-11-01-K', null, null, 25000);
        $this->assertSame('1500', self::queryOf($this->request(0))['page_size']);

        $api->getElectricityService()->getStandardUnitRates('E-1R-VAR-22-11-01-K', null, null, 0);
        $this->assertSame('1', self::queryOf($this->request(1))['page_size']);
    }

    public function testDatesAreSentInUtc(): void
    {
        $api = $this->mockApi([self::page([])]);

        $api->getElectricityService()->getStandingCharges(
            'E-1R-VAR-22-11-01-K',
            new DateTime('2024-07-01 00:00:00', new DateTimeZone('Europe/London'))
        );

        $this->assertSame('2024-06-30T23:00:00Z', self::queryOf($this->request(0))['period_from']);
    }

    public function testDayAndNightUnitRatesForEconomySeven(): void
    {
        $api = $this->mockApi([self::page([self::rate(30.0)]), self::page([self::rate(12.0)])]);
        $service = $api->getElectricityService();

        $day = $service->getDayUnitRates('E-2R-VAR-22-11-01-A');
        $night = $service->getNightUnitRates('E-2R-VAR-22-11-01-A');

        $this->assertSame(30.0, $day[0]->getValueExcVat());
        $this->assertSame(12.0, $night[0]->getValueExcVat());
        $this->assertSame(
            '/v1/products/VAR-22-11-01/electricity-tariffs/E-2R-VAR-22-11-01-A/day-unit-rates/',
            $this->request(0)->getUri()->getPath()
        );
        $this->assertSame(
            '/v1/products/VAR-22-11-01/electricity-tariffs/E-2R-VAR-22-11-01-A/night-unit-rates/',
            $this->request(1)->getUri()->getPath()
        );
    }

    public function testStandardUnitRatesRejectsDualRateTariff(): void
    {
        $api = $this->mockApi([]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('getDayUnitRates');
        $api->getElectricityService()->getStandardUnitRates('E-2R-VAR-22-11-01-A');
    }

    public function testDayRatesRejectSingleRateTariff(): void
    {
        $api = $this->mockApi([]);
        $this->expectException(InvalidArgumentException::class);
        $api->getElectricityService()->getDayUnitRates('E-1R-VAR-22-11-01-A');
    }

    public function testGasTariffIsRejected(): void
    {
        $api = $this->mockApi([]);
        $this->expectException(InvalidArgumentException::class);
        $api->getElectricityService()->getStandingCharges('G-1R-VAR-22-11-01-A');
    }

    public function testInvalidTariffCodeIsRejectedBeforeAnyRequest(): void
    {
        $api = $this->mockApi([]);
        try {
            $api->getElectricityService()->getStandingCharges('not-a-tariff');
            $this->fail('Expected an exception');
        } catch (InvalidArgumentException) {
            $this->assertCount(0, $this->history);
        }
    }

    public function testHalfHourReadingsRequest(): void
    {
        $readings = [
            ['consumption' => 0.123, 'interval_start' => '2024-01-01T00:30:00Z', 'interval_end' => '2024-01-01T01:00:00Z'],
            ['consumption' => 0.456, 'interval_start' => '2024-01-01T00:00:00Z', 'interval_end' => '2024-01-01T00:30:00Z'],
        ];
        $api = $this->mockApi([self::page($readings)]);

        $result = $api->getElectricityService()->getHalfHourReadings(
            new DateTime('2024-01-01T00:00:00Z'),
            new DateTime('2024-01-02T00:00:00Z')
        );

        $this->assertSame($readings, $result);
        $request = $this->request(0);
        $this->assertSame(
            '/v1/electricity-meter-points/1000000000000/meters/21E0000000/consumption/',
            $request->getUri()->getPath()
        );
        $this->assertSame([
            'period_from' => '2024-01-01T00:00:00Z',
            'period_to' => '2024-01-02T00:00:00Z',
            'page_size' => '25000',
            'order_by' => '-period',
        ], self::queryOf($request));
        // Basic auth: API key as username, empty password.
        $this->assertSame('Basic ' . base64_encode('sk_live_test:'), $request->getHeaderLine('Authorization'));
    }

    public function testHalfHourReadingsWithGrouping(): void
    {
        $api = $this->mockApi([self::page([])]);

        $api->getElectricityService()->getHalfHourReadings(
            new DateTime('2024-01-01T00:00:00Z'),
            new DateTime('2024-02-01T00:00:00Z'),
            100,
            'period',
            'day'
        );

        $query = self::queryOf($this->request(0));
        $this->assertSame('day', $query['group_by']);
        $this->assertSame('period', $query['order_by']);
        $this->assertSame('100', $query['page_size']);
    }

    public function testHalfHourReadingsRejectsInvalidOrderBy(): void
    {
        $api = $this->mockApi([]);
        $this->expectException(InvalidArgumentException::class);
        $api->getElectricityService()->getHalfHourReadings(new DateTime(), new DateTime(), 100, 'interval_start');
    }

    public function testHalfHourReadingsRejectsInvalidGroupBy(): void
    {
        $api = $this->mockApi([]);
        $this->expectException(InvalidArgumentException::class);
        $api->getElectricityService()->getHalfHourReadings(new DateTime(), new DateTime(), 100, 'period', 'year');
    }

    public function testHalfHourReadingsRequireMpan(): void
    {
        $api = OctopusApiSingleton::getInstance()
            ->setApiKey('sk_live_test')
            ->setSerialNumber('21E0000000')
            ->setHttpClient($this->mockClient([]));

        $this->expectException(OctopusApiException::class);
        $this->expectExceptionMessage('MPAN');
        $api->getElectricityService()->getHalfHourReadings(new DateTime(), new DateTime());
    }

    public function testHttpErrorsAreRaised(): void
    {
        $api = $this->mockApi([self::json(['detail' => 'Not found.'], 404)]);
        $this->expectException(ClientException::class);
        $api->getElectricityService()->getStandingCharges('E-1R-NOPE-01-01-01-K');
    }

    public function testMalformedResponseRaisesOctopusApiException(): void
    {
        $api = $this->mockApi([self::json(['detail' => 'unexpected'])]);
        $this->expectException(OctopusApiException::class);
        $api->getElectricityService()->getStandingCharges('E-1R-VAR-22-11-01-K');
    }

    public function testCurrentStandingChargePicksPaymentMethod(): void
    {
        $at = new DateTime('2026-12-04T12:00:00Z');
        $results = [
            ['value_exc_vat' => 54.4444, 'value_inc_vat' => 57.16662, 'valid_from' => '2026-09-30T23:00:00Z', 'valid_to' => null, 'payment_method' => 'DIRECT_DEBIT'],
            ['value_exc_vat' => 61.737, 'value_inc_vat' => 64.82385, 'valid_from' => '2026-09-30T23:00:00Z', 'valid_to' => null, 'payment_method' => 'NON_DIRECT_DEBIT'],
        ];
        $api = $this->mockApi([self::page($results), self::page($results)]);
        $service = $api->getElectricityService();

        $this->assertSame(57.16662, $service->getCurrentStandingCharge('E-1R-VAR-22-11-01-K', at: $at)->getValueIncVat());
        $this->assertSame(64.82385, $service->getCurrentStandingCharge('E-1R-VAR-22-11-01-K', 'NON_DIRECT_DEBIT', $at)->getValueIncVat());

        $this->assertSame([
            'page_size' => '1500',
            'period_from' => '2026-12-04T12:00:00Z',
            'period_to' => '2026-12-04T12:01:00Z',
        ], self::queryOf($this->request(0)));
    }

    public function testCurrentRateFallsBackToRateWithNoPaymentMethod(): void
    {
        $at = new DateTime('2026-12-04T12:00:00Z');
        $api = $this->mockApi([self::page([
            ['value_exc_vat' => 24.0, 'value_inc_vat' => 25.2, 'valid_from' => '2025-11-24T00:00:00Z', 'valid_to' => null, 'payment_method' => null],
        ])]);

        $rate = $api->getElectricityService()->getCurrentStandardUnitRate('E-1R-OE-FIX-12M-25-11-24-K', at: $at);
        $this->assertSame(25.2, $rate->getValueIncVat());
    }

    public function testCurrentRateIgnoresRatesNotValidAtTheTime(): void
    {
        // Half-hourly (Agile) rates: the API returns any rate overlapping the window.
        $at = new DateTime('2026-12-04T12:00:00Z');
        $api = $this->mockApi([self::page([
            ['value_exc_vat' => 30.0, 'value_inc_vat' => 31.5, 'valid_from' => '2026-12-04T12:00:00Z', 'valid_to' => '2026-12-04T12:30:00Z', 'payment_method' => null],
            ['value_exc_vat' => 20.0, 'value_inc_vat' => 21.0, 'valid_from' => '2026-12-04T11:30:00Z', 'valid_to' => '2026-12-04T12:00:00Z', 'payment_method' => null],
        ])]);

        $rate = $api->getElectricityService()->getCurrentStandardUnitRate('E-1R-AGILE-24-10-01-C', at: $at);
        $this->assertSame(30.0, $rate->getValueExcVat());
    }

    public function testCurrentRateReturnsNullWhenNothingApplies(): void
    {
        $api = $this->mockApi([self::page([])]);
        $this->assertNull($api->getElectricityService()->getCurrentStandardUnitRate('E-1R-VAR-22-11-01-K'));
    }

    public function testCurrentDayAndNightRates(): void
    {
        $at = new DateTime('2026-12-04T12:00:00Z');
        $api = $this->mockApi([
            self::page([self::rate(33.0, '2026-09-30T23:00:00Z')]),
            self::page([self::rate(14.0, '2026-09-30T23:00:00Z')]),
        ]);
        $service = $api->getElectricityService();

        $this->assertSame(33.0, $service->getCurrentDayUnitRate('E-2R-VAR-22-11-01-K', at: $at)->getValueExcVat());
        $this->assertSame(14.0, $service->getCurrentNightUnitRate('E-2R-VAR-22-11-01-K', at: $at)->getValueExcVat());
        $this->assertStringEndsWith('/night-unit-rates/', $this->request(1)->getUri()->getPath());
    }
}
