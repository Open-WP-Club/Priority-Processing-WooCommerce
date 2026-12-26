<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class SubscriptionsTest extends TestCase
{
    private Core_Subscriptions $guard;

    protected function setUp(): void
    {
        wpp_reset();
        $this->guard = new Core_Subscriptions();
    }

    public function test_removes_priority_meta_keyed_by_name(): void
    {
        $data = [
            '_priority_processing'  => 'yes',
            '_priority_fee_amount'  => '5',
            '_wpp_dispatch_by'      => '2026-12-28',
            '_billing_phone'        => '123',
        ];

        $this->assertSame(['_billing_phone' => '123'], $this->guard->filter_copied_meta($data));
    }

    public function test_removes_priority_meta_from_row_lists(): void
    {
        $data = [
            ['meta_key' => '_priority_processing', 'meta_value' => 'yes'],
            ['meta_key' => '_custom', 'meta_value' => 'x'],
            (object) ['meta_key' => '_requires_express_shipping', 'meta_value' => 'yes'],
        ];

        $this->assertSame([1 => ['meta_key' => '_custom', 'meta_value' => 'x']], $this->guard->filter_copied_meta($data));
    }

    public function test_leaves_other_values_alone(): void
    {
        $this->assertSame('x', $this->guard->filter_copied_meta('x'));
        $this->assertSame([], $this->guard->filter_copied_meta([]));
    }

    public function test_cleans_new_renewal_order(): void
    {
        $order = new WC_Order();
        $order->set_meta('_priority_processing', 'yes');
        $order->set_meta('_priority_service_level', 'express');

        $this->assertSame($order, $this->guard->clean_new_order($order));
        $this->assertSame('', $order->get_meta('_priority_processing'));
        $this->assertSame('', $order->get_meta('_priority_service_level'));
        $this->assertTrue($order->saved);
    }

    public function test_does_not_save_an_order_without_priority(): void
    {
        $order = new WC_Order();

        $this->guard->clean_new_order($order);

        $this->assertFalse($order->saved);
    }
}
