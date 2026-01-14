<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LigneAchat extends Model
{
    use HasFactory;

    protected $fillable = [
        'achat_id',
        'article_id',
        'quantite',
        'prix_unitaire',
        'sous_total'
    ];

    public function achat()
    {
        return $this->belongsTo(Achat::class);
    }

    public function article()
    {
        return $this->belongsTo(Article::class);
    }
}
