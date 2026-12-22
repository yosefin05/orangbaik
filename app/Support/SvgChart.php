<?php

namespace App\Support;

/**
 * Chart SVG server-side (tanpa library/CDN, tanpa data dummy).
 * Semua teks di-escape; semua angka dipaksa numerik.
 */
class SvgChart
{
    /** @param array<int,array{label:string,value:int|float}> $points */
    public static function area(array $points, string $ariaLabel, string $class = 'dx-chart-line'): string
    {
        return self::draw($points, $ariaLabel, $class, true);
    }

    /** @param array<int,array{label:string,value:int|float}> $points */
    public static function bars(array $points, string $ariaLabel, string $class = 'dx-chart-bars'): string
    {
        return self::draw($points, $ariaLabel, $class, false);
    }

    private static function draw(array $points, string $aria, string $class, bool $area): string
    {
        $n = count($points);
        $w = 640;
        $h = 180;
        $padL = 8;
        $padR = 8;
        $padT = 12;
        $padB = 22;
        $max = max(1, (float) max(array_map(fn ($p) => (float) $p['value'], $points) ?: [0]));
        $iw = $w - $padL - $padR;
        $ih = $h - $padT - $padB;
        $step = $n > 1 ? $iw / ($n - 1) : 0;

        $svg = '<svg class="' . e($class) . '" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . e($aria) . '" preserveAspectRatio="none">';
        // grid
        foreach ([0, .5, 1] as $g) {
            $y = round($padT + $ih * (1 - $g), 1);
            $svg .= '<line class="dx-grid" x1="' . $padL . '" x2="' . ($w - $padR) . '" y1="' . $y . '" y2="' . $y . '"/>';
        }

        if ($area) {
            $coords = [];
            foreach ($points as $i => $p) {
                $x = round($padL + ($n > 1 ? $step * $i : $iw / 2), 1);
                $y = round($padT + $ih * (1 - ((float) $p['value'] / $max)), 1);
                $coords[] = [$x, $y];
            }
            $line = implode(' ', array_map(fn ($c) => $c[0] . ',' . $c[1], $coords));
            if ($coords) {
                $first = $coords[0];
                $last = $coords[count($coords) - 1];
                $base = $padT + $ih;
                $svg .= '<polygon class="dx-area" points="' . $first[0] . ',' . $base . ' ' . $line . ' ' . $last[0] . ',' . $base . '"/>';
                $svg .= '<polyline class="dx-line" points="' . $line . '" fill="none"/>';
                foreach ($coords as $i => $c) {
                    if ($n <= 40) {
                        $svg .= '<circle class="dx-dot" cx="' . $c[0] . '" cy="' . $c[1] . '" r="2.6"><title>' . e($points[$i]['label']) . '</title></circle>';
                    }
                }
            }
        } else {
            $bw = max(2, min(28, $iw / max(1, $n) * .68));
            foreach ($points as $i => $p) {
                $x = round($padL + ($iw / max(1, $n)) * $i + ($iw / max(1, $n) - $bw) / 2, 1);
                $bh = round($ih * ((float) $p['value'] / $max), 1);
                $svg .= '<rect class="dx-bar" x="' . $x . '" y="' . round($padT + $ih - $bh, 1) . '" width="' . round($bw, 1) . '" height="' . max(0, $bh) . '" rx="2"><title>' . e($p['label']) . '</title></rect>';
            }
        }

        if ($n > 0) {
            $svg .= '<text class="dx-axis" x="' . $padL . '" y="' . ($h - 6) . '">' . e($points[0]['label_short'] ?? $points[0]['label']) . '</text>';
            $svg .= '<text class="dx-axis" text-anchor="end" x="' . ($w - $padR) . '" y="' . ($h - 6) . '">' . e($points[$n - 1]['label_short'] ?? $points[$n - 1]['label']) . '</text>';
        }

        return $svg . '</svg>';
    }
}
