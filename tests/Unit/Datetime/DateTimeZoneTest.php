<?php declare(strict_types=1);

namespace HraDigital\Tests\Datatypes\Unit\Datetime;

use DateTimeZone as NativeDateTimeZone;
use HraDigital\Datatypes\Datetime\DateTimeImmutable;
use HraDigital\Datatypes\Datetime\DateTimeZone;
use HraDigital\Tests\Datatypes\AbstractBaseTestCase;

/**
 * DateTimeZone's Unit testing.
 *
 * Acceptance criteria:
 * - equals() is TRUE for the same name
 * - equals() is TRUE for the timezone of a datetime with the same name
 * - equals() is FALSE for a different name
 * - equals() is FALSE for the same offset with a different name
 * - equals() accepts a native timezone
 *
 * @package   HraDigital\Datatypes
 * @copyright HraDigital\Datatypes
 * @license   MPL-2.0
 */
class DateTimeZoneTest extends AbstractBaseTestCase
{
    public function testEqualsIsTrueForTheSameName(): void
    {
        $timezone = new DateTimeZone('Europe/Lisbon');

        $this->assertTrue($timezone->equals(new DateTimeZone('Europe/Lisbon')));
    }

    public function testEqualsIsTrueForTheTimezoneOfADatetime(): void
    {
        $timezone = new DateTimeZone('Europe/Lisbon');
        $datetime = DateTimeImmutable::fromString('2021-05-06 10:00:00', $timezone);

        $this->assertTrue($timezone->equals($datetime->getTimezone()));
    }

    public function testEqualsAcceptsANativeTimezone(): void
    {
        $timezone = new DateTimeZone('Europe/Lisbon');

        $this->assertTrue($timezone->equals(new NativeDateTimeZone('Europe/Lisbon')));
        $this->assertFalse($timezone->equals(new NativeDateTimeZone('Europe/Madrid')));
    }

    public function testEqualsIsFalseForDifferentNames(): void
    {
        $timezone = new DateTimeZone('Europe/Lisbon');

        $this->assertFalse($timezone->equals(new DateTimeZone('Europe/Madrid')));
    }

    /**
     * Tests equals() compares the name, not the offset: a fixed offset is not a named zone.
     */
    public function testEqualsIsFalseForTheSameOffsetWithADifferentName(): void
    {
        $this->assertFalse((new DateTimeZone('UTC'))->equals(new DateTimeZone('+00:00')));
    }
}
