<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class PerformanceStatsTest extends TestCase
{
    protected function setUp(): void
    {
        wpp_reset();
    }

    private function completed(string $created, ?string $completed): object
    {
        return new class($created, $completed) {
            public function __construct(private string $created, private ?string $completed) {}
            public function get_date_created(): DateTimeImmutable { return new DateTimeImmutable($this->created); }
            public function get_date_completed(): ?DateTimeImmutable { return $this->completed ? new DateTimeImmutable($this->completed) : null; }
        };
    }

    public function test_average_completion_hours(): void
    {
        $this->assertSame(
            5.0,
            Core_Statistics::average_completion_hours([
                $this->completed('2026-12-01 10:00', '2026-12-01 12:00'),
                $this->completed('2026-12-01 10:00', '2026-12-01 18:00'),
                $this->completed('2026-12-01 10:00', null),
            ])
        );
    }

    public function test_average_completion_hours_without_data(): void
    {
        $this->assertNull(Core_Statistics::average_completion_hours([]));
        $this->assertNull(Core_Statistics::average_completion_hours((object) ['orders' => []]));
    }

    public function test_format_hours(): void
    {
        $this->assertSame('–', Core_Statistics::format_hours(null));
        $this->assertSame('5.5 h', Core_Statistics::format_hours(5.5));
        $this->assertSame('2.5 days', Core_Statistics::format_hours(60));
    }

    public function test_formatted_statistics_include_the_new_figures(): void
    {
        $formatted = (new Core_Statistics())->get_formatted_statistics([
            'total_priority_orders'      => 1,
            'total_priority_revenue'     => 5,
            'today_priority_orders'      => 1,
            'this_week_priority_orders'  => 1,
            'this_month_priority_orders' => 1,
            'priority_percentage'        => 10,
            'average_priority_fee'       => 5,
            'month_priority_revenue'     => 12.5,
            'priority_rate_30d'          => 12.3,
            'avg_priority_hours'         => 3.0,
            'avg_standard_hours'         => null,
            'last_updated'               => '2026-12-01 10:00:00',
        ]);

        $this->assertSame('$12.50', $formatted['month_priority_revenue']);
        $this->assertSame('12.3%', $formatted['priority_rate_30d']);
        $this->assertSame('3.0 h', $formatted['avg_priority_hours']);
        $this->assertSame('–', $formatted['avg_standard_hours']);
        $this->assertSame('0', $formatted['overdue_orders']);
    }
}
