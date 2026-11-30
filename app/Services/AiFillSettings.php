<?php

namespace App\Services;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Throwable;

/**
 * Настройки «Заполнить с помощью ИИ»: включено ли, размер и цена пакета, сколько бесплатных заполнений
 * получает каждый магазин, какой моделью OpenRouter пользоваться. Хранятся одной записью в site_settings.
 */
class AiFillSettings
{
    /** @return array{enabled: bool, pack_size: int, pack_price_cents: int, free_per_shop: int, model: string} */
    public function all(): array
    {
        $cached = Cache::get(config('ai_fill.cache_key'));

        if (is_array($cached)) {
            return $cached;
        }

        $settings = $this->defaults();

        try {
            if (app(SchemaInspector::class)->hasTable('site_settings')) {
                $stored = SiteSetting::query()->where('key', config('ai_fill.setting_key'))->value('value');
                $decoded = is_string($stored) ? json_decode($stored, true) : null;

                if (is_array($decoded)) {
                    $settings = $this->normalize(array_merge($settings, $decoded));
                }
            }
        } catch (Throwable) {
            // используем значения по умолчанию
        }

        Cache::forever(config('ai_fill.cache_key'), $settings);

        return $settings;
    }

    public function enabled(): bool
    {
        return $this->all()['enabled'];
    }

    public function packSize(): int
    {
        return $this->all()['pack_size'];
    }

    public function packPriceInCents(): int
    {
        return $this->all()['pack_price_cents'];
    }

    public function packPrice(): string
    {
        return $this->format($this->packPriceInCents());
    }

    public function freePerShop(): int
    {
        return $this->all()['free_per_shop'];
    }

    public function model(): string
    {
        return $this->all()['model'];
    }

    /**
     * @param  array{enabled?: mixed, pack_size?: mixed, pack_price?: mixed, free_per_shop?: mixed, model?: mixed}  $input
     */
    public function save(array $input): void
    {
        $price = str_replace(',', '.', trim((string) ($input['pack_price'] ?? '')));

        if (! preg_match('/^\d{1,6}(?:\.\d{1,2})?$/', $price)) {
            throw new InvalidArgumentException('Цена пакета должна быть неотрицательным числом с точностью до копеек.');
        }

        $settings = $this->normalize([
            'enabled' => (bool) ($input['enabled'] ?? false),
            'pack_size' => (int) ($input['pack_size'] ?? 0),
            'pack_price_cents' => (int) round(((float) $price) * 100),
            'free_per_shop' => (int) ($input['free_per_shop'] ?? 0),
            'model' => (string) ($input['model'] ?? ''),
        ]);

        if ($settings['pack_size'] < 1) {
            throw new InvalidArgumentException('В пакете должно быть хотя бы одно заполнение.');
        }

        SiteSetting::query()->updateOrCreate(
            ['key' => config('ai_fill.setting_key')],
            ['value' => json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
        );

        Cache::forever(config('ai_fill.cache_key'), $settings);
    }

    public function format(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    /** Сумма для продавца: «50», а копейки только если они есть — «12.50». */
    public function money(int $cents): string
    {
        return $cents % 100 === 0 ? (string) intdiv($cents, 100) : $this->format($cents);
    }

    /** @return array{enabled: bool, pack_size: int, pack_price_cents: int, free_per_shop: int, model: string} */
    private function defaults(): array
    {
        $defaults = config('ai_fill.defaults', []);

        return $this->normalize([
            'enabled' => (bool) ($defaults['enabled'] ?? true),
            'pack_size' => (int) ($defaults['pack_size'] ?? 20),
            'pack_price_cents' => (int) round(((float) ($defaults['pack_price'] ?? 50)) * 100),
            'free_per_shop' => (int) ($defaults['free_per_shop'] ?? 3),
            'model' => (string) ($defaults['model'] ?? 'openai/gpt-4o-mini'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array{enabled: bool, pack_size: int, pack_price_cents: int, free_per_shop: int, model: string}
     */
    private function normalize(array $settings): array
    {
        $model = trim((string) ($settings['model'] ?? ''));

        return [
            'enabled' => (bool) ($settings['enabled'] ?? true),
            'pack_size' => max(0, min(10000, (int) ($settings['pack_size'] ?? 0))),
            'pack_price_cents' => max(0, (int) ($settings['pack_price_cents'] ?? 0)),
            'free_per_shop' => max(0, min(1000, (int) ($settings['free_per_shop'] ?? 0))),
            'model' => $model !== '' ? $model : (string) config('ai_fill.defaults.model', 'openai/gpt-4o-mini'),
        ];
    }
}
