{{-- Страницы ошибок 419, 429, 500, 503 в оформлении сайта. Самостоятельный шаблон: без общего макета и базы данных,
     иначе при сбое базы (500) или на техработах (503) не открылась бы и сама страница ошибки. 404 — отдельно (404.blade.php). --}}
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#ffffff">
    <title>@yield('title') — {{ \App\Support\PageTitle::brand() }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            min-height: 100dvh;
            margin: 0;
            padding: 24px 16px calc(24px + env(safe-area-inset-bottom, 0px));
            background: #f6f4fb;
            color: #222;
            font-family: sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        .error-box {
            width: 100%;
            max-width: 460px;
            padding: 32px 28px;
            border: 1px solid #ece8f4;
            border-radius: 18px;
            background: #fff;
            text-align: center;
            box-shadow: 0 18px 45px rgba(60, 40, 110, .08);
        }
        .error-box__logo { display: inline-block; margin-bottom: 26px; }
        .error-box__logo img { display: block; width: auto; height: 34px; }
        .error-box__code { margin: 0 0 8px; color: #9b7bc4; font-size: 13px; font-weight: 600; letter-spacing: .08em; }
        .error-box h1 { margin: 0 0 12px; font-size: 24px; line-height: 1.25; letter-spacing: -.02em; }
        .error-box p { margin: 0 0 26px; color: #666; font-size: 16px; line-height: 1.55; }
        .error-box__actions { display: grid; gap: 10px; }
        .error-box__btn {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 50px;
            padding: 0 20px;
            border: 0;
            border-radius: 12px;
            font: inherit;
            font-size: 16px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            touch-action: manipulation;
        }
        .error-box__btn--primary { background: linear-gradient(90deg, #b965ed, #4ed9ee); color: #fff; }
        .error-box__btn--secondary { border: 1px solid #ddd5ea; background: #fff; color: #6f3fa3; }
        .error-box__btn:focus-visible { outline: 2px solid #9d64e8; outline-offset: 2px; }
        .error-box__btn:active { scale: .97; }
        @media (hover: hover) and (pointer: fine) {
            .error-box__btn--primary:hover { filter: brightness(1.05); }
            .error-box__btn--secondary:hover { border-color: #b965ed; }
        }
    </style>
</head>
<body>
    <main class="error-box">
        <a class="error-box__logo" href="{{ url('/') }}">
            <img src="{{ asset('img/logo.png') }}" alt="{{ \App\Support\PageTitle::brand() }} — на главную">
        </a>
        <p class="error-box__code">Ошибка @yield('code')</p>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <div class="error-box__actions">
            <button type="button" class="error-box__btn error-box__btn--primary" onclick="location.reload()">Обновить страницу</button>
            <a class="error-box__btn error-box__btn--secondary" href="{{ url('/') }}">На главную</a>
        </div>
    </main>
</body>
</html>
