<?php

namespace App\Http\Controllers\Backend;

use App\Application\Products\CreateProduct;
use App\Application\Products\ProductSaveMessage;
use App\Application\Products\Queries\ListSellerProducts;
use App\Application\Products\UpdateProduct;
use App\Exceptions\ProductActivationException;
use App\Exceptions\ProductImageDeletionException;
use App\Exceptions\ProductModerationException;
use App\Exceptions\ProductPushTooSoonException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Image as ProductImage;
use App\Models\Product;
use App\Models\Seller;
use App\Models\User;
use App\Services\BackendProductService;
use App\Services\CabinetCategorySearch;
use App\Services\ProductAiFillService;
use App\Services\ProductUploadStore;
use App\Services\ProductActionService;
use App\Services\ProductVipService;
use App\Services\ProductModerationIssuePresenter;
use App\Services\ProductModerationService;
use App\Services\SellerCabinetStateService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

class ProductController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Список товаров продавца
     */
    public function index(
        Request $request,
        ListSellerProducts $listSellerProducts,
        SellerCabinetStateService $sellerCabinetStateService
    )
    {
        $user = Auth::user();
        $seller = $user->seller;

        if (! $seller) {
            return redirect()->route('account.store.create')
                ->with('error', 'Сначала создайте магазин');
        }

        $sellerCabinetState = $sellerCabinetStateService->make($seller);

        return view('backend.cabinet.store.products', array_merge(
            $listSellerProducts->execute(
                $seller,
                $request->filled('category') ? $request->integer('category') : null,
                $request->query()
            ),
            compact('seller', 'user', 'sellerCabinetState')
        ));
    }

    /**
     * Форма создания товара
     */
    public function create(
        CabinetCategorySearch $categorySearch,
        ProductUploadStore $uploads,
        ProductAiFillService $aiFill
    ) {
        $user = Auth::user();
        $seller = $user->seller;

        if (! $seller) {
            return redirect()->route('account.store.create')
                ->with('error', 'Сначала создайте магазин');
        }

        $aiFillState = $aiFill->state($seller, $user);

        return view('backend.cabinet.products.create', array_merge(
            compact('seller', 'aiFillState'),
            $this->formContext($user, $seller, old('category_id') ? (int) old('category_id') : null, $categorySearch, $uploads)
        ));
    }

    /**
     * Сохранение нового товара
     */
    public function store(
        StoreProductRequest $request,
        CreateProduct $createProduct,
        ProductUploadStore $uploads
    ) {
        $user = Auth::user();
        $seller = $user->seller;

        if (! $seller) {
            return redirect()->route('account.store.create')
                ->with('error', 'Сначала создайте магазин');
        }

        $tokens = $this->uploadTokens($request);

        try {
            $result = $createProduct->execute(
                $seller,
                $user,
                Arr::except($request->validated(), ['uploaded_images']),
                array_merge($request->file('images', []), $uploads->resolve($user, $tokens))
            );
        } catch (ProductModerationException $exception) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['name' => $exception->getMessage()]);
        }

        // фото перенесены в товар: временные файлы больше не нужны
        $uploads->forget($user, $tokens);
        $request->session()->forget('selectedPath');

        return redirect()->route('account.store.products.index')
            ->with('success', $result->userMessage);
    }

    /**
     * Display the specified resource.
     */
    public function show(
        Product $product,
        ProductModerationIssuePresenter $issuePresenter,
        ProductVipService $vipService
    )
    {
        $this->authorize('view', $product);

        $product->load(['category', 'seller', 'moderationActions.actor']);
        $product->load(['images' => function ($query) {
            $query->orderByDesc('is_main');
        }]);

        $moderationIssues = $issuePresenter->forProduct($product);

        $vipState = $vipService->state($product, Auth::user());

        return view('backend.cabinet.products.show', compact(
            'product',
            'moderationIssues',
            'vipState'
        ));
    }

    /**
     * Форма редактирования товара
     */
    public function edit(
        Product $product,
        ProductModerationIssuePresenter $issuePresenter,
        CabinetCategorySearch $categorySearch,
        ProductUploadStore $uploads
    ) {
        $this->authorize('update', $product);

        $moderationIssues = $issuePresenter->forProduct($product);

        $categoryId = old('category_id', $product->category_id);

        return view('backend.cabinet.products.edit', array_merge(compact(
            'product',
            'moderationIssues'
        ), $this->formContext(Auth::user(), $product->seller, $categoryId ? (int) $categoryId : null, $categorySearch, $uploads)));
    }

    /**
     * Обновление товара
     */
    public function update(
        UpdateProductRequest $request,
        Product $product,
        UpdateProduct $updateProduct,
        ProductUploadStore $uploads
    ) {
        $this->authorize('update', $product);

        $tokens = $this->uploadTokens($request);

        try {
            $result = $updateProduct->execute(
                $product,
                $request->user(),
                Arr::except($request->validated(), ['uploaded_images']),
                array_merge($request->file('images', []), $uploads->resolve($request->user(), $tokens))
            );
        } catch (ProductModerationException $exception) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['name' => $exception->getMessage()]);
        }

        $uploads->forget($request->user(), $tokens);
        $request->session()->forget('selectedPath');

        return redirect()->route('account.store.products.index')
            ->with('success', $result->userMessage);
    }

    /**
     * Удаление товара
     */
    public function destroy(Product $product, ProductActionService $productActionService)
    {
        $this->authorize('delete', $product);

        $productActionService->delete($product);

        return redirect()->route('account.store.products.index')
            ->with('success', 'Товар удалён');
    }

    /**
     * Активация товара
     */
    public function activate(Product $product, ProductActionService $productActionService)
    {
        $this->authorize('activate', $product);

        try {
            $productActionService->activate($product);
        } catch (ProductActivationException $exception) {
            if (request()->ajax()) {
                return response()->json([
                    'error' => $exception->getMessage(),
                ], 422);
            }

            return redirect()->back()->with('error', $exception->getMessage());
        }

        if (request()->ajax()) {
            $product->refresh();

            return response()->json([
                'success' => true,
                'message' => 'Товар "'.$product->name.'" опубликован',
                'fragments' => $this->renderProductCardFragments($product),
            ]);
        }

        return redirect()->back()->with('success', 'Товар "'.$product->name.'" опубликован');
    }

    /**
     * Деактивация товара
     */
    public function deactivate(Product $product, ProductActionService $productActionService)
    {
        $this->authorize('deactivate', $product);

        $productActionService->deactivate($product);

        if (request()->ajax()) {
            $product->refresh();

            return response()->json([
                'success' => true,
                'message' => 'Товар "'.$product->name.'" снят с публикации',
                'fragments' => $this->renderProductCardFragments($product),
            ]);
        }

        return redirect()->back()->with('success', 'Товар "'.$product->name.'" снят с публикации');
    }

    /**
     * Удаление изображения товара
     */
    public function destroyImage(
        ProductImage $image,
        ProductActionService $productActionService,
        ProductModerationIssuePresenter $issuePresenter
    )
    {
        $product = $image->product;

        $this->authorize('manageImages', $product);

        // состояние до удаления: удаление фото может вернуть товар в черновик, продавцу нужно об этом сказать
        $statusBefore = $product->moderation_status;
        $wasPublic = $product->view_state->isPublic;

        try {
            $updatedProduct = $productActionService->deleteImage($image);
        } catch (ProductImageDeletionException $exception) {
            if (request()->ajax()) {
                return response()->json([
                    'error' => $exception->getMessage(),
                ], 422);
            }

            return redirect()->back()->with('error', $exception->getMessage());
        }

        $message = ProductSaveMessage::forImageDeleted($statusBefore, $wasPublic, $updatedProduct);

        if (request()->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'current_version' => $updatedProduct->moderation_version,
                // свежий блок статуса, чтобы страница не показывала «Опубликован» у товара, который уже черновик
                // замечания берутся для текущей версии товара: после правки содержимого их уже нет
                'status_html' => view('components.product-moderation-status', [
                    'product' => $updatedProduct,
                    'issues' => $issuePresenter->forProduct($updatedProduct),
                ])->render(),
                'state_changed' => $statusBefore !== $updatedProduct->moderation_status,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Установить главное изображение
     */
    public function setMainImage(ProductImage $image, ProductActionService $productActionService)
    {
        $product = $image->product;

        $this->authorize('manageImages', $product);

        $productActionService->setMainImage($image);

        if (request()->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Главное изображение обновлено',
            ]);
        }

        return redirect()->back()->with('success', 'Главное изображение обновлено');
    }

    /**
     * Поднять товар выше в списке
     */
    public function pushUp(Product $product, ProductActionService $productActionService)
    {
        $this->authorize('pushUp', $product);

        try {
            $result = $productActionService->pushUp($product);
        } catch (ProductPushTooSoonException $exception) {
            if (request()->ajax()) {
                return response()->json([
                    'error' => $exception->getMessage(),
                    'available_at' => $exception->availableAt->toIso8601String(),
                ], 422);
            }

            return redirect()->back()->with('error', $exception->getMessage());
        }

        if (request()->ajax()) {
            $product->refresh();

            return response()->json([
                'success' => true,
                'message' => 'Товар "'.$product->name.'" поднят в списке',
                'push_at' => $result['pushed_at']->format('d.m.Y в H:i'),
                'next_available_at' => $result['next_available_at']->toIso8601String(),
                'fragments' => $this->renderProductCardFragments($product),
            ]);
        }

        return redirect()->back()->with('success', 'Товар "'.$product->name.'" поднят в списке');
    }

    /**
     * Получить дочерние категории по ID родителя
     */
    public function getChildCategories(Request $request, BackendProductService $backendProductService)
    {
        return response()->json(
            $backendProductService->getChildCategories($request->integer('parent_id') ?: null)
        );
    }

    /**
     * Поиск категории последнего уровня по названию: «кроссовки» → «Одежда и обувь › Обувь › Кроссовки».
     */
    public function searchCategories(Request $request, CabinetCategorySearch $categorySearch)
    {
        return response()->json(
            $categorySearch->search(mb_substr(trim((string) $request->query('q', '')), 0, 80), 20)
        );
    }

    /**
     * Общие данные формы товара: выбранная категория с путём, недавние категории магазина
     * и фото, загруженные до ошибки в форме (чтобы их не выбирать заново).
     *
     * @return array<string, mixed>
     */
    private function formContext(
        User $user,
        ?Seller $seller,
        ?int $categoryId,
        CabinetCategorySearch $categorySearch,
        ProductUploadStore $uploads
    ): array {
        $uploadedImages = [];

        foreach ((array) old('uploaded_images', []) as $token) {
            if (is_string($token) && $uploads->exists($user, $token)) {
                $uploadedImages[] = [
                    'token' => $token,
                    'url' => route('account.store.products.uploads.show', $token),
                ];
            }
        }

        return [
            'selectedCategory' => $categorySearch->find($categoryId),
            'recentCategories' => $seller ? $categorySearch->recentForSeller($seller) : [],
            'uploadedImages' => $uploadedImages,
        ];
    }

    /** @return array<int, string> */
    private function uploadTokens(Request $request): array
    {
        return array_values(array_filter((array) $request->input('uploaded_images', []), 'is_string'));
    }

    public function refreshStatuses(Request $request)
    {
        $seller = Auth::user()->seller;

        if (! $seller) {
            return response()->json([
                'products' => [],
            ]);
        }

        $productIds = collect($request->input('product_ids', []))
            ->map(fn ($productId) => (int) $productId)
            ->filter()
            ->unique()
            ->values();

        $clientSignatures = collect($request->input('signatures', []))
            ->mapWithKeys(fn ($signature, $productId) => [(int) $productId => (string) $signature]);

        if ($productIds->isEmpty()) {
            return response()->json([
                'products' => [],
            ]);
        }

        $products = Product::query()
            ->with(['category', 'images', 'seller'])
            ->where('seller_id', $seller->id)
            ->whereIn('id', $productIds)
            ->get();

        $changedProducts = [];

        foreach ($products as $product) {
            $currentSignature = $product->cabinet_state_signature;

            if ($clientSignatures->get($product->id) === $currentSignature) {
                continue;
            }

            $changedProducts[] = [
                'id' => $product->id,
                'signature' => $currentSignature,
                'card_html' => view('backend.cabinet.store.partials.product-card', [
                    'product' => $product,
                    'productCabinetState' => $product->cabinet_state,
                ])->render(),
            ];
        }

        return response()->json([
            'products' => $changedProducts,
        ]);
    }

    public function submitForModeration(
        Product $product,
        ProductModerationService $productModerationService
    ) {
        $this->authorize('submitForModeration', $product);

        try {
            $submitted = $productModerationService->submit($product, Auth::user());
        } catch (ProductModerationException $exception) {
            if (request()->ajax()) {
                return response()->json([
                    'error' => $exception->getMessage(),
                ], 422);
            }

            return redirect()->back()->with('error', $exception->getMessage());
        }

        $message = ProductSaveMessage::afterSubmit($submitted);

        if (request()->ajax()) {
            $product->refresh();

            return response()->json([
                'success' => true,
                'message' => $message,
                'fragments' => $this->renderProductCardFragments($product),
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    private function renderProductCardFragments(Product $product): array
    {
        $product->loadMissing(['category', 'images', 'seller']);
        $productCabinetState = $product->cabinet_state;

        return [
            'card_html' => view('backend.cabinet.store.partials.product-card', [
                'product' => $product,
                'productCabinetState' => $productCabinetState,
            ])->render(),
            'badge_html' => view('backend.cabinet.store.partials.product-card-badge', [
                'product' => $product,
                'productCabinetState' => $productCabinetState,
            ])->render(),
            'body_html' => view('backend.cabinet.store.partials.product-card-body', [
                'product' => $product,
                'productCabinetState' => $productCabinetState,
            ])->render(),
            'menu_html' => view('components.product-moderation-actions', [
                'product' => $product,
                'compact' => true,
            ])->render(),
        ];
    }
}
