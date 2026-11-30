<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Seller;
use App\Services\DesignManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Мелкие поломки витрины (основная тема), найденные при проверке по скилам docs/skills-main. */
class StorefrontPolishTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(DesignManager::class)->setActive('legacy');
    }

    /** Адрес из одного слова похож на маршрут города: страница 404 не должна получать заголовок и описание главной. */
    public function test_not_found_page_has_its_own_title_and_is_not_indexed(): void
    {
        $this->get('/no-such-page-xyz')
            ->assertNotFound()
            ->assertSee('<title>Страница не найдена — BIMM</title>', false)
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertDontSee('application/ld+json', false);
    }

    /** «Помощь»: каждый вопрос один раз (раньше весь список повторялся во второй колонке). */
    public function test_help_page_lists_each_question_once(): void
    {
        $html = $this->get(route('help'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'Можно ли заказать доставку?'));
        $this->assertStringNotContainsString('только магазины находящиеся в г. Тирасполь', $html);
    }

    /** Номер продавца без кода страны: ссылка «Позвонить» всё равно с +373, номер показан по группам цифр. */
    public function test_seller_phone_link_has_country_code(): void
    {
        $seller = Seller::factory()->create(['phone' => '77990360']);
        $product = Product::factory()->create([
            'seller_id' => $seller->id,
            'category_id' => Category::factory()->create()->id,
            'is_active' => true,
        ]);

        $this->get(route('product.show', ['alias' => $product->alias]))
            ->assertOk()
            ->assertSee('href="tel:+37377990360"', false)
            ->assertSee('+373 779 90 360')
            ->assertDontSee('href="tel:77990360"', false);
    }

    /** Страница входа: почта не стирается после ошибки, у полей подписи, нет скриптов админки (графики, тёмная тема). */
    public function test_login_page_keeps_email_and_loads_no_admin_scripts(): void
    {
        $this->from(route('login'))->post(route('login'), ['email' => 'nobody@example.test', 'password' => 'wrong-password']);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('value="nobody@example.test"', false)
            ->assertSee('<label for="password-input">', false)
            ->assertSee('autocomplete="current-password"', false)
            ->assertDontSee('chartjs-chart-geo', false)
            ->assertDontSee('auth/assets/scripts/app.js', false);
    }
}
