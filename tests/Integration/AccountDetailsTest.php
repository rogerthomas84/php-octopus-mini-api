<?php

namespace RtTests\OctopusAPITests\Integration;

use DateTime;
use District5\Date\Date;
use Rt\OctopusAPI\Dto\AccountDto;
use Rt\OctopusAPI\Dto\AgreementDto;
use Rt\OctopusAPI\Dto\PropertyDto;
use Rt\OctopusAPI\Util\TariffCode;

class AccountDetailsTest extends IntegrationTestCase
{
    public function testGetMyAccount(): void
    {
        $account = $this->getApi()->getAccount();
        $this->assertInstanceOf(AccountDto::class, $account);
        $this->assertSame(getenv('OCTOPUS_ACCOUNT_NUMBER'), $account->getNumber());
        $this->assertNotEmpty($account->getProperties());

        foreach ($account->getProperties() as $property) {
            $this->assertInstanceOf(PropertyDto::class, $property);
            $this->assertNotEmpty($property->getElectricityMeterPoints());
            $this->assertIsArray($property->getGasMeterPoints());

            foreach ($property->getElectricityMeterPoints() as $meterPoint) {
                $this->assertMatchesRegularExpression('/^\d{13}$/', $meterPoint->getMpan());
                $this->assertIsBool($meterPoint->isExport());
                $this->assertNotEmpty($meterPoint->getAgreements());

                foreach ($meterPoint->getMeters() as $meter) {
                    $this->assertNotEmpty($meter->getSerialNumber());
                    foreach ($meter->getRegisters() as $register) {
                        $this->assertNotEmpty($register->getIdentifier());
                        $this->assertIsBool($register->getIsSettlementRegister());
                    }
                }

                foreach ($meterPoint->getAgreements() as $agreement) {
                    $this->assertInstanceOf(DateTime::class, $agreement->getValidFrom());
                    $this->assertContains($agreement->getRegionCode(), TariffCode::REGION_CODES);
                    $this->assertNotNull($agreement->getProductCode());
                }
            }
        }
    }

    public function testTariffChargesForCurrentAgreement(): void
    {
        $api = $this->getApi();
        $agreement = $this->findCurrentImportAgreement();
        $service = $api->getElectricityService();
        $from = Date::modify(Date::nowUtc())->minus()->days(30);
        $to = Date::nowUtc();

        $standingCharges = $service->getStandingCharges($agreement->getTariffCode(), $from, $to);
        $this->assertNotEmpty($standingCharges);
        foreach ($standingCharges as $charge) {
            $this->assertGreaterThan(0, $charge->getValueExcVat());
            // Some tariffs report the same value inc. and exc. VAT, so this can be equal.
            $this->assertGreaterThanOrEqual($charge->getValueExcVat(), $charge->getValueIncVat());
        }

        if ($agreement->isDualRegister()) {
            $rates = array_merge(
                $service->getDayUnitRates($agreement->getTariffCode(), $from, $to),
                $service->getNightUnitRates($agreement->getTariffCode(), $from, $to)
            );
        } else {
            $rates = $service->getStandardUnitRates($agreement->getTariffCode(), $from, $to);
        }
        $this->assertNotEmpty($rates);
        foreach ($rates as $rate) {
            $this->assertGreaterThanOrEqual($rate->getValueExcVat(), $rate->getValueIncVat());
        }
    }

    public function testPaginationReturnsMoreThanOnePage(): void
    {
        // Agile has 48 rates per day, so 60 days is ~2,880 rates: more than the API's 1,500 page limit.
        $from = Date::modify(Date::nowUtc())->minus()->days(61);
        $to = Date::modify(Date::nowUtc())->minus()->days(1);
        $rates = $this->getApi()->getElectricityService()->getStandardUnitRates('E-1R-AGILE-24-10-01-C', $from, $to);

        $this->assertGreaterThan(1500, count($rates));
        $starts = array_map(fn($r) => $r->getValidFrom()->format('c'), $rates);
        $this->assertSame(count($starts), count(array_unique($starts)), 'Each rate should be returned once');
    }

    public function testCurrentTariffPrices(): void
    {
        $api = $this->getApi();
        $agreement = $this->findCurrentImportAgreement();
        $service = $api->getElectricityService();

        $standingCharge = $service->getCurrentStandingCharge($agreement->getTariffCode());
        $this->assertNotNull($standingCharge);
        $this->assertTrue($standingCharge->isValidForDateTime(new DateTime()));

        if ($agreement->isDualRegister()) {
            $this->assertNotNull($service->getCurrentDayUnitRate($agreement->getTariffCode()));
            $this->assertNotNull($service->getCurrentNightUnitRate($agreement->getTariffCode()));
        } else {
            $rate = $service->getCurrentStandardUnitRate($agreement->getTariffCode());
            $this->assertNotNull($rate);
            $this->assertGreaterThan(0, $rate->getValueIncVat());
        }
    }

    private function findCurrentImportAgreement(): AgreementDto
    {
        foreach ($this->getApi()->getAccount()->getProperties() as $property) {
            foreach ($property->getElectricityMeterPoints() as $meterPoint) {
                $agreement = $meterPoint->getCurrentAgreement();
                if (!$meterPoint->isExport() && $agreement !== null) {
                    return $agreement;
                }
            }
        }
        $this->markTestSkipped('No current electricity import agreement on this account.');
    }
}
