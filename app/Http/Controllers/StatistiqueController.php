<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Vente;
use App\Models\Achat;
use App\Models\Client;
use App\Models\Fournisseur;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StatistiqueController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function dashboard()
    {
        $user = auth()->user();
        $pharmacie_id = $user->pharmacie_id;

        // Statistiques générales
        $stats = [
            'articles' => [
                'total' => Article::where('pharmacie_id', $pharmacie_id)->count(),
                'en_rupture' => Article::where('pharmacie_id', $pharmacie_id)
                    ->where('quantite', '<=', 0)->count(),
                'presque_rupture' => Article::where('pharmacie_id', $pharmacie_id)
                    ->whereRaw('quantite <= seuil_alerte')->count(),
                'valeur_stock' => Article::where('pharmacie_id', $pharmacie_id)
                    ->selectRaw('SUM(quantite * prix_achat) as valeur')->first()->valeur ?? 0,
            ],
            'ventes' => [
                'aujourdhui' => Vente::where('pharmacie_id', $pharmacie_id)
                    ->whereDate('created_at', today())
                    ->selectRaw('COUNT(*) as nombre, COALESCE(SUM(montant_total), 0) as chiffre')
                    ->first(),
                'hier' => Vente::where('pharmacie_id', $pharmacie_id)
                    ->whereDate('created_at', today()->subDay())
                    ->selectRaw('COUNT(*) as nombre, COALESCE(SUM(montant_total), 0) as chiffre')
                    ->first(),
                'mois' => Vente::where('pharmacie_id', $pharmacie_id)
                    ->whereMonth('created_at', now()->month)
                    ->selectRaw('COUNT(*) as nombre, COALESCE(SUM(montant_total), 0) as chiffre')
                    ->first(),
            ],
            'clients' => [
                'total' => Client::where('pharmacie_id', $pharmacie_id)->count(),
                'dette_totale' => Client::where('pharmacie_id', $pharmacie_id)->sum('solde'),
            ],
            'fournisseurs' => [
                'total' => Fournisseur::where('pharmacie_id', $pharmacie_id)->count(),
                'dette_totale' => Achat::where('pharmacie_id', $pharmacie_id)->sum('reste_a_payer'),
            ]
        ];

        // Ventes par jour (30 derniers jours)
        $ventes_par_jour = Vente::where('pharmacie_id', $pharmacie_id)
            ->where('created_at', '>=', now()->subDays(30))
            ->select(
                DB::raw('DATE(created_at) as date'),
                DB::raw('COUNT(*) as nombre'),
                DB::raw('SUM(montant_total) as chiffre')
            )
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('date')
            ->get();

        // Articles les plus vendus
        $articles_populaires = DB::table('ligne_ventes')
            ->join('ventes', 'ligne_ventes.vente_id', '=', 'ventes.id')
            ->join('articles', 'ligne_ventes.article_id', '=', 'articles.id')
            ->where('ventes.pharmacie_id', $pharmacie_id)
            ->where('ventes.created_at', '>=', now()->subDays(30))
            ->select(
                'articles.nom',
                DB::raw('SUM(ligne_ventes.quantite) as quantite_vendue'),
                DB::raw('SUM(ligne_ventes.sous_total) as chiffre_affaires')
            )
            ->groupBy('articles.id', 'articles.nom')
            ->orderBy('quantite_vendue', 'desc')
            ->limit(10)
            ->get();

        // Alertes
        $alertes = [
            'articles_rupture' => Article::where('pharmacie_id', $pharmacie_id)
                ->where('quantite', '<=', 0)
                ->select('id', 'nom', 'code_barre', 'quantite')
                ->get(),
            'articles_presque_rupture' => Article::where('pharmacie_id', $pharmacie_id)
                ->whereRaw('quantite <= seuil_alerte')
                ->where('quantite', '>', 0)
                ->select('id', 'nom', 'code_barre', 'quantite', 'seuil_alerte')
                ->get(),
            'articles_perimes' => Article::where('pharmacie_id', $pharmacie_id)
                ->whereNotNull('date_expiration')
                ->where('date_expiration', '<', now()->addDays(30))
                ->select('id', 'nom', 'code_barre', 'date_expiration', 'quantite')
                ->get(),
        ];

        return response()->json([
            'stats' => $stats,
            'ventes_par_jour' => $ventes_par_jour,
            'articles_populaires' => $articles_populaires,
            'alertes' => $alertes
        ]);
    }

    public function ventesParPeriode(Request $request)
    {
        $validator = $request->validate([
            'type' => 'required|in:jour,mois,annee',
            'date_debut' => 'required|date',
            'date_fin' => 'required|date',
        ]);

        $user = auth()->user();
        $pharmacie_id = $user->pharmacie_id;

        $query = Vente::where('pharmacie_id', $pharmacie_id)
            ->whereBetween('date_vente', [$request->date_debut, $request->date_fin]);

        switch ($request->type) {
            case 'jour':
                $groupBy = DB::raw('DATE(date_vente)');
                break;
            case 'mois':
                $groupBy = DB::raw('YEAR(date_vente), MONTH(date_vente)');
                break;
            case 'annee':
                $groupBy = DB::raw('YEAR(date_vente)');
                break;
            default:
                $groupBy = DB::raw('DATE(date_vente)');
        }

        $stats = $query->select(
            $groupBy . ' as periode',
            DB::raw('COUNT(*) as nombre_ventes'),
            DB::raw('SUM(montant_total) as chiffre_affaires'),
            DB::raw('AVG(montant_total) as moyenne_par_vente'),
            DB::raw('SUM(montant_paye) as montant_paye'),
            DB::raw('SUM(reste_a_payer) as reste_a_payer')
        )
        ->groupBy('periode')
        ->orderBy('periode')
        ->get();

        return response()->json(['stats' => $stats]);
    }

    public function performanceArticles(Request $request)
    {
        $user = auth()->user();
        $pharmacie_id = $user->pharmacie_id;

        $query = DB::table('ligne_ventes')
            ->join('ventes', 'ligne_ventes.vente_id', '=', 'ventes.id')
            ->join('articles', 'ligne_ventes.article_id', '=', 'articles.id')
            ->where('ventes.pharmacie_id', $pharmacie_id);

        if ($request->has('date_debut') && $request->has('date_fin')) {
            $query->whereBetween('ventes.date_vente', [$request->date_debut, $request->date_fin]);
        }

        $performance = $query->select(
            'articles.id',
            'articles.nom',
            'articles.code_barre',
            DB::raw('SUM(ligne_ventes.quantite) as quantite_vendue'),
            DB::raw('SUM(ligne_ventes.sous_total) as chiffre_affaires'),
            DB::raw('AVG(ligne_ventes.prix_unitaire) as prix_moyen_vente'),
            DB::raw('(SELECT quantite FROM articles a WHERE a.id = articles.id) as stock_actuel')
        )
        ->groupBy('articles.id', 'articles.nom', 'articles.code_barre')
        ->orderBy('chiffre_affaires', 'desc')
        ->paginate($request->get('per_page', 20));

        return response()->json(['performance' => $performance]);
    }

    public function marges(Request $request)
    {
        $user = auth()->user();
        $pharmacie_id = $user->pharmacie_id;

        $query = DB::table('ligne_ventes')
            ->join('ventes', 'ligne_ventes.vente_id', '=', 'ventes.id')
            ->join('articles', 'ligne_ventes.article_id', '=', 'articles.id')
            ->where('ventes.pharmacie_id', $pharmacie_id);

        if ($request->has('date_debut') && $request->has('date_fin')) {
            $query->whereBetween('ventes.date_vente', [$request->date_debut, $request->date_fin]);
        }

        $marges = $query->select(
            'articles.id',
            'articles.nom',
            DB::raw('SUM(ligne_ventes.quantite) as quantite_vendue'),
            DB::raw('SUM(ligne_ventes.sous_total) as chiffre_affaires'),
            DB::raw('SUM(ligne_ventes.quantite * articles.prix_achat) as cout_total'),
            DB::raw('SUM(ligne_ventes.sous_total - (ligne_ventes.quantite * articles.prix_achat)) as marge_brute'),
            DB::raw('AVG((ligne_ventes.prix_unitaire - articles.prix_achat) / ligne_ventes.prix_unitaire * 100) as marge_pourcentage')
        )
        ->groupBy('articles.id', 'articles.nom')
        ->havingRaw('marge_brute > 0')
        ->orderBy('marge_brute', 'desc')
        ->paginate($request->get('per_page', 20));

        // Calcul des totaux
        $totaux = [
            'chiffre_affaires' => $marges->sum('chiffre_affaires'),
            'cout_total' => $marges->sum('cout_total'),
            'marge_brute' => $marges->sum('marge_brute'),
            'marge_pourcentage' => $marges->sum('chiffre_affaires') > 0 ?
                ($marges->sum('marge_brute') / $marges->sum('chiffre_affaires') * 100) : 0
        ];

        return response()->json([
            'marges' => $marges,
            'totaux' => $totaux
        ]);
    }
}
