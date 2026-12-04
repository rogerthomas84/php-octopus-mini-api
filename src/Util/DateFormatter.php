<?php

namespace Rt\OctopusAPI\Util;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * @class DateFormatter
 * @package Rt\OctopusAPI\Util
 */
class DateFormatter
{
    /**
     * Format a date as an ISO 8601 UTC string, as expected by the Octopus REST API (e.g. 2023-01-01T00:00:00Z).
     *
     * The date is converted to UTC first, so a DateTime in any timezone produces the correct instant.
     *
     * @param DateTimeInterface $date
     * @return string
     */
    public static function toApiString(DateTimeInterface $date): string
    {
        return DateTimeImmutable::createFromInterface($date)
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s\Z');
    }
}
