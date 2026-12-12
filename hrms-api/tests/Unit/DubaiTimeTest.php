<?php

namespace Tests\Unit;

use App\Support\DubaiTime;
use PHPUnit\Framework\TestCase;

class DubaiTimeTest extends TestCase
{
    public function test_utc_timestamp_converts_accurately_across_dubai_midnight(): void
    {
        $dubai = DubaiTime::toDubai('2026-12-12 20:30:00');

        $this->assertSame('Asia/Dubai', $dubai->timezoneName);
        $this->assertSame('2026-12-13', $dubai->toDateString());
        $this->assertSame('00:30:00', $dubai->toTimeString());
    }

    public function test_dubai_timestamp_converts_back_to_utc(): void
    {
        $utc = DubaiTime::toUtc('2026-12-13 00:30:00');

        $this->assertSame('UTC', $utc->timezoneName);
        $this->assertSame('2026-12-12 20:30:00', $utc->format('Y-m-d H:i:s'));
    }
}
