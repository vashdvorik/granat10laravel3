<?php

namespace App\Support;

/** Деньги в копейках: форматирование для интерфейса. */
final class Money
{
    /** 123456 → «1 234,56» */
    public static function format(int $cents): string
    {
        return number_format($cents / 100, 2, ',', ' ');
    }

    /**
     * Цена товара на витрине, без валюты: 1299.5 → «1 299,50», 1300 → «1 300». Копейки только если они есть,
     * цена не округляется (продавец указал 1 299,50 — покупатель видит 1 299,50 и в карточке, и в заказе).
     * Между разрядами неразрывный пробел: число не разрывается переносом строки.
     */
    public static function price(mixed $amount, string $thousands = "\u{00A0}"): string
    {
        $cents = self::fromDecimal($amount);

        return number_format($cents / 100, $cents % 100 === 0 ? 0 : 2, ',', $thousands);
    }

    /** Цена 0 на витрине — «Уточняйте цену»: продавец назовёт её по телефону. */
    public const NEGOTIABLE = 'Уточняйте цену';

    public static function isNegotiable(mixed $amount): bool
    {
        return self::fromDecimal($amount) <= 0;
    }

    /** Цена с валютой для витрины: «1 299,50 руб.»; при цене 0 — «Уточняйте цену». */
    public static function priceLabel(mixed $amount, ?string $currency = null): string
    {
        return self::isNegotiable($amount)
            ? self::NEGOTIABLE
            : self::price($amount).' '.($currency ?? self::storefrontCurrency());
    }

    /** Валюта цен на витрине: в старом дизайне везде «руб.», в новых темах — «₽». */
    public static function storefrontCurrency(): string
    {
        return app(\App\Services\DesignManager::class)->current() === 'legacy' ? 'руб.' : '₽';
    }

    /** Десятичная сумма из БД («12.50», 12.5, null) → копейки. */
    public static function fromDecimal(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    /** Админка везде показывает суммы в RUP: 123456 → «1 234,56 RUP»; −500 → «−5,00 RUP» */
    public static function rup(int $cents, bool $withSign = false): string
    {
        $sign = $cents < 0 ? '−' : ($withSign && $cents > 0 ? '+' : '');

        return $sign.self::format(abs($cents)).' RUP';
    }

    /** 123456 → «1 234,56 ₽»; −500 → «−5,00 ₽» */
    public static function rubles(int $cents): string
    {
        return ($cents < 0 ? '−' : '').self::format(abs($cents)).' ₽';
    }
}
