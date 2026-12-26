<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class FeeRulesTest extends TestCase
{
    protected function setUp(): void
    {
        wpp_reset();
    }

    private function settings(array $overrides = []): array
    {
        return array_merge(['type' => 'fixed', 'amount' => 5.0, 'percent' => 0.0, 'min' => 0.0, 'max' => 0.0], $overrides);
    }

    public function test_fixed_fee_ignores_the_subtotal(): void
    {
        $this->assertSame(7.5, Core_Fee::calculate(10.0, $this->settings(['amount' => 7.5])));
        $this->assertSame(7.5, Core_Fee::calculate(1000.0, $this->settings(['amount' => 7.5])));
    }

    public function test_percentage_fee_is_rounded_to_cents(): void
    {
        $this->assertSame(3.33, Core_Fee::calculate(33.3, $this->settings(['type' => 'percent', 'percent' => 10.0])));
    }

    public function test_percentage_fee_respects_minimum_and_maximum(): void
    {
        $rules = $this->settings(['type' => 'percent', 'percent' => 10.0, 'min' => 4.0, 'max' => 15.0]);

        $this->assertSame(4.0, Core_Fee::calculate(20.0, $rules));
        $this->assertSame(8.0, Core_Fee::calculate(80.0, $rules));
        $this->assertSame(15.0, Core_Fee::calculate(500.0, $rules));
    }

    public function test_settings_are_read_and_clamped_from_options(): void
    {
        wpp_set_option('wpp_fee_type', 'percent');
        wpp_set_option('wpp_fee_percent', '250');
        wpp_set_option('wpp_fee_min', '-3');

        $settings = Core_Fee::get_settings();

        $this->assertSame('percent', $settings['type']);
        $this->assertSame(100.0, $settings['percent']);
        $this->assertSame(0.0, $settings['min']);
    }

    public function test_unknown_fee_type_falls_back_to_fixed(): void
    {
        wpp_set_option('wpp_fee_type', 'weird');
        $this->assertSame('fixed', Core_Fee::get_settings()['type']);
    }

    public function test_cart_amount_uses_the_cart_subtotal(): void
    {
        wpp_set_option('wpp_fee_type', 'percent');
        wpp_set_option('wpp_fee_percent', '5');
        $GLOBALS['_wpp_cart_subtotal'] = 200.0;

        $this->assertSame(10.0, Core_Fee::get_cart_amount());
    }

    public function test_free_above_threshold(): void
    {
        wpp_set_option('wpp_fee_amount', '9');
        wpp_set_option('wpp_free_threshold', '150');

        $GLOBALS['_wpp_cart_subtotal'] = 149.99;
        $this->assertSame('', Core_Fee::get_free_reason_for_cart());
        $this->assertSame(9.0, Core_Fee::get_cart_amount());
        $this->assertSame('Free for orders over $150.00', Core_Fee::get_free_hint());

        $GLOBALS['_wpp_cart_subtotal'] = 150.0;
        $this->assertSame(Core_Fee::FREE_THRESHOLD, Core_Fee::get_free_reason_for_cart());
        $this->assertSame(0.0, Core_Fee::get_cart_amount());
        $this->assertSame('', Core_Fee::get_free_hint(), 'no hint once it is free');
    }

    public function test_free_for_logged_in_roles_only(): void
    {
        wpp_set_option('wpp_free_roles', ['wholesale']);
        $GLOBALS['_wpp_current_user_roles'] = ['wholesale'];

        $this->assertSame('', Core_Fee::get_free_reason_for_cart(), 'guest');

        $GLOBALS['_wpp_logged_in'] = true;
        $this->assertSame(Core_Fee::FREE_ROLE, Core_Fee::get_free_reason_for_cart());

        $GLOBALS['_wpp_current_user_roles'] = ['customer'];
        $this->assertSame('', Core_Fee::get_free_reason_for_cart());
    }

    public function test_order_amount_and_free_rules_use_the_order(): void
    {
        wpp_set_option('wpp_fee_type', 'percent');
        wpp_set_option('wpp_fee_percent', '10');
        wpp_set_option('wpp_free_roles', ['vip']);

        $order = new WC_Order();
        $order->set_subtotal(40.0);
        $this->assertSame(4.0, Core_Fee::get_order_amount($order));

        $GLOBALS['_wpp_users'][7] = ['vip'];
        $order->set_customer_id(7);
        $this->assertSame(Core_Fee::FREE_ROLE, Core_Fee::get_free_reason_for_order($order));
        $this->assertSame(0.0, Core_Fee::get_order_amount($order));
    }

    public function test_price_html_shows_free_only_when_a_rule_applies(): void
    {
        $this->assertSame('(+ $0.00)', Core_Fee::get_price_html(0.0));

        wpp_set_option('wpp_free_threshold', '10');
        $this->assertSame('(Free)', Core_Fee::get_price_html(0.0));
        $this->assertSame('(+ $3.00)', Core_Fee::get_price_html(3.0));
    }

    public function test_product_flag_excludes_the_cart(): void
    {
        $GLOBALS['_wpp_cart_items'] = [['product_id' => 11], ['product_id' => 12]];
        $this->assertFalse(Core_Fee::cart_has_excluded_items());

        $GLOBALS['_wpp_post_meta'][12][Core_Fee::PRODUCT_META] = 'yes';
        $this->assertTrue(Core_Fee::cart_has_excluded_items());
    }

    public function test_excluded_category_and_its_children(): void
    {
        wpp_set_option('wpp_excluded_categories', ['5']);
        $GLOBALS['_wpp_term_children'][5] = [6];
        $GLOBALS['_wpp_cart_items']        = [['product_id' => 21]];

        $GLOBALS['_wpp_product_terms'][21] = [9];
        $this->assertFalse(Core_Fee::cart_has_excluded_items());

        $GLOBALS['_wpp_product_terms'][21] = [6];
        $this->assertTrue(Core_Fee::cart_has_excluded_items(), 'subcategory of an excluded category');

        $this->assertSame([5, 6], Core_Fee::get_excluded_category_ids());
    }
}
