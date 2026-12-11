<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Services de modification globale en Post-immatriculation.
     *
     * MORE1 — Modification Ré-immatriculation
     * MORE2 — Modification Primo
     *
     * Pas d'article `billing_articles` : ces services restent sur le mapping
     * X3 historique (un article par service, code porté par
     * `detail_type_services.code`).
     */
    private array $services = [
        ['nom' => 'Modification Ré-immatriculation', 'code' => 'MORE1'],
        ['nom' => 'Modification Primo', 'code' => 'MORE2'],
    ];

    public function up(): void
    {
        foreach ($this->services as $service) {
            DB::table('type_services')->updateOrInsert(
                [
                    'id_service' => 3,
                    'nom_type_service' => $service['nom'],
                ],
                ['montant' => '5900']
            );

            $typeId = DB::table('type_services')
                ->where('id_service', 3)
                ->where('nom_type_service', $service['nom'])
                ->value('id');

            DB::table('detail_type_services')->updateOrInsert(
                ['code' => $service['code']],
                [
                    'id_type_services' => $typeId,
                    'id_service' => 3,
                    'id_site' => 2,
                    'id_entite' => 1,
                    'element_facturation' => $service['nom'],
                    'montant' => '5900',
                    'statut' => 1,
                ]
            );
        }
    }

    public function down(): void
    {
        DB::table('detail_type_services')
            ->whereIn('code', ['MORE1', 'MORE2'])
            ->delete();

        DB::table('type_services')
            ->where('id_service', 3)
            ->whereIn('nom_type_service', [
                'Modification Ré-immatriculation',
                'Modification Primo',
            ])
            ->delete();
    }
};
