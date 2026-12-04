<?php

namespace RtTests\OctopusAPITests\Unit;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Rt\OctopusAPI\Util\DateFormatter;

class DateFormatterTest extends TestCase
{
    public function testUtcDateIsFormattedAsIs(): void
    {
        $date = new DateTime('2024-01-15 10:30:00', new DateTimeZone('UTC'));
        $this->assertSame('2024-01-15T10:30:00Z', DateFormatter::toApiString($date));
    }

    public function testNonUtcDateIsConvertedToUtc(): void
    {
        // British Summer Time is UTC+1, so 10:30 in London is 09:30 UTC.
        $date = new DateTimeImmutable('2024-07-15 10:30:00', new DateTimeZone('Europe/London'));
        $this->assertSame('2024-07-15T09:30:00Z', DateFormatter::toApiString($date));
    }

    public function testOriginalDateIsNotModified(): void
    {
        $date = new DateTime('2024-07-15 10:30:00', new DateTimeZone('Europe/London'));
        DateFormatter::toApiString($date);
        $this->assertSame('Europe/London', $date->getTimezone()->getName());
        $this->assertSame('10:30', $date->format('H:i'));
    }
}
