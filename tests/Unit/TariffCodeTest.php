<?php

namespace RtTests\OctopusAPITests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Rt\OctopusAPI\Util\TariffCode;

class TariffCodeTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string, string, string}>
     */
    public static function tariffProvider(): array
    {
        return [
            'single rate variable' => ['E-1R-VAR-22-11-01-K', 'E', '1R', 'VAR-22-11-01', 'K'],
            'agile' => ['E-1R-AGILE-24-10-01-C', 'E', '1R', 'AGILE-24-10-01', 'C'],
            'fixed' => ['E-1R-OE-FIX-12M-24-12-14-K', 'E', '1R', 'OE-FIX-12M-24-12-14', 'K'],
            'economy 7' => ['E-2R-VAR-22-11-01-A', 'E', '2R', 'VAR-22-11-01', 'A'],
            'gas' => ['G-1R-VAR-22-11-01-P', 'G', '1R', 'VAR-22-11-01', 'P'],
        ];
    }

    /**
     * @dataProvider tariffProvider
     */
    public function testParse(string $code, string $fuel, string $registers, string $product, string $region): void
    {
        $tariff = TariffCode::parse($code);
        $this->assertSame($code, $tariff->getTariffCode());
        $this->assertSame($code, (string)$tariff);
        $this->assertSame($fuel, $tariff->getFuel());
        $this->assertSame($registers, $tariff->getRegisters());
        $this->assertSame($product, $tariff->getProductCode());
        $this->assertSame($region, $tariff->getRegionCode());
        $this->assertSame($fuel === 'E', $tariff->isElectricity());
        $this->assertSame($fuel === 'G', $tariff->isGas());
        $this->assertSame($registers === '1R', $tariff->isSingleRegister());
        $this->assertSame($registers === '2R', $tariff->isDualRegister());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidProvider(): array
    {
        return [
            'empty' => [''],
            'product code only' => ['VAR-22-11-01'],
            'no region' => ['E-1R-VAR-22-11-01'],
            'bad fuel' => ['X-1R-VAR-22-11-01-K'],
            'lowercase region' => ['E-1R-VAR-22-11-01-k'],
        ];
    }

    /**
     * @dataProvider invalidProvider
     */
    public function testInvalidTariffCodesAreRejected(string $code): void
    {
        $this->expectException(InvalidArgumentException::class);
        TariffCode::parse($code);
    }
}
