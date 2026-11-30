<?php

namespace Tests\Feature;

use App\Exceptions\Handler;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Форма была открыта дольше, чем живёт сессия: вместо английской страницы «419 | Page Expired» человек
 * возвращается на форму со своими данными и понятным сообщением. Плюс страницы ошибок в оформлении сайта
 * и продление сессии, пока открыта форма товара в кабинете.
 */
class SessionExpiredTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // В тестах проверка CSRF отключена, поэтому истёкшую форму изображает маршрут, который бросает то же исключение
        Route::middleware('web')->post('/__test/expired-form', fn () => throw new TokenMismatchException);
    }

    public function test_expired_form_returns_back_with_input_and_message(): void
    {
        $this->from('/product/kofemashina/order')
            ->post('/__test/expired-form', [
                'customer_name' => 'Александра',
                'customer_comment' => 'Позвоните после 18:00',
                'password' => 'secret-password',
            ])
            ->assertRedirect('/product/kofemashina/order')
            ->assertSessionHasErrors(['session' => Handler::SESSION_EXPIRED_MESSAGE])
            ->assertSessionHasInput('customer_name', 'Александра')
            ->assertSessionHasInput('customer_comment', 'Позвоните после 18:00')
            ->assertSessionMissing('_old_input.password');
    }

    public function test_expired_background_request_gets_a_russian_message(): void
    {
        $this->postJson('/__test/expired-form')
            ->assertStatus(419)
            ->assertExactJson(['message' => Handler::SESSION_EXPIRED_JSON_MESSAGE]);
    }

    /** Страница ошибки открывается и при недоступной базе: ошибка 500 часто как раз из-за неё. */
    public function test_error_pages_are_in_russian_and_open_without_the_database(): void
    {
        $default = config('database.default');
        config(["database.connections.{$default}.database" => '/nonexistent/broken.sqlite']);
        DB::purge($default);

        foreach (['500' => 'Что-то пошло не так', '503' => 'Сайт ненадолго на обслуживании', '419' => 'Страница устарела', '429' => 'Слишком много запросов'] as $code => $title) {
            $html = view('errors.'.$code)->render();

            $this->assertStringContainsString('<h1>'.$title.'</h1>', $html);
            $this->assertStringContainsString('На главную', $html);
        }
    }

    public function test_product_form_keeps_the_session_alive(): void
    {
        $user = User::factory()->create();
        Seller::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->get(route('account.keep-alive'))->assertNoContent();
        $this->actingAs($user)->get(route('account.store.products.create'))
            ->assertOk()
            ->assertSee('data-keep-alive-url="'.route('account.keep-alive').'"', false);
    }

    public function test_keep_alive_does_not_open_the_cabinet_for_guests(): void
    {
        $this->get(route('account.keep-alive'))->assertRedirect();
        $this->assertGuest();
    }
}
