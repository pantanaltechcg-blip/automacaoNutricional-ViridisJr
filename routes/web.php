<?php

use App\Http\Controllers\AddedSugarsScreenController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Auth\InitialSetupController;
use App\Http\Controllers\Auth\InvitationRegistrationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\IngredientScreenController;
use App\Http\Controllers\LabelAssemblyScreenController;
use App\Http\Controllers\LabelIndexScreenController;
use App\Http\Controllers\LabelPdfController;
use App\Http\Controllers\NutritionCalculationScreenController;
use App\Http\Controllers\NutritionTableScreenController;
use App\Http\Controllers\RecipeScreenController;
use App\Http\Controllers\RegulatoryPendingScreenController;
use App\Services\UserAccessService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', static function (UserAccessService $accessService) {
    if (! $accessService->hasAnyUser()) {
        return redirect()->route('setup.show');
    }

    if (Auth::check()) {
        return redirect()->route('recipes.index');
    }

    return redirect()->route('login');
})->name('home');

// Autenticação, primeiro acesso (bootstrap do 1º admin) e cadastro exclusivo por convite
Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('login.store');

Route::get('/primeiro-acesso', [InitialSetupController::class, 'show'])->name('setup.show');
Route::post('/primeiro-acesso', [InitialSetupController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('setup.store');

Route::get('/convites/{token}', [InvitationRegistrationController::class, 'show'])->name('invitations.show');
Route::post('/convites/{token}', [InvitationRegistrationController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('invitations.store');

// Rotas protegidas (exigem usuário autenticado e ativo)
Route::middleware(['auth', 'active'])->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/receitas', [RecipeScreenController::class, 'index'])->name('recipes.index');
    Route::get('/receitas/nova', [RecipeScreenController::class, 'create'])->name('recipes.create');
    Route::get('/receitas/{recipe}', [RecipeScreenController::class, 'edit'])->whereNumber('recipe')->name('recipes.edit');
    Route::get('/receitas/{recipe}/tabela', [NutritionTableScreenController::class, 'show'])->whereNumber('recipe')->name('recipes.table');
    Route::get('/receitas/{recipe}/pendencias-regulatorias', [RegulatoryPendingScreenController::class, 'show'])->whereNumber('recipe')->name('recipes.regulatory-pending');
    Route::get('/receitas/{recipe}/acucares-adicionados', [AddedSugarsScreenController::class, 'show'])->whereNumber('recipe')->name('recipes.added-sugars');
    Route::get('/calculos/{calculation}', [NutritionCalculationScreenController::class, 'show'])->whereNumber('calculation')->name('calculations.show');
    Route::get('/rotulos', [LabelIndexScreenController::class, 'index'])->name('labels.index');
    Route::get('/rotulos/{declaredNutritionCalculation}/montagem', [LabelAssemblyScreenController::class, 'show'])->whereNumber('declaredNutritionCalculation')->name('labels.assembly');
    Route::get('/rotulos/{declaredNutritionCalculation}/pdf', [LabelPdfController::class, 'download'])->whereNumber('declaredNutritionCalculation')->name('labels.pdf');
    Route::get('/ingredientes/novo', [IngredientScreenController::class, 'create'])->name('ingredients.create');
    Route::get('/ingredientes/{food}', [IngredientScreenController::class, 'edit'])->whereNumber('food')->name('ingredients.edit');

    // Painel Administrativo (restrito a administradores)
    Route::middleware('admin')->prefix('admin')->name('admin.')->group(function (): void {
        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::post('/convites', [AdminDashboardController::class, 'storeInvitation'])->name('invitations.store');
        Route::post('/convites/{invitation}/revogar', [AdminDashboardController::class, 'revokeInvitation'])
            ->whereNumber('invitation')
            ->name('invitations.revoke');
        Route::patch('/usuarios/{user}/status', [AdminDashboardController::class, 'toggleUserStatus'])
            ->whereNumber('user')
            ->name('users.toggle-status');
        Route::patch('/usuarios/{user}/papel', [AdminDashboardController::class, 'updateUserRole'])
            ->whereNumber('user')
            ->name('users.update-role');
    });
});
