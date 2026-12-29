<?php

namespace App\Support;

/** Units of capacity and output. Units of one group are converted into each other. */
class Units
{
    public const GROUPS = [
        'Weight' => ['g' => 1, 'kg' => 1000, 'quintal' => 100000, 'tonne' => 1000000],
        'Volume' => ['ml' => 1, 'litre' => 1000, 'kl' => 1000000],
        'Length' => ['cm' => 1, 'ft' => 30.48, 'm' => 100],
        'Pieces' => ['pcs' => 1, 'dozen' => 12, 'thousand' => 1000],
    ];

    /** Counted as they are. */
    public const OTHER = ['tray', 'box', 'bag', 'bottle', 'strip', 'drum'];

    /** What the capacity stands for. */
    public const BASIS = ['batch' => 'in one batch', 'hour' => 'every hour', 'minute' => 'every minute', 'day' => 'every day'];

    /** @return array<string, array<string>> for a grouped select */
    public static function options(?string $also = null): array
    {
        $out = array_map('array_keys', self::GROUPS) + ['Other' => self::OTHER];
        if ($also && !in_array($also, array_merge(...array_values($out)), true)) {
            $out['Other'][] = $also;
        }
        return $out;
    }

    /** Units somebody may type for a machine rated in $unit, its own first. */
    public static function like(?string $unit): array
    {
        foreach (self::GROUPS as $units) {
            if (isset($units[$unit])) {
                return array_values(array_unique([$unit, ...array_keys($units)]));
            }
        }
        return $unit ? [$unit] : array_merge(...array_values(self::options()));
    }

    public static function convert(float $quantity, ?string $from, ?string $to): ?float
    {
        if (!$from || !$to || $from === $to) {
            return $quantity;
        }
        foreach (self::GROUPS as $units) {
            if (isset($units[$from], $units[$to])) {
                return round($quantity * $units[$from] / $units[$to], 4);
            }
        }
        return null;
    }

    /**
     * Every way of writing a capacity becomes "so much in so many hours", which efficiency is worked out from.
     * @return array{0:?float,1:?float} [quantity, hours]
     */
    public static function rating(?float $capacity, ?string $basis, ?float $hours): array
    {
        if (!$capacity) {
            return [null, null];
        }
        return match ($basis) {
            'hour'   => [$capacity, 1.0],
            'minute' => [$capacity * 60, 1.0],
            'day'    => [$capacity, $hours ?: 8.0],
            default  => [$capacity, $hours ?: null],
        };
    }

    /** "200 kg in one batch (8 h)", "500 litre every hour" */
    public static function text(?float $capacity, ?string $unit, ?string $basis, ?float $hours): string
    {
        if (!$capacity) {
            return 'Capacity not set';
        }
        $size = indian_number($capacity, floor($capacity) == $capacity ? 0 : 2) . ' ' . $unit . ' ' . (self::BASIS[$basis] ?? self::BASIS['batch']);
        return match ($basis) {
            'hour', 'minute' => $size,
            'day'   => $size . ' (' . (($hours ?: 8) + 0) . ' h)',
            default => $size . ($hours ? ' (' . ($hours + 0) . ' h)' : ''),
        };
    }
}
