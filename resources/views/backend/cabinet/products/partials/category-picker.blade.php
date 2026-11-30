{{-- Выбор категории товара: поиск по всему дереву («кроссовки» → «Одежда и обувь › Обувь › Кроссовки»),
     недавние категории магазина и выбор по списку уровней, как раньше. Предлагаются только категории последнего
     уровня, поэтому ошибки «выберите подкатегорию» больше не бывает. Логика: public/js/cabinet-product-form.js.
     $selectedCategory: ['id', 'name', 'path'] или null; $recentCategories: список таких же записей;
     $categoryHint (необязательно): пояснение, если текущая категория товара больше не подходит. --}}
<div class="form-group product-category-picker product-form-scroll-anchor"
     id="category-selectors"
     data-category-picker
     data-search-url="{{ route('account.categories.search') }}"
     data-children-url="{{ route('account.categories.children') }}">
    <label for="category-search">Категория <span class="text-danger">*</span></label>

    <div class="category-picker__selected" data-picker-selected @unless($selectedCategory) hidden @endunless>
        <i class="uil uil-folder-check" aria-hidden="true"></i>
        <span class="category-picker__path" data-picker-path>{{ $selectedCategory['path'] ?? '' }}</span>
        <button type="button" class="category-picker__change" data-picker-change>Изменить</button>
    </div>

    <div class="category-picker__chooser" data-picker-chooser @if($selectedCategory) hidden @endif>
        <div class="category-picker__search">
            <i class="uil uil-search" aria-hidden="true"></i>
            <input type="search"
                   id="category-search"
                   class="form-control"
                   placeholder="Начните писать: кроссовки, смеситель, коляска…"
                   autocomplete="off"
                   data-picker-input>
        </div>
        <div class="category-picker__results" data-picker-results role="listbox" hidden></div>

        @if(! empty($recentCategories))
            <div class="category-picker__recent">
                <span class="category-picker__recent-label">Недавние:</span>
                @foreach($recentCategories as $recent)
                    <button type="button"
                            class="category-picker__chip"
                            data-picker-pick
                            data-id="{{ $recent['id'] }}"
                            data-path="{{ $recent['path'] }}"
                            title="{{ $recent['path'] }}">{{ $recent['name'] }}</button>
                @endforeach
            </div>
        @endif

        <details class="category-picker__browse" data-picker-browse>
            <summary>Или выберите из списка</summary>
            <div class="category-picker__levels" data-picker-levels></div>
        </details>
    </div>

    <div class="category-picker__suggestions" data-picker-suggestions hidden></div>

    <input type="hidden" name="category_id" id="category_id" value="{{ $selectedCategory['id'] ?? '' }}" data-picker-value>

    @error('category_id')
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
    @if(! $selectedCategory && ! empty($categoryHint) && ! $errors->has('category_id'))
        <div class="invalid-feedback d-block">{{ $categoryHint }}</div>
    @endif
    <small class="text-muted d-block mt-1">Если подходящей категории нет, напишите администратору.</small>
</div>
