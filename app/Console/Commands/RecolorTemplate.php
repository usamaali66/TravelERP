<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Copies the Veylix template assets from /front into public/assets/template and
 * re-colours every warm (beige, yellow, brown) colour literal to the blue palette.
 *
 * The template ships one compiled stylesheet with several hundred hard-coded warm
 * hex values, so the palette cannot be changed by overriding a few variables.
 * This command is the single, repeatable place where that conversion happens.
 */
#[Signature('template:recolor {--source=front : Folder that holds the downloaded template}')]
#[Description('Copy the HTML template assets into public/ and re-colour them to light blue and white')]
class RecolorTemplate extends Command
{
    /** Hue of the brand blue (#2f6fed) that replaces every warm hue. */
    private const TARGET_HUE = 217.0;

    /** @var array<string, string> original hex => new hex */
    private array $map = [];

    public function handle(): int
    {
        $source = base_path($this->option('source').'/assets');
        $target = public_path('assets/template/assets');

        $stylesheets = File::glob($source.'/index-*.css');
        if ($stylesheets === []) {
            $this->components->error("No template stylesheet found in {$source}.");

            return self::FAILURE;
        }

        File::ensureDirectoryExists($target);

        foreach ($stylesheets as $stylesheet) {
            $css = (string) File::get($stylesheet);
            $css = preg_replace_callback(
                '/#([0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{4}|[0-9a-fA-F]{3})\b/',
                fn (array $match): string => $this->remap(strtolower($match[1])),
                $css
            );
            File::put($target.'/'.basename($stylesheet), (string) $css);
        }

        foreach (File::glob($source.'/*.woff2') as $font) {
            File::copy($font, $target.'/'.basename($font));
        }
        foreach (File::glob($source.'/*.js') as $script) {
            File::copy($script, $target.'/'.basename($script));
        }

        $retired = array_map(strval(...), array_keys(array_filter($this->map, fn (string $new, string $old): bool => $new !== $old, ARRAY_FILTER_USE_BOTH)));
        sort($retired);
        File::ensureDirectoryExists(base_path('tests/Fixtures'));
        File::put(
            base_path('tests/Fixtures/retired-template-colours.json'),
            json_encode($retired, JSON_PRETTY_PRINT)."\n"
        );

        $this->components->info(sprintf(
            'Template copied. %d colour literals inspected, %d warm colours re-coloured to blue.',
            count($this->map),
            count($retired)
        ));

        return self::SUCCESS;
    }

    /**
     * Convert one hex literal (without the #). Non-warm colours are returned unchanged.
     */
    private function remap(string $hex): string
    {
        if (isset($this->map[$hex])) {
            return '#'.$this->map[$hex];
        }

        $expanded = strlen($hex) <= 4
            ? implode('', array_map(fn (string $c): string => $c.$c, str_split($hex)))
            : $hex;
        $alpha = strlen($expanded) === 8 ? substr($expanded, 6, 2) : '';

        [$hue, $saturation, $lightness] = $this->toHsl(
            hexdec(substr($expanded, 0, 2)),
            hexdec(substr($expanded, 2, 2)),
            hexdec(substr($expanded, 4, 2))
        );

        if (! $this->isWarm($hue, $saturation)) {
            return '#'.($this->map[$hex] = $hex);
        }

        if ($saturation >= 0.35 && $lightness < 0.9) {
            // Golden accents and tinted shadows: keep the weight, change the hue.
            $newSaturation = min($saturation, 0.86);
            $newLightness = $lightness > 0.8 ? $lightness + (1 - $lightness) * 0.35 : $lightness;
        } elseif ($lightness >= 0.9) {
            // Cream surfaces become very pale blue.
            $newSaturation = max(min(1.0, $saturation * 1.2), 0.55);
            $newLightness = $lightness + (1 - $lightness) * 0.2;
        } elseif ($lightness >= 0.75) {
            // Beige borders and soft fills.
            $newSaturation = max(0.3, min(0.7, $saturation * 1.6));
            $newLightness = $lightness + (1 - $lightness) * 0.25;
        } else {
            // Brown-grey text becomes slate-navy, a little darker for contrast.
            $newSaturation = max(0.14, min(0.5, 0.14 + (0.55 - $lightness) * 0.75));
            $newLightness = $lightness * 0.94;
        }

        $new = $this->toHex(self::TARGET_HUE, $newSaturation, $newLightness).$alpha;

        return '#'.($this->map[$hex] = $new);
    }

    /**
     * Warm = orange/yellow/beige/brown hues, plus the low-saturation olive and taupe greys.
     * Reds (danger), greens (success) and blues are left alone.
     */
    private function isWarm(float $hue, float $saturation): bool
    {
        if ($saturation < 0.035) {
            return false;
        }

        if ($hue >= 18 && $hue <= 80) {
            return true;
        }

        return $saturation < 0.16 && ($hue < 130 || $hue >= 330);
    }

    /**
     * @return array{0: float, 1: float, 2: float} hue 0-360, saturation 0-1, lightness 0-1
     */
    private function toHsl(int|float $red, int|float $green, int|float $blue): array
    {
        $r = $red / 255;
        $g = $green / 255;
        $b = $blue / 255;
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $lightness = ($max + $min) / 2;
        $delta = $max - $min;

        if ($delta == 0.0) {
            return [0.0, 0.0, $lightness];
        }

        $saturation = $delta / (1 - abs(2 * $lightness - 1));
        $hue = match (true) {
            $max === $r => 60 * fmod((($g - $b) / $delta), 6),
            $max === $g => 60 * ((($b - $r) / $delta) + 2),
            default => 60 * ((($r - $g) / $delta) + 4),
        };

        return [$hue < 0 ? $hue + 360 : $hue, min(1.0, $saturation), $lightness];
    }

    private function toHex(float $hue, float $saturation, float $lightness): string
    {
        $chroma = (1 - abs(2 * $lightness - 1)) * $saturation;
        $x = $chroma * (1 - abs(fmod($hue / 60, 2) - 1));
        $m = $lightness - $chroma / 2;

        [$r, $g, $b] = match (true) {
            $hue < 60 => [$chroma, $x, 0],
            $hue < 120 => [$x, $chroma, 0],
            $hue < 180 => [0, $chroma, $x],
            $hue < 240 => [0, $x, $chroma],
            $hue < 300 => [$x, 0, $chroma],
            default => [$chroma, 0, $x],
        };

        return sprintf(
            '%02x%02x%02x',
            (int) round(($r + $m) * 255),
            (int) round(($g + $m) * 255),
            (int) round(($b + $m) * 255)
        );
    }
}
