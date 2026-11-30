<?php

use App\Http\Controllers\AddedSugarsScreenController;
use App\Http\Controllers\IngredientScreenController;
use App\Http\Controllers\LabelAssemblyScreenController;
use App\Http\Controllers\LabelIndexScreenController;
use App\Http\Controllers\LabelPdfController;
use App\Http\Controllers\NutritionCalculationScreenController;
use App\Http\Controllers\NutritionTableScreenController;
use App\Http\Controllers\RecipeScreenController;
use App\Http\Controllers\RegulatoryPendingScreenController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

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
