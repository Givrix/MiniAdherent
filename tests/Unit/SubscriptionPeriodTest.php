<?php

namespace Tests\Unit;

use App\Models\Setting;
use App\Services\SubscriptionPeriod;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionPeriodTest extends TestCase
{
    use RefreshDatabase;

    public function test_floating_mode_adds_one_year(): void
    {
        $end = SubscriptionPeriod::computeEnd('2026-03-15');

        $this->assertSame('2027-03-15', $end->toDateString());
    }

    public function test_floating_renewal_is_reported_from_the_current_period_end(): void
    {
        $end = SubscriptionPeriod::computeEnd('2026-03-15', Carbon::parse('2026-12-31'), true);

        $this->assertSame('2027-12-31', $end->toDateString());
    }

    public function test_floating_renewal_ignores_an_expired_period(): void
    {
        $end = SubscriptionPeriod::computeEnd('2026-03-15', Carbon::parse('2025-12-31'), true);

        $this->assertSame('2027-03-15', $end->toDateString());
    }

    public function test_fixed_mode_ends_on_the_period_end_of_the_current_year_before_the_switch_date(): void
    {
        Setting::set('subscription_mode', SubscriptionPeriod::MODE_FIXED);
        Setting::set('fixed_period_end', '31/07');
        Setting::set('fixed_switch_date', '01/06');

        $end = SubscriptionPeriod::computeEnd('2026-05-01');

        $this->assertSame('2026-07-31', $end->toDateString());
    }

    public function test_fixed_mode_ends_on_the_period_end_of_the_next_year_from_the_switch_date(): void
    {
        Setting::set('subscription_mode', SubscriptionPeriod::MODE_FIXED);
        Setting::set('fixed_period_end', '31/07');
        Setting::set('fixed_switch_date', '01/06');

        $end = SubscriptionPeriod::computeEnd('2026-06-01');

        $this->assertSame('2027-07-31', $end->toDateString());
    }
}
