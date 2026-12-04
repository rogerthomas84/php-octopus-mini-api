<?php

namespace Rt\OctopusAPI\Services;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use GuzzleHttp\Exception\GuzzleException;
use InvalidArgumentException;
use Rt\OctopusAPI\Dto\ElectricityUnitRateDto;
use Rt\OctopusAPI\Dto\StandingChargeDto;
use Rt\OctopusAPI\Exception\OctopusApiException;
use Rt\OctopusAPI\OctopusApiSingleton;
use Rt\OctopusAPI\Util\DateFormatter;
use Rt\OctopusAPI\Util\TariffCode;

/**
 * Electricity consumption and tariff endpoints of the Octopus REST API.
 *
 * Every list method follows the API's pagination, so all matching results are returned regardless of page size.
 *
 * @see https://developer.octopus.energy/rest/reference
 * @class ElectricityService
 * @package Rt\OctopusAPI\Services
 */
class ElectricityService
{
    /**
     * Largest page size the consumption endpoint accepts.
     */
    public const MAX_CONSUMPTION_PAGE_SIZE = 25000;

    /**
     * Largest page size the tariff (unit rate / standing charge) endpoints accept.
     */
    public const MAX_TARIFF_PAGE_SIZE = 1500;

    public const ORDER_BY_PERIOD = 'period';
    public const ORDER_BY_PERIOD_DESC = '-period';

    public const GROUP_BY_OPTIONS = ['hour', 'day', 'week', 'month', 'quarter'];

    public const PAYMENT_METHOD_DIRECT_DEBIT = 'DIRECT_DEBIT';
    public const PAYMENT_METHOD_NON_DIRECT_DEBIT = 'NON_DIRECT_DEBIT';

    /**
     * @var OctopusApiSingleton
     */
    private OctopusApiSingleton $api;

    /**
     * ElectricityService constructor.
     */
    public function __construct(OctopusApiSingleton $api)
    {
        $this->api = $api;
    }

    /**
     * Get consumption readings (in kWh) for the configured MPAN and meter serial number. Requires the API key.
     *
     * Each result is an array with the keys "consumption", "interval_start" and "interval_end".
     *
     * @param DateTimeInterface $startDate
     * @param DateTimeInterface $endDate
     * @param int $pageSize 1 to 25,000
     * @param string $orderBy "period" (oldest first) or "-period" (newest first)
     * @param string|null $groupBy (optional) one of hour, day, week, month, quarter. Null for half-hourly.
     * @return array[]
     * @throws GuzzleException
     * @throws OctopusApiException
     */
    public function getHalfHourReadings(
        DateTimeInterface $startDate,
        DateTimeInterface $endDate,
        int $pageSize = self::MAX_CONSUMPTION_PAGE_SIZE,
        string $orderBy = self::ORDER_BY_PERIOD_DESC,
        string|null $groupBy = null
    ): array {
        if (!in_array($orderBy, [self::ORDER_BY_PERIOD, self::ORDER_BY_PERIOD_DESC], true)) {
            throw new InvalidArgumentException('orderBy must be "period" or "-period"');
        }
        if ($groupBy !== null && !in_array($groupBy, self::GROUP_BY_OPTIONS, true)) {
            throw new InvalidArgumentException('groupBy must be one of: ' . implode(', ', self::GROUP_BY_OPTIONS));
        }

        $path = sprintf(
            'electricity-meter-points/%s/meters/%s/consumption/',
            rawurlencode($this->api->getMpan()),
            rawurlencode($this->api->getSerialNumber())
        );
        $query = [
            'period_from' => DateFormatter::toApiString($startDate),
            'period_to' => DateFormatter::toApiString($endDate),
            'page_size' => $this->clampPageSize($pageSize, self::MAX_CONSUMPTION_PAGE_SIZE),
            'order_by' => $orderBy,
        ];
        if ($groupBy !== null) {
            $query['group_by'] = $groupBy;
        }

        $this->api->getApiKey();
        return $this->api->getRestClient()->getAllResults($path, $query, true);
    }

    /**
     * Get the standing charges (pence per day) for an electricity tariff.
     *
     * @param string $tariffCode e.g. E-1R-VAR-22-11-01-K
     * @param DateTimeInterface|null $dateFrom
     * @param DateTimeInterface|null $dateTo
     * @param int $pageSize 1 to 1,500. All pages are fetched regardless.
     * @return StandingChargeDto[]
     * @throws GuzzleException
     * @throws OctopusApiException
     * @example OctopusApiSingleton::getInstance()->getElectricityService()->getStandingCharges(
     *      OctopusApiSingleton::getInstance()->getAccount()->getProperties()[0]->getElectricityMeterPoints()[0]->getAgreements()[0]->getTariffCode(),
     *      new DateTime('2023-01-01T01:29Z'),
     *      new DateTime('2023-07-31T01:29Z'),
     * );
     */
    public function getStandingCharges(string $tariffCode, DateTimeInterface|null $dateFrom = null, DateTimeInterface|null $dateTo = null, int $pageSize = self::MAX_TARIFF_PAGE_SIZE): array
    {
        $results = $this->getTariffCharges($tariffCode, 'standing-charges', $dateFrom, $dateTo, $pageSize);

        return $this->inflateAll($results, StandingChargeDto::class);
    }

    /**
     * Get the unit rates (pence per kWh) for a single rate (E-1R-...) electricity tariff.
     *
     * @param string $tariffCode e.g. E-1R-VAR-22-11-01-K
     * @param DateTimeInterface|null $dateFrom
     * @param DateTimeInterface|null $dateTo
     * @param int $pageSize 1 to 1,500. All pages are fetched regardless.
     * @return ElectricityUnitRateDto[]
     * @throws GuzzleException
     * @throws OctopusApiException
     * @example OctopusApiSingleton::getInstance()->getElectricityService()->getStandardUnitRates(
     *      OctopusApiSingleton::getInstance()->getAccount()->getProperties()[0]->getElectricityMeterPoints()[0]->getAgreements()[0]->getTariffCode(),
     *      new DateTime('2023-01-01T01:29Z'),
     *      new DateTime('2023-07-31T01:29Z'),
     * );
     */
    public function getStandardUnitRates(string $tariffCode, DateTimeInterface|null $dateFrom = null, DateTimeInterface|null $dateTo = null, int $pageSize = self::MAX_TARIFF_PAGE_SIZE): array
    {
        $results = $this->getTariffCharges($tariffCode, 'standard-unit-rates', $dateFrom, $dateTo, $pageSize);

        return $this->inflateAll($results, ElectricityUnitRateDto::class);
    }

    /**
     * Get the day unit rates (pence per kWh) for a dual rate (E-2R-..., e.g. Economy 7) electricity tariff.
     *
     * @param string $tariffCode e.g. E-2R-VAR-22-11-01-K
     * @param DateTimeInterface|null $dateFrom
     * @param DateTimeInterface|null $dateTo
     * @param int $pageSize 1 to 1,500. All pages are fetched regardless.
     * @return ElectricityUnitRateDto[]
     * @throws GuzzleException
     * @throws OctopusApiException
     */
    public function getDayUnitRates(string $tariffCode, DateTimeInterface|null $dateFrom = null, DateTimeInterface|null $dateTo = null, int $pageSize = self::MAX_TARIFF_PAGE_SIZE): array
    {
        $results = $this->getTariffCharges($tariffCode, 'day-unit-rates', $dateFrom, $dateTo, $pageSize);

        return $this->inflateAll($results, ElectricityUnitRateDto::class);
    }

    /**
     * Get the night unit rates (pence per kWh) for a dual rate (E-2R-..., e.g. Economy 7) electricity tariff.
     *
     * @param string $tariffCode e.g. E-2R-VAR-22-11-01-K
     * @param DateTimeInterface|null $dateFrom
     * @param DateTimeInterface|null $dateTo
     * @param int $pageSize 1 to 1,500. All pages are fetched regardless.
     * @return ElectricityUnitRateDto[]
     * @throws GuzzleException
     * @throws OctopusApiException
     */
    public function getNightUnitRates(string $tariffCode, DateTimeInterface|null $dateFrom = null, DateTimeInterface|null $dateTo = null, int $pageSize = self::MAX_TARIFF_PAGE_SIZE): array
    {
        $results = $this->getTariffCharges($tariffCode, 'night-unit-rates', $dateFrom, $dateTo, $pageSize);

        return $this->inflateAll($results, ElectricityUnitRateDto::class);
    }

    /**
     * Get the standing charge (pence per day) that applies at the given time, or now.
     *
     * Some tariffs publish separate charges for direct debit and non-direct debit customers; the one matching
     * $paymentMethod is returned, falling back to a charge that applies to every payment method.
     *
     * @param string $tariffCode
     * @param string $paymentMethod ElectricityService::PAYMENT_METHOD_DIRECT_DEBIT or PAYMENT_METHOD_NON_DIRECT_DEBIT
     * @param DateTimeInterface|null $at
     * @return StandingChargeDto|null
     * @throws GuzzleException
     * @throws OctopusApiException
     */
    public function getCurrentStandingCharge(string $tariffCode, string $paymentMethod = self::PAYMENT_METHOD_DIRECT_DEBIT, DateTimeInterface|null $at = null): ?StandingChargeDto
    {
        $at = $at ?? new DateTimeImmutable();
        [$from, $to] = $this->instantWindow($at);

        return $this->pickCurrent($this->getStandingCharges($tariffCode, $from, $to), $paymentMethod, $at);
    }

    /**
     * Get the unit rate (pence per kWh) of a single rate tariff that applies at the given time, or now.
     * For half-hourly tariffs such as Agile this is the rate for the current half hour.
     *
     * @param string $tariffCode
     * @param string $paymentMethod
     * @param DateTimeInterface|null $at
     * @return ElectricityUnitRateDto|null
     * @throws GuzzleException
     * @throws OctopusApiException
     */
    public function getCurrentStandardUnitRate(string $tariffCode, string $paymentMethod = self::PAYMENT_METHOD_DIRECT_DEBIT, DateTimeInterface|null $at = null): ?ElectricityUnitRateDto
    {
        $at = $at ?? new DateTimeImmutable();
        [$from, $to] = $this->instantWindow($at);

        return $this->pickCurrent($this->getStandardUnitRates($tariffCode, $from, $to), $paymentMethod, $at);
    }

    /**
     * Get the day unit rate (pence per kWh) of a dual rate tariff that applies at the given time, or now.
     *
     * @param string $tariffCode
     * @param string $paymentMethod
     * @param DateTimeInterface|null $at
     * @return ElectricityUnitRateDto|null
     * @throws GuzzleException
     * @throws OctopusApiException
     */
    public function getCurrentDayUnitRate(string $tariffCode, string $paymentMethod = self::PAYMENT_METHOD_DIRECT_DEBIT, DateTimeInterface|null $at = null): ?ElectricityUnitRateDto
    {
        $at = $at ?? new DateTimeImmutable();
        [$from, $to] = $this->instantWindow($at);

        return $this->pickCurrent($this->getDayUnitRates($tariffCode, $from, $to), $paymentMethod, $at);
    }

    /**
     * Get the night unit rate (pence per kWh) of a dual rate tariff that applies at the given time, or now.
     *
     * @param string $tariffCode
     * @param string $paymentMethod
     * @param DateTimeInterface|null $at
     * @return ElectricityUnitRateDto|null
     * @throws GuzzleException
     * @throws OctopusApiException
     */
    public function getCurrentNightUnitRate(string $tariffCode, string $paymentMethod = self::PAYMENT_METHOD_DIRECT_DEBIT, DateTimeInterface|null $at = null): ?ElectricityUnitRateDto
    {
        $at = $at ?? new DateTimeImmutable();
        [$from, $to] = $this->instantWindow($at);

        return $this->pickCurrent($this->getNightUnitRates($tariffCode, $from, $to), $paymentMethod, $at);
    }

    /**
     * @param DateTimeInterface $at
     * @return DateTimeImmutable[] a one minute window starting at $at
     */
    private function instantWindow(DateTimeInterface $at): array
    {
        $from = DateTimeImmutable::createFromInterface($at);
        return [$from, $from->add(new DateInterval('PT1M'))];
    }

    /**
     * @template T of StandingChargeDto|ElectricityUnitRateDto
     * @param T[] $items
     * @param string $paymentMethod
     * @param DateTimeInterface $at
     * @return T|null
     */
    private function pickCurrent(array $items, string $paymentMethod, DateTimeInterface $at): mixed
    {
        $fallback = null;
        foreach ($items as $item) {
            if (!$item->isValidForDateTime($at)) {
                continue;
            }
            if ($item->getPaymentMethod() === $paymentMethod) {
                return $item;
            }
            if ($item->getPaymentMethod() === null && $fallback === null) {
                $fallback = $item;
            }
        }

        return $fallback;
    }

    /**
     * @param string $tariffCode
     * @param string $endpoint
     * @param DateTimeInterface|null $dateFrom
     * @param DateTimeInterface|null $dateTo
     * @param int $pageSize
     * @return array
     * @throws GuzzleException
     * @throws OctopusApiException
     */
    private function getTariffCharges(string $tariffCode, string $endpoint, ?DateTimeInterface $dateFrom, ?DateTimeInterface $dateTo, int $pageSize): array
    {
        $tariff = TariffCode::parse($tariffCode);
        if (!$tariff->isElectricity()) {
            throw new InvalidArgumentException(sprintf('"%s" is not an electricity tariff code', $tariffCode));
        }
        if ($endpoint === 'standard-unit-rates' && !$tariff->isSingleRegister()) {
            throw new InvalidArgumentException(sprintf(
                '"%s" is not a single rate tariff; use getDayUnitRates() and getNightUnitRates() instead',
                $tariffCode
            ));
        }
        if (in_array($endpoint, ['day-unit-rates', 'night-unit-rates'], true) && !$tariff->isDualRegister()) {
            throw new InvalidArgumentException(sprintf(
                '"%s" is not a dual rate tariff; use getStandardUnitRates() instead',
                $tariffCode
            ));
        }

        $path = sprintf(
            'products/%s/electricity-tariffs/%s/%s/',
            rawurlencode($tariff->getProductCode()),
            rawurlencode($tariff->getTariffCode()),
            $endpoint
        );
        $query = [
            'page_size' => $this->clampPageSize($pageSize, self::MAX_TARIFF_PAGE_SIZE),
        ];
        if (null !== $dateFrom) {
            $query['period_from'] = DateFormatter::toApiString($dateFrom);
        }
        if (null !== $dateTo) {
            $query['period_to'] = DateFormatter::toApiString($dateTo);
        }

        // Product and tariff endpoints are public, so no authentication is sent.
        return $this->api->getRestClient()->getAllResults($path, $query);
    }

    /**
     * @template T
     * @param array $results
     * @param class-string<T> $dtoClass
     * @return T[]
     * @throws OctopusApiException
     */
    private function inflateAll(array $results, string $dtoClass): array
    {
        $items = [];
        foreach ($results as $result) {
            try {
                $items[] = $dtoClass::inflate($result);
            } catch (Exception $e) {
                throw new OctopusApiException('Unable to parse the Octopus API response: ' . $e->getMessage(), 0, $e);
            }
        }

        return $items;
    }

    /**
     * @param int $pageSize
     * @param int $max
     * @return int
     */
    private function clampPageSize(int $pageSize, int $max): int
    {
        return max(1, min($pageSize, $max));
    }
}
