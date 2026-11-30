<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Витрина должна выдерживать худшие реальные данные продавцов (docs/skills-main, скил break-ui):
 * название без пробелов («Смартфон_Xiaomi_Redmi_Note_13_Pro+_5G_12/512GB_…») и русский текст с латиницей.
 */
class WorstCaseDataRulesTest extends TestCase
{
    /** В Helvetica Neue LT Std нет кириллицы: русский текст рисовался другим шрифтом, чем латиница и цифры. */
    public function test_storefront_font_has_cyrillic(): void
    {
        $css = $this->css('public/css/style.css');

        $this->assertDoesNotMatchRegularExpression('/font(-family)?\s*:[^;}]*Helvetica Neue LT Std/i', $css);
        $this->assertStringNotContainsString('Vendor/Helvetica/fonts.css', $css);
    }

    public function test_long_product_names_wrap_instead_of_overflowing(): void
    {
        $css = $this->css('public/css/marketplace-design.css');

        // карточка: две строки с многоточием, «слово» без пробелов переносится
        $this->assertMatchesRegularExpression('/\.home-product h3\{[^}]*-webkit-line-clamp:2[^}]*overflow-wrap:anywhere/', $css);
        // страница товара: заголовок и описание
        $this->assertMatchesRegularExpression('/\.product-summary h1,\s*\.product-breadcrumbs li\s*\{\s*overflow-wrap:\s*anywhere/', $css);
        $this->assertMatchesRegularExpression('/\.product-description\s*\{[^}]*overflow-wrap:\s*anywhere/', $css);
    }

    /** «Загрузить еще» видна до 992 px: её обработчик не должен зависеть от ширины, иначе на планшете кнопка мёртвая. */
    public function test_load_more_works_on_tablets(): void
    {
        $layout = $this->css('resources/views/main_layots.blade.php');

        $this->assertStringContainsString("$('.btn-load-more').on('click'", $layout);
        $this->assertStringNotContainsString('if (window.innerWidth < 768)', $layout);
    }

    /** На телефоне название категории видно заголовком, а не только в обрезанной плитке ленты. */
    public function test_category_title_is_visible_on_phones(): void
    {
        $this->assertStringContainsString('class="pd-top pd-top--category"', $this->css('resources/views/catalog/show.blade.php'));
        $this->assertMatchesRegularExpression(
            '/@media \(max-width: 767px\) \{\s*\.pd-top\.pd-top--category \{\s*display: block !important;/',
            $this->css('public/css/marketplace-design.css')
        );
    }

    private function css(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/'.$path);
    }
}
