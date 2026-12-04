<?php

namespace Rt\OctopusAPI\Util;

use InvalidArgumentException;

/**
 * Parses an Octopus tariff code, e.g. "E-1R-VAR-22-11-01-K".
 *
 * The format is {fuel}-{registers}-{product code}-{region}, where:
 *  - fuel is "E" (electricity) or "G" (gas)
 *  - registers is "1R" (single rate) or "2R" (dual rate, e.g. Economy 7)
 *  - product code is the code of the product the tariff belongs to (e.g. "VAR-22-11-01")
 *  - region is the GSP group letter (A-H, J-N, P)
 *
 * @see https://developer.octopus.energy/rest/guides/endpoints
 * @class TariffCode
 * @package Rt\OctopusAPI\Util
 */
class TariffCode
{
    public const FUEL_ELECTRICITY = 'E';
    public const FUEL_GAS = 'G';

    /**
     * Valid region (GSP group) letters.
     */
    public const REGION_CODES = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'J', 'K', 'L', 'M', 'N', 'P'];

    private const PATTERN = '/^([EG])-([0-9]+R)-(.+)-([A-Z])$/';

    /**
     * @param string $tariffCode
     * @param string $fuel
     * @param string $registers
     * @param string $productCode
     * @param string $regionCode
     */
    private function __construct(
        private readonly string $tariffCode,
        private readonly string $fuel,
        private readonly string $registers,
        private readonly string $productCode,
        private readonly string $regionCode
    ) {
    }

    /**
     * @param string $tariffCode
     * @return TariffCode
     * @throws InvalidArgumentException if the tariff code isn't in the expected format
     */
    public static function parse(string $tariffCode): TariffCode
    {
        if (preg_match(self::PATTERN, $tariffCode, $matches) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid Octopus tariff code', $tariffCode));
        }

        return new self($tariffCode, $matches[1], $matches[2], $matches[3], $matches[4]);
    }

    /**
     * @return string
     */
    public function getTariffCode(): string
    {
        return $this->tariffCode;
    }

    /**
     * @return string "E" or "G"
     */
    public function getFuel(): string
    {
        return $this->fuel;
    }

    /**
     * @return string e.g. "1R" or "2R"
     */
    public function getRegisters(): string
    {
        return $this->registers;
    }

    /**
     * @return string e.g. "VAR-22-11-01"
     */
    public function getProductCode(): string
    {
        return $this->productCode;
    }

    /**
     * @return string e.g. "K"
     */
    public function getRegionCode(): string
    {
        return $this->regionCode;
    }

    /**
     * @return bool
     */
    public function isElectricity(): bool
    {
        return $this->fuel === self::FUEL_ELECTRICITY;
    }

    /**
     * @return bool
     */
    public function isGas(): bool
    {
        return $this->fuel === self::FUEL_GAS;
    }

    /**
     * @return bool
     */
    public function isSingleRegister(): bool
    {
        return $this->registers === '1R';
    }

    /**
     * @return bool
     */
    public function isDualRegister(): bool
    {
        return $this->registers === '2R';
    }

    /**
     * @return string
     */
    public function __toString(): string
    {
        return $this->tariffCode;
    }
}
