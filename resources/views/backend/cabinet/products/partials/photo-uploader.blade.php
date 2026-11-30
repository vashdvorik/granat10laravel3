{{-- Фото товара. Каждое фото уменьшается прямо в браузере (до 1600 px, ~200–400 КБ) и загружается сразу при выборе;
     в форме уходят только токены (uploaded_images[]). Поэтому ошибка в другом поле не стирает фото, а фото с телефона
     больше не упираются в лимит 5 МБ. Первое фото — главное, порядок меняется стрелками и звёздочкой.
     Логика: public/js/cabinet-product-form.js.
     $uploadedImages: [['token', 'url'], ...] — фото, загруженные до ошибки; $existingCount: уже сохранённые фото товара. --}}
@php
    $existingCount = (int) ($existingCount ?? 0);
@endphp
<div class="product-photos"
     data-photo-uploader
     data-upload-url="{{ route('account.store.products.uploads.store') }}"
     data-max="5"
     data-existing="{{ $existingCount }}"
     data-initial='@json($uploadedImages ?? [])'>
    <div class="product-photos__grid" data-photo-grid>
        <button type="button" class="product-photos__add" data-photo-pick>
            <i class="uil uil-image-plus" aria-hidden="true"></i>
            <span>Добавить фото</span>
        </button>
    </div>

    <div class="product-photos__buttons">
        <button type="button" class="btn btn-light btn-default btn-squared" data-photo-pick>
            <i class="uil uil-folder-open" aria-hidden="true"></i> Выбрать фото
        </button>
        <button type="button" class="btn btn-light btn-default btn-squared product-photos__camera" data-photo-camera-button>
            <i class="uil uil-camera" aria-hidden="true"></i> Снять фото
        </button>
    </div>

    <input type="file" accept="image/jpeg,image/png,image/webp" multiple hidden data-photo-input>
    <input type="file" accept="image/*" capture="environment" hidden data-photo-camera>

    <p class="product-photos__hint" data-photo-hint>
        До 5 фото. Первое — главное: его видно в каталоге. Фото можно перетащить сюда или выбрать с телефона,
        большие фото уменьшатся сами.
    </p>

    <noscript>
        <input type="file" name="images[]" multiple accept="image/jpeg,image/png,image/webp">
    </noscript>

    @error('images')
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
    @error('images.*')
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
    @error('uploaded_images')
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</div>
