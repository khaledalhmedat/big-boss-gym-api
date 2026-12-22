<?php

namespace App\Support\Http\Export;

use Illuminate\Http\Response;

/**
 * ?format=csv on the reports (spec §1): UTF-8 with a BOM, the same columns as the JSON rows.
 *
 * Nested objects become one cell: their name or label ({ id, name } → name), and a per-currency
 * amount { SYP, USD } becomes "SYP 1000.00 | USD 20.00". At most MAX_ROWS rows.
 */
class Csv
{
    public const MAX_ROWS = 5000;

    /** @param  iterable<array<string, mixed>>  $rows */
    public static function download(string $name, iterable $rows): Response
    {
        $rows = array_slice(collect($rows)->values()->all(), 0, self::MAX_ROWS);

        $out = fopen('php://temp', 'r+');
        if ($rows !== []) {
            fputcsv($out, array_keys($rows[0]), escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::cell(...), array_values($row)), escape: '');
            }
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return response("\xEF\xBB\xBF".$csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'.csv"',
        ]);
    }

    private static function cell(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? '1' : '0',
            $value === null => '',
            is_array($value) && array_key_exists('name', $value) => (string) $value['name'],
            is_array($value) && array_key_exists('label', $value) => (string) $value['label'],
            is_array($value) && array_key_exists('SYP', $value) => collect($value)->map(fn ($v, $k) => "{$k} {$v}")->implode(' | '),
            is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE),
            default => (string) $value,
        };
    }
}
