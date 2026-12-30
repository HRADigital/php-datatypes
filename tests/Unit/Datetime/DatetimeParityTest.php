<?php

declare(strict_types=1);

namespace HraDigital\Tests\Datatypes\Unit\Datetime;

use HraDigital\Datatypes\Datetime\DateIntervalFactory;
use HraDigital\Datatypes\Datetime\DateTime;
use HraDigital\Datatypes\Datetime\DateTimeImmutable;
use HraDigital\Tests\Datatypes\AbstractBaseTestCase;
use function json_encode;

/**
 * Parity between DateTime and DateTimeImmutable.
 *
 * Acceptance criteria:
 * - The same input gives the same output in the two classes
 * - Two instances of the same instant are equal across the classes
 * - A changing method changes the mutable instance, and does not change the immutable instance
 *
 * @package   HraDigital\Datatypes
 * @copyright HraDigital\Datatypes
 * @license   MPL-2.0
 */
class DatetimeParityTest extends AbstractBaseTestCase
{
    const DATETIME = '2024-02-15 10:11:12.123456';

    /**
     * @return array<string, array{callable(DateTime|DateTimeImmutable): mixed}>
     */
    public static function operationProvider(): array
    {
        return [
            'string'        => [static fn (DateTime|DateTimeImmutable $dt): string => (string) $dt],
            'json'          => [static fn (DateTime|DateTimeImmutable $dt): string|false => json_encode($dt)],
            'ATOM'          => [static fn (DateTime|DateTimeImmutable $dt): string => (string) $dt->toATOM()],
            'RFC3339 ext'   => [
                static fn (DateTime|DateTimeImmutable $dt): string => (string) $dt->toRFC3339Extended(),
            ],
            'timestamp'     => [static fn (DateTime|DateTimeImmutable $dt): int => $dt->getTimestamp()],
            'microsecond'   => [static fn (DateTime|DateTimeImmutable $dt): int => $dt->getMicrosecond()],
            'day of week'   => [static fn (DateTime|DateTimeImmutable $dt): int => $dt->getDayOfWeek()],
            'quarter'       => [static fn (DateTime|DateTimeImmutable $dt): int => $dt->getQuarter()],
            'add days'      => [static fn (DateTime|DateTimeImmutable $dt): string => (string) $dt->addDays(20)],
            'sub months'    => [static fn (DateTime|DateTimeImmutable $dt): string => (string) $dt->subMonths(3)],
            'add interval'  => [
                static fn (DateTime|DateTimeImmutable $dt): string => (string) $dt->add(
                    DateIntervalFactory::fromHours(30),
                ),
            ],
            'end of month'  => [
                static fn (DateTime|DateTimeImmutable $dt): string => $dt->endOfMonth()->format('Y-m-d H:i:s.u'),
            ],
            'start of year' => [
                static fn (DateTime|DateTimeImmutable $dt): string => $dt->startOfYear()->format('Y-m-d H:i:s.u'),
            ],
            'diff'          => [
                static fn (DateTime|DateTimeImmutable $dt): string => $dt->diff(DateTime::fromString('2025-01-01'))
                    ->format('%R %y-%m-%d %h:%i:%s.%f days=%a'),
            ],
        ];
    }

    /**
     * @dataProvider operationProvider
     *
     * @param callable(DateTime|DateTimeImmutable): mixed $operation
     */
    public function testSameInputGivesSameOutput(callable $operation): void
    {
        $this->assertEquals(
            $operation(DateTimeImmutable::fromString(self::DATETIME)),
            $operation(DateTime::fromString(self::DATETIME))
        );
    }

    public function testInstancesOfTheSameInstantAreEqualAcrossClasses(): void
    {
        $mutable = DateTime::fromString(self::DATETIME);
        $immutable = DateTimeImmutable::fromString(self::DATETIME);

        $this->assertTrue($mutable->equals($immutable));
        $this->assertTrue($immutable->equals($mutable));
        $this->assertEquals(0, $mutable->compare($immutable));
    }

    public function testChangingMethodChangesTheMutableAndLeavesTheImmutableUntouched(): void
    {
        $mutable = DateTime::fromString(self::DATETIME);
        $immutable = DateTimeImmutable::fromString(self::DATETIME);

        $mutable->addDays(1);
        $immutable->addDays(1);

        $this->assertEquals('2024-02-16 10:11:12', (string) $mutable);
        $this->assertEquals('2024-02-15 10:11:12', (string) $immutable);
    }
}
