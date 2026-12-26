<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class NewSanitizersTest extends TestCase
{
    private Admin_Settings $settings;

    protected function setUp(): void
    {
        wpp_reset();
        $this->settings = new Admin_Settings();
    }

    public function test_fee_type(): void
    {
        $this->assertSame('percent', $this->settings->sanitize_fee_type('percent'));
        $this->assertSame('fixed', $this->settings->sanitize_fee_type('anything'));
    }

    public function test_percent_is_clamped(): void
    {
        $this->assertSame('100', $this->settings->sanitize_percent('120'));
        $this->assertSame('0', $this->settings->sanitize_percent('-1'));
        $this->assertSame('7.25', $this->settings->sanitize_percent('7.254'));
    }

    public function test_hours(): void
    {
        $this->assertSame('24', $this->settings->sanitize_hours('24.9'));
        $this->assertSame('0', $this->settings->sanitize_hours('-5'));
    }

    public function test_id_list(): void
    {
        $this->assertSame(['3', '7'], $this->settings->sanitize_id_list(['3', 'x', '7', '3', '0']));
        $this->assertSame([], $this->settings->sanitize_id_list(''));
    }

    public function test_optional_roles_may_be_empty(): void
    {
        $this->assertSame([], $this->settings->sanitize_optional_roles([]));
        $this->assertSame(['customer', 'subscriber'], $this->settings->sanitize_optional_roles(['Customer', 'subscriber', 'ghost', '<b>']));
    }

    public function test_weekdays(): void
    {
        $this->assertSame(['1', '5'], $this->settings->sanitize_weekdays(['5', '1', '9', '5']));
    }

    public function test_holidays(): void
    {
        $this->assertSame("12-25\n2027-01-01", $this->settings->sanitize_holidays("12-25\n\nbad\n2027-01-01"));
    }

    public function test_settings_tab_routes_new_options_to_the_sanitizers(): void
    {
        $tab = new Admin_WC_Settings_Tab($this->settings);

        $this->assertSame('percent', $tab->sanitize_option('percent', ['id' => 'wpp_fee_type', 'type' => 'select'], 'percent'));
        $this->assertSame([], $tab->sanitize_option([], ['id' => 'wpp_free_roles', 'type' => 'multiselect'], []));
        $this->assertSame('1', $tab->sanitize_option('', ['id' => 'wpp_upgrade_enabled', 'type' => 'wpp_toggle'], '1'));
    }
}
