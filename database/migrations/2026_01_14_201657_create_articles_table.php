<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->string('code_barre')->unique();
            $table->string('nom');
            $table->text('description')->nullable();
            $table->foreignId('categorie_id')->constrained('categories')->onDelete('cascade');
            $table->foreignId('pharmacie_id')->constrained('pharmacies')->onDelete('cascade');
            $table->decimal('prix_achat', 10, 2);
            $table->decimal('prix_vente', 10, 2);
            $table->integer('quantite');
            $table->integer('seuil_alerte')->default(10);
            $table->date('date_expiration')->nullable();
            $table->string('emplacement')->nullable();
            $table->timestamps();

            // Index pour les recherches fréquentes
            $table->index(['pharmacie_id', 'categorie_id']);
            $table->index(['nom', 'code_barre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('articles');
    }
};
