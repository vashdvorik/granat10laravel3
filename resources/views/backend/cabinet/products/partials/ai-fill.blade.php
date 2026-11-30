{{-- «Заполнить с помощью ИИ»: по загруженным фото ИИ предлагает название, категорию, описание и характеристики.
     Платно: каждому магазину несколько бесплатных заполнений, дальше пакет за деньги с баланса (ProductAiFillService).
     Логика: public/js/cabinet-product-form.js. $aiFillState — ProductAiFillService::state(). --}}
@if(! empty($aiFillState['available']))
    <div class="product-ai-fill"
         data-ai-fill
         data-fill-url="{{ route('account.store.products.ai-fill') }}"
         data-purchase-url="{{ route('account.store.products.ai-fill.purchase') }}"
         data-topup-url="{{ route('account.user.balance.topup') }}"
         data-state='@json($aiFillState)'>
        <div class="product-ai-fill__icon" aria-hidden="true"><i class="uil uil-bolt"></i></div>
        <div class="product-ai-fill__text">
            <strong>Заполнить с помощью ИИ</strong>
            <span>Добавьте фото — ИИ предложит название, категорию, описание и характеристики. Вы всё проверите перед сохранением.</span>
            <small class="product-ai-fill__balance" data-ai-remaining></small>
        </div>
        <div class="product-ai-fill__actions">
            <button type="button" class="btn btn-primary btn-default btn-squared" data-ai-run disabled>
                <i class="uil uil-bolt" aria-hidden="true"></i> <span data-ai-run-label>Заполнить по фото</span>
            </button>
            <button type="button" class="btn btn-light btn-default btn-squared" data-ai-buy hidden></button>
        </div>
        <div class="product-ai-fill__message" data-ai-message role="status" hidden></div>
    </div>
@endif
