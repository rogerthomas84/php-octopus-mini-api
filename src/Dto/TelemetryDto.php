<?php

namespace Rt\OctopusAPI\Dto;

use DateTime;
use Exception;

/**
 * A single reading from the GraphQL smartMeterTelemetry query (as reported by an Octopus Home Mini).
 *
 * @class TelemetryDto
 * @package Rt\OctopusAPI\Dto
 */
class TelemetryDto implements InflatableDtoInterface
{
    /**
     * @var DateTime|null
     */
    protected DateTime|null $readAt = null;

    /**
     * @var int|null current demand in watts
     */
    protected int|null $demand = null;

    /**
     * @var float|null cumulative import reading in Wh
     */
    protected float|null $consumption = null;

    /**
     * @var float|null consumption since the previous reading in Wh
     */
    protected float|null $consumptionDelta = null;

    /**
     * @var float|null cumulative export reading in Wh
     */
    protected float|null $export = null;

    /**
     * @param array $data
     * @return TelemetryDto
     * @throws Exception
     */
    public static function inflate(array $data): TelemetryDto
    {
        $telemetry = new self();
        if (!empty($data['readAt'])) {
            $telemetry->readAt = new DateTime($data['readAt']);
        }
        $telemetry->demand = isset($data['demand']) ? (int)$data['demand'] : null;
        $telemetry->consumption = isset($data['consumption']) ? (float)$data['consumption'] : null;
        $telemetry->consumptionDelta = isset($data['consumptionDelta']) ? (float)$data['consumptionDelta'] : null;
        $telemetry->export = isset($data['export']) ? (float)$data['export'] : null;

        return $telemetry;
    }

    /**
     * @return DateTime|null
     */
    public function getReadAt(): ?DateTime
    {
        return $this->readAt;
    }

    /**
     * @return int|null demand in watts
     */
    public function getDemand(): ?int
    {
        return $this->demand;
    }

    /**
     * @return float|null
     */
    public function getConsumption(): ?float
    {
        return $this->consumption;
    }

    /**
     * @return float|null
     */
    public function getConsumptionDelta(): ?float
    {
        return $this->consumptionDelta;
    }

    /**
     * @return float|null
     */
    public function getExport(): ?float
    {
        return $this->export;
    }
}
