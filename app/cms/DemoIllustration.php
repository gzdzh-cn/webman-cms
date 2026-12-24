<?php
declare(strict_types=1);

namespace app\cms;

use support\think\Db;

/** Compatibility for enterprise demo URLs stored in older installations. */
final class DemoIllustration
{
    private const PATTERN = '~^/template/webman-default/assets/demo/(about|contact|(?:news|product)-0[1-6])\.svg$~D';

    public static function matches(string $path): bool
    {
        return preg_match(self::PATTERN, $path) === 1;
    }

    public static function referenced(string $path): bool
    {
        return self::matches($path) && (bool) Db::name('archives')->where('litpic', $path)->value('aid');
    }

    /** Only fixed numeric and palette values are interpolated into the drawing. */
    public static function draw(string $path): string
    {
        if (!preg_match(self::PATTERN, $path, $match)) throw new \InvalidArgumentException('Unknown demo illustration');
        $index = match ($match[1]) {
            'about' => 6, 'contact' => 7, default => (int)substr($match[1], -1) - 1,
        };
        $accent = ['#2c70d6','#215791','#238c85','#6a68b9','#2589ac','#45659a','#204f80','#1b4c93'][$index];
        $chart = str_starts_with($match[1], 'news');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 900 600" width="900" height="600">';
        $svg .= '<rect width="900" height="600" fill="'.($chart ? '#102950' : '#edf5ff').'"/>';
        $svg .= '<circle cx="450" cy="300" r="244" fill="'.$accent.'" opacity=".12"/>';
        if ($chart) {
            $svg .= '<path fill="none" stroke="#acdcff" stroke-opacity=".28" d="M150 180H750M150 270H750M150 360H750M150 450H750"/>';
            for ($i=0; $i<7; ++$i) {
                $height = 88 + ($index * 31 + $i * 51) % 140 + $i * 18;
                $svg .= sprintf('<rect x="%d" y="%d" width="54" height="%d" rx="6" fill="#8fd3ff"/>', 177 + $i * 82, 450 - $height, $height);
            }
        } else {
            for ($i=0; $i<3; ++$i) {
                $svg .= sprintf('<g transform="translate(450 %d)"><path fill="%s" opacity=".8" d="M0 0 224 115V145L0 260 -224 145V115Z"/><path fill="%s" d="M0 0 224 115 0 230 -224 115Z"/><path fill="white" opacity=".38" d="M0 44 136 115 0 186 -136 115Z"/></g>', 255 - $i * 80, $accent, $accent);
            }
        }
        return $svg.'</svg>';
    }
}
