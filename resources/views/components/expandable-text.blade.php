{{-- Длинный текст продавца (описание магазина — до 2000 знаков): видны первые строки и кнопка «Показать полностью»,
     чтобы товары магазина не уезжали на третий экран телефона. Короткий текст показывается как есть, без кнопки.
     Без JavaScript текст виден целиком. Параметры: $text, $class — класс абзаца, $lines — сколько строк (по умолчанию 4). --}}
<div class="expandable-text" data-expandable style="--expandable-lines: {{ (int) ($lines ?? 4) }}">
    <p @if(! empty($class)) class="{{ $class }}" @endif data-expandable-body>{{ $text }}</p>
    <button type="button" class="expandable-text__toggle" data-expandable-toggle aria-expanded="false" hidden>Показать полностью</button>
</div>
@once
    <style>
        .expandable-text.is-collapsed [data-expandable-body] {
            display: -webkit-box;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: var(--expandable-lines, 4);
            overflow: hidden;
        }

        .expandable-text__toggle {
            margin: 6px 0 0;
            padding: 0;
            border: 0;
            background: none;
            color: inherit;
            font: inherit;
            font-size: 14px;
            font-weight: 600;
            text-decoration: underline;
            text-underline-offset: 3px;
            cursor: pointer;
        }
    </style>
    <script>
        (function () {
            function setUp() {
                document.querySelectorAll('[data-expandable]:not([data-expandable-ready])').forEach(function (box) {
                    var body = box.querySelector('[data-expandable-body]');
                    var toggle = box.querySelector('[data-expandable-toggle]');
                    box.setAttribute('data-expandable-ready', '');
                    box.classList.add('is-collapsed');

                    if (body.scrollHeight - body.clientHeight < 2) { // текст и так помещается
                        box.classList.remove('is-collapsed');
                        return;
                    }

                    toggle.hidden = false;
                    toggle.addEventListener('click', function () {
                        var collapsed = box.classList.toggle('is-collapsed');
                        toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                        toggle.textContent = collapsed ? 'Показать полностью' : 'Свернуть';
                    });
                });
            }

            setUp(); // сразу, чтобы длинный текст не мелькал целиком
            document.addEventListener('DOMContentLoaded', setUp);
        })();
    </script>
@endonce
