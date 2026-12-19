<?php

namespace Tests\Feature\Gym;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Models\Attendance;
use App\Modules\Gym\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $coach;

    private Member $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 07:30:00'); // 10:30 in Damascus (UTC+3)
        $this->coach = User::factory()->coach()->create(['name' => 'Coach Ali']);
        $this->player = Member::factory()->create(['name' => 'Omar']);
    }

    #[Test]
    public function a_coach_checks_a_player_in_once_per_day(): void
    {
        $this->actingWithToken($this->coach)->postJson(self::API.'/attendance', ['player_id' => $this->player->id])
            ->assertCreated()
            ->assertJsonPath('data.player', ['id' => $this->player->id, 'name' => 'Omar'])
            ->assertJsonPath('data.date', '2026-12-20')
            ->assertJsonPath('data.time', '10:30')
            ->assertJsonPath('data.recorded_by', ['id' => $this->coach->id, 'name' => 'Coach Ali']);

        $this->assertApiError(
            $this->actingWithToken($this->coach)->postJson(self::API.'/attendance', ['player_id' => $this->player->id]),
            409,
            'already_checked_in',
        );

        // The next day is a new day.
        $this->travelTo('2026-12-21 07:30:00');
        $this->actingWithToken($this->coach)->postJson(self::API.'/attendance', ['player_id' => $this->player->id])->assertCreated();
    }

    #[Test]
    public function the_day_follows_the_gym_clock_not_utc(): void
    {
        $this->travelTo('2026-12-20 22:30:00'); // already 01:30 on the 21st in Damascus

        $this->actingWithToken($this->coach)->postJson(self::API.'/attendance', ['player_id' => $this->player->id])
            ->assertJsonPath('data.date', '2026-12-21')
            ->assertJsonPath('data.time', '01:30');
    }

    #[Test]
    public function only_admins_and_coaches_record_attendance(): void
    {
        $this->assertApiError(
            $this->actingWithToken(User::factory()->player()->create())->postJson(self::API.'/attendance', ['player_id' => $this->player->id]),
            403,
            'forbidden',
        );

        $this->assertApiError(
            $this->actingWithToken($this->coach)->postJson(self::API.'/attendance', ['player_id' => 999]),
            422,
            'validation_failed',
        )->assertJsonValidationErrors(['player_id']);
    }

    #[Test]
    public function the_day_list_defaults_to_today(): void
    {
        $other = Member::factory()->create();
        Attendance::query()->create(['member_id' => $this->player->id, 'date' => '2026-12-20', 'time' => '09:00:00']);
        Attendance::query()->create(['member_id' => $other->id, 'date' => '2026-12-20', 'time' => '11:00:00']);
        Attendance::query()->create(['member_id' => $other->id, 'date' => '2026-12-19', 'time' => '11:00:00']);

        $this->actingWithToken($this->coach)->getJson(self::API.'/attendance')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.time', '11:00');

        $this->actingWithToken($this->coach)->getJson(self::API.'/attendance?date=2026-12-19')->assertJsonPath('meta.total', 1);
        $this->actingWithToken($this->coach)->getJson(self::API."/attendance?player_id={$this->player->id}")->assertJsonPath('meta.total', 1);
    }

    #[Test]
    public function a_players_month_has_days_and_count_beside_data_and_meta(): void
    {
        foreach (['2026-12-01', '2026-12-02', '2026-12-04', '2026-11-30'] as $date) {
            Attendance::query()->create(['member_id' => $this->player->id, 'date' => $date, 'time' => '09:00:00']);
        }

        $this->actingWithToken($this->coach)->getJson(self::API."/players/{$this->player->id}/attendance?month=2026-12")
            ->assertOk()
            ->assertJsonPath('days', [1, 2, 4])
            ->assertJsonPath('count', 3)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonCount(3, 'data');

        // Current month by default.
        $this->actingWithToken($this->coach)->getJson(self::API."/players/{$this->player->id}/attendance")
            ->assertJsonPath('count', 3);

        $this->assertApiError(
            $this->actingWithToken($this->coach)->getJson(self::API."/players/{$this->player->id}/attendance?month=12-2026"),
            422,
            'validation_failed',
        );
    }
}
