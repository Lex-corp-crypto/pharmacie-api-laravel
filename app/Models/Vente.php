<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Vente extends Model
{
    use HasFactory;

    protected $fillable = [
        'numero_ticket',
        'client_id',
        'pharmacie_id',
        'user_id',
        'montant_total',
        'montant_paye',
        'reste_a_payer',
        'statut',
        'type_paiement',
        'date_vente'
    ];

    protected $casts = [
        'date_vente' => 'date',
    ];

    public function pharmacie()
    {
        return $this->belongsTo(Pharmacie::class, 'pharmacie_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function lignes()
    {
        return $this->hasMany(LigneVente::class);
    }
}
