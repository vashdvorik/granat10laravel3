<?php

namespace App\Filament\Pages;

use App\Services\AiFillSettings as AiFillSettingsService;
use App\Services\OpenRouterClient;
use Filament\Forms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * «Заполнить с помощью ИИ» в форме товара: пакет заполнений (сколько и за сколько), бесплатные заполнения
 * для каждого магазина и модель OpenRouter. Ключ OpenRouter общий с модерацией.
 */
class AiFillSettings extends Page implements HasForms
{
    use Forms\Concerns\InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-sparkles';

    protected static ?string $navigationGroup = 'Система';

    protected static ?string $navigationLabel = 'ИИ-заполнение карточек';

    protected static ?string $title = 'ИИ-заполнение карточек';

    protected static ?int $navigationSort = 95;

    protected static string $view = 'filament.pages.ai-fill-settings';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Gate::allows('access-admin');
    }

    public function mount(AiFillSettingsService $settings): void
    {
        $this->form->fill([
            'enabled' => $settings->enabled(),
            'pack_size' => $settings->packSize(),
            'pack_price' => $settings->packPrice(),
            'free_per_shop' => $settings->freePerShop(),
            'model' => $settings->model(),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Toggle::make('enabled')
                    ->label('Кнопка «Заполнить с помощью ИИ» включена'),
                Forms\Components\TextInput::make('pack_size')
                    ->label('Заполнений в пакете')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(10000)
                    ->required(),
                Forms\Components\TextInput::make('pack_price')
                    ->label('Цена пакета, руб')
                    ->helperText('Списывается с баланса продавца при покупке пакета.')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(999999)
                    ->step(0.01)
                    ->required(),
                Forms\Components\TextInput::make('free_per_shop')
                    ->label('Бесплатных заполнений на магазин')
                    ->helperText('Выдаются каждому магазину один раз, чтобы продавец попробовал функцию до покупки.')
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(1000)
                    ->required(),
                Forms\Components\TextInput::make('model')
                    ->label('Модель OpenRouter')
                    ->helperText('Модель должна понимать фото, например openai/gpt-4o-mini или google/gemini-2.0-flash-001.')
                    ->maxLength(120)
                    ->required(),
            ])
            ->statePath('data');
    }

    public function save(AiFillSettingsService $settings): void
    {
        abort_unless(Gate::allows('access-admin'), 403);

        try {
            $settings->save($this->form->getState());
        } catch (InvalidArgumentException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        }

        Notification::make()
            ->title('Настройки ИИ-заполнения сохранены')
            ->body('Новая цена действует для следующих покупок пакетов.')
            ->success()
            ->send();
    }

    public function hasApiKey(): bool
    {
        return app(OpenRouterClient::class)->apiKey() !== '';
    }
}
