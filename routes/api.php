<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\AchatController;
use App\Http\Controllers\VenteController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\FournisseurController;
use App\Http\Controllers\CategorieController;
use App\Http\Controllers\StatistiqueController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// Routes publiques
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Routes protégées par JWT
Route::middleware('auth:api')->group(function () {
    // Authentification
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/refresh', [AuthController::class, 'refresh']);
    Route::get('/me', [AuthController::class, 'me']);

    // Articles
    Route::get('/articles', [ArticleController::class, 'index']);
    Route::post('/articles', [ArticleController::class, 'store']);
    Route::get('/articles/{id}', [ArticleController::class, 'show']);
    Route::put('/articles/{id}', [ArticleController::class, 'update']);
    Route::delete('/articles/{id}', [ArticleController::class, 'destroy']);
    Route::post('/articles/{id}/ajuster-stock', [ArticleController::class, 'ajusterStock']);
    Route::get('/articles/scan/{code_barre}', [ArticleController::class, 'scan']);

    // Achats
    Route::get('/achats', [AchatController::class, 'index']);
    Route::post('/achats', [AchatController::class, 'store']);
    Route::get('/achats/{id}', [AchatController::class, 'show']);
    Route::post('/achats/{id}/paiement', [AchatController::class, 'updatePaiement']);
    Route::get('/achats-stats', [AchatController::class, 'stats']);

    // Ventes
    Route::get('/ventes', [VenteController::class, 'index']);
    Route::post('/ventes', [VenteController::class, 'store']);
    Route::get('/ventes/{id}', [VenteController::class, 'show']);
    Route::post('/ventes/{id}/paiement', [VenteController::class, 'updatePaiement']);
    Route::post('/ventes/{id}/annuler', [VenteController::class, 'annuler']);
    Route::get('/ventes-stats', [VenteController::class, 'stats']);

    // Clients
    Route::get('/clients', [ClientController::class, 'index']);
    Route::post('/clients', [ClientController::class, 'store']);
    Route::get('/clients/{id}', [ClientController::class, 'show']);
    Route::put('/clients/{id}', [ClientController::class, 'update']);
    Route::delete('/clients/{id}', [ClientController::class, 'destroy']);
    Route::post('/clients/{id}/ajuster-solde', [ClientController::class, 'ajusterSolde']);

    // Fournisseurs
    Route::get('/fournisseurs', [FournisseurController::class, 'index']);
    Route::post('/fournisseurs', [FournisseurController::class, 'store']);
    Route::get('/fournisseurs/{id}', [FournisseurController::class, 'show']);
    Route::put('/fournisseurs/{id}', [FournisseurController::class, 'update']);
    Route::delete('/fournisseurs/{id}', [FournisseurController::class, 'destroy']);

    // Catégories
    Route::get('/categories', [CategorieController::class, 'index']);
    Route::post('/categories', [CategorieController::class, 'store']);
    Route::get('/categories/{id}', [CategorieController::class, 'show']);
    Route::put('/categories/{id}', [CategorieController::class, 'update']);
    Route::delete('/categories/{id}', [CategorieController::class, 'destroy']);

    // Statistiques
    Route::get('/statistiques/dashboard', [StatistiqueController::class, 'dashboard']);
    Route::get('/statistiques/ventes-periode', [StatistiqueController::class, 'ventesParPeriode']);
    Route::get('/statistiques/performance-articles', [StatistiqueController::class, 'performanceArticles']);
    Route::get('/statistiques/marges', [StatistiqueController::class, 'marges']);
});
