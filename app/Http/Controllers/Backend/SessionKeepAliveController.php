<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * Пустой ответ, который продлевает сессию. Форма товара в кабинете дёргает его раз в 10 минут, пока открыта
 * (public/js/cabinet-product-form.js): иначе через SESSION_LIFETIME без действий продавца выкидывает из кабинета,
 * и долго заполняемая карточка не сохраняется.
 */
class SessionKeepAliveController extends Controller
{
    public function __invoke(): Response
    {
        return response()->noContent();
    }
}
