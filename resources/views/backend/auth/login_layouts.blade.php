<!DOCTYPE html>
<html class="scroll-smooth overflow-x-hidden" lang="en">
  <head>
    <meta charset="utf-8">
    <title>@yield('title', \App\Support\PageTitle::brand())</title>
    <meta name="description" content="">
    <meta name="keywords" content="">
    <meta name="robots" content="noindex, nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#ffffff">
    <script>document.addEventListener('touchstart', function () {}, { passive: true });</script>{{-- без обработчика касаний Safari на iPhone не показывает :active у кнопок --}}
    <link rel="icon" href="{{ asset('img/favicon.png') }}?v={{ filemtime(public_path('img/favicon.png')) }}" type="image/x-icon" sizes="16x16">
    <link rel="stylesheet" href="{{ asset('auth/assets/styles/tailwind.min.css?v=5.0') }}">
    <link rel="stylesheet" href="{{ asset('auth/assets/styles/style.min.css?v=5.0') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Chivo:wght@400;700;900&amp;family=Noto+Sans:wght@400;500;600;700;800&amp;display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    
    <style>
        @media (max-width: 767px) {
            #btn-back-store {
                display: none !important;
            }
        }
        /* На мобильных устройствах логотип меньше */
        @media (max-width: 767px) {
            .logo img {
                max-height: 35px;
            }
        }

        @media (max-width: 767px) {
            header {
                min-height: 60px;
                padding: 10px 20px !important;
            }
        }

        @media (min-width: 768px) and (max-width: 1024px) {
            header {
                min-height: 70px;
            }
        }

        /* Страница входа не должна листаться, если форма помещается в экран: лишние отступы убраны, форма стоит по центру
           свободного места, высота считается по видимой части экрана (dvh), на телефоне за вычетом нижней панели (60 px). */
        #layout {
            min-height: 100vh;
            min-height: 100dvh;
        }

        @media (min-width: 768px) {
            header {
                min-height: 0;
                padding-top: 16px !important;
                padding-bottom: 16px !important;
            }
        }

        main {
            padding-top: 16px !important;
            padding-bottom: 14px !important;
        }

        main > div:first-of-type {
            display: flex;
            flex: 1 1 auto;
            align-items: center;
            justify-content: center;
            width: 100%;
        }

        main footer {
            padding-top: 12px !important;
        }

        main footer > div:first-child {
            margin-bottom: 10px !important;
        }

        @media (max-width: 767px) {
            #layout {
                min-height: calc(100vh - 60px);
                min-height: calc(100dvh - 60px);
            }

            main {
                padding-left: 16px !important;
                padding-right: 16px !important;
            }
        }

        /* iPhone увеличивает страницу, если у поля шрифт меньше 16px, и обратно не уменьшает (раньше это прятали
           запретом масштабирования maximum-scale=1): на сенсорных экранах поля не меньше 16px */
        @media (pointer: coarse) {
            :is(input:not([type="checkbox"], [type="radio"], [type="submit"], [type="button"], [type="hidden"]), textarea, select) {
                font-size: 16px !important;
            }

            :is(button, .btn, [role="button"]):active:not(:disabled) {
                scale: .97;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            html {
                scroll-behavior: auto !important;
            }
        }

        /* Низкие окна (ноутбуки, горизонтальный телефон): подвал не нужен */
        @media (max-height: 700px) {
            main footer {
                display: none !important;
            }
        }
    </style>
  </head>
<body class="w-screen relative overflow-x-hidden min-h-screen bg-gray-100 scrollbar-hide authentication-sign-in-page dark:bg-[#000]">
  <div class="wrapper mx-auto text-gray-900 font-normal grid min-h-screen scrollbar-hide grid-cols-[257px,1fr] grid-rows-[auto,1fr]" id="layout">

    <header class="flex items-center justify-between flex-wrap bg-neutral-bg p-5 gap-5 md:py-6 md:pl-[25px] md:pr-[38px] lg:flex-nowrap dark:bg-dark-neutral-bg lg:gap-0">
        <a class="logo" href="/">
            <img class="md:mr-[100px] lg:mr-[133px]" src="{{ asset('img/logo.png') }}" alt="логотип"></a>
        <a href="{{ url('/') }}" id="btn-back-store" class="btn btn-primary btn-default btn-rounded self-center">&#8592; Вернуться в маркетплейс</a>
    </header>

    <main class="overflow-x-scroll scrollbar-hide flex flex-1 min-h-0 flex-col pt-[42px] px-[23px] pb-[28px]">
    @yield('content') 
        
    
    
    <footer class="mt-auto pt-[37px]">
      <div class="w-full bg-neutral h-[1px] dark:bg-dark-neutral-border mb-[25px] hidden md:block"></div>
      <div class="flex items-center justify-between text-desc text-gray-400 flex-wrap gap-5 dark:text-gray-dark-400 hidden md:flex">
        <div class="flex items-center gap-2 flex-wrap">
          <p> <span>© {{ now()->year }}</span><span class="text-color-brands">&nbsp;{{ \App\Support\PageTitle::brand() }}</span></p>
        </div>
      <!--  <div class="flex items-center gap-[15px]"><a class="transition-colors duration-300 hover:text-color-brands" href="#">Об агентстве</a><a class="transition-colors duration-300 hover:text-color-brands" href="#">Careers</a><a class="transition-colors duration-300 hover:text-color-brands" href="#">Policy</a><a class="transition-colors duration-300 hover:text-color-brands" href="#">Contact</a></div> -->
      </div>
    </footer>
    </main>

    </div>

    @include('components.mobile-bottom-nav')
    <script type="text/javascript" src="@assetv('auth/assets/scripts/vendors/jquery-3.6.0.min.js')"></script>
    {{-- Графики и app.js шаблона админки здесь не нужны: на страницах входа их нечем было показать, а app.js при
         тёмной теме телефона перекрашивал страницу входа в чёрный (у сайта тёмной темы нет) и падал с ошибкой. --}}
 
  </body>
</html>
