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

use DateTimeImmutable as NativeDateTimeImmutable;
use DateTimeInterface as NativeDateTimeInterface;
use DateTimeZone as NativeDateTimeZone;
use Exception;
use HraDigital\Datatypes\Exceptions\Datatypes\InvalidDatetimeException;
use HraDigital\Datatypes\Scalar\Str;
use IntlDateFormatter;
use InvalidArgumentException;
use Stringable;
use ValueError;
use function array_keys;
use function checkdate;
use function implode;
use function intdiv;
use function sprintf;
use function strtolower;

/**
 * Immutable Datetime utility class.
 *
 * Extends the native \DateTimeImmutable, and adds strict factories, a replaceable Clock and commonly
 * used functionality. Every changing method returns a NEW instance, and leaves this one untouched.
 * DateTime is the mutable counterpart: the two classes share no code, so apply a fix to both.
 *
 * An instance goes where a native \DateTimeImmutable or \DateTimeInterface is expected (Doctrine,
 * IntlDateFormatter, a framework). Use `fromNative()` to build one from a native instance.
 *
 * The constructor and every inherited method keep the native behaviour: they read the system time, not
 * Clock, and move a date that does not exist (eg. "2021-02-30") to another day. Use `now()` to read
 * Clock, and `fromString()`, `fromFormat()` or `fromUnits()` for strict parsing.
 *
 * This class was inspired by Carbon\Carbon package, yet it's meant to be a very stripped down version,
 * and is also meant not to have any 3rd party dependencies.
 *
 * If a more complete set of functionality is required, please check Carbon\Carbon.
 *
 * @package   HraDigital\Datatypes
 * @copyright HraDigital\Datatypes
 * @license   MPL-2.0
 * @link      http://php.net/manual/en/timezones.php
 * @link      https://timezonedb.com/download
 */
final class DateTimeImmutable extends NativeDateTimeImmutable implements Stringable
{
    /**
     * @throws InvalidDatetimeException When the last parsed string gave a warning.
     */
    private static function rejectParserWarnings(string $datetime): void
    {
        $errors = parent::getLastErrors();

        if ($errors !== false && $errors['warning_count'] > 0) {
            throw InvalidDatetimeException::withValue($datetime);
        }
    }

    public static function now(): static
    {
        return static::fromNative(Clock::now());
    }

    public static function today(): static
    {
        return static::now()->setTime(0, 0);
    }

    public static function tomorrow(): static
    {
        return static::today()->addDays(1);
    }

    public static function yesterday(): static
    {
        return static::today()->subDays(1);
    }

    /**
     * Builds an instance from a date and time string. A NULL string gives the current time.
     *
     * A relative string (eg. "+1 day") is relative to the system time, not to Clock.
     *
     * @throws InvalidDatetimeException When the string is not a valid date and time.
     */
    public static function fromString(?string $datetime = null, ?NativeDateTimeZone $timezone = null): static
    {
        if ($datetime === null) {
            $now = static::now();

            return $timezone === null ? $now : $now->setTimezone($timezone);
        }

        try {
            $instance = new static($datetime, $timezone);
        } catch (Exception $e) {
            throw InvalidDatetimeException::withValue($datetime, $e);
        }

        // A date that does not exist (eg. "2021-02-30") parses with a warning, not an exception.
        self::rejectParserWarnings($datetime);

        return $instance;
    }

    /**
     * Builds an instance from a string in the supplied format.
     *
     * Strict version of the native `createFromFormat()`, which returns FALSE for a string that does
     * not match, and moves a date that does not exist (eg. "2021-02-30") to another day.
     *
     * A unit that is not in the format gets its value from 1970-01-01 00:00:00, where the native method
     * uses the system time. So "Y-m" gives the first day of the month, and "Y-m-d" gives midnight.
     *
     * PHP does not report a day of the year ("z") that is out of range, so this method accepts it.
     *
     * @throws InvalidDatetimeException When the string does not match the format, or is not a valid date.
     */
    public static function fromFormat(
        string $format,
        string $datetime,
        ?NativeDateTimeZone $timezone = null
    ): static {
        // PHP throws a ValueError for a string that contains a NUL byte.
        try {
            $instance = static::createFromFormat('!' . $format, $datetime, $timezone);
        } catch (ValueError) {
            $instance = false;
        }

        if ($instance === false) {
            throw InvalidDatetimeException::withValue($datetime);
        }

        self::rejectParserWarnings($datetime);

        return $instance;
    }

    /**
     * Builds an instance from a Unix timestamp, in the supplied timezone, or the default one.
     */
    public static function fromTimestamp(int $timestamp, ?NativeDateTimeZone $timezone = null): static
    {
        $native = (new NativeDateTimeImmutable())->setTimestamp($timestamp);

        return static::fromNative($timezone === null ? $native : $native->setTimezone($timezone));
    }

    /**
     * Builds an instance from its units, in the supplied timezone, or "+00:00" when none is given.
     *
     * @throws InvalidDatetimeException When a unit is out of range.
     */
    public static function fromUnits(
        int $years,
        int $months,
        int $days,
        int $hours = 0,
        int $minutes = 0,
        int $seconds = 0,
        ?NativeDateTimeZone $timezone = null
    ): static {
        if (!checkdate($months, $days, $years)
            || $hours < 0 || $hours > 23
            || $minutes < 0 || $minutes > 59
            || $seconds < 0 || $seconds > 59
        ) {
            throw InvalidDatetimeException::withValue(
                sprintf('%04d-%02d-%02d %02d:%02d:%02d', $years, $months, $days, $hours, $minutes, $seconds)
            );
        }

        $native = (new NativeDateTimeImmutable('now', $timezone ?? new NativeDateTimeZone('+00:00')))
            ->setDate($years, $months, $days)
            ->setTime($hours, $minutes, $seconds);

        return static::fromNative($native);
    }

    /**
     * Builds an instance from a native \DateTime or \DateTimeImmutable.
     */
    public static function fromNative(NativeDateTimeInterface $datetime): static
    {
        return static::createFromInterface($datetime);
    }

    /**
     * Magic method for instance printing.
     */
    public function __toString(): string
    {
        return (string) $this->toDatetimeString();
    }

    /**
     * Returns a plain native \DateTimeImmutable copy, for APIs that need exactly that class.
     */
    public function toNative(): NativeDateTimeImmutable
    {
        return NativeDateTimeImmutable::createFromInterface($this);
    }

    private function toFormatInternal(string $format): Str
    {
        return Str::create(
            $this->format($format)
        );
    }

    /**
     * Returns Str instance with value in format "Y-m-d\TH:i:sP".
     */
    public function toATOM(): Str
    {
        return $this->toFormatInternal(self::ATOM);
    }

    /**
     * Returns Str instance with value in format "l, d-M-Y H:i:s T".
     */
    public function toCookie(): Str
    {
        return $this->toFormatInternal(self::COOKIE);
    }

    /**
     * Returns Str instance with value in format "Y-m-d\TH:i:sO".
     */
    public function toISO8601(): Str
    {
        return $this->toFormatInternal(self::ISO8601);
    }

    /**
     * Returns Str instance with value in format "D, d M y H:i:s O".
     */
    public function toRFC822(): Str
    {
        return $this->toFormatInternal(self::RFC822);
    }

    /**
     * Returns Str instance with value in format "l, d-M-y H:i:s T".
     */
    public function toRFC850(): Str
    {
        return $this->toFormatInternal(self::RFC850);
    }

    /**
     * Returns Str instance with value in format "D, d M y H:i:s O".
     */
    public function toRFC1036(): Str
    {
        return $this->toFormatInternal(self::RFC1036);
    }

    /**
     * Returns Str instance with value in format "D, d M Y H:i:s O".
     */
    public function toRFC1123(): Str
    {
        return $this->toFormatInternal(self::RFC1123);
    }

    /**
     * Returns Str instance with value converted to GMT, in format "D, d M Y H:i:s \G\M\T".
     */
    public function toRFC7231(): Str
    {
        // The native constant is deprecated since PHP 8.5, because it does not convert the time.
        return Str::create(
            $this->toNative()
                ->setTimezone(new NativeDateTimeZone('GMT'))
                ->format('D, d M Y H:i:s \G\M\T')
        );
    }

    /**
     * Returns Str instance with value in format "D, d M Y H:i:s O".
     */
    public function toRFC2822(): Str
    {
        return $this->toFormatInternal(self::RFC2822);
    }

    /**
     * Returns Str instance with value in format "Y-m-d\TH:i:sP".
     */
    public function toRFC3339(): Str
    {
        return $this->toFormatInternal(self::RFC3339);
    }

    /**
     * Returns Str instance with value in format "Y-m-d\TH:i:s.vP".
     */
    public function toRFC3339Extended(): Str
    {
        return $this->toFormatInternal(self::RFC3339_EXTENDED);
    }

    /**
     * Returns Str instance with value in format "D, d M Y H:i:s O".
     */
    public function toRSS(): Str
    {
        return $this->toFormatInternal(self::RSS);
    }

    /**
     * Returns Str instance with value in format "Y-m-d\TH:i:sP".
     */
    public function toW3C(): Str
    {
        return $this->toFormatInternal(self::W3C);
    }

    /**
     * Returns Str instance with value in format "Y-m-d H:i:s".
     */
    public function toDatetimeString(): Str
    {
        return $this->toFormatInternal('Y-m-d H:i:s');
    }

    /**
     * Returns Str instance with value in format "Y-m-d".
     */
    public function toDateString(): Str
    {
        return $this->toFormatInternal('Y-m-d');
    }

    /**
     * Returns Str instance with value in format "H:i:s".
     */
    public function toTimeString(): Str
    {
        return $this->toFormatInternal('H:i:s');
    }

    /**
     * Returns Str instance with value in specified format.
     */
    public function toFormat(Str $format): Str
    {
        return $this->toFormatInternal((string) $format);
    }

    /**
     * Returns Str instance with value formatted for the supplied locale, using CLDR locale-driven
     * date and time styles.
     *
     * The date/time *style* (full/long/medium/short/none) lets CLDR pick the correct separators,
     * ordering and prepositions per locale - eg. pt_PT "27 de maio de 2026 às 14:32",
     * en_GB "27 May 2026 at 14:32", de_DE "27. Mai 2026 um 14:32".
     *
     * Hand-rolled ICU patterns force one shape across all locales and produce unidiomatic output,
     * so this method intentionally does not accept a pattern.
     */
    public function toLocalizedDateTime(Str $dateStyle, Str $timeStyle, Str $locale): Str
    {
        $styles = [
            'none'   => IntlDateFormatter::NONE,
            'short'  => IntlDateFormatter::SHORT,
            'medium' => IntlDateFormatter::MEDIUM,
            'long'   => IntlDateFormatter::LONG,
            'full'   => IntlDateFormatter::FULL,
        ];

        $date = strtolower((string) $dateStyle);
        $time = strtolower((string) $timeStyle);

        if (!isset($styles[$date]) || !isset($styles[$time])) {
            throw new InvalidArgumentException(
                sprintf('Invalid style. Expected one of: %s.', implode(', ', array_keys($styles)))
            );
        }

        $timezone = $this->getTimezone();

        // An abbreviation (eg. "Z", "BST") is a fixed offset in PHP. ICU rejects it, or reads another zone.
        if ($timezone->getLocation() === false) {
            $timezone = new NativeDateTimeZone($this->format('P'));
        }

        $formatter = new IntlDateFormatter(
            (string) $locale,
            $styles[$date],
            $styles[$time],
            $timezone
        );

        return Str::create(
            (string) $formatter->format($this)
        );
    }

    /**
     * Get Year part of the instance.
     */
    public function getYear(): int
    {
        return (int) $this->format('Y');
    }

    /**
     * Get Month part of the instance.
     */
    public function getMonth(): int
    {
        return (int) $this->format('m');
    }

    /**
     * Get Day part of the instance.
     */
    public function getDay(): int
    {
        return (int) $this->format('d');
    }

    /**
     * Get Hour part of the instance.
     */
    public function getHour(): int
    {
        return (int) $this->format('H');
    }

    /**
     * Get Minute part of the instance.
     */
    public function getMinute(): int
    {
        return (int) $this->format('i');
    }

    /**
     * Get Second part of the instance.
     */
    public function getSecond(): int
    {
        return (int) $this->format('s');
    }

    /**
     * Get Microsecond part of the instance.
     */
    public function getMicrosecond(): int
    {
        return (int) $this->format('u');
    }

    /**
     * Get the ISO-8601 day of the week: 1 is Monday, 7 is Sunday.
     */
    public function getDayOfWeek(): int
    {
        return (int) $this->format('N');
    }

    /**
     * Get the day of the year: 1 is January 1st.
     */
    public function getDayOfYear(): int
    {
        return (int) $this->format('z') + 1;
    }

    /**
     * Get the ISO-8601 week of the year.
     */
    public function getWeekOfYear(): int
    {
        return (int) $this->format('W');
    }

    /**
     * Get the quarter of the year: 1 to 4.
     */
    public function getQuarter(): int
    {
        return intdiv($this->getMonth() - 1, 3) + 1;
    }

    public function isWeekend(): bool
    {
        return $this->getDayOfWeek() >= 6;
    }

    /**
     * TRUE when the instance falls on the Clock's current day, in the instance's timezone.
     */
    public function isToday(): bool
    {
        $today = Clock::now()->setTimezone($this->getTimezone());

        return $today->format('Y-m-d') === $this->format('Y-m-d');
    }

    /**
     * TRUE when the instance is before the Clock's current time.
     */
    public function isPast(): bool
    {
        return $this < Clock::now();
    }

    /**
     * TRUE when the instance is after the Clock's current time.
     */
    public function isFuture(): bool
    {
        return $this > Clock::now();
    }

    /**
     * Compares the instant (timestamp and microseconds) with another instance: -1 when this one
     * is before, 0 when both are the same instant, 1 when this one is after.
     *
     * The timezone and the class (mutable or immutable) are not compared.
     */
    public function compare(NativeDateTimeInterface $other): int
    {
        return $this <=> $other;
    }

    public function equals(NativeDateTimeInterface $other): bool
    {
        return $this->compare($other) === 0;
    }

    public function isBefore(NativeDateTimeInterface $other): bool
    {
        return $this->compare($other) < 0;
    }

    public function isAfter(NativeDateTimeInterface $other): bool
    {
        return $this->compare($other) > 0;
    }

    public function isBetween(
        NativeDateTimeInterface $start,
        NativeDateTimeInterface $end,
        bool $inclusive = true
    ): bool {
        if ($inclusive) {
            return $this->compare($start) >= 0 && $this->compare($end) <= 0;
        }

        return $this->compare($start) > 0 && $this->compare($end) < 0;
    }

    /**
     * Converts the instant to the supplied timezone. The instant does not change.
     */
    public function withTimezone(NativeDateTimeZone $timezone): static
    {
        return $this->setTimezone($timezone);
    }

    /**
     * Add the supplied number of Seconds. A negative value subtracts.
     */
    public function addSeconds(int $seconds): static
    {
        return $this->add(DateIntervalFactory::fromSeconds($seconds));
    }

    /**
     * Add the supplied number of Minutes. A negative value subtracts.
     */
    public function addMinutes(int $minutes): static
    {
        return $this->add(DateIntervalFactory::fromMinutes($minutes));
    }

    /**
     * Add the supplied number of Hours. A negative value subtracts.
     */
    public function addHours(int $hours): static
    {
        return $this->add(DateIntervalFactory::fromHours($hours));
    }

    /**
     * Add the supplied number of Days. A negative value subtracts.
     */
    public function addDays(int $days): static
    {
        return $this->add(DateIntervalFactory::fromDays($days));
    }

    /**
     * Add the supplied number of Months. A negative value subtracts.
     */
    public function addMonths(int $months): static
    {
        return $this->add(DateIntervalFactory::fromMonths($months));
    }

    /**
     * Add the supplied number of Years. A negative value subtracts.
     */
    public function addYears(int $years): static
    {
        return $this->add(DateIntervalFactory::fromYears($years));
    }

    /**
     * Subtract the supplied number of Seconds. A negative value adds.
     */
    public function subSeconds(int $seconds): static
    {
        return $this->sub(DateIntervalFactory::fromSeconds($seconds));
    }

    /**
     * Subtract the supplied number of Minutes. A negative value adds.
     */
    public function subMinutes(int $minutes): static
    {
        return $this->sub(DateIntervalFactory::fromMinutes($minutes));
    }

    /**
     * Subtract the supplied number of Hours. A negative value adds.
     */
    public function subHours(int $hours): static
    {
        return $this->sub(DateIntervalFactory::fromHours($hours));
    }

    /**
     * Subtract the supplied number of Days. A negative value adds.
     */
    public function subDays(int $days): static
    {
        return $this->sub(DateIntervalFactory::fromDays($days));
    }

    /**
     * Subtract the supplied number of Months. A negative value adds.
     */
    public function subMonths(int $months): static
    {
        return $this->sub(DateIntervalFactory::fromMonths($months));
    }

    /**
     * Subtract the supplied number of Years. A negative value adds.
     */
    public function subYears(int $years): static
    {
        return $this->sub(DateIntervalFactory::fromYears($years));
    }

    /**
     * Sets the time to 00:00:00.000000.
     */
    public function startOfDay(): static
    {
        return $this->setTime(0, 0);
    }

    /**
     * Sets the time to 23:59:59.999999.
     */
    public function endOfDay(): static
    {
        return $this->setTime(23, 59, 59, 999999);
    }

    /**
     * Sets the first day of the month, at 00:00:00.000000.
     */
    public function startOfMonth(): static
    {
        return $this->setDate($this->getYear(), $this->getMonth(), 1)->setTime(0, 0);
    }

    /**
     * Sets the last day of the month, at 23:59:59.999999.
     */
    public function endOfMonth(): static
    {
        return $this
            ->setDate($this->getYear(), $this->getMonth(), (int) $this->format('t'))
            ->setTime(23, 59, 59, 999999);
    }

    /**
     * Sets January 1st, at 00:00:00.000000.
     */
    public function startOfYear(): static
    {
        return $this->setDate($this->getYear(), 1, 1)->setTime(0, 0);
    }

    /**
     * Sets December 31st, at 23:59:59.999999.
     */
    public function endOfYear(): static
    {
        return $this->setDate($this->getYear(), 12, 31)->setTime(23, 59, 59, 999999);
    }

    /**
     * Returns a mutable DateTime with the same value.
     */
    public function toMutable(): DateTime
    {
        return DateTime::fromNative($this);
    }
}
