<x-filament-panels::page>
    @unless($this->hasApiKey())
        <x-filament::section>
            <x-slot name="heading">Ключ OpenRouter не задан</x-slot>
            <x-slot name="description">
                Кнопка «Заполнить с помощью ИИ» не появится у продавцов, пока не задан ключ OpenRouter.
                Ключ общий с модерацией: его вводят в разделе «Настройки модерации».
            </x-slot>
        </x-filament::section>
    @endunless

    <x-filament::section>
        <x-slot name="heading">Пакет заполнений</x-slot>
        <x-slot name="description">
            Продавец загружает фото товара, а ИИ предлагает название, категорию, описание и характеристики.
            Заполнения продаются пакетами за деньги с баланса продавца. Неудачное заполнение (ИИ не ответил или не узнал товар) не списывается.
        </x-slot>

        <form wire:submit="save" class="space-y-6">
            {{ $this->form }}

            <div class="flex flex-wrap gap-3">
                <x-filament::button type="submit">
                    Сохранить
                </x-filament::button>
            </div>
        </form>
    </x-filament::section>
</x-filament-panels::page>
