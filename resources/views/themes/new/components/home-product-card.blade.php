@php
    $image = $product->images->where('is_main', true)->first() ?? $product->images->first();
    $currentPrice = $product->currentPrice();
    $discount = $product->hasDiscount() ? round(100 - ($currentPrice / $product->price * 100)) : null;
@endphp
<article class="bimm-product">
    <div class="bimm-product__image">
        <a class="bimm-product__image-link" href="{{ $regionalUrl->route('product.show', ['alias' => $product->alias]) }}" aria-label="Открыть товар: {{ $product->name }}">
        @if($image)
            <img src="{{ asset('storage/'.ltrim($image->path, '/')) }}" alt="{{ $product->name }}" loading="lazy" onerror="this.onerror=null;this.src='{{ asset('img/no-image.jpg') }}';">
        @else
            <span class="bimm-product__placeholder">{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</span>
        @endif
        @if($discount)<span class="bimm-product__badge">−{{ $discount }}%</span>@endif
        </a>
        <button class="bimm-product__heart" type="button" data-bimm-favorite="{{ $product->id }}" aria-pressed="false" aria-label="Добавить в избранное"><i class="fa-regular fa-heart"></i></button>
    </div>
    <div class="bimm-product__body">
        <a class="bimm-product__seller" href="{{ $regionalUrl->route('seller', ['alias' => $product->seller->alias]) }}">{{ trim($product->seller->name, '" ') }}</a>
        <h3><a href="{{ $regionalUrl->route('product.show', ['alias' => $product->alias]) }}">{{ $product->name }}</a></h3>
        <div class="bimm-product__bottom">
            <div>
                <span class="bimm-product__price">{{ \App\Support\Money::priceLabel($currentPrice) }}</span>
                @if($discount)<del class="bimm-product__old">{{ \App\Support\Money::priceLabel($product->price) }}</del>@endif
            </div>
        </div>
    </div>
</article>
