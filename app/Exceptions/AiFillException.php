<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Понятная продавцу причина, почему «Заполнить с помощью ИИ» не сработало, и HTTP-код ответа:
 * 402 — закончились заполнения, 403 — функция выключена, 422 — нет фото, 503 — ИИ не ответил.
 */
class AiFillException extends RuntimeException
{
    public function __construct(string $message, private readonly int $status = 422, ?\Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }

    public function status(): int
    {
        return $this->status;
    }
}
