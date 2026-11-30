<?php

namespace App\Http\Controllers\Backend;

use App\Exceptions\AiFillException;
use App\Http\Controllers\Controller;
use App\Services\ProductAiFillService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * «Заполнить с помощью ИИ» в форме товара и покупка пакета заполнений за баланс.
 */
class ProductAiFillController extends Controller
{
    public function fill(Request $request, ProductAiFillService $aiFill): JsonResponse
    {
        $seller = $request->user()->seller;

        if (! $seller) {
            return response()->json(['message' => 'Сначала создайте магазин.'], 403);
        }

        $data = $request->validate([
            'tokens' => ['required', 'array', 'min:1', 'max:5'],
            'tokens.*' => ['string', 'max:64'],
        ], [
            'tokens.required' => 'Сначала добавьте хотя бы одно фото товара.',
            'tokens.min' => 'Сначала добавьте хотя бы одно фото товара.',
        ]);

        try {
            return response()->json($aiFill->fill($request->user(), $seller, $data['tokens']));
        } catch (AiFillException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'state' => $aiFill->state($seller->refresh(), $request->user()->refresh()),
            ], $exception->status());
        }
    }

    public function purchase(Request $request, ProductAiFillService $aiFill): JsonResponse
    {
        $seller = $request->user()->seller;

        if (! $seller) {
            return response()->json(['message' => 'Сначала создайте магазин.'], 403);
        }

        try {
            $state = $aiFill->purchasePack($request->user(), $seller);
        } catch (AiFillException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'state' => $aiFill->state($seller->refresh(), $request->user()->refresh()),
            ], $exception->status());
        }

        return response()->json([
            'message' => 'Пакет куплен: на счету '.$state['remaining'].' заполнений.',
            'state' => $state,
        ]);
    }
}
