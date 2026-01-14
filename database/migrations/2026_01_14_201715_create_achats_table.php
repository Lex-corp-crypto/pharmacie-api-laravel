<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('achats', function (Blueprint $table) {
            $table->id();
            $table->string('numero_facture')->unique();
            $table->foreignId('fournisseur_id')->constrained('fournisseurs')->onDelete('cascade');
            $table->foreignId('pharmacie_id')->constrained('pharmacies')->onDelete('cascade');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->decimal('montant_total', 10, 2);
            $table->decimal('montant_paye', 10, 2);
            $table->decimal('reste_a_payer', 10, 2);
            $table->enum('statut', ['payé', 'partiel', 'impayé', 'annulé'])->default('impayé');
            $table->date('date_achat');
            $table->text('notes')->nullable();
            $table->timestamps();

            // Index pour les recherches
            $table->index(['pharmacie_id', 'date_achat']);
            $table->index(['fournisseur_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('achats');
    }
};
