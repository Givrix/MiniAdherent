<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $adminEmail = env('ADMIN_EMAIL', 'admin@exemple.org');
        $editorEmail = env('EDITOR_EMAIL');
        $editorPassword = env('EDITOR_PASSWORD');

        // Garantit qu'il n'existe que les comptes définis dans le .env.
        User::whereNotIn('email', array_filter([$adminEmail, $editorEmail]))->delete();

        User::updateOrCreate(
            ['email' => $adminEmail],
            [
                'name' => 'Gestionnaire des adhérents',
                'password' => Hash::make(env('ADMIN_PASSWORD', 'M1niAdherent!')),
                'is_admin' => true,
            ],
        );

        // Second compte optionnel : gestion des adhérents sans accès aux paramètres.
        if (filled($editorEmail) && filled($editorPassword)) {
            User::updateOrCreate(
                ['email' => $editorEmail],
                [
                    'name' => 'Gestionnaire des adhérents',
                    'password' => Hash::make($editorPassword),
                    'is_admin' => false,
                ],
            );
        }
    }
}
