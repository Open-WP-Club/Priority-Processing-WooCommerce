<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class FeeTaxTest extends TestCase
{
    protected function setUp(): void
    {
        wpp_reset();
    }

    public function test_defaults_to_taxable_standard_rate(): void
    {
        $this->assertTrue(Core_Fee::is_taxable());
        $this->assertSame('', Core_Fee::get_tax_class());
    }

    public function test_reads_settings(): void
    {
        update_option('wpp_fee_tax_status', 'none');
        update_option('wpp_fee_tax_class', 'reduced-rate');

        $this->assertFalse(Core_Fee::is_taxable());
        $this->assertSame('reduced-rate', Core_Fee::get_tax_class());
    }

    public function test_apply_tax_settings_sets_status_and_class(): void
    {
        update_option('wpp_fee_tax_status', 'none');
        update_option('wpp_fee_tax_class', 'zero-rate');
        $fee = new WC_Order_Item_Fee();

        Core_Fee::apply_tax_settings($fee);

        $this->assertSame('none', $fee->get_tax_status());
        $this->assertSame('zero-rate', $fee->get_tax_class());
    }

    public function test_tax_class_options_start_with_standard(): void
    {
        $this->assertSame(
            ['' => 'Standard', 'reduced-rate' => 'Reduced rate', 'zero-rate' => 'Zero rate'],
            Core_Fee::get_tax_class_options()
        );
    }

    public function test_sanitizers(): void
    {
        $settings = new Admin_Settings();

        $this->assertSame('none', $settings->sanitize_tax_status('none'));
        $this->assertSame('taxable', $settings->sanitize_tax_status('other'));
        $this->assertSame('reduced-rate', $settings->sanitize_tax_class('reduced-rate'));
        $this->assertSame('', $settings->sanitize_tax_class('made-up'));
        $this->assertSame('', $settings->sanitize_tax_class(''));
    }

    public function test_cart_fee_uses_tax_settings(): void
    {
        update_option('wpp_fee_amount', '5');
        update_option('wpp_fee_tax_status', 'none');
        update_option('wpp_fee_tax_class', 'reduced-rate');
        WC()->session->set('priority_processing', true);

        (new Frontend_Fees())->add_priority_fee_to_cart();

        $this->assertFalse(WC()->cart->fees[0]['taxable']);
        $this->assertSame('reduced-rate', WC()->cart->fees[0]['tax_class']);
    }
}
