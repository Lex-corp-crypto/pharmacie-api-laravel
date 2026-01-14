<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ligne_ventes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vente_id')->constrained('ventes')->onDelete('cascade');
            $table->foreignId('article_id')->constrained('articles')->onDelete('cascade');
            $table->integer('quantite');
            $table->decimal('prix_unitaire', 10, 2);
            $table->decimal('sous_total', 10, 2);
            $table->decimal('prix_achat_au_moment', 10, 2)->nullable(); // Pour calculer la marge
            $table->timestamps();

            // Index pour les statistiques
            $table->index('vente_id');
            $table->index('article_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ligne_ventes');
    }
};
