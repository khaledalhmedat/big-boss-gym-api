<?php

namespace Tests\Feature\Gym;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Models\Measurement;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\ProgressPhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** F07 — measurements and progress photos. */
class ProgressTest extends TestCase
{
    use RefreshDatabase;

    private User $coach;

    private Member $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->coach = User::factory()->coach()->create();
        $this->player = Member::factory()->create(['name' => 'Omar']);
    }

    private function measure(array $body): TestResponse
    {
        return $this->actingWithToken($this->coach)->postJson(self::API."/players/{$this->player->id}/measurements", $body);
    }

    #[Test]
    public function a_coach_records_a_measurement_with_numbers_not_strings(): void
    {
        $this->measure(['date' => '2026-12-01', 'weight' => 82.5, 'body_fat' => 18, 'notes' => 'Morning'])
            ->assertCreated()
            ->assertJsonPath('data.player_id', $this->player->id)
            ->assertJsonPath('data.weight', 82.5)
            ->assertJsonPath('data.body_fat', 18)
            ->assertJsonPath('data.height', null)
            ->assertJsonPath('data.notes', 'Morning');

        // A JSON number, never a string like "80.00".
        $this->assertIsNotString($this->measure(['date' => '2026-12-02', 'weight' => 80])->json('data.weight'));
    }

    #[Test]
    public function a_measurement_needs_at_least_one_valid_value(): void
    {
        $this->assertApiError($this->measure(['date' => '2026-12-01']), 422, 'validation_failed')
            ->assertJsonValidationErrors(['weight']);

        $this->assertApiError($this->measure(['date' => '2026-12-01', 'weight' => -1, 'body_fat' => 101, 'waist' => 80.123]), 422, 'validation_failed')
            ->assertJsonValidationErrors(['weight', 'body_fat', 'waist']);
    }

    #[Test]
    public function the_list_is_newest_first_with_the_latest_delta(): void
    {
        $this->measure(['date' => '2026-11-01', 'weight' => 84, 'waist' => 92, 'arm' => 35]);
        $this->measure(['date' => '2026-12-01', 'weight' => 82.5, 'waist' => 90, 'chest' => 100]);

        $this->actingWithToken($this->coach)->getJson(self::API."/players/{$this->player->id}/measurements")
            ->assertOk()
            ->assertJsonPath('data.0.date', '2026-12-01')
            ->assertJsonPath('data.1.date', '2026-11-01')
            ->assertJsonMissingPath('meta')
            ->assertJsonPath('latest_delta', [
                'weight' => -1.5, 'height' => null, 'body_fat' => null, 'waist' => -2,
                'chest' => null, 'arm' => null, 'thigh' => null,
            ]);
    }

    #[Test]
    public function the_delta_is_null_with_a_single_measurement(): void
    {
        $this->measure(['date' => '2026-12-01', 'weight' => 80]);

        $this->actingWithToken($this->coach)->getJson(self::API."/players/{$this->player->id}/measurements")
            ->assertJsonPath('latest_delta', null);
    }

    #[Test]
    public function the_overview_shows_each_players_latest_measurement(): void
    {
        $other = Member::factory()->create(['name' => 'Rami']);
        Member::factory()->create(['name' => 'No measurements']);
        Measurement::query()->create(['member_id' => $this->player->id, 'date' => '2026-11-01', 'weight' => 84]);
        Measurement::query()->create(['member_id' => $this->player->id, 'date' => '2026-12-01', 'weight' => 82]);
        Measurement::query()->create(['member_id' => $other->id, 'date' => '2026-12-05', 'weight' => 70]);

        $this->actingWithToken($this->coach)->getJson(self::API.'/measurements')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.player', ['id' => $this->player->id, 'name' => 'Omar'])
            ->assertJsonPath('data.0.date', '2026-12-01')
            ->assertJsonPath('data.0.weight', 82);

        $this->actingWithToken($this->coach)->getJson(self::API.'/measurements?q=rami')->assertJsonPath('meta.total', 1);
    }

    #[Test]
    public function a_coach_uploads_lists_and_deletes_a_photo(): void
    {
        Storage::fake('public');

        $response = $this->actingWithToken($this->coach)->post(self::API."/players/{$this->player->id}/photos", [
            'image' => UploadedFile::fake()->create('front.jpg', 300, 'image/jpeg'),
            'date' => '2026-12-01',
            'type' => 'before',
            'note' => 'Front',
        ])->assertCreated()
            ->assertJsonPath('data.type', 'before')
            ->assertJsonPath('data.note', 'Front');

        $photo = ProgressPhoto::query()->sole();
        Storage::disk('public')->assertExists($photo->path);
        $this->assertStringEndsWith($photo->path, $response->json('data.url'));
        $this->assertNotEmpty($response->json('data.thumb_url'));

        $this->actingWithToken($this->coach)->getJson(self::API."/players/{$this->player->id}/photos")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissingPath('meta');

        $this->actingWithToken($this->coach)->deleteJson(self::API."/photos/{$photo->id}")->assertNoContent();
        Storage::disk('public')->assertMissing($photo->path);
        $this->assertSame(0, ProgressPhoto::query()->count());
    }

    #[Test]
    public function a_photo_must_be_an_image_up_to_5_mb(): void
    {
        Storage::fake('public');

        $send = fn (UploadedFile $file, string $type = 'progress') => $this->actingWithToken($this->coach)
            ->post(self::API."/players/{$this->player->id}/photos", ['image' => $file, 'date' => '2026-12-01', 'type' => $type]);

        $this->assertApiError($send(UploadedFile::fake()->create('big.jpg', 5121, 'image/jpeg')), 422, 'validation_failed')
            ->assertJsonValidationErrors(['image']);
        $this->assertApiError($send(UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')), 422, 'validation_failed')
            ->assertJsonValidationErrors(['image']);
        $this->assertApiError($send(UploadedFile::fake()->create('a.jpg', 10, 'image/jpeg'), 'selfie'), 422, 'validation_failed')
            ->assertJsonValidationErrors(['type']);
    }

    #[Test]
    public function players_cannot_use_these_endpoints(): void
    {
        $as = $this->actingWithToken(User::factory()->player()->create());

        $this->assertApiError($as->getJson(self::API.'/measurements'), 403, 'forbidden');
        $this->assertApiError($as->getJson(self::API."/players/{$this->player->id}/photos"), 403, 'forbidden');
    }
}
