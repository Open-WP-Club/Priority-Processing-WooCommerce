<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class OrderListExtrasTest extends TestCase
{
    private Admin_Order_List $list;

    protected function setUp(): void
    {
        wpp_reset();
        $_GET       = [];
        $this->list = new Admin_Order_List();
    }

    protected function tearDown(): void
    {
        $_GET = [];
    }

    public function test_overdue_is_an_allowed_filter(): void
    {
        $this->assertSame('overdue', Admin_Order_List::sanitize_filter('overdue'));
    }

    public function test_overdue_filter_only_offered_with_a_goal(): void
    {
        ob_start();
        $this->list->render_filter();
        $this->assertStringNotContainsString('value="overdue"', (string) ob_get_clean());

        wpp_set_option('wpp_sla_hours', '12');
        ob_start();
        $this->list->render_filter();
        $this->assertStringContainsString('value="overdue"', (string) ob_get_clean());
    }

    public function test_overdue_filter_narrows_status_and_date(): void
    {
        wpp_set_option('wpp_sla_hours', '12');
        $_GET[Admin_Order_List::FILTER_PARAM] = 'overdue';

        $args = $this->list->filter_hpos_query_args(['status' => ['wc-completed']]);

        $this->assertSame(['wc-processing', 'wc-on-hold'], $args['status']);
        $this->assertStringStartsWith('<=', $args['date_created']);
        $this->assertSame('yes', $args['meta_query'][0]['value']);
    }

    public function test_sort_flag_follows_the_setting_and_explicit_sorting(): void
    {
        $this->assertArrayNotHasKey(Admin_Order_List::SORT_FLAG, $this->list->filter_hpos_query_args([]));

        wpp_set_option('wpp_sort_priority_first', '1');
        $this->assertTrue($this->list->filter_hpos_query_args([])[Admin_Order_List::SORT_FLAG]);

        $_GET['orderby'] = 'order_total';
        $this->assertArrayNotHasKey(Admin_Order_List::SORT_FLAG, $this->list->filter_hpos_query_args([]));
    }

    public function test_hpos_clauses_put_open_priority_orders_first(): void
    {
        $query = new class {
            public function get_table_name(string $name): string { return 'wp_wc_orders' . ($name === 'meta' ? '_meta' : ''); }
        };
        $clauses = ['join' => '', 'orderby' => 'wp_wc_orders.date_created_gmt DESC'];

        $this->assertSame($clauses, $this->list->sort_hpos_clauses($clauses, $query, []));

        $sorted = $this->list->sort_hpos_clauses($clauses, $query, [Admin_Order_List::SORT_FLAG => true]);

        $this->assertStringContainsString('LEFT JOIN wp_wc_orders_meta AS wpp_prio', $sorted['join']);
        $this->assertSame(
            "( wpp_prio.meta_value = 'yes' AND wp_wc_orders.status IN ( 'wc-processing', 'wc-on-hold' ) ) DESC, wp_wc_orders.date_created_gmt DESC",
            $sorted['orderby']
        );
    }

    public function test_column_is_added_after_the_order_number(): void
    {
        $columns = $this->list->add_column(['cb' => '', 'order_number' => 'Order', 'order_date' => 'Date']);

        $this->assertSame(['cb', 'order_number', 'wpp_priority', 'order_date'], array_keys($columns));
    }

    public function test_column_html(): void
    {
        wpp_set_option('wpp_sla_hours', '1');
        $regular = new WC_Order();
        $this->assertStringContainsString('–', $this->list->get_column_html($regular));

        $priority = new WC_Order();
        $priority->set_meta('_priority_processing', 'yes');
        $priority->set_date_created(new DateTimeImmutable('-3 hours'));
        $html = $this->list->get_column_html($priority);

        $this->assertStringContainsString('wpp-col-overdue', $html);
        $this->assertStringContainsString('Overdue: waiting 3 hours', $html);
    }
}
