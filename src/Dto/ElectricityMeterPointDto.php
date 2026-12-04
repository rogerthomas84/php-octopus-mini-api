<?php

namespace Rt\OctopusAPI\Dto;

use DateTimeImmutable;
use DateTimeInterface;
use Exception;

/**
 * Class ElectricityMeterPointDto
 * @package Rt\OctopusAPI\Dto
 */
class ElectricityMeterPointDto implements InflatableDtoInterface
{
    /**
     * @var string
     */
    protected string $mpan;

    /**
     * @var int|null
     */
    protected int|null $profileClass = null;

    /**
     * @var int|null
     */
    protected int|null $consumptionStandard = null;

    /**
     * @var MeterDto[]
     */
    protected array $meters = [];

    /**
     * @var AgreementDto[]
     */
    protected array $agreements = [];

    /**
     * @var bool
     */
    protected bool $isExport;

    /**
     * @param array $data
     * @return ElectricityMeterPointDto
     * @throws Exception
     */
    public static function inflate(array $data): ElectricityMeterPointDto
    {
        $electricityMeterPoint = new self();
        $electricityMeterPoint->mpan = $data['mpan'];
        $electricityMeterPoint->profileClass = isset($data['profile_class']) ? (int)$data['profile_class'] : null;
        $electricityMeterPoint->consumptionStandard = isset($data['consumption_standard']) ? (int)$data['consumption_standard'] : null;
        $electricityMeterPoint->isExport = (bool)($data['is_export'] ?? false);
        foreach ($data['meters'] ?? [] as $meter) {
            $electricityMeterPoint->meters[] = MeterDto::inflate($meter);
        }
        foreach ($data['agreements'] ?? [] as $agreement) {
            $electricityMeterPoint->agreements[] = AgreementDto::inflate($agreement);
        }

        return $electricityMeterPoint;
    }

    /**
     * @return string
     */
    public function getMpan(): string
    {
        return $this->mpan;
    }

    /**
     * @return int|null
     */
    public function getProfileClass(): ?int
    {
        return $this->profileClass;
    }

    /**
     * @return int|null
     */
    public function getConsumptionStandard(): ?int
    {
        return $this->consumptionStandard;
    }

    /**
     * @return MeterDto[]
     */
    public function getMeters(): array
    {
        return $this->meters;
    }

    /**
     * @return AgreementDto[]
     */
    public function getAgreements(): array
    {
        return $this->agreements;
    }

    /**
     * Get the agreement (tariff) in force at the given time, or now if no time is given.
     *
     * @param DateTimeInterface|null $at
     * @return AgreementDto|null null if no agreement covers that time (e.g. after a move out)
     */
    public function getCurrentAgreement(DateTimeInterface|null $at = null): ?AgreementDto
    {
        $at = $at ?? new DateTimeImmutable();
        foreach ($this->getAgreements() as $agreement) {
            if ($agreement->isValidForDateTime($at)) {
                return $agreement;
            }
        }

        return null;
    }

    /**
     * @return bool
     */
    public function isExport(): bool
    {
        return $this->isExport;
    }
}
