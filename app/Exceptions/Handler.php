<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class Handler extends ExceptionHandler
{
    /** Сообщение, когда форма была открыта дольше, чем живёт сессия (SESSION_LIFETIME). */
    public const SESSION_EXPIRED_MESSAGE = 'Страница была открыта слишком долго и устарела. Проверьте данные и отправьте ещё раз.';

    public const SESSION_EXPIRED_JSON_MESSAGE = 'Страница устарела. Обновите её и повторите.';

    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }
        public function render($request, Throwable $exception)
    {
        if ($exception instanceof TokenMismatchException) {
            return $this->sessionExpired($request);
        }

        // Обработка 404 и MethodNotAllowed для backend
        if ($request->is('account*')) {
            if ($exception instanceof NotFoundHttpException
                || $exception instanceof MethodNotAllowedHttpException
                || $exception instanceof ModelNotFoundException
                || ($exception instanceof HttpException && $exception->getStatusCode() == 404)
            ) {
                return response()->view('backend.cabinet.404', [], 404);
            }
        }

        return parent::render($request, $exception);
    }

    /**
     * Сессия истекла, пока форма была открыта (защитный токен формы больше не подходит). Вместо английской страницы
     * «419 | Page Expired» возвращаем на форму с введёнными данными и понятным сообщением: покупатель не теряет заказ,
     * продавец — карточку товара. Пароли обратно не подставляем.
     */
    private function sessionExpired(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => self::SESSION_EXPIRED_JSON_MESSAGE], 419);
        }

        if ($request->routeIs('logout')) {
            return redirect('/'); // выйти и так получилось: сессии уже нет
        }

        return redirect()->back()
            ->withInput(Arr::except($request->input(), array_merge($this->dontFlash, ['_token', '_method'])))
            ->withErrors(['session' => self::SESSION_EXPIRED_MESSAGE]);
    }
}
