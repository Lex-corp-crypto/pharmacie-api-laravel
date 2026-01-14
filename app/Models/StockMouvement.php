<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockMouvement extends Model
{
    use HasFactory;

    protected $fillable = [
        'article_id',
        'pharmacie_id',
        'type_mouvement',
        'quantite',
        'quantite_avant',
        'quantite_apres',
        'motif',
        'user_id',
        'reference_id',
        'reference_type'
    ];

    public function article()
    {
        return $this->belongsTo(Article::class);
    }

    public function pharmacie()
    {
        return $this->belongsTo(Pharmacie::class, 'pharmacie_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
