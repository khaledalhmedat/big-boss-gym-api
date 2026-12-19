<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * Items kept in order with a `sort_order` column inside a parent (days of a program,
 * exercises of a day, meals of a plan...). Positions are 1, 2, 3... with no gaps.
 */
class Ordering
{
    /** Next position at the end of the parent's list. */
    public static function next(string $modelClass, string $parentColumn, int $parentId): int
    {
        return (int) $modelClass::query()->where($parentColumn, $parentId)->max('sort_order') + 1;
    }

    /**
     * Swaps the item with its neighbour above ("up") or below ("down").
     * Moving the first item up or the last item down changes nothing.
     */
    public static function move(Model $item, string $parentColumn, string $direction): void
    {
        $neighbour = $item::query()
            ->where($parentColumn, $item->{$parentColumn})
            ->where('sort_order', $direction === 'up' ? '<' : '>', $item->sort_order)
            ->orderBy('sort_order', $direction === 'up' ? 'desc' : 'asc')
            ->lockForUpdate()
            ->first();

        if ($neighbour === null) {
            return;
        }

        [$item->sort_order, $neighbour->sort_order] = [$neighbour->sort_order, $item->sort_order];
        $item->save();
        $neighbour->save();
    }

    /** Renumbers the parent's items 1..n after one was removed. */
    public static function close(string $modelClass, string $parentColumn, int $parentId): void
    {
        $modelClass::query()
            ->where($parentColumn, $parentId)
            ->orderBy('sort_order')
            ->get()
            ->each(function (Model $item, int $index) {
                if ($item->sort_order !== $index + 1) {
                    $item->sort_order = $index + 1;
                    $item->save();
                }
            });
    }
}
