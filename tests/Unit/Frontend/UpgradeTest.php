<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class UpgradeTest extends TestCase
{
    protected function setUp(): void
    {
        wpp_reset();
        wpp_set_option('wpp_enabled', '1');
        wpp_set_option('wpp_upgrade_enabled', '1');
    }

    private function order(int $customer = 7, string $status = 'processing'): WC_Order
    {
        $order = new WC_Order();
        $order->set_customer_id($customer);
        $order->set_status($status);
        return $order;
    }

    public function test_eligible_order(): void
    {
        $this->assertSame('', Frontend_Upgrade::get_ineligibility_reason($this->order(), 7));
    }

    public function test_needs_both_switches(): void
    {
        wpp_set_option('wpp_upgrade_enabled', '0');
        $this->assertSame('disabled', Frontend_Upgrade::get_ineligibility_reason($this->order(), 7));

        wpp_set_option('wpp_upgrade_enabled', '1');
        wpp_set_option('wpp_enabled', '0');
        $this->assertSame('disabled', Frontend_Upgrade::get_ineligibility_reason($this->order(), 7));
    }

    public function test_only_the_owner_can_upgrade(): void
    {
        $this->assertSame('owner', Frontend_Upgrade::get_ineligibility_reason($this->order(7), 8));
        $this->assertSame('owner', Frontend_Upgrade::get_ineligibility_reason($this->order(0), 0), 'guest orders');
    }

    public function test_order_state_rules(): void
    {
        $this->assertSame('status', Frontend_Upgrade::get_ineligibility_reason($this->order(7, 'completed'), 7));
        $this->assertSame('status', Frontend_Upgrade::get_ineligibility_reason($this->order(7, 'pending'), 7));
        $this->assertSame('', Frontend_Upgrade::get_ineligibility_reason($this->order(7, 'on-hold'), 7));

        $priority = $this->order();
        $priority->set_meta('_priority_processing', 'yes');
        $this->assertSame('already_priority', Frontend_Upgrade::get_ineligibility_reason($priority, 7));

        $upgrade = $this->order();
        $upgrade->set_created_via(Frontend_Upgrade::CREATED_VIA);
        $this->assertSame('upgrade_order', Frontend_Upgrade::get_ineligibility_reason($upgrade, 7));
    }

    public function test_access_and_daily_limit(): void
    {
        $GLOBALS['_wpp_can_access'] = false;
        $this->assertSame('access', Frontend_Upgrade::get_ineligibility_reason($this->order(), 7));

        $GLOBALS['_wpp_can_access'] = true;
        wpp_set_option('wpp_daily_limit', '2');
        $GLOBALS['_wpp_order_query_pages'][1] = (object) ['orders' => [], 'total' => 2, 'max_num_pages' => 1];
        $this->assertSame('limit', Frontend_Upgrade::get_ineligibility_reason($this->order(), 7));
    }

    public function test_apply_upgrade_marks_the_order(): void
    {
        $order = $this->order();
        $order->update_meta_data(Frontend_Upgrade::PENDING_META, 55);
        $paid = new WC_Order();
        $paid->set_id(55);

        Frontend_Upgrade::apply_upgrade($order, 6.5, $paid);

        $this->assertSame('yes', $order->get_meta('_priority_processing'));
        $this->assertSame(6.5, $order->get_meta('_priority_fee_amount'));
        $this->assertSame(55, $order->get_meta(Frontend_Upgrade::PARENT_META));
        $this->assertSame('', $order->get_meta(Frontend_Upgrade::PENDING_META));
        $this->assertNotSame('', $order->get_meta(Core_Schedule::DISPATCH_META));
        $this->assertTrue($order->saved);
        $this->assertStringContainsString('upgrade order #55', $order->notes[0]);
    }

    public function test_hooks_are_registered(): void
    {
        new Frontend_Upgrade();

        $this->assertArrayHasKey('admin_post_' . Frontend_Upgrade::ACTION, $GLOBALS['_wpp_actions']);
        $this->assertArrayHasKey('woocommerce_order_status_changed', $GLOBALS['_wpp_actions']);
    }
}
