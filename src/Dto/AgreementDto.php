<?php

namespace Rt\OctopusAPI\Dto;

use Exception;
use InvalidArgumentException;
use Rt\OctopusAPI\Dto\Traits\ValidDatesTrait;
use Rt\OctopusAPI\Util\TariffCode;

/**
 * Class AgreementDto
 * @package Rt\OctopusAPI\Dto
 */
class AgreementDto implements InflatableDtoInterface
{
    use ValidDatesTrait;

    /**
     * @var string
     */
    protected string $tariffCode;

    /**
     * @param array $data
     * @return AgreementDto
     * @throws Exception
     */
    public static function inflate(array $data): AgreementDto
    {
        $agreement = new self();
        $agreement->tariffCode = $data['tariff_code'];
        $agreement->populateValidFromValidTo($data);

        return $agreement;
    }

    /**
     * @return string
     */
    public function getTariffCode(): string
    {
        return $this->tariffCode;
    }

    /**
     * @return TariffCode
     * @throws InvalidArgumentException if the tariff code isn't in the expected format
     */
    public function getParsedTariffCode(): TariffCode
    {
        return TariffCode::parse($this->getTariffCode());
    }

    /**
     * @return string|null the product code, e.g. "VAR-22-11-01" for "E-1R-VAR-22-11-01-K"
     */
    public function getProductCode(): ?string
    {
        try {
            return $this->getParsedTariffCode()->getProductCode();
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @return string the region (GSP group) letter, e.g. "K" for "E-1R-VAR-22-11-01-K"
     */
    public function getRegionCode(): string
    {
        $tariffCode = $this->getTariffCode();
        return substr($tariffCode, -1);
    }

    /**
     * @return bool
     */
    public function isSingleRegister(): bool
    {
        $tariffCode = $this->getTariffCode();
        return str_starts_with($tariffCode, 'E-1R-') || str_starts_with($tariffCode, 'G-1R-');
    }

    /**
     * @return bool
     * @see self::isEconomySeven()
     */
    public function isDualRegister(): bool
    {
        return $this->isEconomySeven();
    }

    /**
     * @return bool
     */
    public function isEconomySeven(): bool
    {
        $tariffCode = $this->getTariffCode();
        return str_starts_with($tariffCode, 'E-2R-');
    }
}
