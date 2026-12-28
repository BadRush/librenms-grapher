<?php

declare(strict_types=1);

namespace BadRush\Grapher\Support;

/**
 * Curated non-neon NOC graph color palettes with Dark & Light theme tuning
 * and optional custom IN/OUT hex overrides. Mirrors `resources/js/shared/format.ts`.
 */
final class GraphPalette
{
    public const string DEFAULT_PALETTE = 'sage-slate';

    public const string DEFAULT_STYLE = 'gradient';

    public const string DEFAULT_CURVE = 'smooth';

    public const string DEFAULT_LINE_WIDTH = 'normal';

    /** @var list<string> */
    public const array VALID_STYLES = [
        'gradient',
        'in-fill-out-line',
        'mirrored',
        'lines',
    ];

    /** @var list<string> */
    public const array VALID_CURVES = [
        'smooth',
        'linear',
    ];

    /** @var list<string> */
    public const array VALID_LINE_WIDTHS = [
        'thin',
        'normal',
        'bold',
    ];

    /** @var list<string> */
    public const array VALID_PALETTES = [
        'sage-slate',
        'nord-matte',
        'ocean-indigo',
        'eucalyptus-sand',
        'steel-terracotta',
        'olive-lavender',
        'classic',
        'custom',
    ];

    /**
     * @var array<string, array{
     *     dark: array{in: string, out: string, p95: string},
     *     light: array{in: string, out: string, p95: string}
     * }>
     */
    private const array PRESETS = [
        'sage-slate' => [
            'dark' => ['in' => '#4ea878', 'out' => '#5b9bd5', 'p95' => '#cc7070'],
            'light' => ['in' => '#2f855a', 'out' => '#316ea8', 'p95' => '#c55353'],
        ],
        'nord-matte' => [
            'dark' => ['in' => '#7eb589', 'out' => '#7aa2cc', 'p95' => '#bf616a'],
            'light' => ['in' => '#4d875c', 'out' => '#466f9e', 'p95' => '#b84a54'],
        ],
        'ocean-indigo' => [
            'dark' => ['in' => '#4ca6a8', 'out' => '#7d88d6', 'p95' => '#cf7a7a'],
            'light' => ['in' => '#2c7a7b', 'out' => '#4c56a8', 'p95' => '#c55353'],
        ],
        'eucalyptus-sand' => [
            'dark' => ['in' => '#52a380', 'out' => '#d19a57', 'p95' => '#c96f6f'],
            'light' => ['in' => '#2f7f5f', 'out' => '#b37429', 'p95' => '#bf4f4f'],
        ],
        'steel-terracotta' => [
            'dark' => ['in' => '#5d98cc', 'out' => '#d17b6b', 'p95' => '#cfa15a'],
            'light' => ['in' => '#336ea1', 'out' => '#b55444', 'p95' => '#b37e2e'],
        ],
        'olive-lavender' => [
            'dark' => ['in' => '#7da874', 'out' => '#9a84cc', 'p95' => '#cc7474'],
            'light' => ['in' => '#4f7d46', 'out' => '#6d54a3', 'p95' => '#bf4f4f'],
        ],
        'classic' => [
            'dark' => ['in' => '#22c55e', 'out' => '#38bdf8', 'p95' => '#e06c75'],
            'light' => ['in' => '#15803d', 'out' => '#2563eb', 'p95' => '#dc2626'],
        ],
    ];

    public static function normalizePalette(?string $name): string
    {
        $clean = is_string($name) ? strtolower(trim($name)) : '';

        return in_array($clean, self::VALID_PALETTES, true) ? $clean : self::DEFAULT_PALETTE;
    }

    public static function normalizeStyle(?string $style): string
    {
        $clean = is_string($style) ? strtolower(trim($style)) : '';

        return in_array($clean, self::VALID_STYLES, true) ? $clean : self::DEFAULT_STYLE;
    }

    public static function normalizeCurve(?string $curve): string
    {
        $clean = is_string($curve) ? strtolower(trim($curve)) : '';

        return in_array($clean, self::VALID_CURVES, true) ? $clean : self::DEFAULT_CURVE;
    }

    public static function normalizeLineWidth(?string $width): string
    {
        $clean = is_string($width) ? strtolower(trim($width)) : '';

        return in_array($clean, self::VALID_LINE_WIDTHS, true) ? $clean : self::DEFAULT_LINE_WIDTH;
    }

    public static function gdLineThickness(string $lineWidth): int
    {
        return match (self::normalizeLineWidth($lineWidth)) {
            'thin' => 1,
            'bold' => 3,
            default => 2,
        };
    }

    public static function sanitizeHex(?string $hex): ?string
    {
        if (! is_string($hex)) {
            return null;
        }
        $clean = trim($hex);
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $clean) !== 1) {
            return null;
        }

        return strtolower($clean);
    }

    /**
     * @return array{in: string, out: string, p95: string}
     */
    public static function resolveHex(
        string $paletteName,
        string $theme,
        ?string $customIn = null,
        ?string $customOut = null,
    ): array {
        $mode = $theme === 'light' ? 'light' : 'dark';
        $norm = self::normalizePalette($paletteName);

        if ($norm === 'custom') {
            $base = self::PRESETS[self::DEFAULT_PALETTE][$mode];

            return [
                'in' => self::sanitizeHex($customIn) ?? $base['in'],
                'out' => self::sanitizeHex($customOut) ?? $base['out'],
                'p95' => $base['p95'],
            ];
        }

        return self::PRESETS[$norm][$mode];
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    public static function hexToRgb(string $hex): array
    {
        $clean = ltrim(trim($hex), '#');
        if (strlen($clean) !== 6 || ! ctype_xdigit($clean)) {
            return [78, 168, 120];
        }

        return [
            (int) hexdec(substr($clean, 0, 2)),
            (int) hexdec(substr($clean, 2, 2)),
            (int) hexdec(substr($clean, 4, 2)),
        ];
    }
}
