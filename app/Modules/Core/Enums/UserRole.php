<?php

namespace App\Modules\Core\Enums;

enum UserRole: string
{
    case Customer = 'customer';
    case Player = 'player';
    case Coach = 'coach';
    case Admin = 'admin';

    /**
     * Capabilities the Flutter app uses to show/hide screens.
     * The server never trusts this list: every endpoint is guarded by middleware/Policies.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return config('permissions.roles.'.$this->value, []);
    }

    /** Roles whose accounts are created by staff and switched on with an activation code. */
    public function requiresActivation(): bool
    {
        return in_array($this, [self::Player, self::Coach], true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
