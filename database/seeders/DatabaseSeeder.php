<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Pharmacie;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Création d'une pharmacie de test
        $pharmacie = Pharmacie::create([
            'nom' => 'Pharmacie Centrale',
            'adresse' => 'Rue du Commerce, Lomé',
            'telephone' => '+22890123456',
            'email' => 'admin@pharmacie.tg',
            'ville' => 'Lomé',
            'pays' => 'Togo',
            'registre_commerce' => 'RC123456',
            'is_active' => true,
        ]);

        // Création de l'utilisateur admin
        User::create([
            'nom' => 'Admin',
            'prenom' => 'System',
            'email' => 'admin@pharmacie.tg',
            'telephone' => '+22890123456',
            'role' => 'admin',
            'pharmacie_id' => $pharmacie->id,
            'password' => Hash::make('password123'),
        ]);

        // Création de catégories par défaut
        $categories = [
            ['nom' => 'Médicaments'],
            ['nom' => 'Parapharmacie'],
            ['nom' => 'Premiers soins'],
            ['nom' => 'Hygiène'],
            ['nom' => 'Matériel médical'],
        ];

        foreach ($categories as $categorie) {
            \App\Models\Categorie::create([
                'nom' => $categorie['nom'],
                'pharmacie_id' => $pharmacie->id,
            ]);
        }

        $this->command->info('Données de test créées avec succès!');
        $this->command->info('Email: admin@pharmacie.tg');
        $this->command->info('Mot de passe: password123');
    }
}
