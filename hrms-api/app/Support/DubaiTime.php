<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

final class DubaiTime
{
    public static function timezone(): string
    {
        if (function_exists('app') && app()->bound('config')) {
            return (string) config('hrms.timezone', 'Asia/Dubai');
        }

        return 'Asia/Dubai';
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }

    public static function todayDate(): string
    {
        return self::now()->toDateString();
    }

    public static function toDubai(DateTimeInterface|string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, 'UTC')->setTimezone(self::timezone());
    }

    public static function toUtc(DateTimeInterface|string $dubaiValue): CarbonImmutable
    {
        return CarbonImmutable::parse($dubaiValue, self::timezone())->setTimezone('UTC');
    }
}
