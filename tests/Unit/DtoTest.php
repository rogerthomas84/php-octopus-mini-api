<?php

namespace RtTests\OctopusAPITests\Unit;

use DateTime;
use DateTimeImmutable;
use Rt\OctopusAPI\Dto\AccountDto;
use Rt\OctopusAPI\Dto\AgreementDto;
use Rt\OctopusAPI\Dto\ElectricityUnitRateDto;
use Rt\OctopusAPI\Dto\PropertyDto;
use Rt\OctopusAPI\Dto\StandingChargeDto;
use Rt\OctopusAPI\Dto\TelemetryDto;

class DtoTest extends UnitTestCase
{
    public function testAccountInflation(): void
    {
        $account = AccountDto::inflate(self::fixture('account.json'));

        $this->assertSame('A-AAAA1111', $account->getNumber());
        $this->assertCount(1, $account->getProperties());

        $property = $account->getProperties()[0];
        $this->assertSame(1234567, $property->getId());
        $this->assertSame('1 Example Street', $property->getAddressLine1());
        $this->assertSame('', $property->getAddressLine2());
        $this->assertSame('Exampletown', $property->getTown());
        $this->assertSame('AB1 2CD', $property->getPostcode());
        $this->assertInstanceOf(DateTime::class, $property->getMovedInAt());
        $this->assertNull($property->getMovedOutAt());
        $this->assertSame([], $property->getGasMeterPoints());

        $points = $property->getElectricityMeterPoints();
        $this->assertCount(2, $points);

        $import = $points[0];
        $this->assertSame('1000000000000', $import->getMpan());
        $this->assertSame(1, $import->getProfileClass());
        $this->assertSame(2700, $import->getConsumptionStandard());
        $this->assertFalse($import->isExport());
        $this->assertCount(1, $import->getMeters());
        $this->assertSame('21E0000000', $import->getMeters()[0]->getSerialNumber());
        $register = $import->getMeters()[0]->getRegisters()[0];
        $this->assertSame('1', $register->getIdentifier());
        $this->assertSame('STANDARD', $register->getRate());
        $this->assertTrue($register->getIsSettlementRegister());

        $agreements = $import->getAgreements();
        $this->assertCount(2, $agreements);
        $this->assertSame('E-1R-VAR-22-11-01-K', $agreements[0]->getTariffCode());
        $this->assertSame('K', $agreements[0]->getRegionCode());
        $this->assertSame('VAR-22-11-01', $agreements[0]->getProductCode());
        $this->assertNull($agreements[1]->getValidTo());

        // Export meter points have no profile class or consumption standard.
        $export = $points[1];
        $this->assertTrue($export->isExport());
        $this->assertNull($export->getProfileClass());
        $this->assertNull($export->getConsumptionStandard());
        $this->assertSame([], $export->getMeters()[0]->getRegisters());
    }

    public function testPropertyWithNoMeterPointsReturnsEmptyArrays(): void
    {
        $property = PropertyDto::inflate([
            'id' => 1,
            'moved_in_at' => null,
            'moved_out_at' => null,
            'address_line_1' => 'x',
            'electricity_meter_points' => [],
            'gas_meter_points' => [],
        ]);
        $this->assertSame([], $property->getElectricityMeterPoints());
        $this->assertSame([], $property->getGasMeterPoints());
        $this->assertNull($property->getMovedInAt());
        $this->assertSame('', $property->getCounty());
    }

    public function testAccountWithNoPropertiesReturnsEmptyArray(): void
    {
        $account = AccountDto::inflate(['number' => 'A-1', 'properties' => []]);
        $this->assertSame([], $account->getProperties());
    }

    /**
     * @return array<string, array{string, string, bool, bool}>
     */
    public static function agreementProvider(): array
    {
        return [
            'single rate' => ['E-1R-VAR-22-11-01-K', 'K', true, false],
            'economy 7' => ['E-2R-VAR-22-11-01-A', 'A', false, true],
            'agile region C' => ['E-1R-AGILE-24-10-01-C', 'C', true, false],
        ];
    }

    /**
     * @dataProvider agreementProvider
     */
    public function testAgreementTariffHelpers(string $code, string $region, bool $single, bool $dual): void
    {
        $agreement = AgreementDto::inflate(['tariff_code' => $code, 'valid_from' => '2024-01-01T00:00:00Z', 'valid_to' => null]);
        $this->assertSame($region, $agreement->getRegionCode());
        $this->assertSame($single, $agreement->isSingleRegister());
        $this->assertSame($dual, $agreement->isDualRegister());
        $this->assertSame($dual, $agreement->isEconomySeven());
        $this->assertSame($code, $agreement->getParsedTariffCode()->getTariffCode());
    }

    public function testUnitRateInflation(): void
    {
        $rate = ElectricityUnitRateDto::inflate([
            'value_exc_vat' => 23,
            'value_inc_vat' => 24.15,
            'valid_from' => '2024-01-01T00:00:00Z',
            'valid_to' => '2024-01-01T00:30:00Z',
            'payment_method' => null,
        ]);
        $this->assertSame(23.0, $rate->getValueExcVat());
        $this->assertSame(24.15, $rate->getValueIncVat());
        $this->assertNull($rate->getPaymentMethod());
        $this->assertFalse($rate->isDirectDebit());
        $this->assertFalse($rate->isNonDirectDebit());
        $this->assertEquals(new DateTime('2024-01-01T00:00:00Z'), $rate->getValidFrom());
        $this->assertEquals(new DateTime('2024-01-01T00:30:00Z'), $rate->getValidTo());
    }

    public function testStandingChargePaymentMethod(): void
    {
        $charge = StandingChargeDto::inflate(self::rate(50.0) + ['payment_method' => 'DIRECT_DEBIT']);
        $this->assertTrue($charge->isDirectDebit());
        $this->assertFalse($charge->isNonDirectDebit());

        $charge = StandingChargeDto::inflate(['payment_method' => 'NON_DIRECT_DEBIT'] + self::rate(50.0));
        $this->assertTrue($charge->isNonDirectDebit());
    }

    public function testMissingPaymentMethodKeyIsTreatedAsNull(): void
    {
        $data = self::rate(10.0);
        unset($data['payment_method']);
        $this->assertNull(StandingChargeDto::inflate($data)->getPaymentMethod());
    }

    public function testValidityWindowIsInclusiveStartExclusiveEnd(): void
    {
        $rate = ElectricityUnitRateDto::inflate(self::rate(10.0, '2024-01-01T00:00:00Z', '2024-01-01T00:30:00Z'));

        $this->assertFalse($rate->isValidForDateTime(new DateTime('2023-12-31T23:59:59Z')));
        $this->assertTrue($rate->isValidForDateTime(new DateTime('2024-01-01T00:00:00Z')));
        $this->assertTrue($rate->isValidForDateTime(new DateTimeImmutable('2024-01-01T00:29:59Z')));
        // The next half-hour's rate starts at valid_to, so this rate no longer applies.
        $this->assertFalse($rate->isValidForDateTime(new DateTime('2024-01-01T00:30:00Z')));
    }

    public function testValidityWindowCanBeOpenEnded(): void
    {
        $rate = ElectricityUnitRateDto::inflate(self::rate(10.0, '2024-01-01T00:00:00Z', null));
        $this->assertTrue($rate->isValidForDateTime(new DateTime('2099-01-01T00:00:00Z')));
        $this->assertFalse($rate->isValidForDateTime(new DateTime('2023-01-01T00:00:00Z')));

        $rate = ElectricityUnitRateDto::inflate(self::rate(10.0, null, '2024-01-01T00:00:00Z'));
        $this->assertTrue($rate->isValidForDateTime(new DateTime('2000-01-01T00:00:00Z')));
        $this->assertFalse($rate->isValidForDateTime(new DateTime('2024-01-01T00:00:00Z')));
    }

    public function testValidityWindowComparesInstantsAcrossTimezones(): void
    {
        $rate = ElectricityUnitRateDto::inflate(self::rate(10.0, '2024-07-01T00:00:00Z', '2024-07-01T00:30:00Z'));
        // 01:15 BST is 00:15 UTC
        $this->assertTrue($rate->isValidForDateTime(new DateTime('2024-07-01T01:15:00+01:00')));
    }

    public function testTelemetryInflation(): void
    {
        $telemetry = TelemetryDto::inflate([
            'readAt' => '2024-01-01T12:00:00+00:00',
            'demand' => '653',
            'consumption' => '34344049',
            'consumptionDelta' => null,
            'export' => '20',
        ]);
        $this->assertSame(653, $telemetry->getDemand());
        $this->assertSame(34344049.0, $telemetry->getConsumption());
        $this->assertNull($telemetry->getConsumptionDelta());
        $this->assertSame(20.0, $telemetry->getExport());
        $this->assertEquals(new DateTime('2024-01-01T12:00:00+00:00'), $telemetry->getReadAt());
    }

    public function testCurrentAgreement(): void
    {
        $account = AccountDto::inflate(self::fixture('account.json'));
        $meterPoint = $account->getProperties()[0]->getElectricityMeterPoints()[0];

        $this->assertSame('E-1R-VAR-22-11-01-K', $meterPoint->getCurrentAgreement(new DateTime('2024-06-01T00:00:00Z'))->getTariffCode());
        // valid_to is exclusive, so on the changeover the new agreement applies.
        $this->assertSame('E-1R-OE-FIX-12M-24-12-14-K', $meterPoint->getCurrentAgreement(new DateTime('2024-12-18T00:00:00Z'))->getTariffCode());
        $this->assertSame('E-1R-OE-FIX-12M-24-12-14-K', $meterPoint->getCurrentAgreement()->getTariffCode());
        $this->assertNull($meterPoint->getCurrentAgreement(new DateTime('2020-01-01T00:00:00Z')));
    }
}
