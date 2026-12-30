<?php

declare(strict_types=1);

namespace HraDigital\Tests\Datatypes\Unit\Datetime;

use DateInterval;
use DatePeriod;
use DateTime as NativeDateTime;
use DateTimeImmutable as NativeDateTimeImmutable;
use DateTimeInterface as NativeDateTimeInterface;
use DateTimeZone as NativeDateTimeZone;
use Exception;
use HraDigital\Datatypes\Datetime\Clock;
use HraDigital\Datatypes\Datetime\DateIntervalFactory;
use HraDigital\Datatypes\Datetime\DateTime;
use HraDigital\Datatypes\Datetime\DateTimeImmutable;
use HraDigital\Datatypes\Datetime\DateTimeZone;
use HraDigital\Datatypes\Datetime\FrozenClock;
use HraDigital\Datatypes\Exceptions\Datatypes\InvalidDatetimeException;
use HraDigital\Datatypes\Scalar\Str;
use HraDigital\Tests\Datatypes\AbstractBaseTestCase;
use InvalidArgumentException;
use function get_class;
use function json_encode;
use function restore_error_handler;
use function serialize;
use function set_error_handler;
use function unserialize;
use const E_DEPRECATED;

/**
 * Unit tests for every package method of DateTime and DateTimeImmutable, run once per class.
 *
 * Acceptance criteria:
 * - An instance is a native DateTimeInterface and an instance of its native parent
 * - The constructor moves a date that does not exist to another day, as the native class does
 * - The constructor without a value reads the system time, not Clock
 * - The constructor throws the native exception for a string that it cannot parse
 * - createFromFormat() gives the native result, and returns FALSE when the string does not match
 * - Each inherited changing method gives the same result as the native method
 * - diff() gives the same native interval as the native class, with the total days
 * - diff() is inverted when the other instance is before
 * - getTimezone() returns a native timezone with the supplied name
 * - json_encode() gives the same output as the native class
 * - serialize() and unserialize() keep the class, the instant and the timezone
 * - DatePeriod gives the same dates as with a native instance
 * - The comparison operators accept native objects
 * - The class keeps the native format constants
 * - format() and getTimestamp() give the native values
 * - fromString() reads all units of the string
 * - fromString() uses the supplied timezone
 * - fromString() without a value reads Clock, and converts it to the supplied timezone
 * - fromString() throws InvalidDatetimeException for a string that it cannot parse
 * - fromString() throws InvalidDatetimeException for a date that does not exist
 * - fromFormat() reads the string in the supplied format, and returns the called class
 * - fromFormat() takes each missing unit from 1970-01-01 00:00:00
 * - fromFormat() uses the supplied timezone
 * - fromFormat() throws InvalidDatetimeException for a mismatch, a wrong date or a NUL byte
 * - now(), today(), tomorrow() and yesterday() read Clock
 * - Each factory returns the called class
 * - fromTimestamp() uses the supplied timezone, or the default timezone
 * - fromUnits() uses the supplied timezone, or "+00:00"
 * - fromUnits() throws InvalidDatetimeException for each unit that is out of range
 * - fromNative() copies a mutable or an immutable native instance
 * - toNative() returns a new native DateTimeImmutable at each call
 * - Each format method returns a Str in its format
 * - toRFC7231() converts the time to GMT, and does not change the instance
 * - toRFC7231() causes no deprecation
 * - toFormat() uses the supplied format
 * - toLocalizedDateTime() uses the locale, the styles and the timezone of the instance
 * - toLocalizedDateTime() keeps the local time for a region, an offset and an abbreviation
 * - toLocalizedDateTime() ignores the case of a style
 * - toLocalizedDateTime() throws InvalidArgumentException for an unknown style
 * - The calendar methods return the correct microsecond, day, ISO week and quarter
 * - isWeekend() is TRUE only on Saturday and Sunday
 * - isToday() reads Clock in the timezone of the instance
 * - isPast() and isFuture() read Clock, and are FALSE at the same instant
 * - compare(), equals(), isBefore() and isAfter() compare the instant with microseconds
 * - compare(), equals(), isBefore(), isAfter() and isBetween() accept native objects
 * - equals() ignores the timezone
 * - isBetween() includes the limits by default, and excludes them on request
 * - withTimezone() changes the timezone and keeps the instant
 * - add() and sub() accept a native interval
 * - Each unit method adds or subtracts its unit, and a negative value does the opposite
 * - Each boundary method moves to the first or the last microsecond of its period
 *
 * @package   HraDigital\Datatypes
 * @copyright HraDigital\Datatypes
 * @license   MPL-2.0
 */
abstract class AbstractDatetimeTestCase extends AbstractBaseTestCase
{
    const DATETIME = '2021-05-06 10:11:12';
    const FULL_FORMAT = 'Y-m-d H:i:s.u e';
    const INTERVAL_FORMAT = '%R %y-%m-%d %h:%i:%s.%f days=%a';

    /**
     * @return class-string<DateTime|DateTimeImmutable>
     */
    abstract protected function datetimeClass(): string;

    /**
     * @return class-string<NativeDateTime|NativeDateTimeImmutable>
     */
    abstract protected function nativeClass(): string;

    protected function tearDown(): void
    {
        Clock::reset();

        parent::tearDown();
    }

    protected function create(
        string $datetime = self::DATETIME,
        ?NativeDateTimeZone $timezone = null,
    ): DateTime|DateTimeImmutable {
        return $this->datetimeClass()::fromString($datetime, $timezone);
    }

    protected function createNative(
        string $datetime = self::DATETIME,
        ?NativeDateTimeZone $timezone = null,
    ): NativeDateTime|NativeDateTimeImmutable {
        $class = $this->nativeClass();

        return new $class($datetime, $timezone);
    }

    protected function freezeClock(string $datetime, ?NativeDateTimeZone $timezone = null): void
    {
        Clock::set(new FrozenClock(new NativeDateTimeImmutable($datetime, $timezone)));
    }

    public function testIsAnInstanceOfTheNativeTypes(): void
    {
        $dt = $this->create();

        $this->assertInstanceOf(NativeDateTimeInterface::class, $dt);
        $this->assertInstanceOf($this->nativeClass(), $dt);
    }

    public function testConstructorMovesADateThatDoesNotExistAsTheNativeClassDoes(): void
    {
        $class = $this->datetimeClass();

        $dt = new $class('2021-02-30');

        $this->assertEquals('2021-03-02 00:00:00', (string) $dt);
        $this->assertEquals($this->createNative('2021-02-30')->format('c'), $dt->format('c'));
    }

    public function testConstructorWithoutValueReadsTheSystemTimeAndNotTheClock(): void
    {
        $this->freezeClock('2020-01-02 03:04:05');
        $class = $this->datetimeClass();

        $before = new NativeDateTimeImmutable();
        $dt = new $class();
        $after = new NativeDateTimeImmutable();

        $this->assertGreaterThanOrEqual($before, $dt);
        $this->assertLessThanOrEqual($after, $dt);
    }

    public function testConstructorThrowsTheNativeExceptionForAnUnparsableString(): void
    {
        $nativeException = null;
        $exception = null;
        $class = $this->datetimeClass();

        try {
            $this->createNative('not a date');
        } catch (Exception $e) {
            $nativeException = $e;
        }
        try {
            new $class('not a date');
        } catch (Exception $e) {
            $exception = $e;
        }

        $this->assertNotNull($nativeException);
        $this->assertNotNull($exception);
        $this->assertSame(get_class($nativeException), get_class($exception));
    }

    public function testCreateFromFormatGivesTheNativeResult(): void
    {
        $class = $this->datetimeClass();
        $native = $this->nativeClass();
        $timezone = new NativeDateTimeZone('Asia/Tokyo');

        // The native method moves a date that does not exist, and does not throw.
        $dt = $class::createFromFormat('Y-m-d H:i:s', '2021-02-30 10:11:12', $timezone);
        $expected = $native::createFromFormat('Y-m-d H:i:s', '2021-02-30 10:11:12', $timezone);

        $this->assertInstanceOf($class, $dt);
        $this->assertNotFalse($expected);
        $this->assertEquals('2021-03-02 10:11:12', (string) $dt);
        $this->assertEquals($expected->format(self::FULL_FORMAT), $dt->format(self::FULL_FORMAT));
        $this->assertFalse($class::createFromFormat('Y-m-d', 'not a date'));
    }

    /**
     * @return array<string, array{callable(NativeDateTime|NativeDateTimeImmutable): mixed}>
     */
    public static function nativeChangeProvider(): array
    {
        return [
            'modify' => [
                static fn (NativeDateTime|NativeDateTimeImmutable $dt): mixed => $dt->modify('last day of next month'),
            ],
            'setDate' => [
                static fn (NativeDateTime|NativeDateTimeImmutable $dt): mixed => $dt->setDate(2021, 2, 30),
            ],
            'setISODate' => [
                static fn (NativeDateTime|NativeDateTimeImmutable $dt): mixed => $dt->setISODate(2020, 53, 7),
            ],
            'setTime' => [
                static fn (NativeDateTime|NativeDateTimeImmutable $dt): mixed => $dt->setTime(25, 61, 61, 5),
            ],
            'setTimestamp' => [
                static fn (NativeDateTime|NativeDateTimeImmutable $dt): mixed => $dt->setTimestamp(86400),
            ],
            'setTimezone' => [
                static fn (NativeDateTime|NativeDateTimeImmutable $dt): mixed => $dt->setTimezone(
                    new NativeDateTimeZone('Asia/Tokyo'),
                ),
            ],
            'add' => [
                static fn (NativeDateTime|NativeDateTimeImmutable $dt): mixed => $dt->add(new DateInterval('P1M')),
            ],
            'sub' => [
                static fn (NativeDateTime|NativeDateTimeImmutable $dt): mixed => $dt->sub(new DateInterval('P1M')),
            ],
        ];
    }

    /**
     * @dataProvider nativeChangeProvider
     *
     * @param callable(NativeDateTime|NativeDateTimeImmutable): mixed $change
     */
    public function testInheritedChangingMethodGivesTheNativeResult(callable $change): void
    {
        $result = $change($this->create('2021-03-31 10:11:12.123456'));
        $expected = $change($this->createNative('2021-03-31 10:11:12.123456'));

        $this->assertInstanceOf($this->datetimeClass(), $result);
        $this->assertInstanceOf($this->nativeClass(), $expected);
        $this->assertEquals($expected->format(self::FULL_FORMAT), $result->format(self::FULL_FORMAT));
    }

    public function testJsonEncodeGivesTheNativeOutput(): void
    {
        $timezone = new NativeDateTimeZone('Europe/Lisbon');

        $json = json_encode($this->create(self::DATETIME, $timezone));

        $this->assertEquals(json_encode($this->createNative(self::DATETIME, $timezone)), $json);
        $this->assertEquals(
            '{"date":"2021-05-06 10:11:12.000000","timezone_type":3,"timezone":"Europe\/Lisbon"}',
            $json,
        );
    }

    public function testSerializeRoundTripKeepsTheValue(): void
    {
        $timezone = new NativeDateTimeZone('Europe/Lisbon');
        $dt = $this->create('2021-05-06 10:11:12.123456', $timezone);

        $copy = unserialize(serialize($dt));

        $this->assertInstanceOf($this->datetimeClass(), $copy);
        $this->assertNotSame($dt, $copy);
        $this->assertEquals('2021-05-06 10:11:12.123456 Europe/Lisbon', $copy->format(self::FULL_FORMAT));
        $this->assertEquals(
            $this->createNative('2021-05-06 10:11:12.123456', $timezone)->__serialize(),
            $dt->__serialize(),
        );
    }

    public function testDatePeriodGivesTheNativeDates(): void
    {
        $dates = $this->datesOfPeriod($this->create('2021-02-27'), $this->create('2021-03-02'));

        $this->assertEquals(['2021-02-27', '2021-02-28', '2021-03-01'], $dates);
        $this->assertEquals(
            $this->datesOfPeriod($this->createNative('2021-02-27'), $this->createNative('2021-03-02')),
            $dates,
        );
    }

    public function testComparisonOperatorsAcceptNativeObjects(): void
    {
        $dt = $this->create();

        foreach ([NativeDateTime::class, NativeDateTimeImmutable::class] as $native) {
            $this->assertTrue($dt == new $native(self::DATETIME));
            $this->assertTrue($dt < new $native('2021-05-06 10:11:13'));
            $this->assertTrue($dt > new $native('2021-05-06 10:11:11'));
        }
    }

    public function testCanInstantiateSuccessfullyFromString(): void
    {
        $dt = $this->create();

        $this->assertInstanceOf($this->datetimeClass(), $dt);
        $this->assertEquals(2021, $dt->getYear());
        $this->assertEquals(5, $dt->getMonth());
        $this->assertEquals(6, $dt->getDay());
        $this->assertEquals(10, $dt->getHour());
        $this->assertEquals(11, $dt->getMinute());
        $this->assertEquals(12, $dt->getSecond());
        $this->assertEquals(self::DATETIME, (string) $dt);
    }

    public function testFromStringWithTimezone(): void
    {
        $dt = $this->create(self::DATETIME, new DateTimeZone('Asia/Tokyo'));

        $this->assertEquals('Asia/Tokyo', $dt->getTimezone()->getName());
        $this->assertEquals(self::DATETIME, (string) $dt);
    }

    public function testFromStringWithoutValueReadsTheClock(): void
    {
        $this->freezeClock('2020-01-02 03:04:05');

        $this->assertEquals('2020-01-02 03:04:05', (string) $this->datetimeClass()::fromString());
    }

    public function testFromStringWithoutValueConvertsTheClockToTheSuppliedTimezone(): void
    {
        $this->freezeClock('2020-01-02 03:04:05', new NativeDateTimeZone('UTC'));

        $dt = $this->datetimeClass()::fromString(null, new NativeDateTimeZone('Asia/Tokyo'));

        $this->assertEquals('2020-01-02 12:04:05.000000 Asia/Tokyo', $dt->format(self::FULL_FORMAT));
    }

    public function testFromStringRejectsAnUnparsableString(): void
    {
        $this->expectException(InvalidDatetimeException::class);

        $this->create('not a date');
    }

    public function testFromStringRejectsADateThatDoesNotExist(): void
    {
        $this->expectException(InvalidDatetimeException::class);

        $this->create('2021-02-30 10:00:00');
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function validFormatProvider(): array
    {
        return [
            'all units' => ['d/m/Y H:i:s.u', '06/05/2021 10:11:12.123456', '2021-05-06 10:11:12.123456'],
            'no time'   => ['Y-m-d', '2021-05-06', '2021-05-06 00:00:00.000000'],
            'no day'    => ['Y-m', '2021-02', '2021-02-01 00:00:00.000000'],
            'no year'   => ['m-d', '02-28', '1970-02-28 00:00:00.000000'],
            'no date'   => ['H:i', '10:11', '1970-01-01 10:11:00.000000'],
        ];
    }

    /**
     * @dataProvider validFormatProvider
     */
    public function testFromFormatReadsTheStringAndResetsTheMissingUnits(
        string $format,
        string $datetime,
        string $expected,
    ): void {
        $dt = $this->datetimeClass()::fromFormat($format, $datetime);

        $this->assertInstanceOf($this->datetimeClass(), $dt);
        $this->assertEquals($expected, $dt->format('Y-m-d H:i:s.u'));
    }

    public function testFromFormatUsesTheSuppliedTimezone(): void
    {
        $dt = $this->datetimeClass()::fromFormat('Y-m-d', '2021-05-06', new NativeDateTimeZone('Asia/Tokyo'));

        $this->assertEquals('2021-05-06 00:00:00.000000 Asia/Tokyo', $dt->format(self::FULL_FORMAT));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidFormatProvider(): array
    {
        return [
            'mismatch'                   => ['Y-m-d', 'not a date'],
            'missing data'               => ['Y-m-d', '2021-05'],
            'trailing data'              => ['Y-m-d', '2021-05-06 10:11'],
            'date that does not exist'   => ['Y-m-d', '2021-02-30'],
            '30 February without a year' => ['m-d', '02-30'],
            '31 April without a year'    => ['d/m', '31/04'],
            'NUL byte'                   => ['Y-m-d', "2021-05-06\0"],
        ];
    }

    /**
     * @dataProvider invalidFormatProvider
     */
    public function testFromFormatRejectsAnInvalidString(string $format, string $datetime): void
    {
        $this->expectException(InvalidDatetimeException::class);

        $this->datetimeClass()::fromFormat($format, $datetime);
    }

    public function testNowReadsTheClock(): void
    {
        $this->freezeClock('2020-01-02 03:04:05.123456');

        $now = $this->datetimeClass()::now();

        $this->assertInstanceOf($this->datetimeClass(), $now);
        $this->assertEquals('2020-01-02 03:04:05', (string) $now);
        $this->assertEquals(123456, $now->getMicrosecond());
    }

    public function testTodayReadsTheClock(): void
    {
        $this->freezeClock('2020-01-02 03:04:05.123456');

        $this->assertEquals('2020-01-02 00:00:00.000000', $this->datetimeClass()::today()->format('Y-m-d H:i:s.u'));
    }

    public function testTomorrowReadsTheClock(): void
    {
        $this->freezeClock('2020-01-31 03:04:05');

        $this->assertEquals('2020-02-01 00:00:00', (string) $this->datetimeClass()::tomorrow());
    }

    public function testYesterdayReadsTheClock(): void
    {
        $this->freezeClock('2020-03-01 03:04:05');

        $this->assertEquals('2020-02-29 00:00:00', (string) $this->datetimeClass()::yesterday());
    }

    public function testEveryFactoryReturnsTheCalledClass(): void
    {
        $class = $this->datetimeClass();

        $this->assertInstanceOf($class, $class::now());
        $this->assertInstanceOf($class, $class::today());
        $this->assertInstanceOf($class, $class::tomorrow());
        $this->assertInstanceOf($class, $class::yesterday());
        $this->assertInstanceOf($class, $class::fromString(self::DATETIME));
        $this->assertInstanceOf($class, $class::fromFormat('Y-m-d', '2021-05-06'));
        $this->assertInstanceOf($class, $class::fromTimestamp(0));
        $this->assertInstanceOf($class, $class::fromUnits(2021, 5, 6));
        $this->assertInstanceOf($class, $class::fromNative(new NativeDateTimeImmutable()));
    }

    public function testCanInstantiateFromTimestamp(): void
    {
        $dt = $this->datetimeClass()::fromTimestamp(0, new DateTimeZone('UTC'));

        $this->assertEquals('1970-01-01 00:00:00', (string) $dt);
        $this->assertEquals(0, $dt->getTimestamp());
        $this->assertEquals('UTC', $dt->getTimezone()->getName());
    }

    public function testFromTimestampWithoutTimezoneUsesTheDefaultOne(): void
    {
        $native = new NativeDateTimeImmutable(self::DATETIME);

        $dt = $this->datetimeClass()::fromTimestamp($native->getTimestamp());

        $this->assertEquals(self::DATETIME, (string) $dt);
        $this->assertEquals($native->getTimezone()->getName(), $dt->getTimezone()->getName());
    }

    public function testCanInstantiateFromUnits(): void
    {
        $dt = $this->datetimeClass()::fromUnits(2020, 11, 10, 9, 30, 5);

        $this->assertEquals('2020-11-10 09:30:05', (string) $dt);
    }

    public function testFromUnitsWithoutTimezoneUsesUtcOffset(): void
    {
        $dt = $this->datetimeClass()::fromUnits(2020, 11, 10);

        $this->assertEquals('+00:00', $dt->getTimezone()->getName());
        $this->assertEquals('2020-11-10 00:00:00.000000', $dt->format('Y-m-d H:i:s.u'));
    }

    public function testFromUnitsUsesTheSuppliedTimezone(): void
    {
        $dt = $this->datetimeClass()::fromUnits(2020, 11, 10, 9, 30, 0, new DateTimeZone('Europe/Lisbon'));

        $this->assertEquals('Europe/Lisbon', $dt->getTimezone()->getName());
        $this->assertEquals('2020-11-10 09:30:00', (string) $dt);
    }

    /**
     * @return array<string, array{int, int, int, int, int, int}>
     */
    public static function invalidUnitProvider(): array
    {
        return [
            'date that does not exist' => [2021, 2, 30, 0, 0, 0],
            'month above the range'    => [2021, 13, 1, 0, 0, 0],
            'month below the range'    => [2021, 0, 1, 0, 0, 0],
            'day below the range'      => [2021, 2, 0, 0, 0, 0],
            'hour above the range'     => [2021, 2, 1, 24, 0, 0],
            'hour below the range'     => [2021, 2, 1, -1, 0, 0],
            'minute above the range'   => [2021, 2, 1, 0, 60, 0],
            'minute below the range'   => [2021, 2, 1, 0, -1, 0],
            'second above the range'   => [2021, 2, 1, 0, 0, 60],
            'second below the range'   => [2021, 2, 1, 0, 0, -1],
        ];
    }

    /**
     * @dataProvider invalidUnitProvider
     */
    public function testFromUnitsRejectsAUnitThatIsOutOfRange(
        int $years,
        int $months,
        int $days,
        int $hours,
        int $minutes,
        int $seconds,
    ): void {
        $this->expectException(InvalidDatetimeException::class);

        $this->datetimeClass()::fromUnits($years, $months, $days, $hours, $minutes, $seconds);
    }

    public function testCanInstantiateFromNativeMutable(): void
    {
        $native = new NativeDateTime(self::DATETIME);

        $dt = $this->datetimeClass()::fromNative($native);
        $native->modify('+1 day');

        $this->assertInstanceOf($this->datetimeClass(), $dt);
        $this->assertEquals(self::DATETIME, (string) $dt);
    }

    public function testCanInstantiateFromNativeImmutable(): void
    {
        $dt = $this->datetimeClass()::fromNative(new NativeDateTimeImmutable(self::DATETIME));

        $this->assertInstanceOf($this->datetimeClass(), $dt);
        $this->assertEquals(self::DATETIME, (string) $dt);
    }

    public function testToNativeReturnsACopy(): void
    {
        $dt = $this->create();

        $first = $dt->toNative();
        $second = $dt->toNative();

        $this->assertSame(NativeDateTimeImmutable::class, get_class($first));
        $this->assertNotSame($first, $second);
        $this->assertEquals(self::DATETIME, $first->format('Y-m-d H:i:s'));
    }

    public function testFormatAndTimestampMatchTheNativeValue(): void
    {
        $native = new NativeDateTimeImmutable(self::DATETIME);
        $dt = $this->create();

        $this->assertEquals($native->format('d/m/Y H:i'), $dt->format('d/m/Y H:i'));
        $this->assertEquals($native->getTimestamp(), $dt->getTimestamp());
    }

    public function testKeepsTheFormatConstants(): void
    {
        $this->assertEquals(NativeDateTimeImmutable::ATOM, $this->datetimeClass()::ATOM);
        $this->assertEquals(NativeDateTimeImmutable::W3C, $this->datetimeClass()::W3C);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function formatProvider(): array
    {
        return [
            'ATOM'             => ['toATOM', NativeDateTimeImmutable::ATOM],
            'COOKIE'           => ['toCookie', NativeDateTimeImmutable::COOKIE],
            'ISO8601'          => ['toISO8601', NativeDateTimeImmutable::ISO8601],
            'RFC822'           => ['toRFC822', NativeDateTimeImmutable::RFC822],
            'RFC850'           => ['toRFC850', NativeDateTimeImmutable::RFC850],
            'RFC1036'          => ['toRFC1036', NativeDateTimeImmutable::RFC1036],
            'RFC1123'          => ['toRFC1123', NativeDateTimeImmutable::RFC1123],
            'RFC2822'          => ['toRFC2822', NativeDateTimeImmutable::RFC2822],
            'RFC3339'          => ['toRFC3339', NativeDateTimeImmutable::RFC3339],
            'RFC3339_EXTENDED' => ['toRFC3339Extended', NativeDateTimeImmutable::RFC3339_EXTENDED],
            'RSS'              => ['toRSS', NativeDateTimeImmutable::RSS],
            'W3C'              => ['toW3C', NativeDateTimeImmutable::W3C],
            'Datetime string'  => ['toDatetimeString', 'Y-m-d H:i:s'],
            'Date string'      => ['toDateString', 'Y-m-d'],
            'Time string'      => ['toTimeString', 'H:i:s'],
        ];
    }

    /**
     * @dataProvider formatProvider
     */
    public function testCanOutputInFormat(string $method, string $format): void
    {
        $result = $this->create()->{$method}();

        $this->assertInstanceOf(Str::class, $result);
        $this->assertEquals((new NativeDateTimeImmutable(self::DATETIME))->format($format), (string) $result);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function rfc7231Provider(): array
    {
        return [
            'offset ahead of GMT'               => ['+02:00', 'Thu, 06 May 2021 21:30:00 GMT'],
            'zone behind GMT, on the next day'  => ['America/New_York', 'Fri, 07 May 2021 03:30:00 GMT'],
            'UTC'                               => ['UTC', 'Thu, 06 May 2021 23:30:00 GMT'],
        ];
    }

    /**
     * @dataProvider rfc7231Provider
     */
    public function testRfc7231OutputIsInGmtAndKeepsTheInstance(string $timezone, string $expected): void
    {
        $dt = $this->create('2021-05-06 23:30:00', new NativeDateTimeZone($timezone));

        $result = $dt->toRFC7231();

        $this->assertInstanceOf(Str::class, $result);
        $this->assertEquals($expected, (string) $result);
        $this->assertEquals('2021-05-06 23:30:00.000000 ' . $timezone, $dt->format(self::FULL_FORMAT));
    }

    public function testRfc7231OutputCausesNoDeprecation(): void
    {
        $dt = $this->create();
        $deprecations = [];
        // PHPUnit does not convert a deprecation to an exception in this project.
        set_error_handler(
            static function (int $level, string $message) use (&$deprecations): bool {
                $deprecations[] = $message;

                return true;
            },
            E_DEPRECATED,
        );

        try {
            $this->assertStringEndsWith(' GMT', (string) $dt->toRFC7231());
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $deprecations);
    }

    public function testCanOutputInSuppliedFormat(): void
    {
        $this->assertEquals('06/05/2021', (string) $this->create()->toFormat(Str::create('d/m/Y')));
    }

    public function testCanOutputLocalizedDateTimeForEnglishLocale(): void
    {
        $formatted = (string) $this->create()
            ->toLocalizedDateTime(Str::create('long'), Str::create('short'), Str::create('en_GB'));

        $this->assertEquals('6 May 2021 at 10:11', $formatted);
    }

    public function testCanOutputLocalizedDateTimeForPortugueseLocale(): void
    {
        $formatted = (string) $this->create()
            ->toLocalizedDateTime(Str::create('long'), Str::create('short'), Str::create('pt_PT'));

        $this->assertEquals('6 de maio de 2021 às 10:11', $formatted);
    }

    public function testLocalizedDateTimeUsesTheTimezoneOfTheInstance(): void
    {
        $formatted = (string) $this->create(self::DATETIME, new NativeDateTimeZone('Asia/Tokyo'))
            ->toLocalizedDateTime(Str::create('none'), Str::create('short'), Str::create('en_GB'));

        $this->assertEquals('10:11', $formatted);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function localizedTimezoneProvider(): array
    {
        return [
            'region'                                => ['Europe/Lisbon'],
            'UTC'                                   => ['UTC'],
            'offset'                                => ['+05:30'],
            'Z, unknown to ICU'                     => ['Z'],
            'EDT, unknown to ICU'                   => ['EDT'],
            'BST, which ICU reads as Bangladesh'    => ['BST'],
            'CET, which ICU reads with summer time' => ['CET'],
            'PST, which ICU reads with summer time' => ['PST'],
        ];
    }

    /**
     * @dataProvider localizedTimezoneProvider
     */
    public function testLocalizedDateTimeKeepsTheLocalTimeOfEachTimezone(string $timezone): void
    {
        $dt = $this->create('2021-07-01 10:00:00', new NativeDateTimeZone($timezone));

        $formatted = (string) $dt->toLocalizedDateTime(Str::create('long'), Str::create('short'), Str::create('en_GB'));

        $this->assertEquals('1 July 2021 at 10:00', $formatted);
        $this->assertEquals('2021-07-01 10:00:00.000000 ' . $timezone, $dt->format(self::FULL_FORMAT));
    }

    public function testCanOutputLocalizedDateOnly(): void
    {
        $formatted = (string) $this->create()
            ->toLocalizedDateTime(Str::create('long'), Str::create('none'), Str::create('pt_PT'));

        $this->assertEquals('6 de maio de 2021', $formatted);
    }

    public function testLocalizedDateTimeStyleIsCaseInsensitive(): void
    {
        $dt = $this->create();

        $lower = $dt->toLocalizedDateTime(Str::create('medium'), Str::create('short'), Str::create('en_GB'));
        $upper = $dt->toLocalizedDateTime(Str::create('MEDIUM'), Str::create('SHORT'), Str::create('en_GB'));

        $this->assertEquals((string) $lower, (string) $upper);
    }

    public function testLocalizedDateTimeRejectsInvalidStyle(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->create()->toLocalizedDateTime(Str::create('huge'), Str::create('short'), Str::create('en_GB'));
    }

    public function testCanReadCalendarUnits(): void
    {
        // 2021-05-06 is a Thursday, in ISO week 18.
        $dt = $this->create('2021-05-06 10:11:12.654321');

        $this->assertEquals(654321, $dt->getMicrosecond());
        $this->assertEquals(4, $dt->getDayOfWeek());
        $this->assertEquals(126, $dt->getDayOfYear());
        $this->assertEquals(18, $dt->getWeekOfYear());
        $this->assertEquals(2, $dt->getQuarter());
        $this->assertFalse($dt->isWeekend());
    }

    public function testDayOfYearStartsAtOne(): void
    {
        $this->assertEquals(1, $this->create('2021-01-01')->getDayOfYear());
        $this->assertEquals(365, $this->create('2021-12-31')->getDayOfYear());
    }

    public function testWeekOfYearFollowsIso8601(): void
    {
        // 2021-01-01 is a Friday, so it belongs to the last ISO week of 2020.
        $this->assertEquals(53, $this->create('2021-01-01')->getWeekOfYear());
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function quarterProvider(): array
    {
        return [
            'January'   => ['2021-01-15', 1],
            'March'     => ['2021-03-31', 1],
            'April'     => ['2021-04-01', 2],
            'September' => ['2021-09-30', 3],
            'October'   => ['2021-10-01', 4],
            'December'  => ['2021-12-31', 4],
        ];
    }

    /**
     * @dataProvider quarterProvider
     */
    public function testCanReadQuarter(string $date, int $quarter): void
    {
        $this->assertEquals($quarter, $this->create($date)->getQuarter());
    }

    public function testCanDetectWeekend(): void
    {
        $this->assertEquals(6, $this->create('2021-05-08')->getDayOfWeek());
        $this->assertTrue($this->create('2021-05-08')->isWeekend());
        $this->assertEquals(7, $this->create('2021-05-09')->getDayOfWeek());
        $this->assertTrue($this->create('2021-05-09')->isWeekend());
        $this->assertEquals(1, $this->create('2021-05-10')->getDayOfWeek());
        $this->assertFalse($this->create('2021-05-10')->isWeekend());
    }

    public function testIsTodayReadsTheClock(): void
    {
        $this->freezeClock('2021-05-06 23:00:00');

        $this->assertTrue($this->create('2021-05-06 00:00:00')->isToday());
        $this->assertFalse($this->create('2021-05-07 00:00:00')->isToday());
    }

    public function testIsTodayUsesTheTimezoneOfTheInstance(): void
    {
        // It is already 7 May in Tokyo.
        $this->freezeClock('2021-05-06 23:00:00', new NativeDateTimeZone('UTC'));
        $tokyo = new NativeDateTimeZone('Asia/Tokyo');

        $this->assertTrue($this->create('2021-05-07 00:00:00', $tokyo)->isToday());
        $this->assertFalse($this->create('2021-05-06 23:00:00', $tokyo)->isToday());
    }

    public function testIsPastAndIsFutureReadTheClock(): void
    {
        $this->freezeClock(self::DATETIME);

        $this->assertTrue($this->create('2021-05-06 10:11:11')->isPast());
        $this->assertFalse($this->create('2021-05-06 10:11:11')->isFuture());
        $this->assertTrue($this->create('2021-05-06 10:11:13')->isFuture());
        $this->assertFalse($this->create('2021-05-06 10:11:13')->isPast());
        $this->assertFalse($this->create()->isPast());
        $this->assertFalse($this->create()->isFuture());
    }

    public function testComparesTheInstant(): void
    {
        $earlier = $this->create('2021-05-06 10:11:12.000001');
        $later = $this->create('2021-05-06 10:11:12.000002');

        $this->assertEquals(-1, $earlier->compare($later));
        $this->assertEquals(1, $later->compare($earlier));
        $this->assertEquals(0, $earlier->compare($this->create('2021-05-06 10:11:12.000001')));
        $this->assertTrue($earlier->isBefore($later));
        $this->assertFalse($later->isBefore($earlier));
        $this->assertTrue($later->isAfter($earlier));
        $this->assertFalse($earlier->isAfter($later));
        $this->assertFalse($earlier->equals($later));
    }

    public function testComparisonMethodsAcceptNativeObjects(): void
    {
        $dt = $this->create();

        foreach ([NativeDateTime::class, NativeDateTimeImmutable::class] as $native) {
            $before = new $native('2021-05-06 10:11:11');
            $same = new $native(self::DATETIME);
            $after = new $native('2021-05-06 10:11:13');

            $this->assertEquals(0, $dt->compare($same));
            $this->assertTrue($dt->equals($same));
            $this->assertFalse($dt->equals($after));
            $this->assertTrue($dt->isBefore($after));
            $this->assertTrue($dt->isAfter($before));
            $this->assertTrue($dt->isBetween($before, $after));
            $this->assertFalse($dt->isBetween($same, $after, false));
        }
    }

    public function testEqualsIgnoresTheTimezone(): void
    {
        $utc = $this->create('2021-05-06 10:00:00', new DateTimeZone('UTC'));
        $lisbon = $this->create('2021-05-06 11:00:00', new DateTimeZone('Europe/Lisbon'));

        $this->assertTrue($utc->equals($lisbon));
    }

    public function testIsBetween(): void
    {
        $start = $this->create('2021-05-01');
        $end = $this->create('2021-05-31');

        $this->assertTrue($this->create('2021-05-15')->isBetween($start, $end));
        $this->assertTrue($this->create('2021-05-01')->isBetween($start, $end));
        $this->assertTrue($this->create('2021-05-31')->isBetween($start, $end));
        $this->assertFalse($this->create('2021-05-01')->isBetween($start, $end, false));
        $this->assertFalse($this->create('2021-05-31')->isBetween($start, $end, false));
        $this->assertTrue($this->create('2021-05-15')->isBetween($start, $end, false));
        $this->assertFalse($this->create('2021-06-01')->isBetween($start, $end));
    }

    public function testDiffGivesTheNativeInterval(): void
    {
        $diff = $this->create('2021-05-06 10:00:00')->diff($this->create('2022-07-09 12:30:15'));
        $expected = $this->createNative('2021-05-06 10:00:00')->diff($this->createNative('2022-07-09 12:30:15'));

        $this->assertSame(DateInterval::class, get_class($diff));
        $this->assertSame(429, $diff->days);
        $this->assertEquals('+ 1-2-3 2:30:15.0 days=429', $diff->format(self::INTERVAL_FORMAT));
        $this->assertEquals($expected->format(self::INTERVAL_FORMAT), $diff->format(self::INTERVAL_FORMAT));
    }

    public function testDiffIsInvertedWhenTheOtherInstanceIsBefore(): void
    {
        $diff = $this->create('2021-05-06')->diff($this->create('2021-05-01'));

        $this->assertEquals(1, $diff->invert);
        $this->assertEquals(5, $diff->d);
        $this->assertSame(5, $diff->days);
    }

    public function testGetTimezoneReturnsANativeTimezone(): void
    {
        $timezone = $this->create(self::DATETIME, new DateTimeZone('Europe/Lisbon'))->getTimezone();

        $this->assertSame(NativeDateTimeZone::class, get_class($timezone));
        $this->assertEquals('Europe/Lisbon', $timezone->getName());
    }

    public function testWithTimezoneKeepsTheInstant(): void
    {
        $utc = $this->create('2021-05-06 10:00:00', new DateTimeZone('UTC'));
        $timestamp = $utc->getTimestamp();

        $tokyo = $utc->withTimezone(new NativeDateTimeZone('Asia/Tokyo'));

        $this->assertEquals('Asia/Tokyo', $tokyo->getTimezone()->getName());
        $this->assertEquals('2021-05-06 19:00:00', (string) $tokyo);
        $this->assertEquals($timestamp, $tokyo->getTimestamp());
    }

    public function testCanAddAndSubtractAnInterval(): void
    {
        $this->assertEquals('2022-05-06 10:11:12', (string) $this->create()->add(DateIntervalFactory::fromYears(1)));
        $this->assertEquals('2020-05-06 10:11:12', (string) $this->create()->sub(DateIntervalFactory::fromYears(1)));
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function unitProvider(): array
    {
        return [
            'add seconds'          => ['addSeconds', 50, '2021-05-06 10:12:02'],
            'add minutes'          => ['addMinutes', 50, '2021-05-06 11:01:12'],
            'add hours'            => ['addHours', 14, '2021-05-07 00:11:12'],
            'add days'             => ['addDays', 26, '2021-06-01 10:11:12'],
            'add months'           => ['addMonths', 8, '2022-01-06 10:11:12'],
            'add years'            => ['addYears', 3, '2024-05-06 10:11:12'],
            'add negative seconds' => ['addSeconds', -13, '2021-05-06 10:10:59'],
            'add negative minutes' => ['addMinutes', -12, '2021-05-06 09:59:12'],
            'add negative hours'   => ['addHours', -11, '2021-05-05 23:11:12'],
            'add negative days'    => ['addDays', -6, '2021-04-30 10:11:12'],
            'add negative months'  => ['addMonths', -5, '2020-12-06 10:11:12'],
            'add negative years'   => ['addYears', -3, '2018-05-06 10:11:12'],
            'sub seconds'          => ['subSeconds', 13, '2021-05-06 10:10:59'],
            'sub minutes'          => ['subMinutes', 12, '2021-05-06 09:59:12'],
            'sub hours'            => ['subHours', 11, '2021-05-05 23:11:12'],
            'sub days'             => ['subDays', 6, '2021-04-30 10:11:12'],
            'sub months'           => ['subMonths', 5, '2020-12-06 10:11:12'],
            'sub years'            => ['subYears', 3, '2018-05-06 10:11:12'],
            'sub negative seconds' => ['subSeconds', -50, '2021-05-06 10:12:02'],
            'sub negative minutes' => ['subMinutes', -50, '2021-05-06 11:01:12'],
            'sub negative hours'   => ['subHours', -14, '2021-05-07 00:11:12'],
            'sub negative days'    => ['subDays', -26, '2021-06-01 10:11:12'],
            'sub negative months'  => ['subMonths', -8, '2022-01-06 10:11:12'],
            'sub negative years'   => ['subYears', -3, '2024-05-06 10:11:12'],
        ];
    }

    /**
     * @dataProvider unitProvider
     */
    public function testCanAddAndSubtractUnits(string $method, int $value, string $expected): void
    {
        $result = $this->create()->{$method}($value);

        $this->assertInstanceOf($this->datetimeClass(), $result);
        $this->assertEquals($expected, (string) $result);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function boundaryProvider(): array
    {
        return [
            'start of day'   => ['startOfDay', '2024-02-15 00:00:00.000000'],
            'end of day'     => ['endOfDay', '2024-02-15 23:59:59.999999'],
            'start of month' => ['startOfMonth', '2024-02-01 00:00:00.000000'],
            'end of month'   => ['endOfMonth', '2024-02-29 23:59:59.999999'],
            'start of year'  => ['startOfYear', '2024-01-01 00:00:00.000000'],
            'end of year'    => ['endOfYear', '2024-12-31 23:59:59.999999'],
        ];
    }

    /**
     * @dataProvider boundaryProvider
     */
    public function testCanMoveToBoundaries(string $method, string $expected): void
    {
        $result = $this->create('2024-02-15 10:11:12.123456')->{$method}();

        $this->assertInstanceOf($this->datetimeClass(), $result);
        $this->assertEquals($expected, $result->format('Y-m-d H:i:s.u'));
    }

    /**
     * @return list<string>
     */
    private function datesOfPeriod(NativeDateTimeInterface $start, NativeDateTimeInterface $end): array
    {
        $dates = [];

        foreach (new DatePeriod($start, new DateInterval('P1D'), $end) as $date) {
            $dates[] = $date->format('Y-m-d');
        }

        return $dates;
    }
}
