<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    /** Все виды, в которых номера +373 лежат в базе, показываются одинаково. */
    public function test_pmr_numbers_look_the_same_whatever_way_they_were_typed(): void
    {
        foreach (['+37377700111', '37377700111', '077700111', '77700111', '(777)00-111', '0 777 00 111'] as $typed) {
            $this->assertSame('+373 777 00 111', Phone::format($typed), $typed);
            $this->assertSame('+37377700111', Phone::href($typed), $typed);
        }
    }

    /** Без кода страны и без 0 номер с телефона не набирается: ссылка всегда с +373. */
    public function test_call_link_always_has_the_country_code(): void
    {
        $this->assertSame('+37377990360', Phone::href('77990360'));
    }

    public function test_other_numbers_are_shown_as_is(): void
    {
        $this->assertSame('+380 67 123 45 67', Phone::format('+380 67 123 45 67'));
        $this->assertSame('+380671234567', Phone::href('+380 67 123 45 67'));
        $this->assertSame('', Phone::format(null));
        $this->assertSame('', Phone::href(null));
    }
}
