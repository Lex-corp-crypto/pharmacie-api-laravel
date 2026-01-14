<?php

namespace App\Http\Controllers;

use App\Models\Categorie;
use App\Models\Article;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CategorieController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $query = Categorie::where('pharmacie_id', $user->pharmacie_id);

        if ($request->has('search')) {
            $query->where('nom', 'like', '%' . $request->search . '%');
        }

        $categories = $query->orderBy('nom')->paginate($request->get('per_page', 20));

        // Ajouter le nombre d'articles par catégorie
        foreach ($categories as $categorie) {
            $categorie->nombre_articles = Article::where('categorie_id', $categorie->id)->count();
        }

        return response()->json(['categories' => $categories]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nom' => 'required|string|max:255|unique:categories,nom,NULL,id,pharmacie_id,' . auth()->user()->pharmacie_id,
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = auth()->user();

        $categorie = Categorie::create([
            'nom' => $request->nom,
            'description' => $request->description,
            'pharmacie_id' => $user->pharmacie_id,
        ]);

        return response()->json([
            'message' => 'Catégorie créée avec succès',
            'categorie' => $categorie
        ], 201);
    }

    public function show($id)
    {
        $user = auth()->user();
        $categorie = Categorie::where('pharmacie_id', $user->pharmacie_id)->findOrFail($id);

        $articles = Article::where('categorie_id', $id)
            ->paginate(20);

        return response()->json([
            'categorie' => $categorie,
            'articles' => $articles
        ]);
    }

    public function update(Request $request, $id)
    {
        $user = auth()->user();
        $categorie = Categorie::where('pharmacie_id', $user->pharmacie_id)->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'nom' => 'string|max:255|unique:categories,nom,' . $id . ',id,pharmacie_id,' . $user->pharmacie_id,
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $categorie->update($request->all());

        return response()->json([
            'message' => 'Catégorie mise à jour avec succès',
            'categorie' => $categorie
        ]);
    }

    public function destroy($id)
    {
        $user = auth()->user();
        $categorie = Categorie::where('pharmacie_id', $user->pharmacie_id)->findOrFail($id);

        // Vérifier si la catégorie a des articles
        if ($categorie->articles()->count() > 0) {
            return response()->json([
                'error' => 'Impossible de supprimer cette catégorie car elle contient des articles'
            ], 400);
        }

        $categorie->delete();

        return response()->json(['message' => 'Catégorie supprimée avec succès']);
    }
}
