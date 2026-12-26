<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class SlaTest extends TestCase
{
    private const NOW = 1_800_000_000;

    protected function setUp(): void
    {
        wpp_reset();
    }

    private function order(string $status, int $hoursAgo, bool $priority = true): WC_Order
    {
        $order = new WC_Order();
        $order->set_status($status);
        $order->set_date_created((new DateTimeImmutable('@' . self::NOW))->modify("-{$hoursAgo} hours"));
        if ($priority) {
            $order->set_meta('_priority_processing', 'yes');
        }
        return $order;
    }

    public function test_only_open_priority_orders_are_waiting(): void
    {
        $this->assertSame(5 * 3600, Core_Sla::get_waiting_seconds($this->order('processing', 5), self::NOW));
        $this->assertNull(Core_Sla::get_waiting_seconds($this->order('completed', 5), self::NOW));
        $this->assertNull(Core_Sla::get_waiting_seconds($this->order('processing', 5, false), self::NOW));
    }

    public function test_overdue_needs_a_goal(): void
    {
        $order = $this->order('on-hold', 30);
        $this->assertFalse(Core_Sla::is_overdue($order, self::NOW));

        wpp_set_option('wpp_sla_hours', '24');
        $this->assertTrue(Core_Sla::is_overdue($order, self::NOW));
        $this->assertFalse(Core_Sla::is_overdue($this->order('processing', 23), self::NOW));
    }

    public function test_waiting_label(): void
    {
        wpp_set_option('wpp_sla_hours', '24');

        $this->assertSame('Waiting 5 hours', Core_Sla::get_waiting_label($this->order('processing', 5), self::NOW));
        $this->assertSame('Overdue: waiting 30 hours', Core_Sla::get_waiting_label($this->order('processing', 30), self::NOW));
        $this->assertSame('', Core_Sla::get_waiting_label($this->order('completed', 30), self::NOW));
    }

    public function test_overdue_query_args(): void
    {
        wpp_set_option('wpp_sla_hours', '6');
        $args = Core_Sla::get_overdue_query_args(self::NOW);

        $this->assertSame(['wc-processing', 'wc-on-hold'], $args['status']);
        $this->assertSame('<=' . (self::NOW - 6 * 3600), $args['date_created']);
        $this->assertSame('yes', $args['meta_value']);
    }

    public function test_count_overdue_is_zero_without_a_goal_and_cached_otherwise(): void
    {
        $this->assertSame(0, Core_Sla::count_overdue());

        wpp_set_option('wpp_sla_hours', '6');
        $GLOBALS['_wpp_order_query_pages'][1] = (object) ['orders' => [], 'total' => 3, 'max_num_pages' => 1];
        $this->assertSame(3, Core_Sla::count_overdue());

        $GLOBALS['_wpp_order_query_pages'][1] = (object) ['orders' => [], 'total' => 9, 'max_num_pages' => 1];
        $this->assertSame(3, Core_Sla::count_overdue(), 'served from the transient');

        Core_Sla::flush_cache();
        $this->assertSame(9, Core_Sla::count_overdue());
    }
}
