<?php
declare(strict_types=1);

namespace Iam;

/**
 * 主题色：根据设置中的主色派生全套界面变量（浅色 / 深色）。
 */
final class Theme
{
    public const DEFAULT_COLOR = '#2b46f0';

    public const PRESETS = [
        '#2b46f0' => '钴蓝',
        '#5948f6' => '靛紫',
        '#0e9f8a' => '松石绿',
        '#16a34a' => '翡翠绿',
        '#d97706' => '琥珀橙',
        '#e0457b' => '玫瑰粉',
        '#dc2626' => '朱砂红',
        '#475569' => '石墨灰',
    ];

    public static function normalize(string $color): string
    {
        $color = strtolower(trim($color));
        if (preg_match('/^#[0-9a-f]{6}$/', $color) === 1) {
            return $color;
        }
        if (preg_match('/^[0-9a-f]{6}$/', $color) === 1) {
            return '#' . $color;
        }
        return self::DEFAULT_COLOR;
    }

    public static function current(): string
    {
        if (!is_installed()) {
            return self::DEFAULT_COLOR;
        }
        return self::normalize((string) setting('theme_color', self::DEFAULT_COLOR));
    }

    /**
     * @return array{0:int,1:int,2:int}
     */
    private static function rgb(string $hex): array
    {
        $hex = ltrim(self::normalize($hex), '#');
        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }

    private static function hex(int $r, int $g, int $b): string
    {
        return sprintf(
            '#%02x%02x%02x',
            max(0, min(255, $r)),
            max(0, min(255, $g)),
            max(0, min(255, $b))
        );
    }

    private static function mix(string $hex, string $target, float $weight): string
    {
        [$r, $g, $b] = self::rgb($hex);
        [$tr, $tg, $tb] = self::rgb($target);
        return self::hex(
            (int) round($r + ($tr - $r) * $weight),
            (int) round($g + ($tg - $g) * $weight),
            (int) round($b + ($tb - $b) * $weight)
        );
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = self::rgb($hex);
        $channel = static function (int $value): float {
            $value /= 255;
            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        };
        return 0.2126 * $channel($r) + 0.7152 * $channel($g) + 0.0722 * $channel($b);
    }

    /**
     * @return array{accent:string,hover:string,ink:string,bright:string,soft:string,focus:string,rgb:string}
     */
    public static function palette(string $color, bool $dark): array
    {
        $base = self::normalize($color);
        if ($dark) {
            $accent = self::mix($base, '#ffffff', 0.08);
            $guard = 0;
            while (self::luminance($accent) > 0.28 && $guard < 24) {
                $accent = self::mix($accent, '#000000', 0.12);
                $guard++;
            }
            $hover = self::mix($accent, '#ffffff', 0.14);
            $ink = self::mix($base, '#ffffff', 0.44);
            $guard = 0;
            while (self::luminance($ink) < 0.46 && $guard < 24) {
                $ink = self::mix($ink, '#ffffff', 0.12);
                $guard++;
            }
            $bright = self::mix($base, '#ffffff', 0.5);
            [$r, $g, $b] = self::rgb($base);
            $soft = sprintf('rgba(%d, %d, %d, 0.18)', $r, $g, $b);
            $focus = sprintf('0 0 0 3px rgba(%d, %d, %d, 0.44)', $r, $g, $b);
        } else {
            $accent = $base;
            $guard = 0;
            while (self::luminance($accent) > 0.34 && $guard < 24) {
                $accent = self::mix($accent, '#000000', 0.12);
                $guard++;
            }
            $hover = self::mix($accent, '#000000', 0.16);
            $ink = self::mix($base, '#000000', 0.14);
            $guard = 0;
            while (self::luminance($ink) > 0.22 && $guard < 24) {
                $ink = self::mix($ink, '#000000', 0.12);
                $guard++;
            }
            $bright = self::mix($base, '#ffffff', 0.36);
            [$r, $g, $b] = self::rgb($base);
            $soft = sprintf('rgba(%d, %d, %d, 0.12)', $r, $g, $b);
            $focus = sprintf('0 0 0 3px rgba(%d, %d, %d, 0.28)', $r, $g, $b);
        }

        [$r, $g, $b] = self::rgb($base);
        return [
            'accent' => $accent,
            'hover' => $hover,
            'ink' => $ink,
            'bright' => $bright,
            'soft' => $soft,
            'focus' => $focus,
            'rgb' => sprintf('%d, %d, %d', $r, $g, $b),
        ];
    }

    public static function css(): string
    {
        $color = self::current();
        $light = self::palette($color, false);
        $dark = self::palette($color, true);
        $rgb = $light['rgb'];

        $lightRule = ':root{'
            . '--accent:' . $light['accent'] . ';'
            . '--accent-hover:' . $light['hover'] . ';'
            . '--accent-ink:' . $light['ink'] . ';'
            . '--accent-bright:' . $light['bright'] . ';'
            . '--accent-soft:' . $light['soft'] . ';'
            . '--accent-rgb:' . $rgb . ';'
            . '--focus:' . $light['focus'] . ';'
            . '--bg-grad:radial-gradient(1100px 560px at 86% -8%,rgba(' . $rgb . ',0.12),transparent 62%),radial-gradient(820px 480px at -8% 102%,rgba(255,178,26,0.11),transparent 58%);'
            . '}';

        $darkRule = 'html[data-theme="dark"]{'
            . '--accent:' . $dark['accent'] . ';'
            . '--accent-hover:' . $dark['hover'] . ';'
            . '--accent-ink:' . $dark['ink'] . ';'
            . '--accent-bright:' . $dark['bright'] . ';'
            . '--accent-soft:' . $dark['soft'] . ';'
            . '--accent-rgb:' . $rgb . ';'
            . '--focus:' . $dark['focus'] . ';'
            . '--bg-grad:radial-gradient(1100px 560px at 86% -8%,rgba(' . $rgb . ',0.18),transparent 62%),radial-gradient(820px 480px at -8% 102%,rgba(255,178,26,0.07),transparent 58%);'
            . '}';

        // 登录 / 注册分屏页使用独立的 --e-violet 系列变量，这里同步映射到主题色。
        $entryRule = '.entry-shell{'
            . '--e-violet:' . $light['accent'] . ';'
            . '--e-violet-deep:' . $light['hover'] . ';'
            . '--e-violet-light:' . $light['bright'] . ';'
            . '}'
            . '.entry-showcase::before{background:radial-gradient(640px 460px at 92% -4%,rgba(' . $rgb . ',0.58),transparent 64%),radial-gradient(520px 420px at -6% 104%,rgba(26,182,201,0.25),transparent 62%),linear-gradient(158deg,#0d0f2c 28%,#151845 100%);}';

        return $lightRule . $darkRule . $entryRule;
    }
}
