{{-- ДОБАВЛЕНИЕ ТОВАРА --}}

@extends('backend.cabinet.layout_cabinet')

@section('content_cabinet')
@include('backend.cabinet.partials.flash')

<div class="contents product-form-page product-create-page">
    <div class="container-fluid product-form-page__container">
        <div class="row">
            <div class="col-lg-12">
                <div class="breadcrumb-main">
                    <h4 class="breadcrumb-title">Добавить товар</h4>
                    <div class="breadcrumb-action justify-content-center flex-wrap">
                        <a href="{{ route('account.store.products.index') }}" class="btn btn-sm btn-secondary">
                            <i class="uil uil-arrow-left"></i> Назад
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="container-fluid product-form-page__container">
        <div class="row">
            <div class="col-lg-12">
                <div class="product-add product-form-shell w-100">
                    <div class="row">
                        <div class="col-12 product-form-column">
                            <div class="product-form-inner">
                                <form action="{{ route('account.store.products.store') }}" 
                                      method="POST" 
                                      enctype="multipart/form-data"
                                      class="product-create-form"
                                      data-keep-alive-url="{{ route('account.keep-alive') }}"
                                      novalidate>
                                    @csrf

                                    <div class="product-form-guide">
                                        <div class="product-form-guide__main">
                                            <span class="product-form-guide__eyebrow">Новый товар</span>
                                            <h5>Заполните карточку так, чтобы покупатель сразу понял, где и что он покупает.</h5>
                                            <p>Нужны фото, название, категория и цена.@if(! empty($aiFillState['available'])) Начните с фото: по ним ИИ может заполнить карточку за вас.@endif <span class="product-form-guide__extra">Покупатели увидят товар только после проверки; пока он не готов, сохраните его как черновик.</span></p>
                                        </div>
                                        <div class="product-form-guide__steps" aria-label="Этапы публикации товара">
                                            <div class="product-form-guide__step">
                                                <span>1</span>
                                                <strong>Фото</strong>
                                                <small>До 5 фото, первое — главное</small>
                                            </div>
                                            <div class="product-form-guide__step">
                                                <span>2</span>
                                                <strong>Данные</strong>
                                                <small>Название, категория, цена</small>
                                            </div>
                                            <div class="product-form-guide__step">
                                                <span>3</span>
                                                <strong>Проверка</strong>
                                                <small>Затем публикация автоматически</small>
                                            </div>
                                        </div>
                                    </div>

                                    @if($errors->any())
                                        <div class="product-form-alerts product-form-alerts--top">
                                            <div class="alert-big alert alert-danger alert-dismissible fade show" role="alert">
                                                <div class="alert-content">
                                                    <h6 class="alert-heading">Ошибка при сохранении товара</h6>
                                                    <ul class="mb-0">
                                                        @foreach($errors->all() as $error)
                                                            <li>{{ $error }}</li>
                                                        @endforeach
                                                    </ul>
                                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close">
                                                        <img src="{{ asset('cabinet/img/svg/x.svg') }}" alt="x" class="svg" aria-hidden="true">
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    @endif

                                    {{-- Фото товара: первым шагом, потому что по ним можно заполнить карточку с помощью ИИ --}}
                                    <div class="card add-product product-form-section product-form-scroll-anchor mb-24" id="product-images-section">
                                        <div class="card-body p-0">
                                            <div class="card-header d-flex justify-content-between align-items-center">
                                                <h6 class="fw-500">Фото товара</h6>
                                                <span class="badge badge-light" data-photo-count>0/5</span>
                                            </div>
                                            <div class="add-product__body-img px-sm-40 px-20">
                                                @include('backend.cabinet.products.partials.photo-uploader', ['existingCount' => 0])
                                                @include('backend.cabinet.products.partials.ai-fill')
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Основная информация --}}
                                    <div class="card add-product product-form-section mb-24">
                                        <div class="card-body p-0">
                                            <div class="card-header">
                                                <h6 class="fw-500">Информация о товаре</h6>
                                            </div>

                                            <div class="add-product__body px-sm-40 px-20">
                                                {{-- Название --}}
                                                <div class="form-group">
                                                    <label for="name">Название товара <span class="text-danger">*</span></label>
                                                    <textarea
                                                           class="form-control product-form-name-field @error('name') is-invalid @enderror"
                                                           id="name" 
                                                           name="name" 
                                                           rows="1"
                                                           placeholder="Введите название товара"
                                                           maxlength="70"
                                                           required>{{ old('name') }}</textarea>
                                                    <div class="d-flex justify-content-between align-items-start mt-1">
                                                        <small class="text-muted">Рекомендуемая длина — 35 символов. Более длинные названия могут обрезаться в каталоге</small>
                                                        <small class="ms-2">
                                                            <span id="name-counter" class="fw-500">0</span>/70
                                                        </small>
                                                    </div>
                                                    @error('name')
                                                        <div class="invalid-feedback">{{ $message }}</div>
                                                    @enderror

                                                    <div class="form-check form-switch mt-3">
                                                        <input type="hidden" name="can_order" value="0">
                                                        <input class="form-check-input" type="checkbox" name="can_order"
                                                               id="can_order" value="1" @checked(old('can_order', true))>
                                                        <label class="form-check-label" for="can_order">Разрешить заказ товара через сайт</label>
                                                    </div>
                                                    <div class="form-check form-switch mt-2">
                                                        <input type="hidden" name="delivery_enabled" value="0">
                                                        <input class="form-check-input" type="checkbox" name="delivery_enabled"
                                                               id="delivery_enabled" value="1" @checked(old('delivery_enabled', true))>
                                                        <label class="form-check-label" for="delivery_enabled">Разрешить доставку этого товара</label>
                                                    </div>
                                                </div>

                                                {{-- Категория --}}
                                                @include('backend.cabinet.products.partials.category-picker')

                                                {{-- Цена --}}
                                                <div class="form-group">
                                                    <label>Цена <span class="text-danger">*</span></label>
                                                    <div class="input-group">
                                                        <input type="number" 
                                                               class="form-control @error('price') is-invalid @enderror" 
                                                               name="price" 
                                                               value="{{ old('price') }}" 
                                                               min="0" 
                                                               step="1"
                                                               placeholder="0"
                                                               required>
                                                        <div class="input-group-append">
                                                            <span class="input-group-text">₽</span>
                                                        </div>
                                                    </div>
                                                    @error('price')
                                                        <div class="invalid-feedback d-block">{{ $message }}</div>
                                                    @enderror
                                                    <small class="text-muted">Цену пока не знаете? Поставьте 0 — покупатели увидят «Уточняйте цену» и позвонят вам.</small>
                                                </div>

                                                {{-- Цена со скидкой --}}
                                                <div class="form-group">
                                                    <label>Цена со скидкой</label>
                                                    <div class="input-group">
                                                        <input type="number" 
                                                               class="form-control @error('lowprice') is-invalid @enderror" 
                                                               name="lowprice" 
                                                               value="{{ old('lowprice') }}" 
                                                               min="0" 
                                                               step="1"
                                                               placeholder="Не указана">
                                                        <div class="input-group-append">
                                                            <span class="input-group-text">₽</span>
                                                        </div>
                                                    </div>
                                                    <small class="text-muted">Если указана, будет показана как скидочная цена</small>
                                                    @error('lowprice')
                                                        <div class="invalid-feedback d-block">{{ $message }}</div>
                                                    @enderror
                                                </div>

                                                {{-- VIP: покупается отдельно после публикации товара --}}
                                                <div class="form-group mb-20">
                                                    <div class="alert alert-info d-flex align-items-start py-2 px-3 mb-0 product-form-callout product-form-callout--info">
                                                        <i class="uil uil-star me-2 mt-1 product-form-callout__icon text-warning"></i>
                                                        <div>
                                                            <small class="d-block mb-0">
                                                                <strong>VIP товары показываются первыми</strong> в каталоге и в поиске.
                                                                Подключить VIP можно после публикации на странице товара — на 1 день, 7 дней, месяц или год, оплата с баланса.
                                                            </small>
                                                        </div>
                                                    </div>
                                                </div>

                                                {{-- Описание --}}
                                                <div class="form-group">
                                                    <label for="desc">Описание товара</label>
                                                    <textarea class="form-control product-form-autosize @error('desc') is-invalid @enderror"
                                                              id="desc" 
                                                              name="desc" 
                                                              rows="4"
                                                              maxlength="3000"
                                                              placeholder="Что это за товар, из чего сделан, чем удобен, что входит в комплект">{{ old('desc') }}</textarea>
                                                    @error('desc')
                                                        <div class="invalid-feedback">{{ $message }}</div>
                                                    @enderror
                                                </div>

                                                {{-- Характеристики --}}
                                                @include('backend.cabinet.products.partials.features-fields', ['featureValues' => []])
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Кнопки --}}
                                    <p class="product-form-actions__hint">
                                        «Отправить на проверку» — товар проверят и после одобрения опубликуют сами.
                                        «Сохранить черновик» — товар останется только у вас, покупатели его не увидят.
                                    </p>
                                    <div class="button-group add-product-btn product-form-actions d-flex justify-content-end gap-2">
                                        <a href="{{ route('account.store.products.index') }}" 
                                           class="btn btn-light btn-default btn-squared fw-400">
                                            Отмена
                                        </a>
                                        <button type="submit"
                                                name="save_action"
                                                value="save_draft"
                                                class="btn btn-light btn-default btn-squared">
                                            <i class="uil uil-save"></i> Сохранить черновик
                                        </button>
                                        <button type="submit"
                                                name="save_action"
                                                value="save_and_submit"
                                                class="btn btn-primary btn-default btn-squared">
                                            <i class="uil uil-shield-check"></i> Отправить на проверку
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="@assetv('js/cabinet-product-form.js')"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.product-form-autosize').forEach((field) => {
        const resizeField = () => {
            field.style.height = 'auto';
            field.style.height = `${field.scrollHeight}px`;
        };

        field.addEventListener('input', resizeField);
        resizeField();
    });
});

// Счетчик символов для названия товара
$('#name').on('input', function() {
    const length = $(this).val().length;
    const counter = $('#name-counter');

    counter.text(length);

    if (length >= 70) {
        counter.addClass('text-danger').removeClass('text-success');
    } else if (length > 0) {
        counter.addClass('text-success').removeClass('text-danger');
    } else {
        counter.removeClass('text-success text-danger');
    }
});

// Счетчик при загрузке страницы (в том числе после ошибки в форме)
$(document).ready(function() {
    $('#name').trigger('input');
});
</script>
@endpush
