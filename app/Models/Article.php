<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Article extends Model
{
    use HasFactory;

    protected $fillable = [
        'code_barre',
        'nom',
        'description',
        'categorie_id',
        'pharmacie_id',
        'prix_achat',
        'prix_vente',
        'quantite',
        'seuil_alerte',
        'date_expiration',
        'emplacement'
    ];

    protected $casts = [
        'date_expiration' => 'date',
    ];

    public function pharmacie()
    {
        return $this->belongsTo(Pharmacie::class, 'pharmacie_id');
    }

    public function categorie()
    {
        return $this->belongsTo(Categorie::class);
    }

    public function estEnRupture()
    {
        return $this->quantite <= 0;
    }

    public function estPresqueEnRupture()
    {
        return $this->quantite <= $this->seuil_alerte;
    }

    public function estPerime()
    {
        return $this->date_expiration && $this->date_expiration < now();
    }
}
