<?php

namespace App\Support;

/**
 * Телефоны для показа людям и для ссылок «Позвонить».
 *
 * Номера ПМР и Молдовы (+373) хранятся по-разному: «+37377700111» у покупателей, «77990360», «077993603»
 * и «(779)93-603» у продавцов. Для людей показываем одинаково — «+373 779 90 360», а ссылку tel: делаем
 * с кодом страны: номер без 0 и без +373 («tel:77990360») с телефона не дозванивается.
 * Номера других стран не узнаём и оставляем как есть.
 */
final class Phone
{
    /** «+373 779 90 360» — как в подсказке поля телефона при заказе; незнакомый номер — как есть. */
    public static function format(?string $phone): string
    {
        $national = self::national($phone);

        if ($national === null) {
            return trim((string) $phone);
        }

        return '+373 '.substr($national, 0, 3).' '.substr($national, 3, 2).' '.substr($national, 5, 3);
    }

    /** Для href="tel:…": «+37377990360»; незнакомый номер — только цифры и плюс. */
    public static function href(?string $phone): string
    {
        $national = self::national($phone);

        return $national !== null
            ? '+373'.$national
            : (string) preg_replace('/[^\d+]/', '', (string) $phone);
    }

    /** Восьмизначный номер внутри страны (779 90 360) или null, если номер не похож на номер +373. */
    private static function national(?string $phone): ?string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $phone);

        return match (true) {
            strlen($digits) === 8 && $digits[0] !== '0' => $digits,
            strlen($digits) === 9 && $digits[0] === '0' => substr($digits, 1),
            strlen($digits) === 11 && str_starts_with($digits, '373') => substr($digits, 3),
            default => null,
        };
    }
}
