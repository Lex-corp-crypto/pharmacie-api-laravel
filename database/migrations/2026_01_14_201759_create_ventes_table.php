<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ventes', function (Blueprint $table) {
            $table->id();
            $table->string('numero_ticket')->unique();
            $table->foreignId('client_id')->nullable()->constrained('clients')->onDelete('set null');
            $table->foreignId('pharmacie_id')->constrained('pharmacies')->onDelete('cascade');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->decimal('montant_total', 10, 2);
            $table->decimal('montant_paye', 10, 2);
            $table->decimal('reste_a_payer', 10, 2);
            $table->enum('statut', ['payé', 'partiel', 'impayé', 'annulé'])->default('payé');
            $table->enum('type_paiement', ['cash', 'mobile_money', 'carte', 'credit'])->default('cash');
            $table->date('date_vente');
            $table->text('notes')->nullable();
            $table->timestamps();

            // Index pour les performances
            $table->index(['pharmacie_id', 'date_vente']);
            $table->index(['client_id', 'statut']);
            $table->index('numero_ticket');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ventes');
    }
};
