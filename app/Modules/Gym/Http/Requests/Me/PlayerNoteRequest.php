<?php

namespace App\Modules\Gym\Http\Requests\Me;

use App\Support\Http\Requests\ApiFormRequest;

/** PATCH /me/workout-sessions/{id} — the player's own note (the coach's note is separate). */
class PlayerNoteRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'player_note' => ['present', 'nullable', 'string', 'max:2000'],
        ];
    }
}
