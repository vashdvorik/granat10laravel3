<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

/** Цена товара на витрине: копейки не теряются, число не разрывается переносом строки. */
class MoneyPriceTest extends TestCase
{
    public function test_kopecks_are_shown_only_when_present(): void
    {
        $this->assertSame("1\u{00A0}299,50", Money::price(1299.5));
        $this->assertSame("1\u{00A0}300", Money::price(1300));
        $this->assertSame('12,50', Money::price('12.50'));
        $this->assertSame('0,30', Money::price(0.1 + 0.2));
        $this->assertSame('0', Money::price(0));
        $this->assertSame('0', Money::price(null));
    }

    public function test_largest_price_the_form_accepts_is_not_rounded(): void
    {
        $this->assertSame("99\u{00A0}999\u{00A0}999,99", Money::price('99999999.99'));
    }

    public function test_zero_price_is_negotiable(): void
    {
        $this->assertSame('Уточняйте цену', Money::priceLabel(0, 'руб.'));
        $this->assertSame('Уточняйте цену', Money::priceLabel('0.00', '₽'));
        $this->assertSame("1\u{00A0}299,50 руб.", Money::priceLabel(1299.5, 'руб.'));
        $this->assertSame('0,50 ₽', Money::priceLabel(0.5, '₽'));
    }

    public function test_thousands_separator_can_be_a_plain_space_for_seo_text(): void
    {
        $this->assertSame('45 000', Money::price(45000, ' '));
    }
}
