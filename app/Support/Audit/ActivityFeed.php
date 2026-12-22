<?php

namespace App\Support\Audit;

use Illuminate\Support\Facades\Lang;

/**
 * Turns audit_logs rows into the dashboard's recent_activity: { icon, text, user, at }.
 * Texts live in lang/{locale}/activity.php; an action without a text shows its key.
 */
class ActivityFeed
{
    /** Icon by action prefix; the longest matching prefix wins. */
    private const ICONS = [
        'account' => 'user',
        'auth' => 'lock',
        'activation_code' => 'key',
        'coach' => 'whistle',
        'player' => 'user',
        'plan' => 'card',
        'subscription' => 'card',
        'payment' => 'cash',
        'training' => 'dumbbell',
        'nutrition' => 'food',
        'program_request' => 'request',
        'notification' => 'bell',
        'shop' => 'store',
        'shop.sale' => 'receipt',
        'shop.purchase' => 'truck',
        'shop.supplier' => 'truck',
        'shop.stocktake' => 'clipboard',
        'shop.defective' => 'warning',
        'shop.order' => 'bag',
    ];

    public static function icon(string $action): string
    {
        $best = 'info';
        $length = 0;
        foreach (self::ICONS as $prefix => $icon) {
            if (($action === $prefix || str_starts_with($action, $prefix.'.') || str_starts_with($action, $prefix.'_')) && strlen($prefix) > $length) {
                [$best, $length] = [$icon, strlen($prefix)];
            }
        }

        return $best;
    }

    public static function text(AuditLog $log): string
    {
        $key = 'activity.'.$log->action;

        return Lang::has($key) ? trim(__($key, ['ref' => (string) $log->ref])) : $log->action;
    }

    /** @return array{icon: string, text: string, user: ?array{id: int, name: string}, at: ?string} */
    public static function entry(AuditLog $log): array
    {
        return [
            'icon' => self::icon($log->action),
            'text' => self::text($log),
            'user' => $log->user ? ['id' => $log->user->id, 'name' => $log->user->name] : null,
            'at' => $log->created_at?->copy()->utc()->toIso8601ZuluString(),
        ];
    }
}
