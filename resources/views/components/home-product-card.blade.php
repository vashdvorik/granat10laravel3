@php
    $mainImage = $product->images->where('is_main', true)->first() ?? $product->images->first();
    $currentPrice = $product->currentPrice();
    $hasDiscount = $product->hasDiscount();
    $discount = $hasDiscount && $product->price > 0
        ? round(100 - ($currentPrice / $product->price * 100))
        : null;
    // Доставка есть, только если её разрешили и магазин, и сам товар (как при оформлении заказа)
    $hasDelivery = (bool) ($product->delivery_enabled && $product->seller?->delivery_enabled);
@endphp

<article class="home-product">
    <a class="home-product__image" href="{{ $regionalUrl->route('product.show', ['alias' => $product->alias]) }}">
        <img
            src="{{ $mainImage ? Storage::url($mainImage->path) : asset('img/no-image.jpg') }}"
            alt="{{ $mainImage->alt ?? $product->name }}"
            width="420"
            height="420"
            loading="lazy"
            onerror="this.onerror=null;this.src='{{ asset('img/no-image.jpg') }}';"
        >
    </a>

    @if($discount)
        <span class="home-product__discount">−{{ $discount }}%</span>
    @endif

    <button type="button" class="home-product__favorite wishlist-btn"
        data-product-id="{{ $product->id }}" aria-label="Добавить товар в избранное">
        <span class="icon-bg icon-wishlist" aria-hidden="true"></span>
    </button>

    <div class="home-product__body">
        <span class="home-product__seller">
            {{ trim($product->seller->name, '" ') }}
        </span>
        <h3>
            <a href="{{ $regionalUrl->route('product.show', ['alias' => $product->alias]) }}" title="{{ $product->name }}">
                {{ $product->name }}
            </a>
        </h3>
        @if($hasDelivery)
            <span class="home-product__delivery"><i class="fa fa-truck" aria-hidden="true"></i> Есть доставка</span>
        @endif
        <p class="home-product__price">
            <strong>{{ \App\Support\Money::priceLabel($currentPrice) }}</strong>
            @if($hasDiscount)
                <del>{{ \App\Support\Money::priceLabel($product->price) }}</del>
            @endif
        </p>
    </div>
</article>
