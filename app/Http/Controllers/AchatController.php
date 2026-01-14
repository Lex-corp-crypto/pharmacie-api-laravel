<?php

namespace App\Http\Controllers;

use App\Models\Achat;
use App\Models\Fournisseur;
use App\Models\Article;
use App\Models\LigneAchat;
use App\Models\StockMouvement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class AchatController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $query = Achat::where('pharmacie_id', $user->pharmacie_id)
            ->with(['fournisseur', 'user', 'lignes.article']);

        if ($request->has('fournisseur_id')) {
            $query->where('fournisseur_id', $request->fournisseur_id);
        }

        if ($request->has('statut')) {
            $query->where('statut', $request->statut);
        }

        if ($request->has('date_debut') && $request->has('date_fin')) {
            $query->whereBetween('date_achat', [$request->date_debut, $request->date_fin]);
        }

        $achats = $query->orderBy('created_at', 'desc')->paginate($request->get('per_page', 20));

        return response()->json(['achats' => $achats]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'fournisseur_id' => 'required|exists:fournisseurs,id',
            'date_achat' => 'required|date',
            'lignes' => 'required|array|min:1',
            'lignes.*.article_id' => 'required|exists:articles,id',
            'lignes.*.quantite' => 'required|integer|min:1',
            'lignes.*.prix_unitaire' => 'required|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = auth()->user();

        DB::beginTransaction();

        try {
            // Calcul du montant total
            $montant_total = 0;
            foreach ($request->lignes as $ligne) {
                $montant_total += $ligne['quantite'] * $ligne['prix_unitaire'];
            }

            // Génération du numéro de facture
            $numero_facture = 'ACH-' . date('Ymd') . '-' . str_pad(Achat::whereDate('created_at', today())->count() + 1, 4, '0', STR_PAD_LEFT);

            // Création de l'achat
            $achat = Achat::create([
                'numero_facture' => $numero_facture,
                'fournisseur_id' => $request->fournisseur_id,
                'pharmacie_id' => $user->pharmacie_id,
                'user_id' => $user->id,
                'montant_total' => $montant_total,
                'montant_paye' => $request->montant_paye ?? 0,
                'reste_a_payer' => $montant_total - ($request->montant_paye ?? 0),
                'statut' => ($request->montant_paye >= $montant_total) ? 'payé' :
                           (($request->montant_paye > 0) ? 'partiel' : 'impayé'),
                'date_achat' => $request->date_achat,
            ]);

            // Création des lignes d'achat et mise à jour du stock
            foreach ($request->lignes as $ligneData) {
                $article = Article::find($ligneData['article_id']);

                // Création de la ligne
                $ligne = LigneAchat::create([
                    'achat_id' => $achat->id,
                    'article_id' => $article->id,
                    'quantite' => $ligneData['quantite'],
                    'prix_unitaire' => $ligneData['prix_unitaire'],
                    'sous_total' => $ligneData['quantite'] * $ligneData['prix_unitaire'],
                ]);

                // Mise à jour du stock
                $quantite_avant = $article->quantite;
                $article->quantite += $ligneData['quantite'];
                $article->prix_achat = $ligneData['prix_unitaire']; // Mise à jour du prix d'achat
                $article->save();

                // Enregistrement du mouvement de stock
                StockMouvement::create([
                    'article_id' => $article->id,
                    'pharmacie_id' => $user->pharmacie_id,
                    'type_mouvement' => 'entree',
                    'quantite' => $ligneData['quantite'],
                    'quantite_avant' => $quantite_avant,
                    'quantite_apres' => $article->quantite,
                    'motif' => 'Achat - Facture: ' . $numero_facture,
                    'user_id' => $user->id,
                    'reference_id' => $achat->id,
                    'reference_type' => 'achat',
                ]);
            }

            DB::commit();

            return response()->json([
                'message' => 'Achat enregistré avec succès',
                'achat' => $achat->load(['fournisseur', 'lignes.article'])
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Erreur lors de l\'enregistrement: ' . $e->getMessage()], 500);
        }
    }

    public function show($id)
    {
        $user = auth()->user();
        $achat = Achat::where('pharmacie_id', $user->pharmacie_id)
            ->with(['fournisseur', 'user', 'lignes.article'])
            ->findOrFail($id);

        return response()->json(['achat' => $achat]);
    }

    public function updatePaiement(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'montant_paye' => 'required|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = auth()->user();
        $achat = Achat::where('pharmacie_id', $user->pharmacie_id)->findOrFail($id);

        $nouveau_montant_paye = $achat->montant_paye + $request->montant_paye;

        if ($nouveau_montant_paye > $achat->montant_total) {
            return response()->json(['error' => 'Le montant payé ne peut pas dépasser le montant total'], 400);
        }

        $achat->montant_paye = $nouveau_montant_paye;
        $achat->reste_a_payer = $achat->montant_total - $nouveau_montant_paye;

        if ($achat->reste_a_payer == 0) {
            $achat->statut = 'payé';
        } elseif ($achat->montant_paye > 0) {
            $achat->statut = 'partiel';
        } else {
            $achat->statut = 'impayé';
        }

        $achat->save();

        return response()->json([
            'message' => 'Paiement mis à jour avec succès',
            'achat' => $achat
        ]);
    }

    public function stats(Request $request)
    {
        $user = auth()->user();

        $query = Achat::where('pharmacie_id', $user->pharmacie_id);

        if ($request->has('date_debut') && $request->has('date_fin')) {
            $query->whereBetween('date_achat', [$request->date_debut, $request->date_fin]);
        } else {
            // Par défaut, dernier mois
            $query->where('date_achat', '>=', now()->subMonth());
        }

        $stats = $query->select(
            DB::raw('COUNT(*) as total_achats'),
            DB::raw('SUM(montant_total) as montant_total'),
            DB::raw('SUM(montant_paye) as montant_paye'),
            DB::raw('SUM(reste_a_payer) as reste_a_payer')
        )->first();

        $stats_par_fournisseur = Achat::where('pharmacie_id', $user->pharmacie_id)
            ->join('fournisseurs', 'achats.fournisseur_id', '=', 'fournisseurs.id')
            ->select(
                'fournisseurs.nom',
                DB::raw('COUNT(achats.id) as nombre_achats'),
                DB::raw('SUM(achats.montant_total) as montant_total')
            )
            ->groupBy('fournisseurs.id', 'fournisseurs.nom')
            ->orderBy('montant_total', 'desc')
            ->limit(10)
            ->get();

        return response()->json([
            'stats_generales' => $stats,
            'stats_par_fournisseur' => $stats_par_fournisseur
        ]);
    }
}
