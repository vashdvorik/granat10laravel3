<?php

namespace Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Правила, без которых сайт на телефоне ощущается «сайтом в браузере» (docs/skills-main, скил mobile-native):
 *
 * - масштабирование не запрещаем (maximum-scale, user-scalable=no) — увеличение страницы при вводе лечится шрифтом
 *   полей 16px на сенсорных экранах;
 * - env(safe-area-inset-*) работает только с viewport-fit=cover, иначе всегда 0;
 * - :hover только внутри @media (hover: hover) and (pointer: fine), иначе на телефоне наведение «залипает» после
 *   касания (карточка остаётся приподнятой). Исключения — правила, которые по наведению открывают меню: на телефоне
 *   их открывает касание именно через :hover.
 */
class MobileNativeRulesTest extends TestCase
{
    /** Собственные стили сайта и кабинета. */
    private const OWN_CSS = [
        'public/css/marketplace-design.css',
        'public/css/theme-new.css',
        'public/css/theme-joom.css',
        'public/css/cabinet-common.css',
        'public/css/theme-cabinet-new.css',
        'public/css/cabinet.css',
        'public/css/pagination.css',
        'public/css/style.css',
    ];

    public function test_zoom_is_never_disabled(): void
    {
        $offenders = [];

        foreach ($this->bladeFiles() as $file) {
            if (preg_match('/<meta[^>]+name="viewport"[^>]+(maximum-scale|user-scalable\s*=\s*(no|0))/i', file_get_contents($file))) {
                $offenders[] = $this->relative($file);
            }
        }

        $this->assertSame([], $offenders, 'Запрещать масштабирование нельзя: '.implode(', ', $offenders));
    }

    public function test_safe_area_insets_have_viewport_fit_cover(): void
    {
        $layouts = [
            // шаблон => стили и компоненты, которые он подключает и где есть env(safe-area-inset-*)
            'resources/views/main_layots.blade.php' => ['public/css/marketplace-design.css', 'resources/views/components/mobile-bottom-nav.blade.php'],
            'resources/views/themes/new/backend/cabinet/layout_cabinet.blade.php' => ['public/css/theme-cabinet-new.css'],
        ];

        foreach ($layouts as $layout => $sources) {
            $usesInsets = false;

            foreach ($sources as $source) {
                $usesInsets = $usesInsets || str_contains(file_get_contents($this->root().'/'.$source), 'safe-area-inset');
            }

            if ($usesInsets) {
                $this->assertMatchesRegularExpression(
                    '/<meta name="viewport" content="[^"]*viewport-fit=cover/',
                    file_get_contents($this->root().'/'.$layout),
                    $layout.': без viewport-fit=cover отступы env(safe-area-inset-*) всегда равны 0'
                );
            }
        }
    }

    public function test_hover_styles_are_limited_to_devices_with_a_mouse(): void
    {
        $offenders = [];

        foreach (self::OWN_CSS as $file) {
            foreach ($this->ungatedHoverRules(file_get_contents($this->root().'/'.$file)) as [$line, $selector]) {
                $offenders[] = $file.':'.$line.' '.$selector;
            }
        }

        $this->assertSame([], $offenders, "Наведение без @media (hover: hover) and (pointer: fine):\n".implode("\n", $offenders));
    }

    /** «transition: all» анимирует всё подряд, включая то, что не должно двигаться: перечисляем свойства явно. */
    public function test_transitions_list_exact_properties(): void
    {
        $offenders = [];

        foreach (self::OWN_CSS as $file) {
            foreach (file($this->root().'/'.$file, FILE_IGNORE_NEW_LINES) ?: [] as $number => $line) {
                if (preg_match('/(^|[\s;{])(-[a-z]+-)?transition\s*:\s*all\b/i', $line)) {
                    $offenders[] = $file.':'.($number + 1);
                }
            }
        }

        $this->assertSame([], $offenders, '«transition: all» в стилях: '.implode(', ', $offenders));
    }

    /**
     * Правила с :hover вне @media (hover: hover). Правила, которые по наведению показывают меню или блок
     * (display, visibility, pointer-events и т. п.), пропускаются — см. описание класса.
     *
     * @return array<int, array{0: int, 1: string}>
     */
    private function ungatedHoverRules(string $css): array
    {
        $css = preg_replace_callback('~/\*.*?\*/~s', fn ($m) => preg_replace('/[^\n]/', ' ', $m[0]), $css);
        $found = [];
        $stack = [];
        $prelude = '';
        $length = strlen($css);
        $line = 1;
        $preludeLine = 1;

        for ($i = 0; $i < $length; $i++) {
            $char = $css[$i];

            if ($char === "\n") {
                $line++;
            }

            if ($char === '"' || $char === "'") {
                $end = strpos($css, $char, $i + 1);
                $end = $end === false ? $length - 1 : $end;
                $chunk = substr($css, $i, $end - $i + 1);
                $line += substr_count($chunk, "\n");
                $prelude .= $chunk;
                $i = $end;

                continue;
            }

            if ($char === '{') {
                $selector = trim($prelude);
                $close = $this->blockEnd($css, $i);
                $body = substr($css, $i + 1, $close - $i - 1);

                if (! str_starts_with($selector, '@') && $this->hasHover($selector)) {
                    $gated = (bool) array_filter($stack, fn ($p) => str_contains($p, '(hover: hover)'));
                    $functional = preg_match('/(^|[;\s{])(display|visibility|pointer-events|max-height|clip|clip-path)\s*:/i', $body)
                        || (preg_match('/:hover[^,{]*[\s>+~]\s*[.#\w\[*]/', $selector) && preg_match('/(^|[;\s])opacity\s*:\s*1\b/', $body));

                    if (! $gated && ! $functional) {
                        $found[] = [$preludeLine, preg_replace('/\s+/', ' ', mb_substr($selector, 0, 120))];
                    }
                }

                if (str_starts_with($selector, '@') && preg_match('/^@(media|supports|layer|container)\b/', $selector)) {
                    $stack[] = $selector;
                } else {
                    // обычное правило, @keyframes или @font-face: содержимое пропускаем целиком
                    $line += substr_count(substr($css, $i, $close - $i), "\n");
                    $i = $close;
                }

                $prelude = '';
                $preludeLine = $line;

                continue;
            }

            if ($char === '}') {
                array_pop($stack);
                $prelude = '';
                $preludeLine = $line;

                continue;
            }

            if ($char === ';') {
                $prelude = '';
                $preludeLine = $line;

                continue;
            }

            if ($prelude === '' && ctype_space($char)) {
                $preludeLine = $line + ($char === "\n" ? 0 : 0);

                continue;
            }

            $prelude .= $char;
        }

        return $found;
    }

    private function blockEnd(string $css, int $open): int
    {
        $depth = 0;
        $length = strlen($css);

        for ($j = $open; $j < $length; $j++) {
            $char = $css[$j];

            if ($char === '"' || $char === "'") {
                $end = strpos($css, $char, $j + 1);
                $j = $end === false ? $length - 1 : $end;

                continue;
            }

            if ($char === '{') {
                $depth++;
            } elseif ($char === '}' && --$depth === 0) {
                return $j;
            }
        }

        return $length - 1;
    }

    private function hasHover(string $selector): bool
    {
        return str_contains(preg_replace('/:not\([^)]*\)/', '', $selector), ':hover');
    }

    /** @return array<int, string> */
    private function bladeFiles(): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root().'/resources/views', FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (str_ends_with($file->getFilename(), '.blade.php')) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    private function relative(string $path): string
    {
        return ltrim(str_replace([$this->root(), '\\'], ['', '/'], $path), '/');
    }

    private function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
