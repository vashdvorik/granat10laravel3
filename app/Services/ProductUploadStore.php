<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Facades\Image;

/**
 * Фото товара, загруженные заранее, ещё до сохранения формы.
 *
 * Форма отправляет каждое фото сразу при выборе (уже уменьшенное в браузере) и получает токен. При сохранении
 * товара уходят только токены, поэтому ошибка в любом поле больше не стирает выбранные фото, а «Заполнить с
 * помощью ИИ» может смотреть на те же фото. Файлы лежат в закрытой папке у каждого пользователя своей;
 * через сутки неиспользованные удаляет команда products:purge-uploads.
 */
class ProductUploadStore
{
    private const DIRECTORY = 'product-uploads';

    private const MAX_SIDE = 1600;

    private const TOKEN_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    /** Сохраняет фото (повёрнутым по EXIF и не больше 1600 px по длинной стороне) и возвращает токен. */
    public function store(User $user, UploadedFile $file): string
    {
        $token = (string) Str::uuid();

        $image = Image::make($file)->orientate();
        $image->resize(self::MAX_SIDE, self::MAX_SIDE, function ($constraint) {
            $constraint->aspectRatio();
            $constraint->upsize();
        });

        $this->disk()->put($this->relativePath($user, $token), (string) $image->encode('jpg', 88));

        return $token;
    }

    public function isToken(mixed $token): bool
    {
        return is_string($token) && preg_match(self::TOKEN_PATTERN, $token) === 1;
    }

    public function exists(User $user, string $token): bool
    {
        return $this->isToken($token) && $this->disk()->exists($this->relativePath($user, $token));
    }

    /** Полный путь к файлу пользователя или null, если токен чужой, неверный или файл уже удалён. */
    public function path(User $user, string $token): ?string
    {
        return $this->exists($user, $token) ? $this->disk()->path($this->relativePath($user, $token)) : null;
    }

    /**
     * Превращает токены пользователя в файлы для обычного сохранения фото товара (в том же порядке).
     * Чужие и уже удалённые токены пропускаются.
     *
     * @param  array<int, mixed>  $tokens
     * @return array<int, UploadedFile>
     */
    public function resolve(User $user, array $tokens): array
    {
        $files = [];

        foreach (array_values(array_unique(array_filter($tokens, fn ($token) => $this->isToken($token)))) as $token) {
            $path = $this->path($user, $token);

            if ($path !== null) {
                // test=true: файл не пришёл в этом запросе, но это наш проверенный файл
                $files[] = new UploadedFile($path, $token.'.jpg', 'image/jpeg', null, true);
            }
        }

        return $files;
    }

    /** @param  array<int, mixed>  $tokens */
    public function forget(User $user, array $tokens): void
    {
        foreach ($tokens as $token) {
            if ($this->isToken($token)) {
                $this->disk()->delete($this->relativePath($user, $token));
            }
        }
    }

    /** Удаляет файлы старше указанного числа часов. Возвращает, сколько удалено. */
    public function purgeOlderThan(int $hours): int
    {
        $threshold = now()->subHours($hours)->getTimestamp();
        $deleted = 0;

        foreach ($this->disk()->allFiles(self::DIRECTORY) as $file) {
            if ($this->disk()->lastModified($file) < $threshold) {
                $this->disk()->delete($file);
                $deleted++;
            }
        }

        return $deleted;
    }

    private function relativePath(User $user, string $token): string
    {
        return self::DIRECTORY.'/'.$user->getKey().'/'.$token.'.jpg';
    }

    private function disk(): \Illuminate\Filesystem\FilesystemAdapter
    {
        return Storage::disk('local');
    }
}
