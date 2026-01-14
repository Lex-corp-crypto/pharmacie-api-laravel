<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Vente;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ClientController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $query = Client::where('pharmacie_id', $user->pharmacie_id);

        if ($request->has('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('nom', 'like', '%' . $request->search . '%')
                  ->orWhere('prenom', 'like', '%' . $request->search . '%')
                  ->orWhere('telephone', 'like', '%' . $request->search . '%');
            });
        }

        $clients = $query->orderBy('nom')->paginate($request->get('per_page', 20));

        return response()->json(['clients' => $clients]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nom' => 'required|string|max:255',
            'prenom' => 'required|string|max:255',
            'telephone' => 'required|string|max:20|unique:clients',
            'email' => 'nullable|email|max:255',
            'adresse' => 'nullable|string|max:255',
            'ville' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = auth()->user();

        $client = Client::create([
            'nom' => $request->nom,
            'prenom' => $request->prenom,
            'telephone' => $request->telephone,
            'email' => $request->email,
            'adresse' => $request->adresse,
            'ville' => $request->ville,
            'pharmacie_id' => $user->pharmacie_id,
            'solde' => 0,
        ]);

        return response()->json([
            'message' => 'Client créé avec succès',
            'client' => $client
        ], 201);
    }

    public function show($id)
    {
        $user = auth()->user();
        $client = Client::where('pharmacie_id', $user->pharmacie_id)->findOrFail($id);

        $ventes = Vente::where('client_id', $id)
            ->with(['lignes.article'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        $stats = [
            'total_ventes' => Vente::where('client_id', $id)->count(),
            'montant_total' => Vente::where('client_id', $id)->sum('montant_total'),
            'montant_du' => $client->solde,
            'ventes_impayees' => Vente::where('client_id', $id)
                ->where('statut', '!=', 'payé')->count(),
        ];

        return response()->json([
            'client' => $client,
            'ventes' => $ventes,
            'stats' => $stats
        ]);
    }

    public function update(Request $request, $id)
    {
        $user = auth()->user();
        $client = Client::where('pharmacie_id', $user->pharmacie_id)->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'nom' => 'string|max:255',
            'prenom' => 'string|max:255',
            'telephone' => 'string|max:20|unique:clients,telephone,' . $id,
            'email' => 'nullable|email|max:255',
            'adresse' => 'nullable|string|max:255',
            'ville' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $client->update($request->all());

        return response()->json([
            'message' => 'Client mis à jour avec succès',
            'client' => $client
        ]);
    }

    public function ajusterSolde(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'montant' => 'required|numeric',
            'motif' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = auth()->user();
        $client = Client::where('pharmacie_id', $user->pharmacie_id)->findOrFail($id);

        $client->solde += $request->montant;
        $client->save();

        // Enregistrer l'opération de règlement
        // Vous pouvez créer une table pour suivre les règlements si nécessaire

        return response()->json([
            'message' => 'Solde ajusté avec succès',
            'client' => $client
        ]);
    }

    public function destroy($id)
    {
        $user = auth()->user();
        $client = Client::where('pharmacie_id', $user->pharmacie_id)->findOrFail($id);

        // Vérifier si le client a des ventes
        if ($client->ventes()->count() > 0) {
            return response()->json([
                'error' => 'Impossible de supprimer ce client car il a des ventes associées'
            ], 400);
        }

        $client->delete();

        return response()->json(['message' => 'Client supprimé avec succès']);
    }
}
