<?php

namespace App\Support;

use App\Models\Studio;
use App\Models\UserDetail;

class PageLook
{
    public const DEFAULT_SCHEME = '#1A1A2E,#3A3A5C,#ECEBF3';

    /** @var array<string, string|int> */
    public const NEW_ARTIST_DEFAULTS = [
        'page_look_mode' => 'custom',
        'page_look_scheme' => self::DEFAULT_SCHEME,
        'page_box_color' => '#FFFFFF',
        'page_box_effect' => 'solid',
        'page_box_opacity' => 100,
        'page_title_mode' => 'auto',
        'page_text_mode' => 'auto',
        'page_button_mode' => 'auto',
        'page_box_radius' => 'l',
    ];

    /** @var array<string, string> */
    public const LEGACY_COLOR_TO_SCHEME = [
        'default' => '#4B0F8F,#7B3FC4,#F3E8FF',
        'ocean' => '#1565C0,#42A5F5,#E3F0FC',
        'forest' => '#1B7F3B,#3FBF6A,#E4F5EA',
        'coral' => '#E64A19,#FF7043,#FDEBE4',
        'midnight' => '#1A1A2E,#3A3A5C,#ECEBF3',
        'rose' => '#AD1457,#F06292,#FCE4EC',
        'golden' => '#E07000,#FFB300,#FDF0DC',
    ];

    /** @var array<string, string> */
    public const SCHEME_TO_LEGACY = [
        '#4B0F8F,#7B3FC4,#F3E8FF' => 'default',
        '#1565C0,#42A5F5,#E3F0FC' => 'ocean',
        '#1B7F3B,#3FBF6A,#E4F5EA' => 'forest',
        '#E64A19,#FF7043,#FDEBE4' => 'coral',
        '#1A1A2E,#3A3A5C,#ECEBF3' => 'midnight',
        '#E07000,#FFB300,#FDF0DC' => 'golden',
        '#AD1457,#F06292,#FCE4EC' => 'rose',
    ];

    /**
     * Whether the artist has customized My Page appearance (standard or custom).
     * Standard: banner and/or a non-default color scheme.
     * Custom: backgrounds, non-default scheme, or box/text styling beyond new-artist defaults.
     */
    public static function hasCustomizedAppearance(UserDetail $detail): bool
    {
        if (trim((string) ($detail->personal_page_background_image ?? '')) !== '') {
            return true;
        }
        if (trim((string) ($detail->page_bg_desktop ?? '')) !== '') {
            return true;
        }
        if (trim((string) ($detail->page_bg_mobile ?? '')) !== '') {
            return true;
        }

        $scheme = trim((string) ($detail->page_look_scheme ?? ''));
        if ($scheme === '') {
            $legacy = (string) ($detail->personal_page_color ?? '');
            if ($legacy !== '' && ! in_array($legacy, ['default', 'midnight'], true)) {
                return true;
            }
        } elseif ($scheme !== self::DEFAULT_SCHEME) {
            return true;
        }

        if (($detail->page_look_mode ?? '') !== 'custom') {
            return false;
        }

        $defaults = self::NEW_ARTIST_DEFAULTS;
        $effect = (string) ($detail->page_box_effect ?? $defaults['page_box_effect']);
        $opacity = (int) ($detail->page_box_opacity ?? $defaults['page_box_opacity']);
        $box = strtoupper(self::normalizeHex($detail->page_box_color) ?: (string) $defaults['page_box_color']);
        $radius = (string) ($detail->page_box_radius ?? $defaults['page_box_radius']);
        $title = (string) ($detail->page_title_mode ?? $defaults['page_title_mode']);
        $text = (string) ($detail->page_text_mode ?? $defaults['page_text_mode']);
        $btn = (string) ($detail->page_button_mode ?? $defaults['page_button_mode']);

        return $effect !== (string) $defaults['page_box_effect']
            || $opacity !== (int) $defaults['page_box_opacity']
            || $box !== strtoupper((string) $defaults['page_box_color'])
            || $radius !== (string) $defaults['page_box_radius']
            || $title !== (string) $defaults['page_title_mode']
            || $text !== (string) $defaults['page_text_mode']
            || $btn !== (string) $defaults['page_button_mode']
            || self::normalizeHex($detail->page_title_color) !== null
            || self::normalizeHex($detail->page_text_color) !== null
            || self::normalizeHex($detail->page_button_color) !== null;
    }

    /**
     * BPLook-compatible state for the dashboard editor / public page.
     *
     * @return array{mode: string, scheme: string, banner: ?string, c: array<string, mixed>}
     */
    public static function stateFromUserDetail(UserDetail $detail): array
    {
        $scheme = trim((string) ($detail->page_look_scheme ?? ''));
        if ($scheme === '') {
            $legacy = (string) ($detail->personal_page_color ?? 'default');
            $scheme = self::LEGACY_COLOR_TO_SCHEME[$legacy] ?? self::DEFAULT_SCHEME;
        }
        $scheme = self::normalizeScheme($scheme);

        $mode = ($detail->page_look_mode === 'custom') ? 'custom' : 'standard';

        $banner = self::publicUrl($detail->personal_page_background_image);
        $bgD = self::publicUrl($detail->page_bg_desktop);
        $bgM = self::publicUrl($detail->page_bg_mobile);

        return [
            'mode' => $mode,
            'scheme' => $scheme,
            'banner' => $banner,
            'c' => [
                'bgD' => $bgD,
                'bgM' => $bgM,
                'bgLum' => $detail->page_bg_lum !== null ? (float) $detail->page_bg_lum : 0.093,
                'bgAvg' => self::normalizeHex($detail->page_bg_avg) ?: '#A32724',
                'box' => self::normalizeHex($detail->page_box_color) ?: '#FFFFFF',
                'effect' => in_array($detail->page_box_effect, ['solid', 'see', 'glass'], true)
                    ? $detail->page_box_effect
                    : 'glass',
                'op' => max(5, min(95, (int) ($detail->page_box_opacity ?? 22))),
                'title' => in_array($detail->page_title_mode, ['auto', 'black', 'white', 'custom'], true)
                    ? $detail->page_title_mode
                    : 'auto',
                'titleC' => self::normalizeHex($detail->page_title_color) ?: '#FFFFFF',
                'text' => in_array($detail->page_text_mode, ['auto', 'black', 'white', 'custom'], true)
                    ? $detail->page_text_mode
                    : 'auto',
                'textC' => self::normalizeHex($detail->page_text_color) ?: '#FFFFFF',
                'btn' => in_array($detail->page_button_mode, ['auto', 'black', 'white', 'custom'], true)
                    ? $detail->page_button_mode
                    : 'auto',
                'btnC' => self::normalizeHex($detail->page_button_color) ?: '#FFFFFF',
                'radius' => in_array($detail->page_box_radius, ['none', 's', 'm', 'l'], true)
                    ? $detail->page_box_radius
                    : 'l',
            ],
        ];
    }

    /**
     * BPLook-compatible state for a studio page.
     *
     * @return array{mode: string, scheme: string, banner: ?string, c: array<string, mixed>}
     */
    public static function stateFromStudio(Studio $studio): array
    {
        $scheme = trim((string) ($studio->page_look_scheme ?? ''));
        if ($scheme === '') {
            $scheme = self::DEFAULT_SCHEME;
        }
        $scheme = self::normalizeScheme($scheme);

        $mode = ($studio->page_look_mode === 'custom') ? 'custom' : 'standard';

        return [
            'mode' => $mode,
            'scheme' => $scheme,
            'banner' => self::publicUrl($studio->page_banner),
            'c' => [
                'bgD' => self::publicUrl($studio->page_bg_desktop),
                'bgM' => self::publicUrl($studio->page_bg_mobile),
                'bgLum' => $studio->page_bg_lum !== null ? (float) $studio->page_bg_lum : 0.093,
                'bgAvg' => self::normalizeHex($studio->page_bg_avg) ?: '#A32724',
                'box' => self::normalizeHex($studio->page_box_color) ?: '#FFFFFF',
                'effect' => in_array($studio->page_box_effect, ['solid', 'see', 'glass'], true)
                    ? $studio->page_box_effect
                    : 'glass',
                'op' => max(5, min(95, (int) ($studio->page_box_opacity ?? 22))),
                'title' => in_array($studio->page_title_mode, ['auto', 'black', 'white', 'custom'], true)
                    ? $studio->page_title_mode
                    : 'auto',
                'titleC' => self::normalizeHex($studio->page_title_color) ?: '#FFFFFF',
                'text' => in_array($studio->page_text_mode, ['auto', 'black', 'white', 'custom'], true)
                    ? $studio->page_text_mode
                    : 'auto',
                'textC' => self::normalizeHex($studio->page_text_color) ?: '#FFFFFF',
                'btn' => in_array($studio->page_button_mode, ['auto', 'black', 'white', 'custom'], true)
                    ? $studio->page_button_mode
                    : 'auto',
                'btnC' => self::normalizeHex($studio->page_button_color) ?: '#FFFFFF',
                'radius' => in_array($studio->page_box_radius, ['none', 's', 'm', 'l'], true)
                    ? $studio->page_box_radius
                    : 'l',
            ],
        ];
    }

    /**
     * Columns to persist from a BPLook state (relative storage paths already resolved).
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public static function columnsFromState(array $state, ?string $bannerPath, ?string $bgDPath, ?string $bgMPath): array
    {
        $look = self::normalizedLookColumns($state, $bgDPath, $bgMPath);
        $legacy = self::SCHEME_TO_LEGACY[$look['page_look_scheme']] ?? 'default';

        return array_merge($look, [
            'personal_page_color' => $legacy,
            'personal_page_background_image' => $bannerPath,
        ]);
    }

    /**
     * Studio columns from a BPLook state (uses page_banner, not personal_page_*).
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public static function columnsFromStudioState(array $state, ?string $bannerPath, ?string $bgDPath, ?string $bgMPath): array
    {
        $look = self::normalizedLookColumns($state, $bgDPath, $bgMPath);

        return [
            'page_look_mode' => $look['page_look_mode'],
            'page_look_scheme' => $look['page_look_scheme'],
            'page_banner' => $bannerPath,
            'page_bg_desktop' => $look['page_bg_desktop'],
            'page_bg_mobile' => $look['page_bg_mobile'],
            'page_bg_lum' => $look['page_bg_lum'],
            'page_bg_avg' => $look['page_bg_avg'],
            'page_box_color' => $look['page_box_color'],
            'page_box_effect' => $look['page_box_effect'],
            'page_box_opacity' => $look['page_box_opacity'],
            'page_title_mode' => $look['page_title_mode'],
            'page_title_color' => $look['page_title_color'],
            'page_text_mode' => $look['page_text_mode'],
            'page_text_color' => $look['page_text_color'],
            'page_button_mode' => $look['page_button_mode'],
            'page_button_color' => $look['page_button_color'],
            'page_box_radius' => $look['page_box_radius'],
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private static function normalizedLookColumns(array $state, ?string $bgDPath, ?string $bgMPath): array
    {
        $scheme = trim((string) ($state['scheme'] ?? self::DEFAULT_SCHEME));
        if ($scheme === '') {
            $scheme = self::DEFAULT_SCHEME;
        }
        $scheme = self::normalizeScheme($scheme);

        $c = is_array($state['c'] ?? null) ? $state['c'] : [];
        $mode = ($state['mode'] ?? 'standard') === 'custom' ? 'custom' : 'standard';

        $effect = in_array($c['effect'] ?? '', ['solid', 'see', 'glass'], true) ? $c['effect'] : 'glass';
        $title = in_array($c['title'] ?? '', ['auto', 'black', 'white', 'custom'], true) ? $c['title'] : 'auto';
        $text = in_array($c['text'] ?? '', ['auto', 'black', 'white', 'custom'], true) ? $c['text'] : 'auto';
        $btn = in_array($c['btn'] ?? '', ['auto', 'black', 'white', 'custom'], true) ? $c['btn'] : 'auto';
        $radius = in_array($c['radius'] ?? '', ['none', 's', 'm', 'l'], true) ? $c['radius'] : 'l';

        return [
            'page_look_mode' => $mode,
            'page_look_scheme' => $scheme,
            'page_bg_desktop' => $bgDPath,
            'page_bg_mobile' => $bgMPath,
            'page_bg_lum' => isset($c['bgLum']) ? round((float) $c['bgLum'], 5) : null,
            'page_bg_avg' => self::normalizeHex($c['bgAvg'] ?? null),
            'page_box_color' => self::normalizeHex($c['box'] ?? '#FFFFFF') ?: '#FFFFFF',
            'page_box_effect' => $effect,
            'page_box_opacity' => max(5, min(95, (int) ($c['op'] ?? 22))),
            'page_title_mode' => $title,
            'page_title_color' => self::normalizeHex($c['titleC'] ?? '#FFFFFF'),
            'page_text_mode' => $text,
            'page_text_color' => self::normalizeHex($c['textC'] ?? '#FFFFFF'),
            'page_button_mode' => $btn,
            'page_button_color' => self::normalizeHex($c['btnC'] ?? '#FFFFFF'),
            'page_box_radius' => $radius,
        ];
    }

    /**
     * Resolve CTA / primary button label color from look state.
     * Auto contrasts against the scheme primary (button fill).
     */
    public static function buttonTextColorFromState(array $state): string
    {
        if (($state['mode'] ?? 'standard') !== 'custom') {
            [$primary] = self::schemeParts($state['scheme'] ?? self::DEFAULT_SCHEME);

            return self::contrastPick(self::relativeLuminance($primary));
        }

        $style = self::boxStyleFromState($state);

        return $style['btn'];
    }

    /**
     * CSS values for Custom profile box (mirrors BPLook.style).
     *
     * @return array{
     *   bg:string,blur:string,radius:string,title:string,text:string,btn:string,
     *   sub:string,line:string,chip:string,border:string,pageBg:string,bgImage:?string,bgImageMobile:?string
     * }
     */
    public static function boxStyleFromState(array $state): array
    {
        $c = is_array($state['c'] ?? null) ? $state['c'] : [];
        [$primary, $mid] = self::schemeParts($state['scheme'] ?? self::DEFAULT_SCHEME);
        $boxHex = self::normalizeHex($c['box'] ?? '#FFFFFF') ?: '#FFFFFF';
        $effect = in_array($c['effect'] ?? '', ['solid', 'see', 'glass'], true) ? $c['effect'] : 'glass';
        $op = max(5, min(95, (int) ($c['op'] ?? 22)));
        $opacity = $effect === 'solid' ? 1.0 : ($op / 100);
        $radiusKey = in_array($c['radius'] ?? '', ['none', 's', 'm', 'l'], true) ? $c['radius'] : 'l';
        $radiusMap = ['none' => 0, 's' => 10, 'm' => 18, 'l' => 28];
        $radius = ($radiusMap[$radiusKey] ?? 28) . 'px';

        $boxLum = self::relativeLuminance($boxHex);
        $hasBg = filled($c['bgD'] ?? null) || filled($c['bgM'] ?? null);
        $bgLum = $hasBg
            ? (float) ($c['bgLum'] ?? 0.093)
            : self::relativeLuminance($primary);
        $L = ($opacity * $boxLum) + ((1 - $opacity) * $bgLum);
        $auto = self::contrastPick($L);

        $titleMode = in_array($c['title'] ?? '', ['auto', 'black', 'white', 'custom'], true) ? $c['title'] : 'auto';
        $textMode = in_array($c['text'] ?? '', ['auto', 'black', 'white', 'custom'], true) ? $c['text'] : 'auto';
        $btnMode = in_array($c['btn'] ?? '', ['auto', 'black', 'white', 'custom'], true) ? $c['btn'] : 'auto';

        $title = match ($titleMode) {
            'black' => '#111111',
            'white' => '#FFFFFF',
            'custom' => self::normalizeHex($c['titleC'] ?? '#FFFFFF') ?: '#FFFFFF',
            default => $auto,
        };
        $text = match ($textMode) {
            'black' => '#111111',
            'white' => '#FFFFFF',
            'custom' => self::normalizeHex($c['textC'] ?? '#FFFFFF') ?: '#FFFFFF',
            default => $auto,
        };
        $btnFillLum = self::relativeLuminance($primary);
        $btnAuto = self::contrastPick($btnFillLum);
        $btn = match ($btnMode) {
            'black' => '#111111',
            'white' => '#FFFFFF',
            'custom' => self::normalizeHex($c['btnC'] ?? '#FFFFFF') ?: '#FFFFFF',
            default => $btnAuto,
        };

        $rgb = self::hexToRgb($boxHex);
        $bg = 'rgba(' . $rgb[0] . ',' . $rgb[1] . ',' . $rgb[2] . ',' . $opacity . ')';
        $isWhiteText = strtoupper($text) === '#FFFFFF';

        $bgD = trim((string) ($c['bgD'] ?? ''));
        $bgM = trim((string) ($c['bgM'] ?? ''));
        $pageBg = $hasBg
            ? (trim((string) ($c['bgAvg'] ?? '')) ?: '#222222')
            : $primary;

        return [
            'bg' => $bg,
            'blur' => $effect === 'glass' ? 'blur(18px) saturate(140%)' : 'none',
            'radius' => $radius,
            'title' => $title,
            'text' => $text,
            'btn' => $btn,
            'sub' => $isWhiteText ? 'rgba(255,255,255,.78)' : 'rgba(17,17,17,.68)',
            'line' => $isWhiteText ? 'rgba(255,255,255,.22)' : 'rgba(17,17,17,.12)',
            'chip' => $isWhiteText ? 'rgba(255,255,255,.16)' : 'rgba(17,17,17,.07)',
            'border' => $effect === 'solid'
                ? 'transparent'
                : ($isWhiteText ? 'rgba(255,255,255,.28)' : 'rgba(255,255,255,.55)'),
            'pageBg' => $pageBg,
            'bgImage' => $bgD !== '' ? $bgD : ($bgM !== '' ? $bgM : null),
            'bgImageMobile' => $bgM !== '' ? $bgM : ($bgD !== '' ? $bgD : null),
            'schemeMid' => $mid,
        ];
    }

    /**
     * @return array{0:int,1:int,2:int}
     */
    private static function hexToRgb(string $hex): array
    {
        $hex = ltrim(self::normalizeHex($hex) ?: '#000000', '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }

    private static function relativeLuminance(string $hex): float
    {
        [$r, $g, $b] = self::hexToRgb($hex);
        $toLin = static function (float $v): float {
            $v /= 255;

            return $v <= 0.04045 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4);
        };

        return 0.2126 * $toLin($r) + 0.7152 * $toLin($g) + 0.0722 * $toLin($b);
    }

    private static function contrastPick(float $L): string
    {
        $contrastWhite = (1.0 + 0.05) / ($L + 0.05);
        $contrastBlack = ($L + 0.05) / 0.05;

        return $contrastWhite >= $contrastBlack ? '#FFFFFF' : '#111111';
    }

    public static function publicUrl(?string $relativePath): ?string
    {
        $relativePath = trim((string) $relativePath);
        if ($relativePath === '') {
            return null;
        }
        if (str_starts_with($relativePath, 'http://') || str_starts_with($relativePath, 'https://') || str_starts_with($relativePath, 'data:')) {
            return $relativePath;
        }

        return asset(ltrim($relativePath, '/'));
    }

    public static function normalizeHex(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/', $value)) {
            return strtoupper(strlen($value) === 4
                ? '#' . $value[1] . $value[1] . $value[2] . $value[2] . $value[3] . $value[3]
                : $value);
        }
        if (preg_match('/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/i', $value, $m)) {
            return sprintf('#%02X%02X%02X', (int) $m[1], (int) $m[2], (int) $m[3]);
        }

        return null;
    }

    /**
     * Split a look scheme into primary / mid / tint colors.
     * Handles both "#hex,#hex,#hex" and custom schemes that used rgb(...) with commas.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    public static function schemeParts(?string $scheme, string $fallback = self::DEFAULT_SCHEME): array
    {
        $scheme = trim((string) $scheme);
        if ($scheme === '') {
            $scheme = $fallback;
        }

        $raw = [];
        if (preg_match_all('/#(?:[0-9A-Fa-f]{3}|[0-9A-Fa-f]{6}|[0-9A-Fa-f]{8})\b|rgba?\(\s*\d+\s*,\s*\d+\s*,\s*\d+(?:\s*,\s*[\d.]+)?\s*\)/i', $scheme, $matches)) {
            $raw = $matches[0];
        } else {
            $raw = array_values(array_filter(array_map('trim', explode(',', $scheme))));
        }

        $parts = [];
        foreach ($raw as $color) {
            $hex = self::normalizeHex($color);
            if ($hex !== null) {
                $parts[] = $hex;
            }
        }

        if ($parts === []) {
            return ['#1A1A2E', '#3A3A5C', '#ECEBF3'];
        }

        $primary = $parts[0];
        $mid = $parts[1] ?? $primary;
        $tint = $parts[2] ?? '#ECEBF3';

        return [$primary, $mid, $tint];
    }

    /**
     * Normalize a scheme string to "#HEX,#HEX,#HEX".
     */
    public static function normalizeScheme(?string $scheme, string $fallback = self::DEFAULT_SCHEME): string
    {
        return implode(',', self::schemeParts($scheme, $fallback));
    }

    /**
     * Theme colors for the current public page (standard layout).
     *
     * @return array{primary: string, bg: string}
     */
    public static function themeColors(UserDetail $detail): array
    {
        $scheme = trim((string) ($detail->page_look_scheme ?? ''));
        if ($scheme === '') {
            $legacy = (string) ($detail->personal_page_color ?? 'default');
            $scheme = self::LEGACY_COLOR_TO_SCHEME[$legacy] ?? self::DEFAULT_SCHEME;
        }
        [$primary, $bg] = self::schemeParts($scheme);

        return [
            'primary' => $primary,
            'bg' => $bg,
        ];
    }
}
