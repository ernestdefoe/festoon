<?php

namespace ErnestDefoe\Festoon\Look;

use ErnestDefoe\Festoon\Style\Svg;

/**
 * One look, its stored changes laid over its defaults and every value checked.
 *
 * Values that reach CSS — colours and the stripe list — are only ever accepted
 * as #rrggbb, and every decoration name is checked against its allow-list, so
 * nothing an administrator saves can break out of the stylesheet.
 */
final class Look
{
    /** What a new look of the administrator's own starts as. */
    public const CUSTOM_DEFAULTS = [
        'date' => ['type' => 'range', 'from' => '01-01', 'to' => '01-01'],
        'primary' => '#536f90', 'secondary' => '#536f90', 'garland' => 'none', 'ornament' => 'none',
        'corner' => 'none', 'hat' => 'none', 'trim' => 'none', 'effect' => 'none', 'emoji' => '', 'svg' => '',
    ];

    /** @param array<string, mixed> $data */
    private function __construct(public readonly string $id, private array $data)
    {
    }

    /**
     * @param array<string, mixed> $defaults
     * @param array<string, mixed> $changes
     */
    public static function make(string $id, array $defaults, array $changes): self
    {
        $group = (string) $defaults['group'];
        $d = $defaults + ['before' => 0, 'after' => 0, 'sky' => null];

        $d['enabled'] = (bool) ($changes['enabled'] ?? Catalogue::defaultEnabled($group));
        $d['priority'] = self::int($changes['priority'] ?? null, Catalogue::defaultPriority($group), 0, 100);
        $d['before'] = self::int($changes['before'] ?? null, (int) $d['before'], 0, 60);
        $d['after'] = self::int($changes['after'] ?? null, (int) $d['after'], 0, 60);

        $d['date'] = self::cleanDate($d['date'], $changes);

        foreach (['primary', 'secondary'] as $c) {
            $d[$c] = self::color($changes[$c] ?? null) ?? $d[$c];
        }

        // A value off its list falls back to the first default here, or 'none'.
        $fallback = ['speed' => 'normal', 'intensity' => 'normal', 'strength' => 's100', 'area' => 'page'];
        $d += ['motion' => 'none'] + $fallback;
        $slots = [
            'garland' => Catalogue::GARLANDS, 'ornament' => Catalogue::ORNAMENTS, 'corner' => Catalogue::CORNERS, 'hat' => Catalogue::HATS,
            'effect' => Catalogue::EFFECTS, 'motion' => Catalogue::MOTIONS, 'speed' => Catalogue::SPEEDS, 'intensity' => Catalogue::INTENSITIES,
            'strength' => Catalogue::STRENGTHS, 'area' => Catalogue::AREAS,
        ];
        foreach ($slots as $slot => $allowed) {
            $value = $changes[$slot] ?? $d[$slot];
            $d[$slot] = in_array($value, $allowed, true) ? $value : ($fallback[$slot] ?? 'none');
        }

        $d['trim'] = self::cleanTrim($changes['trim'] ?? $d['trim']);
        $d['emoji'] = self::cleanEmoji($changes['emoji'] ?? $d['emoji'] ?? '');
        // Kept as typed; Style\Svg cleans it when the stylesheet is written.
        $svg = $changes['svg'] ?? $d['svg'] ?? '';
        $d['svg'] = is_string($svg) && strlen($svg) <= Svg::MAX ? $svg : '';
        $d['size'] = self::int($changes['size'] ?? null, 36, 16, 64);
        // A discussion to pin while the look is up (Pin\Pinner); 0 for none.
        $d['pin'] = self::int($changes['pin'] ?? null, 0, 0, 2147483647);
        $d['name'] = mb_substr(trim(strip_tags((string) ($changes['name'] ?? ''))), 0, 60);

        if ($d['effect'] === 'fireworks' && ! is_array($d['sky'])) {
            $d['sky'] = [$d['primary'], $d['secondary'], '#ffffff', '#ffd54f'];
        }

        return new self($id, $d);
    }

    public function group(): string
    {
        return $this->data['group'];
    }

    public function enabled(): bool
    {
        return $this->data['enabled'];
    }

    public function priority(): int
    {
        return $this->data['priority'];
    }

    /** The administrator's name for their own look; built-ins are named by translation. */
    public function name(): string
    {
        return $this->data['name'];
    }

    /** @return array<string, mixed> */
    public function date(): array
    {
        return $this->data['date'];
    }

    /** @return array<string, mixed>|null */
    public function until(): ?array
    {
        return $this->data['until'] ?? null;
    }

    public function before(): int
    {
        return $this->data['before'];
    }

    public function after(): int
    {
        return $this->data['after'];
    }

    /**
     * A range's ends, or a fixed-date holiday moved to the day a country
     * keeps it, like Christmas on December 24. Other rules are not editable.
     *
     * @param array<string, mixed> $date
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private static function cleanDate(array $date, array $changes): array
    {
        $ends = match ($date['type'] ?? '') {
            'range' => ['from', 'to'],
            'date' => ['md'],
            default => [],
        };

        foreach ($ends as $end) {
            $md = (string) ($changes[$end] ?? '');
            if (preg_match('/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $md)) {
                $date[$end] = $md;
            }
        }

        return $date;
    }

    public function get(string $slot): string
    {
        return (string) $this->data[$slot];
    }

    /** Pixel size of an emoji or picture of the administrator's own beside the forum's name. */
    public function size(): int
    {
        return $this->data['size'];
    }

    /** The discussion to pin while this look is up, or 0. */
    public function pin(): int
    {
        return $this->data['pin'];
    }

    /**
     * Whether something is drawn beside the forum's name: a built-in piece,
     * or an emoji or picture that was actually given.
     */
    public function hasHeaderPiece(): bool
    {
        return match ($this->get('ornament')) {
            'none' => false,
            'emoji' => $this->get('emoji') !== '',
            'svg' => trim($this->get('svg')) !== '',
            default => true,
        };
    }

    /** @return 'none'|'snow'|list<string> */
    public function trim(): string|array
    {
        return $this->data['trim'];
    }

    /** @return list<string> */
    public function sky(): array
    {
        return array_values(array_filter(array_map([self::class, 'color'], (array) $this->data['sky'])));
    }

    /** Everything the admin page shows and edits. @return array<string, mixed> */
    public function toArray(): array
    {
        return ['id' => $this->id] + $this->data;
    }

    public static function color(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/i', $value) ? strtolower($value) : null;
    }

    /** @return 'none'|'snow'|list<string> */
    private static function cleanTrim(mixed $value): string|array
    {
        if ($value === 'snow' || $value === 'none') {
            return $value;
        }

        $colors = is_array($value) ? ($value['stripe'] ?? $value) : [];
        $colors = array_values(array_filter(array_map([self::class, 'color'], (array) $colors)));

        return $colors ? array_slice($colors, 0, 4) : 'none';
    }

    /**
     * The administrator's emoji or symbol: up to sixteen code points (a family or a flag emoji is several), no spaces
     * or control characters. Decorations writes each one as a CSS escape, so
     * whatever survives here still cannot end the string it is put in.
     */
    private static function cleanEmoji(mixed $value): string
    {
        $clean = is_string($value) ? preg_replace('/[\p{Cc}\p{Z}]/u', '', $value) : null;

        return $clean ? mb_substr($clean, 0, 16) : '';
    }

    private static function int(mixed $value, int $default, int $min, int $max): int
    {
        return is_numeric($value) ? max($min, min($max, (int) $value)) : $default;
    }
}
