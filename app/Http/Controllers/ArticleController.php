<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Categorie;
use App\Models\StockMouvement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ArticleController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $query = Article::where('pharmacie_id', $user->pharmacie_id);

        if ($request->has('categorie_id')) {
            $query->where('categorie_id', $request->categorie_id);
        }

        if ($request->has('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('nom', 'like', '%' . $request->search . '%')
                  ->orWhere('code_barre', 'like', '%' . $request->search . '%');
            });
        }

        if ($request->has('en_rupture')) {
            $query->where('quantite', '<=', 0);
        }

        if ($request->has('presque_rupture')) {
            $query->whereRaw('quantite <= seuil_alerte');
        }

        $articles = $query->with('categorie')->paginate($request->get('per_page', 20));

        return response()->json([
            'articles' => $articles,
            'stats' => [
                'total' => Article::where('pharmacie_id', $user->pharmacie_id)->count(),
                'en_rupture' => Article::where('pharmacie_id', $user->pharmacie_id)
                    ->where('quantite', '<=', 0)->count(),
                'presque_rupture' => Article::where('pharmacie_id', $user->pharmacie_id)
                    ->whereRaw('quantite <= seuil_alerte')->count(),
            ]
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'code_barre' => 'required|string|unique:articles',
            'nom' => 'required|string|max:255',
            'categorie_id' => 'required|exists:categories,id',
            'prix_achat' => 'required|numeric|min:0',
            'prix_vente' => 'required|numeric|min:0',
            'quantite' => 'required|integer|min:0',
            'seuil_alerte' => 'integer|min:0',
            'date_expiration' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = auth()->user();

        $article = Article::create([
            'code_barre' => $request->code_barre,
            'nom' => $request->nom,
            'description' => $request->description,
            'categorie_id' => $request->categorie_id,
            'pharmacie_id' => $user->pharmacie_id,
            'prix_achat' => $request->prix_achat,
            'prix_vente' => $request->prix_vente,
            'quantite' => $request->quantite,
            'seuil_alerte' => $request->seuil_alerte ?? 10,
            'date_expiration' => $request->date_expiration,
            'emplacement' => $request->emplacement,
        ]);

        // Enregistrer le mouvement de stock initial
        StockMouvement::create([
            'article_id' => $article->id,
            'pharmacie_id' => $user->pharmacie_id,
            'type_mouvement' => 'entree',
            'quantite' => $article->quantite,
            'quantite_avant' => 0,
            'quantite_apres' => $article->quantite,
            'motif' => 'Création article',
            'user_id' => $user->id,
        ]);

        return response()->json([
            'message' => 'Article créé avec succès',
            'article' => $article->load('categorie')
        ], 201);
    }

    public function show($id)
    {
        $user = auth()->user();
        $article = Article::where('pharmacie_id', $user->pharmacie_id)
            ->with('categorie')
            ->findOrFail($id);

        $mouvements = StockMouvement::where('article_id', $id)
            ->with('user')
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return response()->json([
            'article' => $article,
            'mouvements' => $mouvements
        ]);
    }

    public function update(Request $request, $id)
    {
        $user = auth()->user();
        $article = Article::where('pharmacie_id', $user->pharmacie_id)->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'nom' => 'string|max:255',
            'categorie_id' => 'exists:categories,id',
            'prix_achat' => 'numeric|min:0',
            'prix_vente' => 'numeric|min:0',
            'seuil_alerte' => 'integer|min:0',
            'date_expiration' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $article->update($request->all());

        return response()->json([
            'message' => 'Article mis à jour avec succès',
            'article' => $article->load('categorie')
        ]);
    }

    public function ajusterStock(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'quantite' => 'required|integer',
            'motif' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = auth()->user();
        $article = Article::where('pharmacie_id', $user->pharmacie_id)->findOrFail($id);

        $quantite_avant = $article->quantite;
        $nouvelle_quantite = $quantite_avant + $request->quantite;

        if ($nouvelle_quantite < 0) {
            return response()->json(['error' => 'Quantité insuffisante en stock'], 400);
        }

        $article->quantite = $nouvelle_quantite;
        $article->save();

        $type_mouvement = $request->quantite > 0 ? 'entree' : 'sortie';

        StockMouvement::create([
            'article_id' => $article->id,
            'pharmacie_id' => $user->pharmacie_id,
            'type_mouvement' => $type_mouvement,
            'quantite' => abs($request->quantite),
            'quantite_avant' => $quantite_avant,
            'quantite_apres' => $nouvelle_quantite,
            'motif' => $request->motif,
            'user_id' => $user->id,
        ]);

        return response()->json([
            'message' => 'Stock ajusté avec succès',
            'article' => $article,
            'mouvement' => [
                'quantite_avant' => $quantite_avant,
                'quantite_ajustee' => $request->quantite,
                'quantite_apres' => $nouvelle_quantite,
            ]
        ]);
    }

    public function destroy($id)
    {
        $user = auth()->user();
        $article = Article::where('pharmacie_id', $user->pharmacie_id)->findOrFail($id);

        // Vérifier si l'article est utilisé dans des ventes ou achats
        $usedInSales = $article->ligneVentes()->exists();
        $usedInPurchases = $article->ligneAchats()->exists();

        if ($usedInSales || $usedInPurchases) {
            return response()->json([
                'error' => 'Impossible de supprimer cet article car il est utilisé dans des transactions'
            ], 400);
        }

        $article->delete();

        return response()->json(['message' => 'Article supprimé avec succès']);
    }

    public function scan($code_barre)
    {
        $user = auth()->user();
        $article = Article::where('pharmacie_id', $user->pharmacie_id)
            ->where('code_barre', $code_barre)
            ->with('categorie')
            ->first();

        if (!$article) {
            return response()->json(['error' => 'Article non trouvé'], 404);
        }

        return response()->json(['article' => $article]);
    }
}
