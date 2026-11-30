{{-- Характеристики: до 4 пар «название — значение». В базе каждая хранится одной строкой «Цвет: белый» (до 100 знаков)
     в features1–features4, поэтому страница товара, админка и модерация работают как раньше. Строки показываются
     по мере заполнения. Логика: public/js/cabinet-product-form.js.
     $featureValues: [1 => 'Цвет: белый', 2 => ..., 3 => ..., 4 => ...] --}}
@php
    $featureRows = [];
    $lastFilled = 0;

    for ($i = 1; $i <= 4; $i++) {
        $raw = trim((string) old('features'.$i, $featureValues[$i] ?? ''));
        $parts = str_contains($raw, ':') ? array_map('trim', explode(':', $raw, 2)) : ['', $raw];
        $featureRows[$i] = ['raw' => $raw, 'name' => $parts[0], 'value' => $parts[1]];

        if ($raw !== '') {
            $lastFilled = $i;
        }
    }

    $visibleRows = max(1, min(4, $lastFilled + ($lastFilled < 4 ? 1 : 0)));
@endphp
<div class="form-group product-features product-form-scroll-anchor" id="product-features" data-features>
    <label>Характеристики</label>
    <small class="text-muted d-block mb-2">Например: «Цвет» — «белый», «Размер» — «42». До 4 характеристик.</small>

    @foreach($featureRows as $i => $row)
        <div class="product-feature-row" data-feature-row @if($i > $visibleRows) hidden @endif>
            <input type="text"
                   class="form-control"
                   maxlength="40"
                   placeholder="Название, например: Цвет"
                   value="{{ $row['name'] }}"
                   aria-label="Название характеристики {{ $i }}"
                   data-feature-name
                   data-no-character-counter>
            <input type="text"
                   class="form-control @error('features'.$i) is-invalid @enderror"
                   maxlength="58"
                   placeholder="Значение, например: белый"
                   value="{{ $row['value'] }}"
                   aria-label="Значение характеристики {{ $i }}"
                   data-feature-value
                   data-no-character-counter>
            <input type="hidden" name="features{{ $i }}" id="features{{ $i }}" value="{{ $row['raw'] }}" data-feature-hidden>
        </div>
        @error('features'.$i)
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @enderror
    @endforeach

    <button type="button" class="product-features__add" data-feature-add @if($visibleRows >= 4) hidden @endif>
        <i class="uil uil-plus" aria-hidden="true"></i> Добавить характеристику
    </button>
</div>
