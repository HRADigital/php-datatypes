<?php

declare(strict_types=1);

namespace HraDigital\Tests\Datatypes\Unit\Datetime;

use DateInterval;
use Exception;
use HraDigital\Datatypes\Datetime\DateIntervalFactory;
use HraDigital\Datatypes\Exceptions\Datatypes\InvalidDateIntervalException;
use HraDigital\Datatypes\Scalar\Str;
use HraDigital\Tests\Datatypes\AbstractBaseTestCase;
use function get_class;

/**
 * Acceptance criteria:
 * - Each factory returns a native DateInterval
 * - Each unit factory sets only its own unit
 * - A negative number gives a positive unit with invert = 1
 * - Zero gives an interval that is not inverted
 * - fromDuration() reads all units of the duration
 * - fromDuration() gives invert = 1 only on request
 * - fromDuration() throws the native exception for a duration that is not valid
 * - fromDateString() reads the units of a relative date string
 * - fromDateString() keeps a negative unit, with invert = 0
 * - fromDateString() throws InvalidDateIntervalException for a string that is not valid
 */
class DateIntervalFactoryTest extends AbstractBaseTestCase
{
    const UNITS_FORMAT = '%y-%m-%d %h:%i:%s';

    /**
     * @return array<string, array{callable(int): DateInterval, int, string, int}>
     */
    public static function unitProvider(): array
    {
        return [
            'years'            => [DateIntervalFactory::fromYears(...), 6, '6-0-0 0:0:0', 0],
            'negative years'   => [DateIntervalFactory::fromYears(...), -6, '6-0-0 0:0:0', 1],
            'months'           => [DateIntervalFactory::fromMonths(...), 5, '0-5-0 0:0:0', 0],
            'negative months'  => [DateIntervalFactory::fromMonths(...), -5, '0-5-0 0:0:0', 1],
            'days'             => [DateIntervalFactory::fromDays(...), 4, '0-0-4 0:0:0', 0],
            'negative days'    => [DateIntervalFactory::fromDays(...), -4, '0-0-4 0:0:0', 1],
            'hours'            => [DateIntervalFactory::fromHours(...), 3, '0-0-0 3:0:0', 0],
            'negative hours'   => [DateIntervalFactory::fromHours(...), -3, '0-0-0 3:0:0', 1],
            'minutes'          => [DateIntervalFactory::fromMinutes(...), 2, '0-0-0 0:2:0', 0],
            'negative minutes' => [DateIntervalFactory::fromMinutes(...), -2, '0-0-0 0:2:0', 1],
            'seconds'          => [DateIntervalFactory::fromSeconds(...), 1, '0-0-0 0:0:1', 0],
            'negative seconds' => [DateIntervalFactory::fromSeconds(...), -1, '0-0-0 0:0:1', 1],
            'zero'             => [DateIntervalFactory::fromDays(...), 0, '0-0-0 0:0:0', 0],
        ];
    }

    /**
     * @dataProvider unitProvider
     *
     * @param callable(int): DateInterval $factory
     */
    public function testUnitFactorySetsItsUnitAndTheSign(
        callable $factory,
        int $value,
        string $units,
        int $invert,
    ): void {
        $interval = $factory($value);

        $this->assertInterval($units, $invert, $interval);
    }

    public function testFromDurationReadsAllUnits(): void
    {
        $interval = DateIntervalFactory::fromDuration(Str::create('P3Y6M4DT12H30M5S'));

        $this->assertInterval('3-6-4 12:30:5', 0, $interval);
    }

    public function testFromDurationCanGiveAnInvertedInterval(): void
    {
        $interval = DateIntervalFactory::fromDuration(Str::create('P3Y6M4DT12H30M5S'), true);

        $this->assertInterval('3-6-4 12:30:5', 1, $interval);
    }

    public function testFromDurationThrowsTheNativeExceptionForAnInvalidDuration(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('not a duration');

        DateIntervalFactory::fromDuration(Str::create('not a duration'));
    }

    public function testFromDateStringReadsTheUnits(): void
    {
        $this->assertInterval('2-0-3 0:0:0', 0, DateIntervalFactory::fromDateString('2 year + 3 day'));
        $this->assertInterval('0-0-1 12:0:0', 0, DateIntervalFactory::fromDateString('1 day + 12 hours'));
    }

    public function testFromDateStringKeepsANegativeUnit(): void
    {
        $interval = DateIntervalFactory::fromDateString('-3 days');

        $this->assertSame(-3, $interval->d);
        $this->assertSame(0, $interval->invert);
    }

    public function testFromDateStringRejectsAnInvalidString(): void
    {
        $this->expectException(InvalidDateIntervalException::class);

        DateIntervalFactory::fromDateString('not an interval');
    }

    private function assertInterval(string $units, int $invert, DateInterval $interval): void
    {
        $this->assertSame(DateInterval::class, get_class($interval));
        $this->assertSame($units, $interval->format(self::UNITS_FORMAT));
        $this->assertSame($invert, $interval->invert);
    }
}
