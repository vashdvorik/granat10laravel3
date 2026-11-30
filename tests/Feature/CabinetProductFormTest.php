<?php

namespace Tests\Feature;

use App\Enums\BalanceTransactionType;
use App\Models\Category;
use App\Models\Product;
use App\Models\Seller;
use App\Models\User;
use App\Services\ProductImageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Форма товара в кабинете: фото загружаются заранее (токены), поиск категории, «Заполнить с помощью ИИ» и пакеты.
 */
class CabinetProductFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Storage::fake('public');
        Storage::fake('local');

        config([
            'moderation.openrouter.api_key' => 'test-key',
            'moderation.openrouter.base_url' => 'https://openrouter.test/api/v1',
        ]);
    }

    public function test_photo_upload_returns_token_and_only_owner_can_see_it(): void
    {
        [$user] = $this->sellerUser();
        [$stranger] = $this->sellerUser();

        $response = $this->actingAs($user)
            ->postJson(route('account.store.products.uploads.store'), [
                'image' => UploadedFile::fake()->image('phone.jpg', 3000, 2000),
            ])
            ->assertOk()
            ->assertJsonStructure(['token', 'url']);

        $token = $response->json('token');
        $path = 'product-uploads/'.$user->id.'/'.$token.'.jpg';
        Storage::disk('local')->assertExists($path);

        // большое фото уменьшается до 1600 px без обрезки в квадрат
        [$width, $height] = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertSame([1600, 1067], [$width, $height]);

        $this->actingAs($user)->get(route('account.store.products.uploads.show', $token))->assertOk();
        $this->actingAs($stranger)->get(route('account.store.products.uploads.show', $token))->assertNotFound();
    }

    public function test_store_attaches_uploaded_photos_in_order_and_removes_temp_files(): void
    {
        [$user, $seller] = $this->sellerUser();
        $category = Category::factory()->create();
        $first = $this->upload($user);
        $second = $this->upload($user);

        $this->actingAs($user)->post(route('account.store.products.store'), [
            'name' => 'Товар с заранее загруженными фото',
            'price' => 500,
            'category_id' => $category->id,
            'save_action' => 'save_draft',
            'uploaded_images' => [$second, $first],
        ])->assertRedirect(route('account.store.products.index'));

        $product = Product::query()->where('seller_id', $seller->id)->firstOrFail();
        $images = $product->images()->orderBy('order')->get();

        $this->assertCount(2, $images);
        $this->assertTrue((bool) $images[0]->is_main);
        $this->assertFalse((bool) $images[1]->is_main);
        Storage::disk('local')->assertMissing('product-uploads/'.$user->id.'/'.$first.'.jpg');
        Storage::disk('local')->assertMissing('product-uploads/'.$user->id.'/'.$second.'.jpg');
    }

    public function test_foreign_upload_tokens_are_ignored(): void
    {
        [$user, $seller] = $this->sellerUser();
        [$stranger] = $this->sellerUser();
        $category = Category::factory()->create();
        $foreign = $this->upload($stranger);

        $this->actingAs($user)->post(route('account.store.products.store'), [
            'name' => 'Чужие фото не прикрепляются',
            'price' => 500,
            'category_id' => $category->id,
            'save_action' => 'save_draft',
            'uploaded_images' => [$foreign],
        ])->assertRedirect(route('account.store.products.index'));

        $product = Product::query()->where('seller_id', $seller->id)->firstOrFail();
        $this->assertSame(0, $product->images()->count());
        Storage::disk('local')->assertExists('product-uploads/'.$stranger->id.'/'.$foreign.'.jpg');
    }

    public function test_validation_error_keeps_uploaded_photos_and_chosen_category(): void
    {
        [$user] = $this->sellerUser();
        $root = Category::factory()->create(['name' => 'Обувь']);
        $leaf = Category::factory()->childOf($root)->create(['name' => 'Кроссовки']);
        $token = $this->upload($user);

        $this->actingAs($user)
            ->from(route('account.store.products.create'))
            ->post(route('account.store.products.store'), [
                'name' => 'Без цены',
                'category_id' => $leaf->id,
                'save_action' => 'save_draft',
                'uploaded_images' => [$token],
            ])
            ->assertRedirect(route('account.store.products.create'))
            ->assertSessionHasErrors('price');

        Storage::disk('local')->assertExists('product-uploads/'.$user->id.'/'.$token.'.jpg');

        $this->actingAs($user)
            ->get(route('account.store.products.create'))
            ->assertOk()
            ->assertSee($token, false)
            ->assertSee('Обувь › Кроссовки');
    }

    public function test_category_search_finds_only_leaf_categories_with_path(): void
    {
        [$user] = $this->sellerUser();
        $root = Category::factory()->create(['name' => 'Одежда и обувь']);
        $shoes = Category::factory()->childOf($root)->create(['name' => 'Обувь']);
        $sneakers = Category::factory()->childOf($shoes->refresh())->create(['name' => 'Кроссовки']);
        Category::factory()->inactive()->create(['name' => 'Кроссовки старые']);

        $this->actingAs($user)
            ->getJson(route('account.categories.search', ['q' => 'кроссовок']))
            ->assertOk()
            ->assertExactJson([
                ['id' => $sneakers->id, 'name' => 'Кроссовки', 'path' => 'Одежда и обувь › Обувь › Кроссовки'],
            ]);

        // «Обувь» — не последний уровень, в неё товар не сохранится
        $this->actingAs($user)
            ->getJson(route('account.categories.search', ['q' => 'обувь']))
            ->assertOk()
            ->assertJsonMissing(['id' => $shoes->id, 'name' => 'Обувь', 'path' => 'Одежда и обувь › Обувь'])
            ->assertJsonFragment(['id' => $sneakers->id]);
    }

    public function test_ai_fill_uses_free_fills_first_then_purchased_credits(): void
    {
        [$user, $seller] = $this->sellerUser();
        $category = Category::factory()->create(['name' => 'Кроссовки']);
        $seller->forceFill(['ai_fill_trial_used' => 2, 'ai_fill_credits' => 5])->save();
        $this->fakeAi([
            'name' => 'Женские кроссовки белые',
            'description' => 'Лёгкие белые кроссовки на шнуровке.',
            'features' => [['name' => 'Цвет', 'value' => 'белый'], ['name' => 'Тип', 'value' => 'кроссовки']],
            'category_keywords' => ['кроссовки', 'обувь'],
            'category_guess' => 'Кроссовки',
        ]);
        $token = $this->upload($user);

        $this->actingAs($user)
            ->postJson(route('account.store.products.ai-fill'), ['tokens' => [$token]])
            ->assertOk()
            ->assertJsonPath('name', 'Женские кроссовки белые')
            ->assertJsonPath('features.0', ['name' => 'Цвет', 'value' => 'белый'])
            ->assertJsonPath('category.id', $category->id)
            ->assertJsonPath('state.remaining', 5);

        $seller->refresh();
        $this->assertSame(3, (int) $seller->ai_fill_trial_used);
        $this->assertSame(5, (int) $seller->ai_fill_credits);

        $this->actingAs($user)
            ->postJson(route('account.store.products.ai-fill'), ['tokens' => [$token]])
            ->assertOk()
            ->assertJsonPath('state.remaining', 4);

        $this->assertSame(4, (int) $seller->refresh()->ai_fill_credits);
    }

    public function test_ai_fill_is_not_charged_when_ai_fails_or_does_not_recognize_the_product(): void
    {
        [$user, $seller] = $this->sellerUser();
        $token = $this->upload($user);

        Http::fake([
            'openrouter.test/*' => Http::sequence()
                ->push(['error' => ['message' => 'overloaded']], 500)
                ->push(['choices' => [['message' => ['content' => '{"name": "", "description": "", "features": []}']]]]),
        ]);

        $this->actingAs($user)
            ->postJson(route('account.store.products.ai-fill'), ['tokens' => [$token]])
            ->assertStatus(503)
            ->assertJsonPath('state.remaining', 3);

        $this->actingAs($user)
            ->postJson(route('account.store.products.ai-fill'), ['tokens' => [$token]])
            ->assertStatus(422);

        $this->assertSame(0, (int) $seller->refresh()->ai_fill_trial_used);
    }

    public function test_ai_fill_asks_to_buy_a_pack_when_nothing_left(): void
    {
        [$user, $seller] = $this->sellerUser();
        $seller->forceFill(['ai_fill_trial_used' => 3, 'ai_fill_credits' => 0])->save();
        Http::fake();
        $token = $this->upload($user);

        $this->actingAs($user)
            ->postJson(route('account.store.products.ai-fill'), ['tokens' => [$token]])
            ->assertStatus(402)
            ->assertJsonPath('message', 'Заполнения закончились. Купите пакет: 20 заполнений за 50 руб.');

        Http::assertNothingSent();
    }

    public function test_purchase_pack_charges_balance_and_adds_credits(): void
    {
        [$user, $seller] = $this->sellerUser();
        $user->forceFill(['balance' => '120.00'])->save();

        $this->actingAs($user)
            ->postJson(route('account.store.products.ai-fill.purchase'))
            ->assertOk()
            ->assertJsonPath('state.credits', 20)
            ->assertJsonPath('state.balance', '70');

        $this->assertEquals(70.00, (float) $user->fresh()->balance);
        $this->assertSame(20, (int) $seller->refresh()->ai_fill_credits);
        $this->assertDatabaseHas('balance_transactions', [
            'user_id' => $user->id,
            'type' => BalanceTransactionType::AiFillPurchase->value,
        ]);
    }

    public function test_purchase_pack_fails_without_enough_balance(): void
    {
        [$user, $seller] = $this->sellerUser();
        $user->forceFill(['balance' => '10.00'])->save();

        $this->actingAs($user)
            ->postJson(route('account.store.products.ai-fill.purchase'))
            ->assertStatus(402);

        $this->assertEquals(10.00, (float) $user->fresh()->balance);
        $this->assertSame(0, (int) $seller->refresh()->ai_fill_credits);
    }

    public function test_purge_command_removes_only_old_unused_uploads(): void
    {
        [$user] = $this->sellerUser();
        $old = $this->upload($user);
        $fresh = $this->upload($user);
        $oldPath = 'product-uploads/'.$user->id.'/'.$old.'.jpg';
        $freshPath = 'product-uploads/'.$user->id.'/'.$fresh.'.jpg';
        touch(Storage::disk('local')->path($oldPath), now()->subHours(30)->getTimestamp());

        $this->artisan('products:purge-uploads')->assertSuccessful();

        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($freshPath);
    }

    public function test_product_photos_keep_their_proportions(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);

        app(ProductImageService::class)->storeUploadedImages(
            $product,
            [UploadedFile::fake()->image('wide.jpg', 2000, 1000)],
            true
        );

        $path = $product->images()->firstOrFail()->path;
        [$width, $height] = getimagesizefromstring(Storage::disk('public')->get($path));

        $this->assertSame([1600, 800], [$width, $height]);
    }

    /** @return array{0: User, 1: Seller} */
    private function sellerUser(): array
    {
        $user = User::factory()->create();
        $seller = Seller::factory()->create(['user_id' => $user->id]);

        return [$user, $seller];
    }

    private function upload(User $user): string
    {
        return $this->actingAs($user)
            ->postJson(route('account.store.products.uploads.store'), [
                'image' => UploadedFile::fake()->image('photo.jpg', 800, 600),
            ])
            ->assertOk()
            ->json('token');
    }

    /** @param  array<string, mixed>  $answer */
    private function fakeAi(array $answer): void
    {
        Http::fake([
            'openrouter.test/*' => Http::response([
                'choices' => [['message' => ['content' => json_encode($answer, JSON_UNESCAPED_UNICODE)]]],
            ]),
        ]);
    }
}
