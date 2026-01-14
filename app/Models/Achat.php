<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Achat extends Model
{
    use HasFactory;

    protected $fillable = [
        'numero_facture',
        'fournisseur_id',
        'pharmacie_id',
        'user_id',
        'montant_total',
        'montant_paye',
        'reste_a_payer',
        'statut',
        'date_achat'
    ];

    protected $casts = [
        'date_achat' => 'date',
    ];

    public function pharmacie()
    {
        return $this->belongsTo(Pharmacie::class, 'pharmacie_id');
    }

    public function fournisseur()
    {
        return $this->belongsTo(Fournisseur::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function lignes()
    {
        return $this->hasMany(LigneAchat::class);
    }
}
