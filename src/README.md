# PHP Datatypes

PHP Datatypes is an Utility package, meant to provide base/system-wide record and field centralized processing.

When developing bigger projects, you might find yourself validating **fields**, **records** and/or **collections**
of **fields/records** in more than one place.

This packages is meant to supply base classes for most commonly used types of fields, and base functionality that
can facilitate the creation of strongly typed records.

For more information about each type of available object, please read dedicated information:

- [Attributes](Attributes/)
- [Collections](Collections/)
- [Datetime](Datetime/)
- [Exceptions](Exceptions/)
- [Fiscal](Fiscal/)
- [Scalar](Scalar/)
- [Traits](Traits/)
- [ValueObjects](ValueObjects/)
- [Web](Web/)

## Datetime

The package gives two competing date and time classes, with the same method set:

| Class | A changing method (`addDays()`, `startOfMonth()`, `withTimezone()`, ...) |
|---|---|
| `DateTimeImmutable` | returns a NEW instance, and leaves this one untouched |
| `DateTime` | changes THIS instance, and returns it |

`DateTimeImmutable` extends the native `\DateTimeImmutable`, and `DateTime` extends the native
`\DateTime`. The two classes share no code. Accept the native `\DateTimeInterface` when a caller can
hand in either class. `equals()`, `compare()`, `isBefore()`, `isAfter()` and `isBetween()` accept any
`\DateTimeInterface`, and compare the instant only, so a `DateTime` and a `DateTimeImmutable` of the
same instant are equal.

Convert between the two with `DateTime::toImmutable()` and `DateTimeImmutable::toMutable()`.

### The native `\DateTimeInterface`

Both classes are a `\DateTimeInterface`, so an instance goes straight into an API that needs
the native type (Doctrine, `IntlDateFormatter`, a framework):

```php
$entity->setCreatedAt($datetime);                        // it IS a \DateTimeInterface
$native = $datetime->toNative();                         // a plain \DateTimeImmutable copy
$datetime = DateTimeImmutable::fromNative($nativeValue); // accepts \DateTime and \DateTimeImmutable
```

`getTimezone()` and `diff()` are the inherited methods, so they return the native `\DateTimeZone` and
`\DateInterval`.

### Intervals

`DateIntervalFactory` builds native `\DateInterval` instances. A negative value gives an inverted one:

```php
$datetime->add(DateIntervalFactory::fromHours(30));
$datetime->add(DateIntervalFactory::fromDays(-4));
```

### Clock

`now()`, `today()`, `tomorrow()`, `yesterday()`, `isToday()`, `isPast()` and `isFuture()` read the
PSR-20 clock held by `Clock`. It defaults to `SystemClock`. A test freezes the time with:

```php
Clock::set(new FrozenClock(new \DateTimeImmutable('2024-01-01 10:00:00')));
// ...
Clock::reset(); // in tearDown()
```

The clock is set statically, because Entity Traits (eg. `HasUpdatableUpdatedAtTrait`) call `now()`
where a caller cannot pass a clock in.

### Invalid values

`fromString()`, `fromFormat()` and `fromUnits()` throw
`Exceptions\Datatypes\InvalidDatetimeException` for a value that is not a valid date and time, eg.
`"2021-02-30"`.

`fromFormat()` takes a unit that is not in the format from `1970-01-01 00:00:00`, not from the system time.

The constructor and the inherited methods (`createFromFormat()`, `setDate()`, `modify()`, ...) keep the
native behaviour: they move such a date to 2 March, and read the system time, not `Clock`.

### Migration from `Datetime`

| Before | After |
|---|---|
| `Datetime` | `DateTimeImmutable` |
| `new Datetime($string)` | `DateTimeImmutable::fromString($string)` |
| `Datetime::createFromMutable($native)` | `DateTimeImmutable::fromNative($native)` |
| `fromUnits()` without timezone: default timezone | `fromUnits()` without timezone: `+00:00` |
| an invalid string throws `\Exception` | an invalid string throws `InvalidDatetimeException` |

### Migration from the wrapper classes

| Before | After |
|---|---|
| `DateInterval::fromDays(1)` | `DateIntervalFactory::fromDays(1)`, a native `\DateInterval` |
| `$interval->isNegative()`, `$interval->getDays()` | `$interval->invert`, `$interval->d` (without the sign) |
| `$interval->equals()`, `toDuration()`, `toFormat()`, `toDatetimeString()`, `(string) $interval` | removed, use the native `format()` |
| package `DateTimeInterface`, `DatetimeContract` | native `\DateTimeInterface` |
| `$datetime->getTimezone()` gives a package `DateTimeZone` | gives a native `\DateTimeZone` |
| `json_encode($datetime)` gives `"2026-01-31 10:11:12"` | gives the native object, with `date`, `timezone_type` and `timezone` |
| `$datetime->jsonSerialize()` | `(string) $datetime` |
| `toRFC7231()` writes the local time with `GMT` | converts the time to GMT |
| a serialized date object in a cache, queue or session | cannot be unserialized, clear it before the upgrade |

A date that is a direct field of a Value Object is still a `"2026-01-31 10:11:12"` string in its JSON. A
date inside an array gets the native JSON format.

## Getting started

If you want to get started with this package, please read
[Abstract Value Object's documentation](https://github.com/HRADigital/php-datatypes/blob/master/src/ValueObjects).
