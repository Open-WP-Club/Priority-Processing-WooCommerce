<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class ReportsTest extends TestCase
{
    private Admin_Reports $reports;

    protected function setUp(): void
    {
        wpp_reset();
        unset($_GET[Admin_Reports::PARAM]);
        $this->reports = new Admin_Reports();
        // Reset the filter remembered from an earlier query.
        $this->reports->add_query_arg([Admin_Reports::PARAM => 'all']);
    }

    protected function tearDown(): void
    {
        unset($_GET[Admin_Reports::PARAM]);
    }

    public function test_sanitize_filter(): void
    {
        $this->assertSame('priority', Admin_Reports::sanitize_filter('priority'));
        $this->assertSame('not_priority', Admin_Reports::sanitize_filter('not_priority'));
        $this->assertSame('all', Admin_Reports::sanitize_filter('x'));
        $this->assertSame('all', Admin_Reports::sanitize_filter(['priority']));
    }

    public function test_query_arg_comes_from_request(): void
    {
        $_GET[Admin_Reports::PARAM] = 'priority';

        $this->assertSame('priority', $this->reports->add_query_arg([])[Admin_Reports::PARAM]);
    }

    public function test_no_clauses_for_all(): void
    {
        $this->assertSame(['JOIN x'], $this->reports->add_join_clause(['JOIN x']));
        $this->assertSame([], $this->reports->add_where_clause([]));
    }

    public function test_priority_filter_adds_join_and_where_once(): void
    {
        $this->reports->add_query_arg([Admin_Reports::PARAM => 'priority']);

        $join = $this->reports->add_join_clause([]);
        $join = $this->reports->add_join_clause($join);

        $this->assertCount(1, $join);
        $this->assertStringContainsString("wp_postmeta AS wpp_report_prio", $join[0]);
        $this->assertStringContainsString('wp_wc_order_stats.order_id', $join[0]);
        $this->assertSame(["AND wpp_report_prio.meta_value = 'yes'"], $this->reports->add_where_clause([]));
    }

    public function test_hpos_join_uses_orders_meta(): void
    {
        $this->assertStringContainsString('wp_wc_orders_meta AS wpp_report_prio ON ( wpp_report_prio.order_id', Admin_Reports::get_join_sql(true));
    }

    public function test_not_priority_includes_orders_without_meta(): void
    {
        $this->assertSame(
            "AND ( wpp_report_prio.meta_value IS NULL OR wpp_report_prio.meta_value <> 'yes' )",
            Admin_Reports::get_where_sql('not_priority')
        );
    }

    public function test_export_column_and_value(): void
    {
        $this->assertSame(['order_number' => 'Order #', 'wpp_priority' => 'Priority'], $this->reports->add_export_column(['order_number' => 'Order #']));
        $this->assertSame(['wpp_priority' => 'Yes'], $this->reports->add_export_value([], ['wpp_priority' => true]));
        $this->assertSame(['wpp_priority' => 'No'], $this->reports->add_export_value([], ['wpp_priority' => false]));
    }

    public function test_export_value_looks_up_order_when_flag_missing(): void
    {
        $order = new WC_Order();
        $order->set_id(42);
        $order->set_meta('_priority_processing', 'yes');
        $GLOBALS['_wpp_orders'][42] = $order;

        $this->assertSame(['wpp_priority' => 'Yes'], $this->reports->add_export_value([], ['order_id' => 42]));
    }

    public function test_order_export_plugin_field(): void
    {
        $fields = $this->reports->add_woe_field([]);
        $this->assertSame('Priority', $fields['wpp_priority']['label']);

        $order = new WC_Order();
        $order->set_meta('_priority_processing', 'yes');
        $this->assertSame('Yes', $this->reports->get_woe_value('', $order, 'wpp_priority'));
        $this->assertSame('No', $this->reports->get_woe_value('', new WC_Order(), 'wpp_priority'));
    }
}
