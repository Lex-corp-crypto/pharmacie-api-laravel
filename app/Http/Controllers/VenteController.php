<?php

namespace App\Http\Controllers;

use App\Models\Vente;
use App\Models\Client;
use App\Models\Article;
use App\Models\LigneVente;
use App\Models\StockMouvement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class VenteController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $query = Vente::where('pharmacie_id', $user->pharmacie_id)
            ->with(['client', 'user', 'lignes.article']);

        if ($request->has('client_id')) {
            $query->where('client_id', $request->client_id);
        }

        if ($request->has('statut')) {
            $query->where('statut', $request->statut);
        }

        if ($request->has('type_paiement')) {
            $query->where('type_paiement', $request->type_paiement);
        }

        if ($request->has('date_debut') && $request->has('date_fin')) {
            $query->whereBetween('date_vente', [$request->date_debut, $request->date_fin]);
        }

        $ventes = $query->orderBy('created_at', 'desc')->paginate($request->get('per_page', 20));

        return response()->json(['ventes' => $ventes]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'client_id' => 'nullable|exists:clients,id',
            'date_vente' => 'required|date',
            'type_paiement' => 'required|in:cash,mobile_money,carte',
            'montant_paye' => 'required|numeric|min:0',
            'lignes' => 'required|array|min:1',
            'lignes.*.article_id' => 'required|exists:articles,id',
            'lignes.*.quantite' => 'required|integer|min:1',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = auth()->user();

        DB::beginTransaction();

        try {
            // Vérification du stock et calcul du montant total
            $montant_total = 0;
            $articles_insuffisants = [];

            foreach ($request->lignes as $ligneData) {
                $article = Article::find($ligneData['article_id']);

                if ($article->quantite < $ligneData['quantite']) {
                    $articles_insuffisants[] = [
                        'article' => $article->nom,
                        'quantite_disponible' => $article->quantite,
                        'quantite_demandee' => $ligneData['quantite']
                    ];
                }

                $montant_total += $ligneData['quantite'] * $article->prix_vente;
            }

            if (!empty($articles_insuffisants)) {
                return response()->json([
                    'error' => 'Stock insuffisant',
                    'articles_insuffisants' => $articles_insuffisants
                ], 400);
            }

            // Vérification du montant payé
            if ($request->montant_paye > $montant_total) {
                return response()->json([
                    'error' => 'Le montant payé ne peut pas dépasser le montant total'
                ], 400);
            }

            // Génération du numéro de ticket
            $numero_ticket = 'VEN-' . date('Ymd') . '-' . str_pad(Vente::whereDate('created_at', today())->count() + 1, 4, '0', STR_PAD_LEFT);

            // Création de la vente
            $vente = Vente::create([
                'numero_ticket' => $numero_ticket,
                'client_id' => $request->client_id,
                'pharmacie_id' => $user->pharmacie_id,
                'user_id' => $user->id,
                'montant_total' => $montant_total,
                'montant_paye' => $request->montant_paye,
                'reste_a_payer' => $montant_total - $request->montant_paye,
                'statut' => ($request->montant_paye >= $montant_total) ? 'payé' :
                           (($request->montant_paye > 0) ? 'partiel' : 'impayé'),
                'type_paiement' => $request->type_paiement,
                'date_vente' => $request->date_vente,
            ]);

            // Mise à jour du solde du client si crédit
            if ($request->client_id && $vente->reste_a_payer > 0) {
                $client = Client::find($request->client_id);
                $client->solde += $vente->reste_a_payer;
                $client->save();
            }

            // Création des lignes de vente et mise à jour du stock
            foreach ($request->lignes as $ligneData) {
                $article = Article::find($ligneData['article_id']);

                // Création de la ligne
                $ligne = LigneVente::create([
                    'vente_id' => $vente->id,
                    'article_id' => $article->id,
                    'quantite' => $ligneData['quantite'],
                    'prix_unitaire' => $article->prix_vente,
                    'sous_total' => $ligneData['quantite'] * $article->prix_vente,
                ]);

                // Mise à jour du stock
                $quantite_avant = $article->quantite;
                $article->quantite -= $ligneData['quantite'];
                $article->save();

                // Enregistrement du mouvement de stock
                StockMouvement::create([
                    'article_id' => $article->id,
                    'pharmacie_id' => $user->pharmacie_id,
                    'type_mouvement' => 'sortie',
                    'quantite' => $ligneData['quantite'],
                    'quantite_avant' => $quantite_avant,
                    'quantite_apres' => $article->quantite,
                    'motif' => 'Vente - Ticket: ' . $numero_ticket,
                    'user_id' => $user->id,
                    'reference_id' => $vente->id,
                    'reference_type' => 'vente',
                ]);
            }

            DB::commit();

            return response()->json([
                'message' => 'Vente enregistrée avec succès',
                'vente' => $vente->load(['client', 'lignes.article']),
                'ticket' => $numero_ticket
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Erreur lors de l\'enregistrement: ' . $e->getMessage()], 500);
        }
    }

    public function show($id)
    {
        $user = auth()->user();
        $vente = Vente::where('pharmacie_id', $user->pharmacie_id)
            ->with(['client', 'user', 'lignes.article'])
            ->findOrFail($id);

        return response()->json(['vente' => $vente]);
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
        $vente = Vente::where('pharmacie_id', $user->pharmacie_id)->findOrFail($id);

        $nouveau_montant_paye = $vente->montant_paye + $request->montant_paye;

        if ($nouveau_montant_paye > $vente->montant_total) {
            return response()->json(['error' => 'Le montant payé ne peut pas dépasser le montant total'], 400);
        }

        // Mise à jour du solde du client
        if ($vente->client_id) {
            $client = Client::find($vente->client_id);
            $difference = $request->montant_paye - ($vente->montant_total - $vente->montant_paye);

            if ($difference > 0) {
                // Le client rembourse plus que ce qu'il doit
                $client->solde -= $difference;
            } else {
                // Le client ajoute à sa dette
                $client->solde += abs($difference);
            }
            $client->save();
        }

        $vente->montant_paye = $nouveau_montant_paye;
        $vente->reste_a_payer = $vente->montant_total - $nouveau_montant_paye;

        if ($vente->reste_a_payer == 0) {
            $vente->statut = 'payé';
        } elseif ($vente->montant_paye > 0) {
            $vente->statut = 'partiel';
        } else {
            $vente->statut = 'impayé';
        }

        $vente->save();

        return response()->json([
            'message' => 'Paiement mis à jour avec succès',
            'vente' => $vente
        ]);
    }

    public function stats(Request $request)
    {
        $user = auth()->user();

        $query = Vente::where('pharmacie_id', $user->pharmacie_id);

        if ($request->has('date_debut') && $request->has('date_fin')) {
            $query->whereBetween('date_vente', [$request->date_debut, $request->date_fin]);
        } else {
            // Par défaut, dernier mois
            $query->where('date_vente', '>=', now()->subMonth());
        }

        $stats = $query->select(
            DB::raw('COUNT(*) as total_ventes'),
            DB::raw('SUM(montant_total) as montant_total'),
            DB::raw('SUM(montant_paye) as montant_paye'),
            DB::raw('SUM(reste_a_payer) as reste_a_payer'),
            DB::raw('AVG(montant_total) as moyenne_par_vente')
        )->first();

        $ventes_par_jour = Vente::where('pharmacie_id', $user->pharmacie_id)
            ->where('date_vente', '>=', now()->subDays(30))
            ->select(
                DB::raw('DATE(date_vente) as date'),
                DB::raw('COUNT(*) as nombre_ventes'),
                DB::raw('SUM(montant_total) as chiffre_affaires')
            )
            ->groupBy(DB::raw('DATE(date_vente)'))
            ->orderBy('date')
            ->get();

        $articles_vendus = LigneVente::join('ventes', 'ligne_ventes.vente_id', '=', 'ventes.id')
            ->join('articles', 'ligne_ventes.article_id', '=', 'articles.id')
            ->where('ventes.pharmacie_id', $user->pharmacie_id)
            ->select(
                'articles.nom',
                DB::raw('SUM(ligne_ventes.quantite) as quantite_vendue'),
                DB::raw('SUM(ligne_ventes.sous_total) as chiffre_affaires')
            )
            ->groupBy('articles.id', 'articles.nom')
            ->orderBy('quantite_vendue', 'desc')
            ->limit(10)
            ->get();

        return response()->json([
            'stats_generales' => $stats,
            'ventes_par_jour' => $ventes_par_jour,
            'articles_plus_vendus' => $articles_vendus
        ]);
    }

    public function annuler($id)
    {
        $user = auth()->user();
        $vente = Vente::where('pharmacie_id', $user->pharmacie_id)->findOrFail($id);

        DB::beginTransaction();

        try {
            // Restituer les articles au stock
            foreach ($vente->lignes as $ligne) {
                $article = Article::find($ligne->article_id);
                $article->quantite += $ligne->quantite;
                $article->save();

                // Enregistrer le mouvement de restitution
                StockMouvement::create([
                    'article_id' => $article->id,
                    'pharmacie_id' => $user->pharmacie_id,
                    'type_mouvement' => 'entree',
                    'quantite' => $ligne->quantite,
                    'quantite_avant' => $article->quantite - $ligne->quantite,
                    'quantite_apres' => $article->quantite,
                    'motif' => 'Annulation vente - Ticket: ' . $vente->numero_ticket,
                    'user_id' => $user->id,
                    'reference_id' => $vente->id,
                    'reference_type' => 'vente',
                ]);
            }

            // Mettre à jour le solde du client si nécessaire
            if ($vente->client_id && $vente->reste_a_payer > 0) {
                $client = Client::find($vente->client_id);
                $client->solde -= $vente->reste_a_payer;
                $client->save();
            }

            $vente->statut = 'annule';
            $vente->save();

            DB::commit();

            return response()->json([
                'message' => 'Vente annulée avec succès',
                'vente' => $vente
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Erreur lors de l\'annulation: ' . $e->getMessage()], 500);
        }
    }
}
