<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class ScheduleTest extends TestCase
{
    protected function setUp(): void
    {
        wpp_reset();
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }

    public function test_every_day_works_by_default(): void
    {
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], Core_Schedule::get_working_days());
        $this->assertTrue(Core_Schedule::is_working_day($this->at('2026-12-27'))); // Sunday
    }

    public function test_invalid_or_empty_working_days_fall_back_to_every_day(): void
    {
        wpp_set_option('wpp_working_days', ['0', '9', 'x']);
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], Core_Schedule::get_working_days());
    }

    public function test_parse_holidays_keeps_valid_dates_only(): void
    {
        $this->assertSame(
            ['2026-12-31', '12-25', '01-01'],
            Core_Schedule::parse_holidays("2026-12-31\n12-25\r\n2026-02-30\n13-01\nnope\n01-01, 12-25")
        );
    }

    public function test_weekends_and_holidays_are_skipped(): void
    {
        wpp_set_option('wpp_working_days', ['1', '2', '3', '4', '5']);
        wpp_set_option('wpp_holidays', "12-28\n2026-12-29");

        $this->assertFalse(Core_Schedule::is_working_day($this->at('2026-12-26'))); // Saturday
        $this->assertFalse(Core_Schedule::is_working_day($this->at('2026-12-28'))); // yearly holiday
        // Friday 25th → Mon 28th (holiday) → Tue 29th (holiday) → Wed 30th.
        $this->assertSame('2026-12-30', Core_Schedule::next_working_day($this->at('2026-12-25 15:00'))->format('Y-m-d'));
    }

    public function test_dispatch_date_respects_the_cutoff(): void
    {
        wpp_set_option('wpp_cutoff_time', '14:00');

        $this->assertSame('2026-12-23', Core_Schedule::get_dispatch_date($this->at('2026-12-23 13:59'))->format('Y-m-d'));
        $this->assertSame('2026-12-24', Core_Schedule::get_dispatch_date($this->at('2026-12-23 14:00'))->format('Y-m-d'));
    }

    public function test_dispatch_date_on_a_day_off_is_the_next_working_day(): void
    {
        wpp_set_option('wpp_working_days', ['1', '2', '3', '4', '5']);

        $this->assertSame('2026-12-28', Core_Schedule::get_dispatch_date($this->at('2026-12-26 09:00'))->format('Y-m-d'));
    }

    public function test_format_day(): void
    {
        $now = $this->at('2026-12-23 10:00');

        $this->assertSame('today', Core_Schedule::format_day($this->at('2026-12-23'), $now));
        $this->assertSame('tomorrow', Core_Schedule::format_day($this->at('2026-12-24'), $now));
        $this->assertSame('Monday, 28 December', Core_Schedule::format_day($this->at('2026-12-28'), $now));
    }

    public function test_dispatch_message_only_when_enabled(): void
    {
        $now = $this->at('2026-12-23 10:00');
        $this->assertSame('', Core_Schedule::get_dispatch_message($now));

        wpp_set_option('wpp_dispatch_date_enabled', '1');
        $this->assertSame('Estimated dispatch with priority: today', Core_Schedule::get_dispatch_message($now));
    }

    public function test_cutoff_notice_after_cutoff_before_a_weekend(): void
    {
        wpp_set_option('wpp_cutoff_time', '14:00');
        wpp_set_option('wpp_working_days', ['1', '2', '3', '4', '5']);

        $info = Frontend_Checkout::get_cutoff_info($this->at('2026-12-25 15:00')); // Friday after cutoff

        $this->assertSame('Priority orders placed now ship on Monday, 28 December', $info['message']);
        $this->assertSame(0, $info['remaining_seconds']);
    }

    public function test_cutoff_notice_on_a_day_off_before_the_cutoff_time(): void
    {
        wpp_set_option('wpp_cutoff_time', '14:00');
        wpp_set_option('wpp_working_days', ['1', '2', '3', '4', '5']);

        // Sunday morning: no countdown, Monday is tomorrow.
        $info = Frontend_Checkout::get_cutoff_info($this->at('2026-12-27 09:00'));

        $this->assertSame('Priority orders placed now ship tomorrow', $info['message']);
        $this->assertSame(0, $info['cutoff_ts']);
    }

    public function test_cutoff_notice_on_a_working_day_is_unchanged(): void
    {
        wpp_set_option('wpp_cutoff_time', '14:00');
        wpp_set_option('wpp_working_days', ['1', '2', '3', '4', '5']);

        $this->assertSame(
            'Same-day priority cutoff has passed — next-day priority available',
            Frontend_Checkout::get_cutoff_info($this->at('2026-12-23 15:00'))['message']
        );
        $this->assertGreaterThan(0, Frontend_Checkout::get_cutoff_info($this->at('2026-12-23 10:00'))['remaining_seconds']);
    }

    public function test_stamp_order_and_label(): void
    {
        $order = new WC_Order();
        Core_Schedule::stamp_order($order, $this->at('2026-12-23 10:00'));

        $this->assertSame('2026-12-23', $order->get_meta(Core_Schedule::DISPATCH_META));
    }
}
