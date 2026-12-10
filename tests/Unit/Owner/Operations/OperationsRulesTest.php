<?php

namespace Tests\Unit\Owner\Operations;

use Flux\Flux;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Components\IsolatedComponentTestCase;

class OperationsRulesTest extends IsolatedComponentTestCase
{
    public static function closedStates(): array
    {
        return ['open Monday' => [false], 'closed Monday' => [true]];
    }

    #[DataProvider('closedStates')]
    public function test_owner_operations_tc_ops_003_weekday_copy_preserves_weekend_and_copies_closed_state(bool $closed): void
    {
        $component = $this->unmountedComponent('vendor.operation_hours.form');
        $component->operatingHours = $this->hours();
        $component->operatingHours[0] = array_replace($component->operatingHours[0], ['open_time' => '09:00', 'close_time' => '18:00', 'is_closed' => $closed]);
        Flux::shouldReceive('toast')->once();

        $component->applyToWeekdays();

        foreach ([1, 2, 3, 4] as $day) {
            $this->assertSame('09:00', $component->operatingHours[$day]['open_time']);
            $this->assertSame('18:00', $component->operatingHours[$day]['close_time']);
            $this->assertSame($closed, $component->operatingHours[$day]['is_closed']);
            $this->assertSame($day, $component->operatingHours[$day]['day_of_week']);
        }
        $this->assertSame('10:00', $component->operatingHours[5]['open_time']);
        $this->assertSame('10:00', $component->operatingHours[6]['open_time']);
    }

    public function test_owner_operations_tc_ops_003_copy_to_all_uses_selected_day(): void
    {
        $component = $this->unmountedComponent('vendor.operation_hours.form');
        $component->operatingHours = $this->hours();
        $component->operatingHours[5]['is_closed'] = true;
        Flux::shouldReceive('toast')->once();

        $component->copyToAll(5);

        foreach ($component->operatingHours as $day => $hour) {
            $this->assertSame($day, $hour['day_of_week']);
            $this->assertSame('10:00', $hour['open_time']);
            $this->assertTrue($hour['is_closed']);
        }
    }

    /** @return array<int, array{day_of_week: int, open_time: string, close_time: string, is_closed: bool}> */
    private function hours(): array
    {
        return array_map(fn (int $day): array => ['day_of_week' => $day, 'open_time' => '10:00', 'close_time' => '17:00', 'is_closed' => false], range(0, 6));
    }
}
