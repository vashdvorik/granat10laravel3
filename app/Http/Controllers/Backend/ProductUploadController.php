<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Services\ProductUploadStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Фото товара загружаются сразу при выборе, ещё до сохранения формы (см. ProductUploadStore).
 */
class ProductUploadController extends Controller
{
    public function store(Request $request, ProductUploadStore $uploads): JsonResponse
    {
        if (! $request->user()->seller) {
            return response()->json(['message' => 'Сначала создайте магазин.'], 403);
        }

        $request->validate([
            'image' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:15360'],
        ], [
            'image.required' => 'Выберите фото.',
            'image.image' => 'Файл должен быть изображением.',
            'image.mimes' => 'Поддерживаются фото JPG, PNG и WebP.',
            'image.max' => 'Фото слишком большое: не больше 15 МБ.',
        ]);

        try {
            $token = $uploads->store($request->user(), $request->file('image'));
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => 'Не удалось прочитать фото. Попробуйте другое.'], 422);
        }

        return response()->json([
            'token' => $token,
            'url' => route('account.store.products.uploads.show', $token),
        ]);
    }

    /** Превью загруженного фото (например, после ошибки в форме) — только его владельцу. */
    public function show(Request $request, string $token, ProductUploadStore $uploads): BinaryFileResponse
    {
        $path = $uploads->path($request->user(), $token);

        abort_if($path === null, 404);

        return response()->file($path, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
