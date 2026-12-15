<?php

namespace App\Support\Frontend;

/**
 * Panelerna på containerns översikt — nycklar, förvald ordning och förvald
 * bredd, se [[ADR-0073 Översiktens ordning]] § 3. Den enda listan; ingen
 * tabell håller panelerna. Följer formen i App\Support\Tips.
 *
 * Rutnätets sex paneler med förval och minsta storlek (`TILES`) står bredvid
 * den gamla ordningen, se [[ADR-0126 Översiktens fria rutnät]] § 4.
 */
final class OverviewPanels
{
    public const NARROW = 'narrow';

    public const WIDE = 'wide';

    public const COLUMNS = 12;

    public const MAX_W = 12;

    public const MAX_H = 20;

    public const MAX_Y = 200;

    /**
     * Nyckel => förvald plats och storlek samt minsta storlek, i förvald
     * ordning.
     *
     * @var array<string, array{x: int, y: int, w: int, h: int, min_w: int, min_h: int}>
     */
    public const TILES = [
        'tasks' => ['x' => 0, 'y' => 0, 'w' => 8, 'h' => 8, 'min_w' => 4, 'min_h' => 5],
        'activity' => ['x' => 8, 'y' => 0, 'w' => 4, 'h' => 11, 'min_w' => 3, 'min_h' => 5],
        'costs' => ['x' => 0, 'y' => 8, 'w' => 4, 'h' => 6, 'min_w' => 3, 'min_h' => 5],
        'details' => ['x' => 4, 'y' => 8, 'w' => 4, 'h' => 6, 'min_w' => 3, 'min_h' => 4],
        'items' => ['x' => 0, 'y' => 14, 'w' => 8, 'h' => 7, 'min_w' => 4, 'min_h' => 5],
        'images' => ['x' => 8, 'y' => 11, 'w' => 4, 'h' => 10, 'min_w' => 3, 'min_h' => 4],
    ];

    /**
     * Nyckel => förvald bredd, i förvald ordning.
     *
     * @var array<string, string>
     */
    public const PANELS = [
        'tasks' => self::NARROW,
        'costs' => self::NARROW,
        'details' => self::NARROW,
        'items' => self::WIDE,
        'activity' => self::NARROW,
    ];

    /**
     * @var list<string>
     */
    public const WIDTHS = [self::NARROW, self::WIDE];

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::PANELS);
    }

    public static function knows(string $key): bool
    {
        return array_key_exists($key, self::PANELS);
    }

    public static function defaultWidth(string $key): string
    {
        return self::PANELS[$key];
    }

    /**
     * @return list<string>
     */
    public static function tileKeys(): array
    {
        return array_keys(self::TILES);
    }

    public static function knowsTile(string $key): bool
    {
        return array_key_exists($key, self::TILES);
    }

    /**
     * @return list<array{key: string, x: int, y: int, w: int, h: int}>
     */
    public static function defaultLayout(): array
    {
        $layout = [];

        foreach (self::TILES as $key => $tile) {
            $layout[] = ['key' => $key, 'x' => $tile['x'], 'y' => $tile['y'], 'w' => $tile['w'], 'h' => $tile['h']];
        }

        return $layout;
    }
}
