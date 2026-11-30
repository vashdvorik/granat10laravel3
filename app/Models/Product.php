<?php

namespace App\Models;

use App\Enums\ProductModerationStatus;
use App\Services\CatalogCacheService;
use App\Services\ProductVisibilityResolver;
use App\Services\ProductViewStateFactory;
use App\Services\RegionalContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Laravel\Scout\Searchable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Product extends Model
{
    use HasFactory, LogsActivity, Searchable;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'price', 'lowprice', 'is_vip', 'vip_until', 'is_active', 'publication_requested', 'category_id', 'seller_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('products')
            ->setDescriptionForEvent(fn (string $eventName) => match ($eventName) {
                'created' => 'Товар создан: "'.$this->name.'"',
                'updated' => 'Товар обновлён: "'.$this->name.'"',
                'deleted' => 'Товар удалён: "'.$this->name.'"',
                default => $eventName,
            });
    }

    protected $fillable = [
        'name',
        'price',
        'lowprice',
        'desc',
        'features1',
        'features2',
        'features3',
        'features4',
        'alias',
        'is_vip',
        'vip_until',
        'is_active',
        'publication_requested',
        'can_order',
        'delivery_enabled',
        'category_id',
        'seller_id',
        'sale_started_at',
        'push_at',
    ];

    protected $guarded = [
        'id',

    ];

    protected $casts = [
        'push_at' => 'datetime',
        'sale_started_at' => 'datetime',
        'vip_until' => 'datetime',
        'is_vip' => 'boolean',
        'moderation_status' => ProductModerationStatus::class,
        'moderation_version' => 'integer',
        'moderated_version' => 'integer',
        'moderation_risk_score' => 'decimal:4',
        'moderation_submitted_at' => 'datetime',
        'moderated_at' => 'datetime',
        'is_active' => 'boolean',
        'publication_requested' => 'boolean',
        'can_order' => 'boolean',
        'delivery_enabled' => 'boolean',
    ];

    public function searchableAs(): string
    {
        return 'products';
    }

    public function shouldBeSearchable(): bool
    {
        return $this->moderation_status === ProductModerationStatus::Approved
            && $this->moderated_version === $this->moderation_version
            && $this->is_active
            && ! $this->seller?->isHidden();
    }

    public function toSearchableArray(): array
    {
        $this->loadMissing(['category', 'seller.settlement']);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->desc,
            'features' => array_values(array_filter([
                $this->features1,
                $this->features2,
                $this->features3,
                $this->features4,
            ])),
            'category_id' => $this->category_id,
            'category_name' => $this->category?->name,
            'seller_id' => $this->seller_id,
            'seller_name' => $this->seller?->name,
            'settlement_id' => $this->seller?->settlement_id,
            'is_vip' => (int) $this->isVipActive(),
            'push_at' => $this->push_at?->getTimestamp() ?? 0,
        ];
    }

    /**
     * Скидка есть, только если цена со скидкой больше 0 и меньше обычной — так же считают сортировка по цене,
     * распродажа и SEO. Цена со скидкой 0 значит «скидки нет», а не «бесплатно».
     */
    public function hasDiscount(): bool
    {
        return $this->lowprice !== null && (float) $this->lowprice > 0 && (float) $this->lowprice < (float) $this->price;
    }

    /** Цена, по которой товар продаётся сейчас. 0 — цену уточняют у продавца (см. App\Support\Money::priceLabel). */
    public function currentPrice(): float
    {
        return $this->hasDiscount() ? (float) $this->lowprice : (float) $this->price;
    }

    public function category()
    {
        return $this->belongsTo(\App\Models\Category::class);
    }

    public function seller()
    {
        return $this->belongsTo(\App\Models\Seller::class);
    }

    public function images()
    {
        return $this->hasMany(\App\Models\Image::class);
    }

    public function mainImage(): HasOne
    {
        return $this->hasOne(Image::class)
            ->where('is_main', true)
            ->orderBy('order');
    }

    public function moderationRuns(): HasMany
    {
        return $this->hasMany(ProductModerationRun::class);
    }

    public function moderationActions(): HasMany
    {
        return $this->hasMany(ProductModerationAction::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function moderatedBy()
    {
        return $this->belongsTo(User::class, 'moderated_by_user_id');
    }

    public function getDisplayStatusAttribute(): string
    {
        if (
            $this->moderation_status === ProductModerationStatus::Approved
            && $this->moderated_version === $this->moderation_version
        ) {
            return $this->is_active ? 'Опубликован' : 'Снят с публикации';
        }

        return $this->moderation_status->label();
    }

    public function getViewStateAttribute(): \App\Data\ProductViewState
    {
        return app(ProductViewStateFactory::class)->make($this);
    }

    public function getCabinetStateAttribute(): \App\Data\ProductCabinetState
    {
        return app(\App\Services\ProductCabinetStateService::class)->make($this);
    }

    public function getCabinetStateSignatureAttribute(): string
    {
        $state = $this->cabinet_state;

        return sha1(implode('|', [
            $state->status,
            $state->label,
            $state->color,
            (int) $state->enabledBySeller,
            (int) $state->publicationRequested,
            (int) $state->moderationActual,
            (int) $state->hasImages,
            (int) $state->canBeOrdered,
            (int) $state->visibleToBuyers,
            (string) ($state->hiddenReason ?? ''),
            implode(',', $state->secondaryReasons),
            (string) ($state->primaryAction ?? ''),
            (string) ($state->primaryActionLabel ?? ''),
            (string) ($this->moderation_status?->value ?? ''),
            (string) ($this->moderation_version ?? ''),
            (string) ($this->moderated_version ?? ''),
            (int) $this->is_active,
            (int) $this->is_vip,
            (string) ($this->vip_until?->timestamp ?? ''),
            (int) $this->publication_requested,
            (string) ($this->push_at?->timestamp ?? ''),
            (string) ($this->updated_at?->timestamp ?? ''),
        ]));
    }

    /**
     * Scope: публичные товары
     * (продавец активировал, модерация пройдена и актуальна)
     */
    /**
     * VIP действует сейчас: флаг включён и срок не истёк (null = без срока)
     */
    public function isVipActive(): bool
    {
        return (bool) $this->is_vip
            && ($this->vip_until === null || $this->vip_until->isFuture());
    }

    /** Товары, у которых VIP действует сейчас (флаг включён и срок не истёк; null = без срока). */
    public function scopeVipActive(Builder $query): Builder
    {
        return $query->where('products.is_vip', true)
            ->where(fn (Builder $q) => $q->whereNull('products.vip_until')->orWhere('products.vip_until', '>', now()));
    }

    /** Сначала товары с действующим VIP. Не зависит от того, успел ли планировщик снять просроченный флаг. */
    public function scopeOrderByVipFirst(Builder $query): Builder
    {
        return $query->orderByRaw(
            'CASE WHEN products.is_vip = 1 AND (products.vip_until IS NULL OR products.vip_until > ?) THEN 1 ELSE 0 END DESC',
            [now()->toDateTimeString()],
        );
    }

    public function scopeVisible($query)
    {
        return app(ProductVisibilityResolver::class)->applyPublicVisibility($query);
    }

    public function scopeForRegionalContext(Builder $query, ?RegionalContext $context = null): Builder
    {
        $context ??= app(RegionalContext::class);
        $settlement = $context->settlement();

        return $query->when($settlement, function (Builder $regionalQuery) use ($settlement) {
            $regionalQuery->whereHas(
                'seller',
                fn (Builder $sellerQuery) => $sellerQuery->where('settlement_id', $settlement->id)
            );
        });
    }

    // ==========================================
    // РАБОТА С КЕШЕМ
    // ==========================================

    /**
     * Очистить все кеши, связанные с товарами
     */
    public static function clearProductCaches($category = null, $oldCategoryId = null)
    {
        app(CatalogCacheService::class)->forgetProductCatalog($category, $oldCategoryId);
    }

    /**
     * Получить закешированное количество товаров в категории (включая подкатегории)
     */
    public static function getCategoryProductsCount($categoryId)
    {
        return app(CatalogCacheService::class)->rememberCategoryProductsCount((int) $categoryId, function () use ($categoryId) {
            $category = \App\Models\Category::find($categoryId);
            if (! $category) {
                return 0;
            }

            $categoryIds = \App\Models\Category::whereDescendantOrSelf($categoryId)->pluck('id');

            return self::visible()
                ->forRegionalContext()
                ->whereIn('category_id', $categoryIds)
                ->count();
        });
    }

    /**
     * Количество видимых товаров сразу для нескольких категорий (с подкатегориями).
     *
     * Ключи кеша и их сброс те же, что у getCategoryProductsCount(). Но если в кеше нет нескольких категорий,
     * считаются они все вместе тремя запросами, а не тремя запросами на каждую.
     *
     * @param  array<int, int|string>  $categoryIds
     * @return array<int, int> [id категории => число товаров]
     */
    public static function getCategoryProductsCounts(array $categoryIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $categoryIds)));
        $cache = app(CatalogCacheService::class);
        $batch = null;
        $counts = [];

        foreach ($ids as $id) {
            $counts[$id] = $cache->rememberCategoryProductsCount($id, function () use (&$batch, $ids, $id): int {
                $batch ??= self::countVisibleProductsByCategory($ids);

                return $batch[$id] ?? 0;
            });
        }

        return $counts;
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    private static function countVisibleProductsByCategory(array $ids): array
    {
        $perCategory = self::visible()
            ->forRegionalContext()
            ->select('category_id', \Illuminate\Support\Facades\DB::raw('count(*) as aggregate'))
            ->groupBy('category_id')
            ->pluck('aggregate', 'category_id');

        if ($perCategory->isEmpty()) {
            return [];
        }

        // потомки категории лежат внутри её границ _lft.._rgt (вложенные множества)
        $lefts = \App\Models\Category::query()->whereIn('id', $perCategory->keys())->pluck('_lft', 'id');
        $result = [];

        foreach (\App\Models\Category::query()->whereIn('id', $ids)->get(['id', '_lft', '_rgt']) as $category) {
            $total = 0;

            foreach ($lefts as $categoryId => $left) {
                if ($left >= $category->_lft && $left <= $category->_rgt) {
                    $total += (int) $perCategory[$categoryId];
                }
            }

            $result[$category->id] = $total;
        }

        return $result;
    }

    /**
     * Получить закешированный диапазон цен товаров
     */
    public static function getCachedPriceRange()
    {
        return app(CatalogCacheService::class)->rememberProductPriceRange(function () {
            return [
                'min' => self::visible()->forRegionalContext()->min('price') ?? 0,
                'max' => self::visible()->forRegionalContext()->max('price') ?? 0,
            ];
        });
    }
}
