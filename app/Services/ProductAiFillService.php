<?php

namespace App\Services;

use App\Enums\BalanceTransactionType;
use App\Exceptions\AiFillException;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Intervention\Image\Facades\Image;
use JsonException;
use Throwable;

/**
 * «Заполнить с помощью ИИ»: по фото товара модель OpenRouter предлагает название, описание и характеристики,
 * а категорию подбираем сами по её подсказкам среди категорий последнего уровня.
 *
 * Оплата: каждому магазину один раз даётся несколько бесплатных заполнений, дальше продавец покупает пакет
 * за деньги с баланса (как VIP). Заполнение списывается только после удачного ответа ИИ: если модель не
 * ответила или не узнала товар, продавец ничего не теряет.
 */
class ProductAiFillService
{
    private const NAME_LIMIT = 70;

    private const DESCRIPTION_LIMIT = 900;

    private const FEATURE_LIMIT = 100;

    public function __construct(
        private readonly AiFillSettings $settings,
        private readonly OpenRouterClient $client,
        private readonly CabinetCategorySearch $categories,
        private readonly ProductUploadStore $uploads,
        private readonly BalanceLedger $ledger,
    ) {}

    /** Функция включена администратором и ключ OpenRouter задан. */
    public function isAvailable(): bool
    {
        return $this->settings->enabled() && $this->client->apiKey() !== '';
    }

    /**
     * Что показать продавцу у кнопки: сколько заполнений осталось и сколько стоит пакет.
     *
     * @return array{available: bool, remaining: int, trial_left: int, credits: int, pack_size: int, pack_price: string, balance: string}
     */
    public function state(Seller $seller, User $user): array
    {
        $trialLeft = $this->trialLeft($seller);
        $credits = (int) $seller->ai_fill_credits;

        return [
            'available' => $this->isAvailable(),
            'remaining' => $trialLeft + $credits,
            'trial_left' => $trialLeft,
            'credits' => $credits,
            'pack_size' => $this->settings->packSize(),
            'pack_price' => $this->settings->money($this->settings->packPriceInCents()),
            'balance' => $this->settings->money($this->toCents($user->getRawOriginal('balance') ?? '0')),
        ];
    }

    /**
     * @param  array<int, mixed>  $tokens  токены фото, загруженных в форму (см. ProductUploadStore)
     * @return array{name: string, description: string, features: array<int, array{name: string, value: string}>, category: ?array{id: int, name: string, path: string}, alternatives: array<int, array{id: int, name: string, path: string}>, state: array<string, mixed>}
     */
    public function fill(User $user, Seller $seller, array $tokens): array
    {
        if (! $this->isAvailable()) {
            throw new AiFillException('Заполнение с помощью ИИ сейчас недоступно.', 403);
        }

        if ($this->trialLeft($seller) + (int) $seller->ai_fill_credits < 1) {
            throw new AiFillException(
                'Заполнения закончились. Купите пакет: '.$this->settings->packSize().' заполнений за '
                .$this->settings->money($this->settings->packPriceInCents()).' руб.',
                402,
            );
        }

        $images = $this->images($user, $tokens);

        if ($images === []) {
            throw new AiFillException('Сначала добавьте хотя бы одно фото товара.', 422);
        }

        $answer = $this->ask($images);
        $result = $this->present($answer);

        if ($result['name'] === '') {
            throw new AiFillException(
                'ИИ не смог понять, что за товар на фото. Попробуйте другое фото, где товар виден целиком. Заполнение не списано.',
                422,
            );
        }

        $chargedFrom = $this->charge($seller);

        activity('products')
            ->causedBy($user)
            ->performedOn($seller)
            ->withProperties([
                'action' => 'ai_fill',
                'charged_from' => $chargedFrom,
                'model' => $this->settings->model(),
                'photos' => count($images),
            ])
            ->log('ИИ заполнил карточку товара');

        $result['state'] = $this->state($seller->refresh(), $user->refresh());

        return $result;
    }

    /**
     * Покупка пакета заполнений за деньги с баланса продавца.
     *
     * @return array<string, mixed> новое состояние (как state())
     */
    public function purchasePack(User $user, Seller $seller): array
    {
        if (! $this->isAvailable()) {
            throw new AiFillException('Заполнение с помощью ИИ сейчас недоступно.', 403);
        }

        $size = $this->settings->packSize();
        $priceInCents = $this->settings->packPriceInCents();

        DB::transaction(function () use ($user, $seller, $size, $priceInCents): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $lockedSeller = Seller::query()->lockForUpdate()->findOrFail($seller->getKey());

            if ((int) $lockedSeller->user_id !== (int) $lockedUser->getKey()) {
                throw new AiFillException('Этот магазин вам не принадлежит.', 403);
            }

            $balanceInCents = $this->toCents($lockedUser->getRawOriginal('balance') ?? '0');

            if ($balanceInCents < $priceInCents) {
                throw new AiFillException(
                    'Недостаточно средств на балансе. Нужно '.$this->settings->money($priceInCents)
                    .' руб, на балансе '.$this->settings->money($balanceInCents).' руб.',
                    402,
                );
            }

            $newBalanceInCents = $balanceInCents - $priceInCents;
            $lockedUser->forceFill(['balance' => $this->settings->format($newBalanceInCents)])->save();
            $lockedSeller->forceFill(['ai_fill_credits' => (int) $lockedSeller->ai_fill_credits + $size])->save();

            $this->ledger->record(
                $lockedUser,
                BalanceTransactionType::AiFillPurchase,
                -$priceInCents,
                $newBalanceInCents,
                'Пакет ИИ-заполнений карточек: '.$size.' шт.',
                $lockedSeller,
                ['pack_size' => $size],
            );

            activity('products')
                ->causedBy($lockedUser)
                ->performedOn($lockedSeller)
                ->withProperties([
                    'action' => 'ai_fill_purchase',
                    'pack_size' => $size,
                    'price' => $this->settings->format($priceInCents),
                    'balance_before' => $this->settings->format($balanceInCents),
                    'balance_after' => $this->settings->format($newBalanceInCents),
                ])
                ->log('Куплен пакет ИИ-заполнений: '.$size.' шт.');
        });

        return $this->state($seller->refresh(), $user->refresh());
    }

    private function trialLeft(Seller $seller): int
    {
        return max(0, $this->settings->freePerShop() - (int) $seller->ai_fill_trial_used);
    }

    /** Списывает одно заполнение: сначала бесплатные, потом купленные. Возвращает, откуда списано. */
    private function charge(Seller $seller): string
    {
        return DB::transaction(function () use ($seller): string {
            $locked = Seller::query()->lockForUpdate()->findOrFail($seller->getKey());

            if ($this->trialLeft($locked) > 0) {
                $locked->forceFill(['ai_fill_trial_used' => (int) $locked->ai_fill_trial_used + 1])->save();

                return 'trial';
            }

            if ((int) $locked->ai_fill_credits > 0) {
                $locked->forceFill(['ai_fill_credits' => (int) $locked->ai_fill_credits - 1])->save();

                return 'credits';
            }

            throw new AiFillException('Заполнения закончились. Купите пакет, чтобы продолжить.', 402);
        });
    }

    /**
     * Фото продавца в виде data URL, уменьшенные для ИИ (дешевле и быстрее, деталей хватает).
     *
     * @param  array<int, mixed>  $tokens
     * @return array<int, string>
     */
    private function images(User $user, array $tokens): array
    {
        $images = [];
        $maxSide = (int) config('ai_fill.image_max_side', 1024);

        foreach ($tokens as $token) {
            if (count($images) >= (int) config('ai_fill.max_images', 3)) {
                break;
            }

            $path = is_string($token) ? $this->uploads->path($user, $token) : null;

            if ($path === null) {
                continue;
            }

            try {
                $image = Image::make($path)->resize($maxSide, $maxSide, function ($constraint) {
                    $constraint->aspectRatio();
                    $constraint->upsize();
                });

                $images[] = 'data:image/jpeg;base64,'.base64_encode((string) $image->encode('jpg', 80));
            } catch (Throwable) {
                continue;
            }
        }

        return $images;
    }

    /**
     * @param  array<int, string>  $images
     * @return array<string, mixed>
     */
    private function ask(array $images): array
    {
        $content = [['type' => 'text', 'text' => $this->userPrompt()]];

        foreach ($images as $image) {
            $content[] = ['type' => 'image_url', 'image_url' => ['url' => $image]];
        }

        try {
            $response = $this->client->pending((int) config('ai_fill.timeout', 45))
                ->post($this->client->url('chat/completions'), [
                    'model' => $this->settings->model(),
                    'temperature' => 0.2,
                    'max_tokens' => 900,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'system', 'content' => $this->systemPrompt()],
                        ['role' => 'user', 'content' => $content],
                    ],
                ]);
        } catch (ConnectionException $exception) {
            throw new AiFillException('ИИ сейчас не отвечает. Попробуйте ещё раз через минуту. Заполнение не списано.', 503, $exception);
        }

        if (! $response->successful()) {
            Log::warning('ИИ-заполнение карточки: ошибка OpenRouter', ['message' => $this->client->failureMessage($response)]);

            throw new AiFillException('ИИ сейчас не отвечает. Попробуйте ещё раз через минуту. Заполнение не списано.', 503);
        }

        $text = $response->json('choices.0.message.content');

        if (! is_string($text) || trim($text) === '') {
            throw new AiFillException('ИИ вернул пустой ответ. Попробуйте ещё раз. Заполнение не списано.', 503);
        }

        $text = trim($text);

        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $text, $matches)) {
            $text = trim($matches[1]);
        }

        try {
            $decoded = json_decode($text, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new AiFillException('ИИ ответил неразборчиво. Попробуйте ещё раз. Заполнение не списано.', 503, $exception);
        }

        if (! is_array($decoded)) {
            throw new AiFillException('ИИ ответил неразборчиво. Попробуйте ещё раз. Заполнение не списано.', 503);
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array{name: string, description: string, features: array<int, array{name: string, value: string}>, category: ?array{id: int, name: string, path: string}, alternatives: array<int, array{id: int, name: string, path: string}>}
     */
    private function present(array $answer): array
    {
        $name = $this->clean($answer['name'] ?? '', self::NAME_LIMIT);
        $description = $this->clean($answer['description'] ?? '', self::DESCRIPTION_LIMIT, keepLines: true);

        $features = [];

        foreach (is_array($answer['features'] ?? null) ? $answer['features'] : [] as $feature) {
            if (count($features) >= 4 || ! is_array($feature)) {
                continue;
            }

            $featureName = $this->clean($feature['name'] ?? '', 40);
            $value = $this->clean($feature['value'] ?? '', 80);

            if ($featureName === '' || $value === '') {
                continue;
            }

            // в базе характеристика хранится одной строкой «Название: значение» до 100 знаков
            $value = mb_substr($value, 0, max(1, self::FEATURE_LIMIT - mb_strlen($featureName) - 2));
            $features[] = ['name' => $featureName, 'value' => $value];
        }

        $keywords = [];

        foreach (is_array($answer['category_keywords'] ?? null) ? $answer['category_keywords'] : [] as $keyword) {
            if (is_string($keyword) && trim($keyword) !== '') {
                $keywords[] = $keyword;
            }
        }

        $keywords[] = (string) ($answer['category_guess'] ?? '');
        $keywords[] = $name;

        $matches = $name !== '' ? $this->categories->bestMatches($keywords, 5) : [];

        return [
            'name' => $name,
            'description' => $description,
            'features' => $features,
            'category' => $matches[0] ?? null,
            'alternatives' => array_slice($matches, 1),
        ];
    }

    private function clean(mixed $value, int $limit, bool $keepLines = false): string
    {
        $text = strip_tags(is_scalar($value) ? (string) $value : '');
        $text = $keepLines
            ? (string) preg_replace(["/[ \t]+/u", "/\n{3,}/u"], [' ', "\n\n"], str_replace("\r", '', $text))
            : (string) preg_replace('/\s+/u', ' ', $text);
        $text = trim($text, " \n\t\"'«»");

        return mb_substr($text, 0, $limit);
    }

    private function systemPrompt(): string
    {
        return <<<'PROMPT'
Ты помогаешь продавцу маркетплейса BIMM (Приднестровье) заполнить карточку товара по его фотографиям.
Отвечай только JSON без пояснений.
Правила:
- Пиши по-русски, простым языком. Не пиши каждое слово с большой буквы: с большой только первое слово и имена собственные.
- Опиши только то, что видно на фото. Не выдумывай бренд, модель, материал, размер, страну, гарантию и комплектацию, если их не видно на фото или на этикетке.
- Не указывай цену, контакты, ссылки, эмодзи, восклицательные знаки и рекламные обещания («лучший», «самый»).
- Если на фото нет товара или его невозможно понять, верни пустое название.
PROMPT;
    }

    private function userPrompt(): string
    {
        return <<<'PROMPT'
Заполни карточку товара по фото. Верни JSON строго такой структуры:
{
  "name": "короткое понятное название для покупателя, до 60 знаков, например «Женские кроссовки белые» или «Детская коляска прогулочная»",
  "description": "2–4 предложения о товаре: что это, как выглядит, для чего подходит; до 600 знаков",
  "features": [{"name": "Цвет", "value": "белый"}],
  "category_keywords": ["2–5 слов, по которым искать категорию в каталоге, от узкого к широкому, например «кроссовки», «обувь», «женская обувь»"],
  "category_guess": "как могла бы называться категория в каталоге, например «Кроссовки и кеды»"
}
Характеристик не больше 4 (например цвет, тип, материал, размер), только те, что видны на фото; название характеристики до 30 знаков, значение до 60 знаков.
PROMPT;
    }

    private function toCents(int|float|string $amount): int
    {
        return (int) round(((float) str_replace(',', '.', (string) $amount)) * 100);
    }
}
