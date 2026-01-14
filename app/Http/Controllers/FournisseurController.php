<?php

namespace App\Http\Controllers;

use App\Models\Fournisseur;
use App\Models\Achat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class FournisseurController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $query = Fournisseur::where('pharmacie_id', $user->pharmacie_id);

        if ($request->has('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('nom', 'like', '%' . $request->search . '%')
                  ->orWhere('telephone', 'like', '%' . $request->search . '%')
                  ->orWhere('email', 'like', '%' . $request->search . '%');
            });
        }

        $fournisseurs = $query->orderBy('nom')->paginate($request->get('per_page', 20));

        return response()->json(['fournisseurs' => $fournisseurs]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nom' => 'required|string|max:255',
            'telephone' => 'required|string|max:20|unique:fournisseurs',
            'email' => 'nullable|email|max:255',
            'adresse' => 'nullable|string|max:255',
            'ville' => 'nullable|string|max:255',
            'pays' => 'string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = auth()->user();

        $fournisseur = Fournisseur::create([
            'nom' => $request->nom,
            'telephone' => $request->telephone,
            'email' => $request->email,
            'adresse' => $request->adresse,
            'ville' => $request->ville,
            'pays' => $request->pays ?? 'Togo',
            'pharmacie_id' => $user->pharmacie_id,
        ]);

        return response()->json([
            'message' => 'Fournisseur créé avec succès',
            'fournisseur' => $fournisseur
        ], 201);
    }

    public function show($id)
    {
        $user = auth()->user();
        $fournisseur = Fournisseur::where('pharmacie_id', $user->pharmacie_id)->findOrFail($id);

        $achats = Achat::where('fournisseur_id', $id)
            ->with(['lignes.article'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        $stats = Achat::where('fournisseur_id', $id)
            ->selectRaw('COUNT(*) as total_achats, SUM(montant_total) as montant_total, SUM(reste_a_payer) as dette_totale')
            ->first();

        return response()->json([
            'fournisseur' => $fournisseur,
            'achats' => $achats,
            'stats' => $stats
        ]);
    }

    public function update(Request $request, $id)
    {
        $user = auth()->user();
        $fournisseur = Fournisseur::where('pharmacie_id', $user->pharmacie_id)->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'nom' => 'string|max:255',
            'telephone' => 'string|max:20|unique:fournisseurs,telephone,' . $id,
            'email' => 'nullable|email|max:255',
            'adresse' => 'nullable|string|max:255',
            'ville' => 'nullable|string|max:255',
            'pays' => 'string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $fournisseur->update($request->all());

        return response()->json([
            'message' => 'Fournisseur mis à jour avec succès',
            'fournisseur' => $fournisseur
        ]);
    }

    public function destroy($id)
    {
        $user = auth()->user();
        $fournisseur = Fournisseur::where('pharmacie_id', $user->pharmacie_id)->findOrFail($id);

        // Vérifier si le fournisseur a des achats
        if ($fournisseur->achats()->count() > 0) {
            return response()->json([
                'error' => 'Impossible de supprimer ce fournisseur car il a des achats associés'
            ], 400);
        }

        $fournisseur->delete();

        return response()->json(['message' => 'Fournisseur supprimé avec succès']);
    }
}
