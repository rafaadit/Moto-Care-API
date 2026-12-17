<?php
namespace Tests\Unit;
use App\Enums\BookingStatus;
use App\Services\Money;
use PHPUnit\Framework\TestCase;
class BookingStatusTest extends TestCase
{
    public function test_transitions_and_money(): void
    {
        $this->assertTrue(BookingStatus::Pending->allows(BookingStatus::Confirmed));
        $this->assertFalse(BookingStatus::Pending->allows(BookingStatus::Completed));
        $this->assertFalse(BookingStatus::Completed->allows(BookingStatus::Cancelled));
        $this->assertSame('75000.25',Money::format(Money::cents('75000.25')));
    }
}
