<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\Seller;
use Illuminate\Support\Facades\Cache;

/**
 * Выбор категории в форме товара: поиск по всему дереву, недавние категории продавца, подбор категории для ИИ.
 *
 * Предлагаются только категории последнего уровня (без подкатегорий) с активной цепочкой родителей: товар можно
 * положить только в такую (см. ProductWriteService::validateCategory). Путь вида «Одежда и обувь › Обувь ›
 * Кроссовки» строится один раз для всего дерева и хранится в кеше час; при правке категорий кеш сбрасывается.
 */
class CabinetCategorySearch
{
    public const CACHE_KEY = 'cabinet:category-leaves';

    private const SEPARATOR = ' › ';

    /**
     * @return array<int, array{id: int, name: string, path: string}>
     */
    public function search(string $query, int $limit = 20): array
    {
        $words = $this->words($query);

        if ($words === []) {
            return [];
        }

        $phrase = $this->normalize($query);
        $scored = [];

        foreach ($this->leaves() as $leaf) {
            $score = $this->score($leaf, $words, $phrase);

            if ($score > 0) {
                $scored[] = [$score, $leaf];
            }
        }

        usort($scored, fn (array $a, array $b) => [$b[0], mb_strlen($a[1]['path'])] <=> [$a[0], mb_strlen($b[1]['path'])]);

        return array_map(fn (array $item) => $this->present($item[1]), array_slice($scored, 0, $limit));
    }

    /**
     * Лучшие категории по набору слов (для ИИ: «кроссовки», «обувь», «мужские»). Совпадение хотя бы одного слова
     * уже засчитывается, а категории, где совпало больше слов и само название, идут первыми.
     *
     * @param  array<int, string>  $keywords
     * @return array<int, array{id: int, name: string, path: string}>
     */
    public function bestMatches(array $keywords, int $limit = 5): array
    {
        $words = [];

        foreach ($keywords as $keyword) {
            $words = array_merge($words, $this->words((string) $keyword));
        }

        $words = array_values(array_unique($words));

        if ($words === []) {
            return [];
        }

        $scored = [];

        foreach ($this->leaves() as $leaf) {
            $score = 0;

            foreach ($words as $word) {
                if (str_contains($leaf['name_norm'], $word)) {
                    $score += 6;
                } elseif (str_contains($leaf['path_norm'], $word)) {
                    $score += 2;
                }
            }

            if ($score > 0) {
                $scored[] = [$score, $leaf];
            }
        }

        usort($scored, fn (array $a, array $b) => [$b[0], mb_strlen($a[1]['path'])] <=> [$a[0], mb_strlen($b[1]['path'])]);

        return array_map(fn (array $item) => $this->present($item[1]), array_slice($scored, 0, $limit));
    }

    /**
     * Категории, куда продавец недавно добавлял товары (сначала последние).
     *
     * @return array<int, array{id: int, name: string, path: string}>
     */
    public function recentForSeller(Seller $seller, int $limit = 6): array
    {
        $ids = Product::query()
            ->where('seller_id', $seller->getKey())
            ->whereNotNull('category_id')
            ->orderByDesc('created_at')
            ->limit(60)
            ->pluck('category_id')
            ->unique()
            ->values();

        $leaves = $this->leaves();
        $recent = [];

        foreach ($ids as $id) {
            if (isset($leaves[(int) $id])) {
                $recent[] = $this->present($leaves[(int) $id]);
            }

            if (count($recent) >= $limit) {
                break;
            }
        }

        return $recent;
    }

    /** @return array{id: int, name: string, path: string}|null */
    public function find(?int $categoryId): ?array
    {
        if (! $categoryId) {
            return null;
        }

        $leaves = $this->leaves();

        return isset($leaves[$categoryId]) ? $this->present($leaves[$categoryId]) : null;
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<int, array{id: int, name: string, path: string, name_norm: string, path_norm: string}>
     */
    private function leaves(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addHour(), function (): array {
            $categories = Category::query()
                ->orderBy('_lft')
                ->get(['id', 'name', 'parent_id', 'is_active', '_lft', '_rgt'])
                ->keyBy('id');

            $leaves = [];

            foreach ($categories as $category) {
                // как Category::isLeaf(): у категории нет ни одной подкатегории
                if ((int) $category->_rgt - (int) $category->_lft !== 1) {
                    continue;
                }

                $names = [];
                $active = true;
                $node = $category;

                while ($node !== null) {
                    $active = $active && (bool) $node->is_active;
                    array_unshift($names, trim((string) $node->name));
                    $node = $node->parent_id ? $categories->get($node->parent_id) : null;
                }

                if (! $active) {
                    continue;
                }

                $path = implode(self::SEPARATOR, $names);
                $leaves[(int) $category->id] = [
                    'id' => (int) $category->id,
                    'name' => trim((string) $category->name),
                    'path' => $path,
                    'name_norm' => $this->normalize((string) $category->name),
                    'path_norm' => $this->normalize($path),
                ];
            }

            return $leaves;
        });
    }

    /**
     * @param  array{name_norm: string, path_norm: string}  $leaf
     * @param  array<int, string>  $words
     */
    private function score(array $leaf, array $words, string $phrase): int
    {
        $score = 0;

        foreach ($words as $word) {
            if (str_contains($leaf['name_norm'], $word)) {
                $score += 5;
            } elseif (str_contains($leaf['path_norm'], $word)) {
                $score += 2;
            } else {
                // все слова запроса должны найтись в пути категории
                return 0;
            }
        }

        if ($phrase !== '' && str_contains($leaf['name_norm'], $phrase)) {
            $score += 10;
        }

        if ($phrase !== '' && str_starts_with($leaf['name_norm'], $phrase)) {
            $score += 5;
        }

        return $score;
    }

    /**
     * Слова запроса без окончаний («кроссовки» → «кроссов»), чтобы находились и «кроссовок», и «кроссовка».
     *
     * @return array<int, string>
     */
    private function words(string $text): array
    {
        $parts = preg_split('/[^\p{L}\p{N}]+/u', $this->normalize($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = [];

        foreach ($parts as $part) {
            $length = mb_strlen($part);

            if ($length < 2) {
                continue;
            }

            $words[] = $length > 5 ? mb_substr($part, 0, $length - 2) : $part;
        }

        return array_values(array_unique($words));
    }

    private function normalize(string $text): string
    {
        return trim(str_replace('ё', 'е', mb_strtolower($text)));
    }

    /**
     * @param  array{id: int, name: string, path: string}  $leaf
     * @return array{id: int, name: string, path: string}
     */
    private function present(array $leaf): array
    {
        return ['id' => $leaf['id'], 'name' => $leaf['name'], 'path' => $leaf['path']];
    }
}
