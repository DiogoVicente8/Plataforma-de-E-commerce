<?php

use App\Http\Controllers\Account\AddressController;
use App\Http\Controllers\Account\NotificationController;
use App\Http\Controllers\Account\OrderController as AccountOrderController;
use App\Http\Controllers\Account\OrderReceiptController;
use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\ProductImageController as AdminProductImageController;
use App\Http\Controllers\Admin\ProductVariantController as AdminProductVariantController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ShopController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/loja', [ShopController::class, 'index'])->name('shop.index');
Route::get('/loja/{category:slug}', [ShopController::class, 'category'])->name('shop.category');
Route::get('/produto/{product:slug}', [ShopController::class, 'show'])->name('shop.product');

Route::view('/contactos', 'pages.contact')->name('pages.contact');
Route::view('/devolucoes', 'pages.returns')->name('pages.returns');
Route::view('/privacidade', 'pages.privacy')->name('pages.privacy');
Route::view('/termos', 'pages.terms')->name('pages.terms');

Route::get('/carrinho', [CartController::class, 'index'])->middleware('customer')->name('cart.index');
Route::post('/carrinho/{product}', [CartController::class, 'store'])->middleware('customer')->name('cart.store');
Route::patch('/carrinho/{variant}', [CartController::class, 'update'])->middleware('customer')->name('cart.update');
Route::delete('/carrinho/{variant}', [CartController::class, 'destroy'])->middleware('customer')->name('cart.destroy');

Route::middleware(['auth', 'verified', 'customer'])->group(function () {
    Route::get('/finalizar-encomenda', [CheckoutController::class, 'create'])->name('checkout.create');
    Route::post('/finalizar-encomenda', [CheckoutController::class, 'store'])->name('checkout.store');
    Route::post('/encomendas/{order}/pagar', [CheckoutController::class, 'pay'])->name('checkout.pay');
});

Route::middleware('auth')->group(function () {
    Route::get('/favoritos', [FavoriteController::class, 'index'])->middleware('customer')->name('favorites.index');
    Route::post('/favoritos/{product}', [FavoriteController::class, 'store'])->middleware('customer')->name('favorites.store');
    Route::delete('/favoritos/{product}', [FavoriteController::class, 'destroy'])->middleware('customer')->name('favorites.destroy');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware(['auth', 'verified', 'admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::view('/', 'admin.dashboard')->name('dashboard');
        Route::resource('orders', AdminOrderController::class)->only(['index', 'show', 'update']);
        Route::patch('orders/{order}/archive', [AdminOrderController::class, 'archive'])->name('orders.archive');
        Route::patch('orders/{order}/restore', [AdminOrderController::class, 'restore'])->name('orders.restore');
        Route::patch('orders/{order}/refund', [AdminOrderController::class, 'refund'])->name('orders.refund');
        Route::resource('categories', AdminCategoryController::class)->except(['show']);
        Route::post('categories/{category}/announce', [AdminCategoryController::class, 'announce'])
            ->name('categories.announce');
        Route::resource('products', AdminProductController::class)->except(['show']);
        Route::resource('products.variants', AdminProductVariantController::class)->only(['store', 'update', 'destroy'])->shallow();
        Route::resource('products.images', AdminProductImageController::class)->only(['store', 'destroy'])->shallow();
    });

Route::middleware(['auth', 'verified'])->prefix('conta')->name('account.')->group(function () {
    Route::middleware('customer')->group(function () {
        Route::get('/notificacoes', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notificacoes/ler-todas', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('/notificacoes/{notification}/ler', [NotificationController::class, 'read'])->name('notifications.read');
    });
    Route::get('/encomendas', [AccountOrderController::class, 'index'])->name('orders.index');
    Route::get('/encomendas/{order}', [AccountOrderController::class, 'show'])->name('orders.show');
    Route::get('/encomendas/{order}/comprovativo', OrderReceiptController::class)->middleware('customer')->name('orders.receipt');
    Route::post('/encomendas/{order}/anular', [AccountOrderController::class, 'cancel'])->middleware('customer')->name('orders.cancel');
    Route::resource('moradas', AddressController::class)
        ->except('show')
        ->parameters(['moradas' => 'address'])
        ->names('addresses')
        ->middleware('customer');
});

require __DIR__.'/auth.php';
