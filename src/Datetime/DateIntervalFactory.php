<?php

/**
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 *
 * Copyright (c) HRADigital - Hugo Rafael Azevedo.
 */

declare(strict_types=1);

namespace HraDigital\Datatypes\Datetime;

use DateInterval;
use Exception;
use HraDigital\Datatypes\Exceptions\Datatypes\InvalidDateIntervalException;
use HraDigital\Datatypes\Scalar\Str;
use function abs;
use function date_interval_create_from_date_string;
use function sprintf;

/**
 * Builds native \DateInterval instances.
 *
 * A negative number gives an inverted interval: `fromDays(-4)` has `d = 4` and `invert = 1`.
 * `fromDateString('-4 days')` keeps the native result: `d = -4` and `invert = 0`.
 *
 * @package   HraDigital\Datatypes
 * @copyright HraDigital\Datatypes
 * @license   MPL-2.0
 * @link      https://www.php.net/manual/en/class.dateinterval.php
 */
final class DateIntervalFactory
{
    private function __construct()
    {
    }

    /**
     * Builds an interval from a relative date string, such as "2 year + 3 day".
     *
     * @throws InvalidDateIntervalException When the string is not a valid relative date.
     */
    public static function fromDateString(string $datetime): DateInterval
    {
        // The function returns FALSE for an invalid string. The static method throws since PHP 8.3.
        $interval = @date_interval_create_from_date_string($datetime);

        if ($interval === false) {
            throw InvalidDateIntervalException::withName($datetime);
        }

        return $interval;
    }

    /**
     * Builds an interval from an ISO-8601 duration, such as "P3Y6M4DT12H30M5S".
     *
     * @throws Exception The native exception, when the duration is not valid.
     */
    public static function fromDuration(Str $duration, bool $inverted = false): DateInterval
    {
        return self::create((string) $duration, $inverted);
    }

    public static function fromYears(int $years): DateInterval
    {
        return self::create(sprintf('P%dY', abs($years)), $years < 0);
    }

    public static function fromMonths(int $months): DateInterval
    {
        return self::create(sprintf('P%dM', abs($months)), $months < 0);
    }

    public static function fromDays(int $days): DateInterval
    {
        return self::create(sprintf('P%dD', abs($days)), $days < 0);
    }

    public static function fromHours(int $hours): DateInterval
    {
        return self::create(sprintf('PT%dH', abs($hours)), $hours < 0);
    }

    public static function fromMinutes(int $minutes): DateInterval
    {
        return self::create(sprintf('PT%dM', abs($minutes)), $minutes < 0);
    }

    public static function fromSeconds(int $seconds): DateInterval
    {
        return self::create(sprintf('PT%dS', abs($seconds)), $seconds < 0);
    }

    private static function create(string $duration, bool $inverted): DateInterval
    {
        $interval = new DateInterval($duration);
        $interval->invert = (int) $inverted;

        return $interval;
    }
}
