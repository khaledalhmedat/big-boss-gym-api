<?php

namespace Tests\Feature\Gym;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $coach;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Boss']);
        $this->coach = User::factory()->coach()->create(['name' => 'Coach Ali']);
    }

    private function createTask(array $body = []): TestResponse
    {
        return $this->actingWithToken($this->admin)->postJson(self::API.'/tasks', $body + [
            'title' => 'Call Omar',
            'assignee_id' => $this->coach->id,
        ]);
    }

    #[Test]
    public function a_new_task_starts_as_new_with_medium_priority(): void
    {
        $player = Member::factory()->create(['name' => 'Omar']);

        $this->createTask(['description' => 'About renewal', 'due_date' => '2026-12-25', 'player_id' => $player->id])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Call Omar')
            ->assertJsonPath('data.description', 'About renewal')
            ->assertJsonPath('data.assignee', ['id' => $this->coach->id, 'name' => 'Coach Ali'])
            ->assertJsonPath('data.due_date', '2026-12-25')
            ->assertJsonPath('data.priority', 'medium')
            ->assertJsonPath('data.status', 'new')
            ->assertJsonPath('data.player', ['id' => $player->id, 'name' => 'Omar']);

        $this->createTask()->assertJsonPath('data.player', null)->assertJsonPath('data.due_date', null);
    }

    #[Test]
    public function the_assignee_must_be_staff(): void
    {
        foreach ([User::factory()->player()->create()->id, User::factory()->coach()->disabled()->create()->id, 999] as $id) {
            $this->assertApiError($this->createTask(['assignee_id' => $id]), 422, 'validation_failed')
                ->assertJsonValidationErrors(['assignee_id']);
        }

        $this->assertApiError($this->createTask(['title' => '', 'priority' => 'urgent']), 422, 'validation_failed')
            ->assertJsonValidationErrors(['title', 'priority']);
    }

    #[Test]
    public function a_coach_updates_a_task_and_moves_its_status_freely(): void
    {
        $id = $this->createTask()->json('data.id');

        $this->actingWithToken($this->coach)->putJson(self::API."/tasks/{$id}", [
            'title' => 'Call Omar today', 'assignee_id' => $this->admin->id, 'priority' => 'high',
        ])->assertOk()
            ->assertJsonPath('data.title', 'Call Omar today')
            ->assertJsonPath('data.assignee.id', $this->admin->id)
            ->assertJsonPath('data.priority', 'high');

        foreach (['in_progress', 'done', 'new'] as $status) {
            $this->actingWithToken($this->coach)->patchJson(self::API."/tasks/{$id}/status", ['status' => $status])
                ->assertOk()->assertJsonPath('data.status', $status);
        }
    }

    #[Test]
    public function the_list_is_filtered_and_players_are_forbidden(): void
    {
        $player = Member::factory()->create();
        $this->createTask(['priority' => 'high', 'player_id' => $player->id]);
        $this->createTask(['assignee_id' => $this->admin->id]);
        $done = $this->createTask()->json('data.id');
        $this->actingWithToken($this->admin)->patchJson(self::API."/tasks/{$done}/status", ['status' => 'done']);

        $as = $this->actingWithToken($this->coach);
        $as->getJson(self::API.'/tasks')->assertJsonPath('meta.total', 3)->assertJsonPath('data.2.status', 'done');
        $as->getJson(self::API.'/tasks?status=done')->assertJsonPath('meta.total', 1);
        $as->getJson(self::API."/tasks?assignee_id={$this->admin->id}")->assertJsonPath('meta.total', 1);
        $as->getJson(self::API."/tasks?player_id={$player->id}")->assertJsonPath('meta.total', 1);
        $as->getJson(self::API.'/tasks?priority=high')->assertJsonPath('meta.total', 1);

        $this->assertApiError($this->actingWithToken(User::factory()->player()->create())->getJson(self::API.'/tasks'), 403, 'forbidden');
    }

    #[Test]
    public function staff_lookup_lists_coaches_and_admins_without_pagination(): void
    {
        User::factory()->coach()->disabled()->create(['name' => 'Gone']);
        User::factory()->player()->create(['name' => 'Player']);

        $this->actingWithToken($this->coach)->getJson(self::API.'/lookups/staff')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['id' => $this->admin->id, 'name' => 'Boss', 'role' => 'admin'],
                ['id' => $this->coach->id, 'name' => 'Coach Ali', 'role' => 'coach'],
            ]]);
    }
}
