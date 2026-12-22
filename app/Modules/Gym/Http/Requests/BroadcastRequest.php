<?php

namespace App\Modules\Gym\Http\Requests;

use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /notifications/broadcast
 *  - all_players:   every player with an activated account
 *  - coach_players: players who have a coach (only one coach's players with coach_id)
 *  - user_ids:      these users (users.id, not players.id)
 */
class BroadcastRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:1000'],
            'audience' => ['required', 'in:all_players,coach_players,user_ids'],
            'coach_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'coach')],
            'user_ids' => ['required_if:audience,user_ids', 'array', 'max:1000'],
            'user_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')],
        ];
    }
}
