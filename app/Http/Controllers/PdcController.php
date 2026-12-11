<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use App\Models\Dossier;
use App\Models\Entreprise;
use App\Models\Service;
use App\Models\Vehicule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use App\Models\Client;
use function Pest\Laravel\json;
use App\Http\Requests\PdcImmatriculationRules;
use App\Http\Requests\PdcImmatriculationMessages;
use App\Models\ModificationLog;
use App\Helpers\LogHelper;
use Dflydev\DotAccessData\Data;
use App\Http\Requests\SavePdcReImmatriculationRequest;
use App\Models\Correction;
use App\Models\Paiement;
use App\Models\PrimoSync;
use App\Models\Recu;
use Illuminate\Validation\ValidationException;

class PdcController extends Controller
{
    //**************** POOL DE CONTROLE *****************//

    //dashbord
    public function showPdcDashboard()
    {
        return inertia('Pdc/Dashbord',);
    }
    //verifie vin
    public function verifieVin($vin)
    {
        try {
            // Supprimer tous les espaces (y compris les espaces au milieu)
            $vin = str_replace(' ', '', $vin);
            // Ou pour supprimer tous les espaces blancs (espaces, tabulations, etc.)
            $vin = preg_replace('/\s+/', '', $vin);

            $exists = Vehicule::where('vin', $vin)->exists();

            return response()->json([
                'exists' => $exists,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function verifieChrono($vin)
    {
        // Supprimer tous les espaces (y compris les espaces au milieu)
        $vin = str_replace(' ', '', $vin);
        // Ou pour supprimer tous les espaces blancs (espaces, tabulations, etc.)
        $vin = preg_replace('/\s+/', '', $vin);
        try {
            // $exists = Vehicule::where('vin', $vin)->exists();
            $exists = Dossier::where('num_chrono', $vin)->exists();

            return response()->json([
                'exists' => $exists,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => $e->getMessage(),
            ], 500);
        }
    }
    // -------------------OPSP-------------------//
    private function getOrCreateId($table, $column, $value, $extra = [])
    {
        if (!$value) {
            return null;
        }

        $query = DB::table($table)->where($column, $value);

        foreach ($extra as $k => $v) {
            $query->where($k, $v);
        }

        $record = $query->first();

        if ($record) {
            return $record->id;
        }

        return DB::table($table)->insertGetId(array_merge([
            $column => $value
        ], $extra));
    }
    //----------immatriculation------------//



    //------Gestion FDS------------//
    public function SaveFdsOps(Request $request)
    {

        $rules = [
            'DateNaissance' => 'required|string',
            'adresse' => 'required|string',
            'carrosserie' => 'required|string',
            'vin' => 'required|string',
            'couleurVehicule' => 'required|string',
            'email' => 'nullable|email',
            'firstname' => 'required|string',
            'genre' => 'required|string',
            'lastname' => 'required|string',
            'marqueVehicule' => 'required|string',
            'modelVehicule' => 'required|string',
            // 'nombreEssieux' => 'required|integer',
            'phone' => 'required|string',
            // 'placesAssises' => 'required|integer',
            // 'ptac' => 'required|integer',
            // 'pu' => 'required|integer',
            // 'puissance' => 'required|string',
            // 'pv' => 'required|string',
            'sourcesEnergie' => 'required|string',
            // 'typeTechnique' => 'required|string',
            'villeNaissance' => 'required|string',
            'anneeProduction' => 'required|string',
            'dateCirculation' => 'required|string',
            // 'cylindree' => 'required|string',
        ];
        $messages = [
            'DateNaissance.required' => 'La date de naissance est obligatoire.',
            'adresse.required' => 'L\'adresse est obligatoire.',
            'carrosserie.required' => 'La carrosserie est obligatoire.',
            'vin.required' => 'Le numéro VIN est obligatoire.',
            'couleurVehicule.required' => 'La couleur du véhicule est obligatoire.',
            'email.email' => 'L\'adresse email doit être valide.',
            'firstname.required' => 'Le Nom est obligatoire.',
            'genre.required' => 'Le genre de véhicule est obligatoire.',
            'lastname.required' => 'Le Prénom est obligatoire.',
            'marqueVehicule.required' => 'La marque du véhicule est obligatoire.',
            'modelVehicule.required' => 'Le modèle du véhicule est obligatoire.',
            'nombreEssieux.required' => 'Le nombre d\'essieux est obligatoire.',
            'nombreEssieux.integer' => 'Le nombre d\'essieux doit être un nombre entier.',
            'phone.required' => 'Le numéro de téléphone est obligatoire.',
            // 'placesAssises.required' => 'Le nombre de places assises est obligatoire.',
            // 'placesAssises.integer' => 'Le nombre de places assises doit être un nombre entier.',
            // 'ptac.required' => 'Le PTAC est obligatoire.',
            // 'ptac.integer' => 'Le PTAC doit être un nombre entier.',
            // 'pu.required' => 'Le poids utile est obligatoire.',
            // 'pu.integer' => 'Le poids utile doit être un nombre entier.',
            // 'puissance.required' => 'La puissance est obligatoire.',
            // 'pv.required' => 'Le poids à vide est obligatoire.',
            'sourcesEnergie.required' => 'La source d\'énergie est obligatoire.',
            // 'typeTechnique.required' => 'Le type technique est obligatoire.',
            'villeNaissance.required' => 'La ville de naissance est obligatoire.',
            'anneeProduction.required' => 'L\'année de production est obligatoire.',
            'dateCirculation.required' => 'La date de mise en circulation est obligatoire.',
            // 'cylindree.required' => 'La cylindrée est obligatoire.',
        ];

        $validated = $request->validate($rules, $messages);

        /*
        |--------------------------------------------------------------------------
        | Vérification VIN déjà en cours
        |--------------------------------------------------------------------------
        */

        $existingDossier = Dossier::where('id_service', 1)
            ->whereHas('r_dossier_vehicule', function ($query) use ($validated) {
                $query->where('vin', $validated['vin']);
            })
            ->whereIn('statut', [1, 4])
            ->first();

        if ($existingDossier) {
            return response()->json([
                'success' => false,
                'message' => 'Une immatriculation est déjà en cours pour ce véhicule.'
            ], 409);
        }

        try {

            DB::beginTransaction();

            /*
            |--------------------------------------------------------------------------
            | Références (find or create)
            |--------------------------------------------------------------------------
            */

            $marque_id = $this->getOrCreateId('marque', 'nom', $request->marqueVehicule);

            $model_id = $this->getOrCreateId(
                'model',
                'nom',
                $request->modelVehicule,
                ['marque_id' => $marque_id]
            );

            // $genre_id = $this->getOrCreateId('genre', 'nom', $request->genre);

            // $energie_id = $this->getOrCreateId('sources_energie', 'nom', $request->sourcesEnergie);

            // $carrosserie_id = $this->getOrCreateId('carrosserie', 'nom', $request->carrosserie);

            // $typeTechnique_id = $this->getOrCreateId('type_technique', 'nom', $request->typeTechnique);

            /*
            |--------------------------------------------------------------------------
            | Nombre de plaques
            |--------------------------------------------------------------------------
            */

            $nbPlaque = DB::table('genre')
                ->where('nom', $request->genre)
                ->value('nb_plaque');

            /*
            |--------------------------------------------------------------------------
            | Création client
            |--------------------------------------------------------------------------
            */

            $client = Client::create([
                'nom' => $request->firstname,
                'prenom' => $request->lastname,
                'date_naissance' => $request->DateNaissance,
                'ville_naissance' => $request->villeNaissance,
                'adresse' => $request->adresse,
                'telephone' => $request->phone,
                'email' => $request->email,
                'password' => generateStrongPassword(8),
                'statut' => 1,
                'validite' => Carbon::now()->addMonths(3),
            ]);

            /*
            |--------------------------------------------------------------------------
            | Création véhicule
            |--------------------------------------------------------------------------
            */

            $vehicule = new Vehicule();

            $vehicule->annee_production = $request->anneeProduction;
            $vehicule->vin = $request->vin;
            $vehicule->marque = $request->marqueVehicule;
            $vehicule->modele = $request->modelVehicule;
            $vehicule->couleur = $request->couleurVehicule;
            $vehicule->source_energie = $request->sourcesEnergie;
            $vehicule->genre_vehicule = $request->genre;
            $vehicule->poids_total_charge = $request->ptac ?? 0;
            $vehicule->poids_utile = $request->pu ?? 0;
            $vehicule->poids_vide = $request->pv ?? 0;
            $vehicule->nb_plaque = $nbPlaque ?? 0;
            $vehicule->puissance_administrative = $request->puissance;
            $vehicule->places_assises = intval($request->placesAssises);
            $vehicule->nombre_essieux = intval($request->nombreEssieux);
            $vehicule->date_mise_circulation = $request->dateCirculation;
            // $vehicule->id_site = getIdSite();
            $vehicule->cylindree = $request->cylindree;
            $vehicule->carrosserie = $request->carrosserie;
            $vehicule->type_technique = $request->typeTechnique;
            $vehicule->usage_vehicule = 'Prive';
            $vehicule->physique_morale = 'Physique';
            $vehicule->model_id = $model_id;
            $vehicule->marque_id = $marque_id;
            // $vehicule->gage = $request->gage ? 1 : 0;
            $vehicule->id_client = $client->id;

            $vehicule->save();

            /*
            |--------------------------------------------------------------------------
            | Création dossier OPS
            |--------------------------------------------------------------------------
            */

            $dossier = new Dossier();

            $dossier->id_vehicule = $vehicule->id;
            $dossier->id_client = $client->id;
            $dossier->id_user = null;
            $dossier->id_site = 0; //délier le site du dossier
            $dossier->id_service = 1;
            $dossier->id_type_service = 1;
            $dossier->num_chrono = $request->num_chrono ?? generateChronoNumber('OPSP');

            // Opération Spéciale : OPS01 = Moto, OPS02 = Auto.
            $opsCode = $this->genreCategory($request->genre) === 'moto' ? 'OPS01' : 'OPS02';
            $opsId = $this->getBillingServiceId($opsCode);
            $dossier->detail = json_encode([$opsId ?: 45]);
            $dossier->type = 'FDS';
            $dossier->statut = 1;
            $dossier->date_creation = now();

            $dossier->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'OPS créé avec succès',
                'data' => $dossier
            ], 201);
        } catch (\Exception $e) {

            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la création',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /***********************************************
     * Début gestion relica et espèce primo
     ************************************************/

    public function SaveRelicaPrimo(Request $request)
    {
        // Support des envois par lots : {"dossiers": [ {...}, {...} ]}
        if (is_array($request->input('dossiers'))) {
            return $this->saveRelicaPrimoBulk($request);
        }

        $rules = [
            'NUMCHRONOCIL' => 'required|string',
            'NUMEROCHASISIS' => 'required|string',
            'IDENTITE_CLIENT' => 'required|string',
            'GENRE' => 'required|string',
            'DATEOUVERTUREDOSSIER' => 'required|string',

            // Optional fields (if they exist in SaveFdsOps but are optional here)
            'DateNaissance' => 'nullable|string',
            'adresse' => 'nullable|string',
            'carrosserie' => 'nullable|string',
            'couleurVehicule' => 'nullable|string',
            'email' => 'nullable|email',
            'marqueVehicule' => 'nullable|string',
            'modelVehicule' => 'nullable|string',
            'phone' => 'nullable|string',
            'sourcesEnergie' => 'nullable|string',
            'villeNaissance' => 'nullable|string',
            'anneeProduction' => 'nullable|string',
            'dateCirculation' => 'nullable|string',
            'ptac' => 'nullable|integer',
            'pu' => 'nullable|integer',
            'pv' => 'nullable|integer',
            'puissance' => 'nullable|string',
            'placesAssises' => 'nullable|integer',
            'nombreEssieux' => 'nullable|integer',
            'cylindree' => 'nullable|string',
            'typeTechnique' => 'nullable|string',
        ];

        $messages = [
            'NUMCHRONOCIL.required' => 'Le numéro chrono (NUMCHRONOCIL) est obligatoire.',
            'NUMEROCHASISIS.required' => 'Le numéro de châssis (NUMEROCHASISIS) est obligatoire.',
            'IDENTITE_CLIENT.required' => 'L’identité du client (IDENTITE_CLIENT) est obligatoire.',
            'GENRE.required' => 'Le genre (GENRE) est obligatoire.',
            'DATEOUVERTUREDOSSIER.required' => 'La date d’ouverture (DATEOUVERTUREDOSSIER) est obligatoire.',
        ];

        $validated = $request->validate($rules, $messages);

        /*
        |--------------------------------------------------------------------------
        | Contrôle des doublons
        |--------------------------------------------------------------------------
        | Un même NUMCHRONOCIL ne doit être importé qu'une seule fois en
        | RELICA-PRIMO. On ignore l'appel si le dossier existe déjà afin de
        | ne pas recréer un client, un véhicule et un dossier en double.
        */
        $dossierExistant = Dossier::where('num_chrono', $request->NUMCHRONOCIL)
            ->where('type', 'RELICA-PRIMO')
            ->first();

        if ($dossierExistant) {
            return response()->json([
                'success' => true,
                'duplicate' => true,
                'message' => 'Dossier RELICA-PRIMO déjà existant, import ignoré.',
                'data' => $dossierExistant,
            ], 200);
        }

        try {
            DB::beginTransaction();

            /*
            |--------------------------------------------------------------------------
            | Références (find or create) - met 0 pour ce qui n'est pas disponible
            |--------------------------------------------------------------------------
            */
            $marqueVehicule = $request->input('marqueVehicule', $request->GENRE);
            $modelVehicule = $request->input('modelVehicule', '0');

            $marque_id = $this->getOrCreateId('marque', 'nom', $marqueVehicule);

            $model_id = $this->getOrCreateId(
                'model',
                'nom',
                $modelVehicule,
                ['marque_id' => $marque_id]
            );

            /*
            |--------------------------------------------------------------------------
            | Nombre de plaques
            |--------------------------------------------------------------------------
            */
            $nbPlaque = DB::table('genre')
                ->where('nom', $request->GENRE)
                ->value('nb_plaque') ?? 0;

            /*
            |--------------------------------------------------------------------------
            | Split IDENTITE_CLIENT
            |--------------------------------------------------------------------------
            */
            $identite = trim($request->IDENTITE_CLIENT);
            $parts = explode(' ', $identite, 2);
            $firstname = $parts[0] ?? '0';
            $lastname = isset($parts[1]) && trim($parts[1]) !== '' ? trim($parts[1]) : '0';

            /*
            |--------------------------------------------------------------------------
            | Création client
            |--------------------------------------------------------------------------
            */
            $client = Client::create([
                'nom' => $firstname,
                'prenom' => $lastname,
                'date_naissance' => $request->input('DateNaissance', '0'),
                'ville_naissance' => $request->input('villeNaissance', '0'),
                'adresse' => $request->input('adresse', '0'),
                'telephone' => $request->input('phone', '0'),
                'email' => $request->input('email', null),
                'password' => generateStrongPassword(8),
                'statut' => 1,
                'validite' => Carbon::now()->addMonths(3),
            ]);

            /*
            |--------------------------------------------------------------------------
            | Création / Récupération véhicule
            |--------------------------------------------------------------------------
            */
            $vehicule = Vehicule::where('vin', $request->NUMEROCHASISIS)->first();
            if (!$vehicule) {
                $vehicule = new Vehicule();
                $vehicule->vin = $request->NUMEROCHASISIS;
            }

            $vehicule->annee_production = $request->input('anneeProduction', '0');
            $vehicule->marque = $marqueVehicule;
            $vehicule->modele = $modelVehicule;
            $vehicule->couleur = $request->input('couleurVehicule', '0');
            $vehicule->source_energie = $request->input('sourcesEnergie', '0');
            $vehicule->genre_vehicule = $request->GENRE;
            $vehicule->poids_total_charge = $request->input('ptac', 0);
            $vehicule->poids_utile = $request->input('pu', 0);
            $vehicule->poids_vide = $request->input('pv', 0);
            $vehicule->nb_plaque = $nbPlaque;
            $vehicule->puissance_administrative = $request->input('puissance', '0');
            $vehicule->places_assises = intval($request->input('placesAssises', 0));
            $vehicule->nombre_essieux = intval($request->input('nombreEssieux', 0));
            $vehicule->date_mise_circulation = $request->input('dateCirculation', '0');
            $vehicule->cylindree = $request->input('cylindree', '0');
            $vehicule->carrosserie = $request->input('carrosserie', '0');
            $vehicule->type_technique = $request->input('typeTechnique', '0');
            $vehicule->usage_vehicule = 'Prive';
            $vehicule->physique_morale = 'Physique';
            $vehicule->model_id = $model_id;
            $vehicule->marque_id = $marque_id;
            $vehicule->id_client = $client->id;

            $vehicule->save();

            /*
            |--------------------------------------------------------------------------
            | Création dossier RELICA-PRIMO
            |--------------------------------------------------------------------------
            */
            $date_ouverture = $request->DATEOUVERTUREDOSSIER;
            try {
                $date_ouverture_parsed = Carbon::createFromFormat('Ymd', $date_ouverture)->startOfDay()->format('Y-m-d H:i:s');
            } catch (\Exception $e) {
                try {
                    $date_ouverture_parsed = Carbon::parse($date_ouverture)->format('Y-m-d H:i:s');
                } catch (\Exception $ex) {
                    $date_ouverture_parsed = now()->format('Y-m-d H:i:s');
                }
            }

            $dossier = new Dossier();

            $dossier->id_vehicule = $vehicule->id;
            $dossier->id_client = $client->id;
            $dossier->id_user = null;

            $num_chrono = $request->NUMCHRONOCIL;
            $id_site = 0;
            if (strpos($num_chrono, 'ABJ') === 0) {
                $id_site = 12;
            } elseif (strpos($num_chrono, 'BKE') === 0) {
                $id_site = 10;
            } elseif (strpos($num_chrono, 'KGO') === 0) {
                $id_site = 11;
            } else {
                $id_site = $request->input('id_site', 0);
            }

            $dossier->id_site = $id_site;
            $dossier->id_service = 5; // ID du service RELICA-PRIMO
            $dossier->id_type_service = 18; // ID du type de service RELICA-PRIMO
            $dossier->num_chrono = $num_chrono;
            $dossier->detail = json_encode(["46"]);
            $dossier->type = 'RELICA-PRIMO';
            $dossier->statut = 1;
            $dossier->date_creation = $date_ouverture_parsed;

            $dossier->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'RELICA-PRIMO créé avec succès',
                'data' => $dossier
            ], 201);
        } catch (\Illuminate\Database\QueryException $e) {
            DB::rollBack();

            // Violation de l'index unique dedup_key (appels concurrents)
            if ($e->getCode() === '23000' || ($e->errorInfo[1] ?? null) === 1062) {
                $dossierExistant = Dossier::where('num_chrono', $request->NUMCHRONOCIL)
                    ->where('type', 'RELICA-PRIMO')
                    ->first();

                return response()->json([
                    'success' => true,
                    'duplicate' => true,
                    'message' => 'Dossier RELICA-PRIMO déjà existant, import ignoré.',
                    'data' => $dossierExistant,
                ], 200);
            }

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la création',
                'error' => $e->getMessage()
            ], 500);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la création',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Traite un lot de dossiers RELICA-PRIMO en un seul appel HTTP.
     * Chaque dossier garde sa propre transaction et son contrôle de doublon.
     */
    private function saveRelicaPrimoBulk(Request $request)
    {
        // Un lot de 500 peut dépasser le temps d'exécution PHP par défaut.
        set_time_limit(0);
        ignore_user_abort(true);

        $items = $request->input('dossiers', []);

        $created = 0;
        $skipped = 0;
        $errors = [];

        foreach ($items as $index => $item) {
            $numChrono = is_array($item) && isset($item['NUMCHRONOCIL'])
                ? $item['NUMCHRONOCIL']
                : 'INDEX_' . $index;

            if (!is_array($item)) {
                $errors[] = [
                    'num_chrono' => $numChrono,
                    'message' => 'Élément invalide (objet attendu).',
                ];
                continue;
            }

            try {
                $subRequest = Request::create('/api/relica/primo', 'POST', $item);
                $response = $this->SaveRelicaPrimo($subRequest);
                $body = $response->getData(true);

                if (!empty($body['duplicate'])) {
                    $skipped++;
                } elseif ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
                    $created++;
                } else {
                    $errors[] = [
                        'num_chrono' => $numChrono,
                        'message' => $body['message'] ?? ($body['error'] ?? 'Erreur inconnue'),
                    ];
                }
            } catch (ValidationException $e) {
                $errors[] = [
                    'num_chrono' => $numChrono,
                    'message' => implode(' ', $e->validator->errors()->all()),
                ];
            } catch (\Throwable $e) {
                $errors[] = [
                    'num_chrono' => $numChrono,
                    'message' => $e->getMessage(),
                ];
            }
        }

        return response()->json([
            'success' => count($errors) === 0,
            'created' => $created,
            'skipped' => $skipped,
            'error_count' => count($errors),
            'errors' => array_slice($errors, 0, 100),
        ], 200);
    }

    /**
     * Enregistre un dossier PRIMO-ESPECE (similaire à RELICA-PRIMO mais facture la totalité)
     */
    public function SavePrimoEspece(Request $request)
    {
        $rules = [
            'NUMCHRONOCIL' => 'required|string',
            'NUMEROCHASISIS' => 'required|string',
            'IDENTITE_CLIENT' => 'required|string',
            'GENRE' => 'required|string',
            'DATEOUVERTUREDOSSIER' => 'required|string',
            'MONTANT_TOTAL' => 'required|numeric|min:0', // Ajout du montant total

            // Optional fields
            'DateNaissance' => 'nullable|string',
            'adresse' => 'nullable|string',
            'carrosserie' => 'nullable|string',
            'couleurVehicule' => 'nullable|string',
            'email' => 'nullable|email',
            'marqueVehicule' => 'nullable|string',
            'modelVehicule' => 'nullable|string',
            'phone' => 'nullable|string',
            'sourcesEnergie' => 'nullable|string',
            'villeNaissance' => 'nullable|string',
            'anneeProduction' => 'nullable|string',
            'dateCirculation' => 'nullable|string',
            'ptac' => 'nullable|integer',
            'pu' => 'nullable|integer',
            'pv' => 'nullable|integer',
            'puissance' => 'nullable|string',
            'placesAssises' => 'nullable|integer',
            'nombreEssieux' => 'nullable|integer',
            'cylindree' => 'nullable|string',
            'typeTechnique' => 'nullable|string',
        ];

        $messages = [
            'NUMCHRONOCIL.required' => 'Le numéro chrono (NUMCHRONOCIL) est obligatoire.',
            'NUMEROCHASISIS.required' => 'Le numéro de châssis (NUMEROCHASISIS) est obligatoire.',
            'IDENTITE_CLIENT.required' => 'L’identité du client (IDENTITE_CLIENT) est obligatoire.',
            'GENRE.required' => 'Le genre (GENRE) est obligatoire.',
            'DATEOUVERTUREDOSSIER.required' => 'La date d’ouverture (DATEOUVERTUREDOSSIER) est obligatoire.',
            'MONTANT_TOTAL.required' => 'Le montant total est obligatoire pour PRIMO-ESPECE.',
            'MONTANT_TOTAL.numeric' => 'Le montant total doit être un nombre.',
            'MONTANT_TOTAL.min' => 'Le montant total doit être supérieur ou égal à 0.',
        ];

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), $rules, $messages);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation échouée',
                'error' => $validator->errors()->first()
            ], 422);
        }
        $validated = $validator->validated();

        try {
            DB::beginTransaction();

            // Même logique que SaveRelicaPrimo pour la création du client et du véhicule
            $marqueVehicule = $request->input('marqueVehicule', $request->GENRE);
            $modelVehicule = $request->input('modelVehicule', '0');

            $marque_id = $this->getOrCreateId('marque', 'nom', $marqueVehicule);
            $model_id = $this->getOrCreateId('model', 'nom', $modelVehicule, ['marque_id' => $marque_id]);

            $nbPlaque = DB::table('genre')
                ->where('nom', $request->GENRE)
                ->value('nb_plaque') ?? 0;

            // Split IDENTITE_CLIENT
            $identite = trim($request->IDENTITE_CLIENT);
            $parts = explode(' ', $identite, 2);
            $firstname = $parts[0] ?? '0';
            $lastname = isset($parts[1]) && trim($parts[1]) !== '' ? trim($parts[1]) : '0';

            // Création client
            $client = Client::create([
                'nom' => $firstname,
                'prenom' => $lastname,
                'date_naissance' => $request->input('DateNaissance', '0'),
                'ville_naissance' => $request->input('villeNaissance', '0'),
                'adresse' => $request->input('adresse', '0'),
                'telephone' => $request->input('phone', '0'),
                'email' => $request->input('email', null),
                'password' => generateStrongPassword(8),
                'statut' => 1,
                'validite' => Carbon::now()->addMonths(3),
            ]);

            // Création/Récupération véhicule
            $vehicule = Vehicule::where('vin', $request->NUMEROCHASISIS)->first();
            if (!$vehicule) {
                $vehicule = new Vehicule();
                $vehicule->vin = $request->NUMEROCHASISIS;
            }

            $vehicule->annee_production = $request->input('anneeProduction', '0');
            $vehicule->marque = $marqueVehicule;
            $vehicule->modele = $modelVehicule;
            $vehicule->couleur = $request->input('couleurVehicule', '0');
            $vehicule->source_energie = $request->input('sourcesEnergie', '0');
            $vehicule->genre_vehicule = $request->GENRE;
            $vehicule->poids_total_charge = $request->input('ptac', 0);
            $vehicule->poids_utile = $request->input('pu', 0);
            $vehicule->poids_vide = $request->input('pv', 0);
            $vehicule->nb_plaque = $nbPlaque;
            $vehicule->puissance_administrative = $request->input('puissance', '0');
            $vehicule->places_assises = intval($request->input('placesAssises', 0));
            $vehicule->nombre_essieux = intval($request->input('nombreEssieux', 0));
            $vehicule->date_mise_circulation = $request->input('dateCirculation', '0');
            $vehicule->cylindree = $request->input('cylindree', '0');
            $vehicule->carrosserie = $request->input('carrosserie', '0');
            $vehicule->type_technique = $request->input('typeTechnique', '0');
            $vehicule->usage_vehicule = 'Prive';
            $vehicule->physique_morale = 'Physique';
            $vehicule->model_id = $model_id;
            $vehicule->marque_id = $marque_id;
            $vehicule->id_client = $client->id;
            $vehicule->save();

            // Création dossier PRIMO-ESPECE
            $date_ouverture = $request->DATEOUVERTUREDOSSIER;
            try {
                $date_ouverture_parsed = Carbon::createFromFormat('Ymd', $date_ouverture)->startOfDay()->format('Y-m-d H:i:s');
            } catch (\Exception $e) {
                try {
                    $date_ouverture_parsed = Carbon::parse($date_ouverture)->format('Y-m-d H:i:s');
                } catch (\Exception $ex) {
                    $date_ouverture_parsed = now()->format('Y-m-d H:i:s');
                }
            }

            $dossier = new Dossier();
            $dossier->id_vehicule = $vehicule->id;
            $dossier->id_client = $client->id;
            $dossier->id_user = null;

            $num_chrono = $request->NUMCHRONOCIL;
            $id_site = 0;
            if (strpos($num_chrono, 'ABJ') === 0) {
                $id_site = 12;
            } elseif (strpos($num_chrono, 'BKE') === 0) {
                $id_site = 10;
            } elseif (strpos($num_chrono, 'KGO') === 0) {
                $id_site = 11;
            } else {
                $id_site = $request->input('id_site', 0);
            }

            $dossier->id_site = $id_site;
            $dossier->id_service = 6; // ID du service PRIMO-ESPECE
            $dossier->id_type_service = 19; // ID du type de service PRIMO-ESPECE
            $dossier->num_chrono = $num_chrono;

            // PRIMO-ESPECE : le service facturé dépend du genre.
            // PRIM1 = Auto, PRIM2 = Moto, PRIM3 = Semi-remorque.
            $primCode = match ($this->genreCategory($request->GENRE)) {
                'remorque' => 'PRIM3',
                'moto' => 'PRIM2',
                default => 'PRIM1',
            };
            $primId = $this->getBillingServiceId($primCode);

            $dossier->detail = json_encode([$primId ?: 47]); // ID du service pour PRIMO-ESPECE
            $dossier->type = 'PRIMO-ESPECE';
            $dossier->statut = 1;
            $dossier->date_creation = $date_ouverture_parsed;
            $dossier->save();

            // // Enregistrement du paiement pour la totalité du montant
            // DB::table('paiements')->insert([
            //     'id_dossier' => $dossier->id,
            //     'montant' => $request->MONTANT_TOTAL,
            //     'mode_paiement' => 'ESPECES',
            //     'id_service' => 6, // ID du service PRIMO-ESPECE
            //     'id_vehicule' => $vehicule->id,
            //     'user_id' => 1, // ID de l'utilisateur système
            //     'description' => json_encode([
            //         'flux' => 'PRIMO-ESPECE',
            //         'montant_total' => $request->MONTANT_TOTAL
            //     ]),
            //     'reference' => 'PRIMO-ESP-' . strtoupper(uniqid()),
            //     'id_site' => $id_site,
            //     'created_at' => now(),
            //     'updated_at' => now(),
            // ]);

            // Mise à jour du statut de paiement du dossier
            $dossier->statut_paiement = 1; // Statut payé
            // $dossier->paiement_validated_by = 1; // ID de l'utilisateur système
            // $dossier->date_paiement = now();
            $dossier->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'PRIMO-ESPECE créé avec succès',
                'data' => $dossier
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la création du dossier PRIMO-ESPECE',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    // fonction pour importer les données de primo (caisse et relica)
    public function ImportPrimoRelicaCaisse(Request $request)
    {
        $rules = [
            'NUMCHRONOCIL' => 'required|string',
            'NUMEROCHASISIS' => 'required|string',
            'IDENTITE_CLIENT' => 'required|string',
            'GENRE' => 'required|string',
            'DATEOUVERTUREDOSSIER' => 'required|string',
            'flag_column' => 'required|integer|in:1,2',

            // Optional fields
            'DateNaissance' => 'nullable|string',
            'adresse' => 'nullable|string',
            'carrosserie' => 'nullable|string',
            'couleurVehicule' => 'nullable|string',
            'email' => 'nullable|email',
            'marqueVehicule' => 'nullable|string',
            'modelVehicule' => 'nullable|string',
            'phone' => 'nullable|string',
            'sourcesEnergie' => 'nullable|string',
            'villeNaissance' => 'nullable|string',
            'anneeProduction' => 'nullable|string',
            'dateCirculation' => 'nullable|string',
            'ptac' => 'nullable|integer',
            'pu' => 'nullable|integer',
            'pv' => 'nullable|integer',
            'puissance' => 'nullable|string',
            'placesAssises' => 'nullable|integer',
            'nombreEssieux' => 'nullable|integer',
            'cylindree' => 'nullable|string',
            'typeTechnique' => 'nullable|string',
        ];

        $messages = [
            'NUMCHRONOCIL.required' => 'Le numéro chrono (NUMCHRONOCIL) est obligatoire.',
            'NUMEROCHASISIS.required' => 'Le numéro de châssis (NUMEROCHASISIS) est obligatoire.',
            'IDENTITE_CLIENT.required' => "L'identité du client (IDENTITE_CLIENT) est obligatoire.",
            'GENRE.required' => 'Le genre (GENRE) est obligatoire.',
            'DATEOUVERTUREDOSSIER.required' => "La date d'ouverture (DATEOUVERTUREDOSSIER) est obligatoire.",
            'flag_column.required' => 'Le flag_column est obligatoire.',
            'flag_column.in' => 'Le flag_column doit être 1 (PRIMO-ESPECE) ou 2 (RELICA-PRIMO).',
        ];

        $validated = $request->validate($rules, $messages);

        try {
            DB::beginTransaction();

            /*
            |--------------------------------------------------------------------------
            | Références (find or create)
            |--------------------------------------------------------------------------
            */
            $marqueVehicule = $request->input('marqueVehicule', $request->GENRE);
            $modelVehicule = $request->input('modelVehicule', '0');

            $marque_id = $this->getOrCreateId('marque', 'nom', $marqueVehicule);

            $model_id = $this->getOrCreateId(
                'model',
                'nom',
                $modelVehicule,
                ['marque_id' => $marque_id]
            );

            /*
            |--------------------------------------------------------------------------
            | Nombre de plaques
            |--------------------------------------------------------------------------
            */
            $nbPlaque = DB::table('genre')
                ->where('nom', $request->GENRE)
                ->value('nb_plaque') ?? 0;

            /*
            |--------------------------------------------------------------------------
            | Split IDENTITE_CLIENT
            |--------------------------------------------------------------------------
            */
            $identite = trim($request->IDENTITE_CLIENT);
            $parts = explode(' ', $identite, 2);
            $firstname = $parts[0] ?? '0';
            $lastname = isset($parts[1]) && trim($parts[1]) !== '' ? trim($parts[1]) : '0';

            /*
            |--------------------------------------------------------------------------
            | Création client
            |--------------------------------------------------------------------------
            */
            $client = Client::create([
                'nom' => $firstname,
                'prenom' => $lastname,
                'date_naissance' => $request->input('DateNaissance', '0'),
                'ville_naissance' => $request->input('villeNaissance', '0'),
                'adresse' => $request->input('adresse', '0'),
                'telephone' => $request->input('phone', '0'),
                'email' => $request->input('email', null),
                'password' => generateStrongPassword(8),
                'statut' => 1,
                'validite' => Carbon::now()->addMonths(3),
            ]);

            /*
            |--------------------------------------------------------------------------
            | Création / Récupération véhicule
            |--------------------------------------------------------------------------
            */
            $vehicule = Vehicule::where('vin', $request->NUMEROCHASISIS)->first();
            if (!$vehicule) {
                $vehicule = new Vehicule();
                $vehicule->vin = $request->NUMEROCHASISIS;
            }

            $vehicule->annee_production = $request->input('anneeProduction', '0');
            $vehicule->marque = $marqueVehicule;
            $vehicule->modele = $modelVehicule;
            $vehicule->couleur = $request->input('couleurVehicule', '0');
            $vehicule->source_energie = $request->input('sourcesEnergie', '0');
            $vehicule->genre_vehicule = $request->GENRE;
            $vehicule->poids_total_charge = $request->input('ptac', 0);
            $vehicule->poids_utile = $request->input('pu', 0);
            $vehicule->poids_vide = $request->input('pv', 0);
            $vehicule->nb_plaque = $nbPlaque;
            $vehicule->puissance_administrative = $request->input('puissance', '0');
            $vehicule->places_assises = intval($request->input('placesAssises', 0));
            $vehicule->nombre_essieux = intval($request->input('nombreEssieux', 0));
            $vehicule->date_mise_circulation = $request->input('dateCirculation', '0');
            $vehicule->cylindree = $request->input('cylindree', '0');
            $vehicule->carrosserie = $request->input('carrosserie', '0');
            $vehicule->type_technique = $request->input('typeTechnique', '0');
            $vehicule->usage_vehicule = 'Prive';
            $vehicule->physique_morale = 'Physique';
            $vehicule->model_id = $model_id;
            $vehicule->marque_id = $marque_id;
            $vehicule->id_client = $client->id;

            $vehicule->save();

            /*
            |--------------------------------------------------------------------------
            | Création dossier selon flag_column
            |--------------------------------------------------------------------------
            */
            $date_ouverture = $request->DATEOUVERTUREDOSSIER;
            try {
                $date_ouverture_parsed = Carbon::createFromFormat('Ymd', $date_ouverture)->startOfDay()->format('Y-m-d H:i:s');
            } catch (\Exception $e) {
                try {
                    $date_ouverture_parsed = Carbon::parse($date_ouverture)->format('Y-m-d H:i:s');
                } catch (\Exception $ex) {
                    $date_ouverture_parsed = now()->format('Y-m-d H:i:s');
                }
            }

            $dossier = new Dossier();

            $dossier->id_vehicule = $vehicule->id;
            $dossier->id_client = $client->id;
            $dossier->id_user = null;

            $num_chrono = $request->NUMCHRONOCIL;
            $id_site = 0;
            if (strpos($num_chrono, 'ABJ') === 0) {
                $id_site = 12;
            } elseif (strpos($num_chrono, 'BKE') === 0) {
                $id_site = 10;
            } elseif (strpos($num_chrono, 'KGO') === 0) {
                $id_site = 11;
            } else {
                $id_site = $request->input('id_site', 0);
            }

            $dossier->id_site = $id_site;
            $dossier->num_chrono = $num_chrono;
            $dossier->statut = 1;
            $dossier->date_creation = $date_ouverture_parsed;

            // Détermination du type de dossier selon flag_column
            $flag_column = $request->flag_column;

            if ($flag_column === 1) {
                // PRIMO-ESPECE
                $dossier->id_service = 6;
                $dossier->id_type_service = 19;

                $primCode = match ($this->genreCategory($request->GENRE)) {
                    'remorque' => 'PRIM3',
                    'moto' => 'PRIM2',
                    default => 'PRIM1',
                };
                $primId = $this->getBillingServiceId($primCode);

                $dossier->detail = json_encode([$primId ?: 47]);
                $dossier->type = 'PRIMO-ESPECE';
            } else {
                // RELICA-PRIMO (flag_column === 2)
                $dossier->id_service = 5;
                $dossier->id_type_service = 18;
                $dossier->detail = json_encode(["46"]);
                $dossier->type = 'RELICA-PRIMO';
            }

            $dossier->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => $dossier->type . ' créé avec succès',
                'data' => $dossier
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la création',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Date de début utilisée lorsqu'aucune actualisation n'a encore été enregistrée.
     */
    private const DEFAULT_PRIMO_SYNC_START_DATE = '20261112';

    /**
     * Retourne la date (et l'heure) de la dernière actualisation PRIMO-ESPECE.
     *
     * La date est renvoyée au format attendu par l'API externe (YYYYMMDD).
     * Si aucune actualisation n'a encore été enregistrée, la date de début
     * par défaut est retournée pour ne pas casser le premier appel.
     */
    public function getLastPrimoSync()
    {
        $lastSync = PrimoSync::query()->latest('last_sync_at')->first();
        $lastSyncAt = $lastSync?->last_sync_at;

        return response()->json([
            'success' => true,
            'last_sync_at' => $lastSyncAt?->toIso8601String(),
            'last_sync_date' => $lastSyncAt
                ? $lastSyncAt->format('Ymd')
                : self::DEFAULT_PRIMO_SYNC_START_DATE,
            'current_date' => now()->format('Ymd'),
        ]);
    }

    /**
     * Synchronisation des données depuis l'API externe pour éviter l'erreur CORS côté frontend
     */
    public function syncPrimoEspeceExternal(Request $request)
    {
        $url = $request->input('url');

        if (!$url) {
            return response()->json(['success' => false, 'message' => 'L\'URL est requise'], 400);
        }

        try {
            $response = \Illuminate\Support\Facades\Http::withoutVerifying()
                ->withToken('15695|V8NC9yi9j2LNHBtJYeUoneyc46yzSOKQ5INvNA6P4283c046')
                // ->withToken('6|HSOQ0iwxUfe5Exa8DNHOyH7XXqBLUZ6pOcRihgjze262c856')
                ->get($url);

            if (!$response->successful()) {
                return response()->json(['success' => false, 'message' => 'Erreur lors de la récupération des données externes'], 400);
            }

            $data = $response->json();

            if (!is_array($data)) {
                return response()->json(['success' => false, 'message' => 'Format de réponse invalide de l\'API externe'], 400);
            }

            $results = [];

            foreach ($data as $item) {
                $chrono = $item['NUMCHRONOCIL'] ?? null;

                // Vérifier si le dossier existe déjà pour éviter les doublons
                $alreadyExists = DB::table('dossiers')->where('num_chrono', $chrono)->exists();
                if ($alreadyExists) {
                    $results[] = [
                        'chrono' => $chrono,
                        'status' => 409,
                        'message' => 'Dossier déjà existant, ignoré'
                    ];
                    continue;
                }

                // Calcul du montant total
                $montant_total = (isset($item['MT_SECUPOSE']) ? intval($item['MT_SECUPOSE']) : 0) + (isset($item['MT_PLAQUES']) ? intval($item['MT_PLAQUES']) : 0);

                $primoRequest = new Request([
                    'NUMCHRONOCIL' => $chrono,
                    'NUMEROCHASISIS' => $item['NUMEROCHASISIS'] ?? null,
                    'IDENTITE_CLIENT' => $item['IDENTITE_CLIENT'] ?? null,
                    'GENRE' => $item['GENRE'] ?? null,
                    'DATEOUVERTUREDOSSIER' => $item['DATEOUVERTUREDOSSIER'] ?? null,
                    'MONTANT_TOTAL' => $montant_total
                ]);

                // Appel direct de la logique métier de SavePrimoEspece
                try {
                    $res = $this->SavePrimoEspece($primoRequest);
                    $resData = json_decode($res->getContent(), true);
                    $results[] = [
                        'chrono' => $chrono,
                        'status' => $res->getStatusCode(),
                        'message' => $resData['message'] ?? null,
                        'error' => $resData['error'] ?? null,
                    ];
                } catch (\Exception $itemException) {
                    $results[] = [
                        'chrono' => $chrono,
                        'status' => 500,
                        'error' => $itemException->getMessage()
                    ];
                }
            }

            // Enregistre la date/heure de cette actualisation réussie.
            // C'est cette date qui servira de point de départ à la prochaine.
            $lastSync = PrimoSync::create([
                'last_sync_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Synchronisation terminée',
                'last_sync_at' => $lastSync->last_sync_at->toIso8601String(),
                'last_sync_date' => $lastSync->last_sync_at->format('Ymd'),
                'details' => $results
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la synchronisation',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /***********************************************
     * Fin gestion relica et espèce primo
     ************************************************/
    public function updateFdsOps(Request $request)
    {
        $rules = [
            'num_chrono' => 'required|string',
            'vin' => 'required|string',
            'num_immatriculation' => 'required|string',
            'date_immatriculation' => 'required|date',
            'DateNaissance' => 'required|string',
            'adresse' => 'required|string',
            'carrosserie' => 'required|string',
            'couleurVehicule' => 'required|string',
            'email' => 'nullable|email',
            'firstname' => 'required|string',
            'genre' => 'required|string',
            'lastname' => 'required|string',
            'marqueVehicule' => 'required|string',
            'modelVehicule' => 'required|string',
            'phone' => 'required|string',
            'sourcesEnergie' => 'required|string',
            'villeNaissance' => 'required|string',
            'anneeProduction' => 'required|string',
            'dateCirculation' => 'required|string',
        ];

        $messages = [
            'num_chrono.required' => 'Le numéro de dossier (Chrono) est obligatoire.',
            'vin.required' => 'Le numéro VIN est obligatoire.',
            'num_immatriculation.required' => 'Le numéro d\'immatriculation est obligatoire.',
            'date_immatriculation.required' => 'La date d\'immatriculation est obligatoire.',
            'date_immatriculation.date' => 'La date d\'immatriculation doit être une date valide.',
            'DateNaissance.required' => 'La date de naissance est obligatoire.',
            'adresse.required' => 'L\'adresse est obligatoire.',
            'carrosserie.required' => 'La carrosserie est obligatoire.',
            'couleurVehicule.required' => 'La couleur du véhicule est obligatoire.',
            'email.email' => 'L\'adresse email doit être valide.',
            'firstname.required' => 'Le Nom est obligatoire.',
            'genre.required' => 'Le genre de véhicule est obligatoire.',
            'lastname.required' => 'Le Prénom est obligatoire.',
            'marqueVehicule.required' => 'La marque du véhicule est obligatoire.',
            'modelVehicule.required' => 'Le modèle du véhicule est obligatoire.',
            'phone.required' => 'Le numéro de téléphone est obligatoire.',
            'sourcesEnergie.required' => 'La source d\'énergie est obligatoire.',
            'villeNaissance.required' => 'La ville de naissance est obligatoire.',
            'anneeProduction.required' => 'L\'année de production est obligatoire.',
            'dateCirculation.required' => 'La date de mise en circulation est obligatoire.',
        ];

        $validated = $request->validate($rules, $messages);

        try {
            DB::beginTransaction();

            // 1️⃣ Récupérer le dossier par num_chrono
            $dossier = Dossier::where('num_chrono', $request->num_chrono)->first();

            if (!$dossier) {
                return response()->json([
                    'success' => false,
                    'message' => 'Dossier non trouvé pour ce numéro chrono'
                ], 404);
            }

            // 2️⃣ Récupérer le véhicule et le client associés
            $vehicule = $dossier->r_dossier_vehicule;
            if (!$vehicule) {
                return response()->json([
                    'success' => false,
                    'message' => 'Véhicule associé au dossier non trouvé'
                ], 404);
            }

            // Références (find or create)
            $marque_id = $this->getOrCreateId('marque', 'nom', $request->marqueVehicule);
            $model_id = $this->getOrCreateId(
                'model',
                'nom',
                $request->modelVehicule,
                ['marque_id' => $marque_id]
            );

            // Nombre de plaques
            $nbPlaque = DB::table('genre')
                ->where('nom', $request->genre)
                ->value('nb_plaque');

            // 3️⃣ Mettre à jour le client
            if ($vehicule->id_client) {
                $client = Client::find($vehicule->id_client);
                if ($client) {
                    $client->update([
                        'nom' => $request->firstname,
                        'prenom' => $request->lastname,
                        'date_naissance' => $request->DateNaissance,
                        'ville_naissance' => $request->villeNaissance,
                        'adresse' => $request->adresse,
                        'telephone' => $request->phone,
                        'email' => $request->email,
                    ]);
                }
            }

            // 4️⃣ Mettre à jour le véhicule
            $vehicule->annee_production = $request->anneeProduction;
            $vehicule->vin = $request->vin;
            $vehicule->marque = $request->marqueVehicule;
            $vehicule->modele = $request->modelVehicule;
            $vehicule->couleur = $request->couleurVehicule;
            $vehicule->source_energie = $request->sourcesEnergie;
            $vehicule->genre_vehicule = $request->genre;
            $vehicule->poids_total_charge = $request->ptac ?? 0;
            $vehicule->poids_utile = $request->pu ?? 0;
            $vehicule->poids_vide = $request->pv ?? 0;
            $vehicule->nb_plaque = $nbPlaque ?? 0;
            $vehicule->puissance_administrative = $request->puissance;
            $vehicule->places_assises = intval($request->placesAssises);
            $vehicule->nombre_essieux = intval($request->nombreEssieux);
            $vehicule->date_mise_circulation = $request->dateCirculation;
            $vehicule->cylindree = $request->cylindree;
            $vehicule->carrosserie = $request->carrosserie;
            $vehicule->type_technique = $request->typeTechnique;
            $vehicule->model_id = $model_id;
            $vehicule->marque_id = $marque_id;

            $vehicule->num_immatriculation = $request->num_immatriculation;
            $vehicule->date_immatriculation = Carbon::parse($request->date_immatriculation);
            $vehicule->save();

            // 5️⃣ Mettre à jour le dossier
            //$dossier->statut_paiement = 2;
            //$dossier->statut = '4'; // Passer le dossier en "En cours"
            //$dossier->date_paiement = Carbon::parse($request->date_immatriculation)->format('Y-m-d');

            $dossier->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Dossier et véhicule mis à jour avec succès.',
                'vehicule' => [
                    'id' => $vehicule->id,
                    'annee_production' => $vehicule->annee_production,
                    'vin' => $vehicule->vin,
                    'marque' => $vehicule->marque,
                    'modele' => $vehicule->modele,
                    'couleur' => $vehicule->couleur,
                    'source_energie' => $vehicule->source_energie,
                    'genre_vehicule' => $vehicule->genre_vehicule,
                    'num_immatriculation' => $vehicule->num_immatriculation,
                    'date_immatriculation' => $vehicule->date_immatriculation,
                ],
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function updateFdsOpsSite(Request $request)
    {
        $dossier = Dossier::where('num_chrono', $request->num_chrono)->first();

        if (!$dossier) {
            return response()->json([
                'success' => false,
                'message' => 'Dossier non trouvé',
            ], 404);
        }

        $dossier->id_site = $request->site_id;
        $dossier->save();

        return response()->json([
            'success' => true,
            'message' => 'Mise à jour du site du dossier réussie.',
            'data' => $dossier
        ], 200);
    }

    public function updateStatutPosePlaque(Request $request)
    {
        $request->validate([
            'num_chrono' => ['required', 'string']
        ]);

        $dossier = Dossier::where('num_chrono', $request->num_chrono)->first();

        if (!$dossier) {
            return response()->json([
                'success' => false,
                'status' => 'DOSSIER_NOT_FOUND',
                'message' => 'Dossier non trouvé'
            ], 404);
        }

        // Vérifier si la plaque est déjà posée
        if ($dossier->status_pose_plaque == 2) {
            return response()->json([
                'success' => false,
                'status' => 'PLAQUE_ALREADY_INSTALLED',
                'message' => 'La plaque est déjà marquée comme posée'
            ], 409);
        }

        $dossier->update([
            'status_pose_plaque' => 2 // Plaque posée
        ]);

        return response()->json([
            'success' => true,
            'status' => 'SUCCESS',
            'message' => 'Statut de pose de plaque mis à jour avec succès',
            'data' => [
                'id_dossier' => $dossier->id,
                'num_chrono' => $dossier->num_chrono,
                'status_pose_plaque' => $dossier->status_pose_plaque,
            ]
        ], 200);
    }

    public function getFdsOpsPaymentStatus(Request $request)
    {
        $request->validate([
            'num_chrono' => ['required', 'string']
        ]);

        $dossier = Dossier::where('num_chrono', $request->num_chrono)->first();

        if (!$dossier) {
            return response()->json([
                'success' => false,
                'status' => 'DOSSIER_NOT_FOUND',
                'message' => 'Dossier non trouvé'
            ], 404);
        }

        $paiement = Paiement::where('id_dossier', $dossier->id)->first();

        if (!$paiement) {
            return response()->json([
                'success' => false,
                'status' => 'PAYMENT_NOT_FOUND',
                'message' => 'Aucun paiement trouvé pour ce dossier'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'status' => 'SUCCESS',
            'message' => 'Ce dossier a été payé',
            'data' => [
                'num_chrono' => $dossier->num_chrono,
                'reference' => $paiement->reference,
                'montant' => $paiement->montant,
                'date_paiement' => $paiement->created_at,
            ]
        ], 200);
    }


    //show immatriculation 
    public function showPdcImmatriculation()
    {
        return inertia('Pdc/Immatriculation/index');
    }

    public function showPdcImmatriculationSelect()
    {
        return inertia('Pdc/Immatriculation/selectService');
    }

    //get immatriculation data
    public function getPdcImmatriculationData(Request $request)
    {
        $query = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_documents',
            'r_dossier_services',
            'r_dossier_services.r_service_types',
            'r_dossier_transactions',
            'r_dossier_demande_modification_validee'
        ])->where('id_service', 1);

        $filtre_per_page = $request->input('filtre_per_page', 10);
        $statut = $request->input('statut');
        $filtre_type = $request->input('filtre_type');
        $search_data = $request->input('search_data');
        $date_start = $request->input('date_start');
        $date_end = $request->input('date_end');

        // Filtre par VIN (via search_data)
        // if ($search_data) {
        //     $vehicule = Vehicule::where('vin', 'like', "%{$search_data}%")->first();

        //     if ($vehicule) {
        //         $query->where('id_vehicule', $vehicule->id);
        //     } else {
        //         $query->whereRaw('0 = 1'); // Aucun résultat si pas de match
        //     }
        // }
        if ($search_data) {
            $query->where(function ($q) use ($search_data) {
                $q->whereIn('id_vehicule', function ($sub) use ($search_data) {
                    $sub->select('id')->from('vehicules')->where('vin', 'like', "%{$search_data}%");
                })
                    ->orWhere('num_chrono', 'like', "%{$search_data}%");
            });
        }


        // Filtre par statut
        if ($statut) {
            $query->where("statut", $statut);
        }

        // Filtre par date de création (created_at)
        if ($date_start && $date_end) {
            // On s'assure que ce sont des dates valides
            try {
                // $start = Carbon::parse($date_start)->startOfDay();
                //  $end = Carbon::parse($date_end)->endOfDay();
                $start = $date_start;
                $end = $date_end;

                $query->whereBetween('date_creation', [$start, $end]);
            } catch (\Exception $e) {
                // Optionnel : log ou ignorer si erreur de date
            }
        }

        $dossiers = $query->latest()->paginate($filtre_per_page);

        return response()->json([
            'dossiers' => $dossiers,
            'filtres' => $request->only(
                "filtre_per_page",
                "statut",
                "search_data",
                "filtre_type",
                "date_start",
                "date_end"
            )
        ]);
    }

    //savePdcImmatriculationData
    // Assurez-vous d'importer le modèle Client

    public function savePdcImmatriculationData(Request $request)
    {
        // dd($request->all());

        // Définition des règles de validation
        $rules = [
            'DateNaissance' => 'required|string',
            'adresse' => 'required|string',
            'carrosserie' => 'required|string',
            'vin' => 'required|string',
            'couleurVehicule' => 'required|string',
            'district' => 'nullable|string',
            'email' => 'nullable|email',
            'firstname' => 'required|string',
            'genre' => 'required|string',
            'lastname' => 'required|string',
            'marqueVehicule' => 'required|array',
            'modelVehicule' => 'required|array',
            'nombreEssieux' => 'required|integer',
            'phone' => 'required|string',
            'placesAssises' => 'required|integer',
            'prefecture' => 'nullable|string',
            'ptac' => 'required|integer',
            'pu' => 'required|integer',
            'puissance' => 'required|string',
            'pv' => 'required|string',
            'region' => 'nullable|string',
            'usage' => 'nullable|string',
            'sourcesEnergie' => 'required|string',
            'sousPrefecture' => 'nullable|string',
            'type' => 'required|string',
            'typePersonne' => 'required|string',
            'typeTechnique' => 'required|string',
            'villeNaissance' => 'required|string',
            'anneeProduction' => 'required|string',
            'dateCirculation' => 'required|string',
            'cylindree' => 'required|string',
            'type_service' => 'required|string',
            // 'num_immatriculation_precedant' => 'required|string',
        ];
        $messages = [
            'DateNaissance.required' => 'La date de naissance est obligatoire.',
            'DateNaissance.string' => 'La date de naissance doit être une chaîne de caractères.',

            'adresse.required' => 'L’adresse est obligatoire.',
            'adresse.string' => 'L’adresse doit être une chaîne de caractères.',

            'carrosserie.required' => 'La carrosserie du véhicule est obligatoire.',
            'carrosserie.string' => 'La carrosserie doit être une chaîne de caractères.',

            'vin.required' => 'Le numéro de châssis (VIN) est obligatoire.',
            'vin.string' => 'Le VIN doit être une chaîne de caractères.',

            'couleurVehicule.required' => 'La couleur du véhicule est obligatoire.',
            'couleurVehicule.string' => 'La couleur du véhicule doit être une chaîne de caractères.',

            'district.string' => 'Le district doit être une chaîne de caractères.',

            'email.email' => 'L’adresse email n’est pas valide.',

            'firstname.required' => 'Le prénom est obligatoire.',
            'firstname.string' => 'Le prénom doit être une chaîne de caractères.',

            'genre.required' => 'Le genre est obligatoire.',
            'genre.string' => 'Le genre doit être une chaîne de caractères.',

            'lastname.required' => 'Le nom de famille est obligatoire.',
            'lastname.string' => 'Le nom doit être une chaîne de caractères.',

            'marqueVehicule.required' => 'La marque du véhicule est obligatoire.',
            'marqueVehicule.array' => 'La marque du véhicule doit être un tableau.',

            'modelVehicule.required' => 'Le modèle du véhicule est obligatoire.',
            'modelVehicule.array' => 'Le modèle du véhicule doit être un tableau.',

            'nombreEssieux.required' => 'Le nombre d’essieux est obligatoire.',
            'nombreEssieux.integer' => 'Le nombre d’essieux doit être un entier.',

            'phone.required' => 'Le numéro de téléphone est obligatoire.',
            'phone.string' => 'Le téléphone doit être une chaîne de caractères.',

            'placesAssises.required' => 'Le nombre de places assises est obligatoire.',
            'placesAssises.integer' => 'Le nombre de places assises doit être un entier.',

            'prefecture.string' => 'La préfecture doit être une chaîne de caractères.',

            'ptac.required' => 'Le PTAC est obligatoire.',
            'ptac.integer' => 'Le PTAC doit être un entier.',

            'pu.required' => 'La PU est obligatoire.',
            'pu.integer' => 'La PU doit être un entier.',

            'puissance.required' => 'La puissance est obligatoire.',
            'puissance.string' => 'La puissance doit être une chaîne de caractères.',

            'pv.required' => 'Le PV est obligatoire.',
            'pv.string' => 'Le PV doit être une chaîne de caractères.',

            'region.string' => 'La région doit être une chaîne de caractères.',

            'usage.string' => 'L’usage doit être une chaîne de caractères.',

            'sourcesEnergie.required' => 'La source d’énergie est obligatoire.',
            'sourcesEnergie.string' => 'La source d’énergie doit être une chaîne de caractères.',

            'sousPrefecture.string' => 'La sous-préfecture doit être une chaîne de caractères.',

            'type.required' => 'Le type de véhicule est obligatoire.',
            'type.string' => 'Le type doit être une chaîne de caractères.',

            'typePersonne.required' => 'Le type de personne est obligatoire.',
            'typePersonne.string' => 'Le type de personne doit être une chaîne de caractères.',

            'typeTechnique.required' => 'Le type technique est obligatoire.',
            'typeTechnique.string' => 'Le type technique doit être une chaîne de caractères.',

            'villeNaissance.required' => 'La ville de naissance est obligatoire.',
            'villeNaissance.string' => 'La ville de naissance doit être une chaîne de caractères.',

            'anneeProduction.required' => 'L’année de production est obligatoire.',
            'anneeProduction.string' => 'L’année de production doit être une chaîne de caractères.',

            'dateCirculation.required' => 'La date de première mise en circulation est obligatoire.',
            'dateCirculation.string' => 'La date de circulation doit être une chaîne de caractères.',

            'cylindree.required' => 'La cylindrée est obligatoire.',
            'cylindree.string' => 'La cylindrée doit être une chaîne de caractères.',
            'type_service.required' => 'Le type de service est obligatoire.',
            'type_service.string' => 'Le type de service doit être une chaîne de caractères.',

        ];

        if ($request->input('type') != 'Physique') {
            $rules = array_merge($rules, [
                'registreCommerce' => 'required|string',
                'nomEntreprise' => 'required|string',
                'representantLegal' => 'required|string',
                'numeroTelephone' => 'required|string',
                'compteContribuable' => 'required|string',
                'dateNaissanceRepresantant' => 'nullable|string',
                'professionRepresantant' => 'nullable|string',
            ]);
        }


        // Validation
        $validated = $request->validate($rules, $messages);
        //je veux verfier s'il n'y a pas dejas une immatriculation pour ce vehicule en cours
        $existingDossier = Dossier::where('id_service', 2)
            ->whereHas('r_dossier_vehicule', function ($query) use ($validated) {
                $query->where('vin', $validated['vin']);
            })
            ->whereIn('statut', [1, 4]) // Statuts en cours 1: En attente, 2: Valider, 3: Refuser, 4: En cours	
            ->first();
        if ($existingDossier) {
            return response()->json([
                'success' => false,
                'message' => 'Oups! une Opération Speciale est déjà en cours pour ce véhicule.'
            ], 409); // 409 Conflict
        }

        //récupérer le genre pour nb_plaque
        $nbPlaque = DB::table('genre')
            ->where('nom', $request->input('genre'))
            ->value('nb_plaque');


        try {
            DB::beginTransaction();

            // Création du client
            $client = Client::create([
                'nom' => $request->input('firstname'),
                'prenom' => $request->input('lastname'),
                'date_naissance' => $request->input('DateNaissance'),
                'ville_naissance' => $request->input('villeNaissance'),
                'adresse' => $request->input('adresse'),
                'telephone' => $request->input('phone'),
                'email' => $request->input('email'),
                'civilite' => $request->input('sex'),
                'district_client' => $request->input('district'),
                'prefecture_client' => $request->input('prefecture_client'),
                'sous_prefecture_client' => $request->input('sousPrefectureClient'),
                'password' => generateStrongPassword(8),
                'statut' => 1,
                'validite' => Carbon::now()->addMonths(3),
            ]);

            // Création de l'entreprise si type Morale
            $entreprise = null;
            if ($request->type != 'Physique') {
                $entreprise = Entreprise::create([
                    'nom_entreprise' => $request->input('nomEntreprise'),
                    'nom_representant_legal' => $request->input('representantLegal'),
                    'telephone_representant_legal' => $request->input('numeroTelephone'),
                    'registre_commerce' => $request->input('registreCommerce'),
                    'compte_contribuale' => $request->input('compteContribuable'),
                    'prefecture' => $request->input('prefecture'),
                    'sous_prefecture' => $request->input('sousPrefecture'),
                    'date_de_naissance_representant_legal' => $request->input('dateNaissanceRepresantant'),
                    'profession_representant_legal' => $request->input('professionRepresantant'),
                    'region' => $request->input('region'),
                ]);
            }

            // Création du véhicule
            $vehicule = new Vehicule();
            $vehicule->annee_production = $request->input('anneeProduction');
            $vehicule->vin = $request->input('vin');
            $vehicule->marque = $request->marqueVehicule['nom'];
            $vehicule->modele = $request->modelVehicule['nom'];
            $vehicule->couleur = $request->input('couleurVehicule');
            $vehicule->source_energie = $request->input('sourcesEnergie');
            $vehicule->genre_vehicule = $request->input('genre');
            $vehicule->poids_total_charge = $request->input('ptac');
            $vehicule->poids_utile = $request->input('pu');
            $vehicule->poids_vide = $request->input('pv');
            $vehicule->nb_plaque = $nbPlaque;
            $vehicule->puissance_administrative = $request->input('puissance');
            $vehicule->places_assises = intval(preg_replace('/\D/', '', $request->input('placesAssises')));
            $vehicule->nombre_essieux = intval(preg_replace('/\D/', '', $request->input('nombreEssieux')));
            $vehicule->date_mise_circulation = $request->input('dateCirculation');
            $vehicule->id_site = getIdSite();
            $vehicule->cylindree = $request->input('cylindree');
            //
            $vehicule->carrosserie = $request->input('carrosserie');
            $vehicule->type_technique = $request->input('typeTechnique');
            $vehicule->code_de_region = $request->input('codeRegion');
            $vehicule->usage_vehicule = $request->input('usage');
            $vehicule->physique_morale = $request->input('typePersonne');
            $vehicule->entreprise_id = $entreprise?->id;
            $vehicule->id_client = $client->id;
            $vehicule->model_id = $request->modelVehicule['id'];
            $vehicule->marque_id = $request->marqueVehicule['id'];
            $vehicule->save();

            // $detail = "Immatriculation Spéciale";
            //création du dossier
            $dossier = new Dossier();
            $dossier->id_vehicule = $vehicule->id;
            $dossier->id_user = getConnectedUserId();
            $dossier->num_chrono = generateChronoNumber('OPSP'); // OPSP generateCodeChrono();
            $dossier->id_client = $client->id;
            $dossier->id_site = getIdSite();
            $dossier->id_service = 1;
            $dossier->id_type_service = 1;
            $dossier->detail = '["' . $request->input('type_service') . '"]';
            $dossier->statut = 1;
            $dossier->date_creation = now();
            $dossier->save();

            DB::commit();
            //ici
            return response()->json([
                'success' => true,
                'message' => 'Enregistrement réussi.',
                'data' => $dossier
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Une erreur est survenue lors de l\'enregistrement.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function updatePdcImmatriculationData(Request $request, $id)
    {

        $typePersonne = $request->input('type');
        $rules = PdcImmatriculationRules::updatePostImmatriculationRules($typePersonne);
        $messages = PdcImmatriculationMessages::updatePostImmatriculationMessages($typePersonne);

        $validated = $request->validate($rules, $messages);
        // dd($validated);
        try {
            DB::beginTransaction();

            $vehicule = Vehicule::findOrFail($id);
            $client = $vehicule->r_vehicule_client;
            $entreprise = $vehicule->r_vehicule_entreprise;

            if ($client) {
                $client->update([
                    'nom' => $request->input('firstname'),
                    'prenom' => $request->input('lastname'),
                    'date_naissance' => $request->input('DateNaissance'),
                    'ville_naissance' => $request->input('villeNaissance'),
                    'adresse' => $request->input('adresse'),
                    'telephone' => $request->input('phone'),
                    'email' => $request->input('email'),
                    'civilite' => $request->input('sex'),
                    'district_client' => $request->input('districtClient'),
                    'prefecture_client' => $request->input('prefecture_client'),
                    'sous_prefecture_client' => $request->input('sousPrefectureClient'),
                ]);
            }

            $modificationsEntreprise = [];

            if ($request->typePersonne != 'Physique') {
                $donneesEntreprise = [
                    'nom_entreprise' => $request->input('nomEntreprise'),
                    'nom_representant_legal' => $request->input('representantLegal'),
                    'telephone_representant_legal' => $request->input('numeroTelephone'),
                    'registre_commerce' => $request->input('registreCommerce'),
                    'compte_contribuale' => $request->input('compteContribuable'),
                    'prefecture' => $request->input('prefecture'),
                    'sous_prefecture' => $request->input('sousPrefecture'),
                    'region' => $request->input('region'),
                    'date_de_naissance_representant_legal' => $request->input('dateNaissanceRepresantant'),
                    'profession_representant_legal' => $request->input('professionRepresantant'),
                ];

                if (!$entreprise) {
                    $entreprise = Entreprise::create($donneesEntreprise);
                } else {
                    $entreprise->fill($donneesEntreprise);
                    $modificationsEntreprise = $entreprise->getDirty();
                    $entreprise->update($donneesEntreprise);
                }
            }

            $vehicule->update([
                'annee_production' => $request->input('anneeProduction'),
                'vin' => $request->input('vin'),
                'marque' => $request->marqueVehicule['nom'],
                'modele' => $request->modelVehicule['nom'],
                'couleur' => $request->input('couleurVehicule'),
                'source_energie' => $request->input('sourcesEnergie'),
                'genre_vehicule' => $request->input('genre'),
                'poids_total_charge' => $request->input('ptac'),
                'poids_utile' => $request->input('pu'),
                'poids_vide' => $request->input('pv'),
                'puissance_administrative' => $request->input('puissance'),
                'places_assises' => intval(preg_replace('/\D/', '', $request->input('placesAssises'))),
                'nombre_essieux' => intval(preg_replace('/\D/', '', $request->input('nombreEssieux'))),
                'date_mise_circulation' => $request->input('dateCirculation'),
                'carrosserie' => $request->input('carrosserie'),
                'type_technique' => $request->input('typeTechnique'),
                'code_de_region' => $request->input('codeRegion'),
                'usage_vehicule' => $request->input('usage'),
                'physique_morale' => $request->input('type'),
                'model_id' => $request->modelVehicule['id'],
                'marque_id' => $request->marqueVehicule['id'],
                'entreprise_id' => $entreprise ? $entreprise->id : null
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Les informations ont été mises à jour avec succès.',
                'data' => ['modificationsEntreprise' => $modificationsEntreprise, 'vehicule' => $vehicule]
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour.',
                'error' => $e->getMessage()
            ], 500);
        }
    }


    //edit immatriculation
    public function showEditPdcImmatriculation($id)
    {
        //rechercher le dossier qui a id $id et le retourner
        $dossier = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_services',
            'r_dossier_services.r_service_types'
        ])->findOrFail($id);

        $vehicule = $dossier->r_dossier_vehicule;
        $client = $dossier->r_dossier_client;

        // Récupérer l'entreprise si elle existe
        $entreprise = $vehicule->entreprise_id ? Entreprise::find($vehicule->entreprise_id) : null;
        // dd($client);
        $data = [
            'immatriculation' => [
                'id' => $vehicule->id,
                'type_personne' => $vehicule->physique_morale == 1 ? 'Physique' : 'Morale',
                'civilite' => $client->civilite ?? null,
                'firstname' => $client->nom ?? null,
                'lastname' => $client->prenom ?? null,
                'phone' => $client->telephone ?? null,
                'adresse' => $client->adresse ?? null,
                'DateNaissance' => $client->date_naissance ?? null,
                'villeNaissance' => $client->ville_naissance ?? null,
                'email' => $client->email ?? null,
                'prefecture_client' => $client->prefecture_client ?? null,
                'sous_prefecture_client' => $client->sous_prefecture_client ?? null,
                'district_client' => $client->district_client ?? null,




                // Informations véhicule
                'vin' => $vehicule->vin,
                'marqueVehicule' => ['id' => $vehicule->marque_id, 'nom' => $vehicule->marque], // Adapté à votre structure
                'modelVehicule' => ['id' => $vehicule->model_id, 'nom' => $vehicule->modele],
                'couleurVehicule' => $vehicule->couleur,
                'carrosserie' => $vehicule->carrosserie,
                'typeTechnique' => $vehicule->type_technique,
                'typePersonne' => $vehicule->physique_morale,
                'type' => $vehicule->physique_morale == 1 ? 'Physique' : 'Morale',
                'genre' => $vehicule->genre_vehicule,
                'ptac' => $vehicule->poids_total_charge,
                'pu' => $vehicule->poids_utile,
                'pv' => $vehicule->poids_vide,
                'puissance' => $vehicule->puissance_administrative,
                'placesAssises' => $vehicule->places_assises,
                'usage' => $vehicule->usage_vehicule,
                'sourcesEnergie' => $vehicule->source_energie,
                'nombreEssieux' => $vehicule->nombre_essieux,
                'codeRegion' => $vehicule->code_de_region,
                'DateCirculation' => $vehicule->date_mise_circulation,
                'AnneeProduction' => $vehicule->annee_production,
                'nb_plaque' => $vehicule->nb_plaque,
                'cylindree' => $vehicule->cylindree,

                // Informations entreprise (si morale)
                'nomEntreprise' => $entreprise->nom_entreprise ?? null,
                'registreCommerce' => $entreprise->registre_commerce ?? null,
                'representantLegal' => $entreprise->nom_representant_legal ?? null,
                'numeroTelephone' => $entreprise->telephone_representant_legal ?? null,
                'compteContribuable' => $entreprise->compte_contribuale ?? null,
                'DateNaissanceRepresantant' => $entreprise->date_de_naissance_representant_legal ?? null,
                'ProfessionRepresantant' => $entreprise->profession_representant_legal ?? null,
                'prefecture' => $entreprise->prefecture ?? null,
                'sousPrefecture' => $entreprise->sous_prefecture ?? null,
                'region' => null,
                // 'marqueVehicule' => $vehicule->marque, // Adapté à votre structure
            ],
            'marques' => DB::table('marque')->get(), // Vous devrez importer le modèle Marque
            'modeles' => $vehicule->model_id ? DB::table('model')->where('marque_id', $vehicule->marque_id)->get() : []
        ];

        // return response()->json($data);

        return inertia('Pdc/Immatriculation/components/editForm', ['dossier' => $dossier, 'entreprise' => $entreprise, 'vehicule' => $vehicule, 'client' => $client, 'data' => $data]);
    }
    public function showViewPdcImmatriculation($id)
    {
        //rechercher le dossier qui a id $id et le retourner

        $dossier = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_services',
            'r_dossier_services.r_service_types'
        ])->findOrFail($id);

        $vehicule = $dossier->r_dossier_vehicule;
        $client = $dossier->r_dossier_client;

        // Récupérer l'entreprise si elle existe
        $entreprise = $vehicule->entreprise_id ? Entreprise::find($vehicule->entreprise_id) : null;
        // dd($client);
        $data = [
            'immatriculation' => [
                'id' => $vehicule->id,
                'type_personne' => $vehicule->physique_morale,
                'civilite' => $client->civilite ?? null,
                'firstname' => $client->nom ?? null,
                'lastname' => $client->prenom ?? null,
                'phone' => $client->telephone ?? null,
                'adresse' => $client->adresse ?? null,
                'DateNaissance' => $client->date_naissance ?? null,
                'villeNaissance' => $client->ville_naissance ?? null,
                'email' => $client->email ?? null,
                'prefecture_client' => $client->prefecture_client ?? null,
                'sous_prefecture_client' => $client->sous_prefecture_client ?? null,
                'district_client' => $client->district_client ?? null,


                // Informations véhicule
                'vin' => $vehicule->vin,
                'marqueVehicule' => ['id' => $vehicule->marque_id, 'nom' => $vehicule->marque], // Adapté à votre structure
                'modelVehicule' => ['id' => $vehicule->model_id, 'nom' => $vehicule->modele],
                'couleurVehicule' => $vehicule->couleur,
                'carrosserie' => $vehicule->carrosserie,
                'typeTechnique' => $vehicule->type_technique,
                'typePersonne' => $vehicule->physique_morale,
                'type' => $vehicule->physique_morale,
                'genre' => $vehicule->genre_vehicule,
                'ptac' => $vehicule->poids_total_charge,
                'pu' => $vehicule->poids_utile,
                'pv' => $vehicule->poids_vide,
                'puissance' => $vehicule->puissance_administrative,
                'placesAssises' => $vehicule->places_assises,
                'usage' => $vehicule->usage_vehicule,
                'sourcesEnergie' => $vehicule->source_energie,
                'nombreEssieux' => $vehicule->nombre_essieux,
                'codeRegion' => $vehicule->code_de_region,
                'DateCirculation' => $vehicule->date_mise_circulation,
                'AnneeProduction' => $vehicule->annee_production,
                'region' => null,


                // Informations entreprise (si morale)
                'nomEntreprise' => $entreprise->nom_entreprise ?? null,
                'registreCommerce' => $entreprise->registre_commerce ?? null,
                'representantLegal' => $entreprise->nom_representant_legal ?? null,
                'numeroTelephone' => $entreprise->telephone_representant_legal ?? null,
                'compteContribuable' => $entreprise->compte_contribuale ?? null,
                'DateNaissanceRepresantant' => $entreprise->date_de_naissance_representant_legal ?? null,
                'ProfessionRepresantant' => $entreprise->profession_representant_legal ?? null,
                'prefecture' => $entreprise->prefecture ?? null,
                'sousPrefecture' => $entreprise->sous_prefecture ?? null,
                // 'marqueVehicule' => $vehicule->marque, // Adapté à votre structure
            ],
            'marques' => DB::table('marque')->get(), // Vous devrez importer le modèle Marque
            'modeles' => $vehicule->model_id ? DB::table('model')->where('marque_id', $vehicule->marque_id)->get() : []
        ];

        // return response()->json($data);

        return inertia('Pdc/Immatriculation/components/viewForm', ['dossier' => $dossier, 'entreprise' => $entreprise, 'vehicule' => $vehicule, 'client' => $client, 'data' => $data]);
    }
    public function showReceiptPdcImmatriculation($id)
    {
        //rechercher le dossier qui a id $id et le retourner
        $dossier = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_services',
            'r_dossier_services.r_service_types'
        ])->findOrFail($id);

        $vehicule = $dossier->r_dossier_vehicule;
        $client = $dossier->r_dossier_client;
        // Récupérer l'entreprise si elle existe
        $entreprise = $vehicule->entreprise_id ? Entreprise::find($vehicule->entreprise_id) : null;
        $data = [
            'receipt' => [
                'num_immatriculation' => $vehicule->num_immatriculation,
                'vin' => $vehicule->vin,
                'marqueVehicule' => ['id' => $vehicule->marque_id, 'nom' => $vehicule->marque], // Adapté à votre structure
                'modelVehicule' => ['id' => $vehicule->model_id, 'nom' => $vehicule->modele],
            ],
        ];

        // return response()->json($data);

        return inertia('Pdc/Immatriculation/components/receipt', ['dossier' => $dossier, 'entreprise' => $entreprise, 'vehicule' => $vehicule, 'client' => $client, 'data' => $data]);
    }


    //new immatriculation
    public function showNewPdcImmatriculation()
    {
        return inertia('Pdc/Immatriculation/new');
    }

    //add immatriculation
    public function showNewPdcImmatriculationAddData($vin)
    {
        // dd($vin);
        // dd('Rti/Immatriculation/new/' . $id);
        return inertia('Pdc/Immatriculation/components/createForm', ['vin' => $vin]);
    }


    //----------------re-immatriculation-----------------//

    //show re-immatriculation
    public function showPdcReImmatriculation()
    {
        return inertia('Pdc/ReImmatriculation/index');
    }

    public function showPdcReImmatriculationSelect()
    {
        return inertia('Pdc/ReImmatriculation/selectService');
    }



    //get re-immatriculation data
    public function getPdcReImmatriculationData(Request $request)
    {
        $query = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_documents',
            'r_dossier_services',
            'r_dossier_services.r_service_types',
            'r_dossier_transactions',
            'r_dossier_demande_modification_validee'
        ])->where('id_service', 2);

        $filtre_per_page = $request->input('filtre_per_page', 10);
        $statut = $request->input('statut');
        $filtre_type = $request->input('filtre_type');
        $search_data = $request->input('search_data');
        $date_start = $request->input('date_start');
        $date_end = $request->input('date_end');

        // Filtre par VIN (via search_data)
        if ($search_data) {
            $query->where(function ($q) use ($search_data) {
                $q->whereIn('id_vehicule', function ($sub) use ($search_data) {
                    $sub->select('id')->from('vehicules')->where('vin', 'like', "%{$search_data}%");
                })
                    ->orWhere('num_chrono', 'like', "%{$search_data}%");
            });
        }

        // Filtre par statut
        if ($statut) {
            $query->where("statut", $statut);
        }

        // Filtre par date de création (created_at)
        if ($date_start && $date_end) {
            // On s'assure que ce sont des dates valides
            try {
                $start = $date_start;
                $end = $date_end;

                $query->whereBetween('date_creation', [$start, $end]);
            } catch (\Exception $e) {
                // Optionnel : log ou ignorer si erreur de date
            }
        }

        $dossiers = $query->latest()->paginate($filtre_per_page);

        return response()->json([
            'dossiers' => $dossiers,
            'filtres' => $request->only(
                "filtre_per_page",
                "statut",
                "search_data",
                "filtre_type",
                "date_start",
                "date_end"
            )
        ]);
    }

    public function savePdcReImmatriculationData(Request $request)
    {

        // dd($request->all());
        // Définition des règles de validation
        $rules = [
            'DateNaissance' => 'nullable|string',
            'adresse' => 'nullable|string',
            'carrosserie' => 'required|string',
            'vin' => 'required|string',
            'couleurVehicule' => 'required|string',
            'district' => 'nullable|string',
            'email' => 'nullable|email',
            'firstname' => 'required|string',
            'genre' => 'required|string',
            'lastname' => 'required|string',
            'marqueVehicule' => 'required|array',
            'modelVehicule' => 'required|array',
            'nombreEssieux' => 'nullable|integer',
            'phone' => 'nullable|string',
            'placesAssises' => 'required|integer',
            'prefecture' => 'nullable|string',
            'ptac' => 'nullable|integer',
            'pu' => 'nullable|integer',
            'puissance' => 'required|string',
            'pv' => 'nullable|string',
            'region' => 'nullable|string',
            'usage' => 'nullable|string',
            'sourcesEnergie' => 'required|string',
            'sousPrefecture' => 'nullable|string',
            'type' => 'required|string',
            'typePersonne' => 'required|string',
            'typeTechnique' => 'nullable|string',
            'controleurTechnique' => 'nullable|string',
            'villeNaissance' => 'required|string',
            'anneeProduction' => 'nullable|string',
            'dateCirculation' => 'nullable|string',
            'cylindree' => 'required|string',
            'num_immatriculation_precedant' => 'nullable|string',
            'codeRegion' => 'required|string',
            'sex' => 'required|string',
        ];
        $messages = [
            'DateNaissance.required' => 'La date de naissance est obligatoire.',
            'DateNaissance.string' => 'La date de naissance doit être une chaîne de caractères.',

            'adresse.required' => 'L’adresse est obligatoire.',
            'adresse.string' => 'L’adresse doit être une chaîne de caractères.',

            'carrosserie.required' => 'La carrosserie du véhicule est obligatoire.',
            'carrosserie.string' => 'La carrosserie doit être une chaîne de caractères.',

            'vin.required' => 'Le numéro de châssis (VIN) est obligatoire.',
            'vin.string' => 'Le VIN doit être une chaîne de caractères.',

            'couleurVehicule.required' => 'La couleur du véhicule est obligatoire.',
            'couleurVehicule.string' => 'La couleur du véhicule doit être une chaîne de caractères.',

            'district.string' => 'Le district doit être une chaîne de caractères.',

            'email.email' => 'L’adresse email n’est pas valide.',

            'firstname.required' => 'Le prénom est obligatoire.',
            'firstname.string' => 'Le prénom doit être une chaîne de caractères.',

            'genre.required' => 'Le genre est obligatoire.',
            'genre.string' => 'Le genre doit être une chaîne de caractères.',

            'lastname.required' => 'Le nom de famille est obligatoire.',
            'lastname.string' => 'Le nom doit être une chaîne de caractères.',

            'marqueVehicule.required' => 'La marque du véhicule est obligatoire.',
            'marqueVehicule.array' => 'La marque du véhicule doit être un tableau.',

            'modelVehicule.required' => 'Le modèle du véhicule est obligatoire.',
            'modelVehicule.array' => 'Le modèle du véhicule doit être un tableau.',

            'nombreEssieux.required' => 'Le nombre d’essieux est obligatoire.',
            'nombreEssieux.integer' => 'Le nombre d’essieux doit être un entier.',

            'phone.required' => 'Le numéro de téléphone est obligatoire.',
            'phone.string' => 'Le téléphone doit être une chaîne de caractères.',

            'placesAssises.required' => 'Le nombre de places assises est obligatoire.',
            'placesAssises.integer' => 'Le nombre de places assises doit être un entier.',

            'prefecture.string' => 'La préfecture doit être une chaîne de caractères.',

            'ptac.required' => 'Le PTAC est obligatoire.',
            'ptac.integer' => 'Le PTAC doit être un entier.',

            'pu.required' => 'La PU est obligatoire.',
            'pu.integer' => 'La PU doit être un entier.',

            'puissance.required' => 'La puissance est obligatoire.',
            'puissance.string' => 'La puissance doit être une chaîne de caractères.',

            'pv.required' => 'Le PV est obligatoire.',
            'pv.string' => 'Le PV doit être une chaîne de caractères.',

            'region.string' => 'La région doit être une chaîne de caractères.',

            'usage.string' => 'L’usage doit être une chaîne de caractères.',

            'sourcesEnergie.required' => 'La source d’énergie est obligatoire.',
            'sourcesEnergie.string' => 'La source d’énergie doit être une chaîne de caractères.',

            'sousPrefecture.string' => 'La sous-préfecture doit être une chaîne de caractères.',

            'type.required' => 'Le type de véhicule est obligatoire.',
            'type.string' => 'Le type doit être une chaîne de caractères.',

            'typePersonne.required' => 'Le type de personne est obligatoire.',
            'typePersonne.string' => 'Le type de personne doit être une chaîne de caractères.',

            'typeTechnique.required' => 'Le type technique est obligatoire.',
            'typeTechnique.string' => 'Le type technique doit être une chaîne de caractères.',

            'controleurTechnique' => 'Le controleur technique doit être une chaîne de caractères.',
            'controleurTechnique.required' => 'Le controleur technique est obligatoire.',

            'villeNaissance.required' => 'La ville de naissance est obligatoire.',
            'villeNaissance.string' => 'La ville de naissance doit être une chaîne de caractères.',

            'anneeProduction.required' => 'L’année de production est obligatoire.',
            'anneeProduction.string' => 'L’année de production doit être une chaîne de caractères.',

            'dateCirculation.required' => 'La date de première mise en circulation est obligatoire.',
            'dateCirculation.string' => 'La date de circulation doit être une chaîne de caractères.',

            'cylindree.required' => 'La cylindrée est obligatoire.',
            'cylindree.string' => 'La cylindrée doit être une chaîne de caractères.',

            'num_immatriculation_precedant.required' => "Le numéro d'immatriculation précédente est obligatoire.",
            'num_immatriculation_precedant.string' => "Le numéro d'immatriculation précédente doit être une chaîne de caractères.",

            'codeRegion.required' => 'Le code de région est obligatoire.',
            'codeRegion.string' => 'Le code de région doit être une chaîne de caractères.',
        ];
        // Validation des données
        $validated = $request->validate($rules, $messages);
        //je veux verfier s'il n'y a pas dejas de re-immatriculation pour ce vehicule en cours
        $existingDossier = Dossier::where('id_service', 2)
            ->whereHas('r_dossier_vehicule', function ($query) use ($validated) {
                $query->where('vin', $validated['vin']);
            })
            ->whereIn('statut', [1, 4]) // Statuts en cours 1: En attente, 2: Valider, 3: Refuser, 4: En cours	
            ->first();
        if ($existingDossier) {
            return response()->json([
                'success' => false,
                'message' => 'Oups! une ré-immatriculation est déjà en cours pour ce véhicule.'
            ], 409); // 409 Conflict
        }
        // dd($validated);

        try {
            DB::beginTransaction();

            // Création du client
            $client = Client::create([
                'nom' => $validated['firstname'],
                'prenom' => $validated['lastname'],
                'date_naissance' => $validated['DateNaissance'] ?? null,
                'ville_naissance' => $validated['villeNaissance'],
                'adresse' => $validated['adresse'] ?? null,
                'telephone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'civilite' => $validated['sex'],
                'district_client' => $validated['district'] ?? null,
                'prefecture_client' => $validated['prefecture'] ?? null,
                'sous_prefecture_client' => $validated['sousPrefecture'] ?? null,
                'password' => generateStrongPassword(8),
                'statut' => 1,
                'validite' => Carbon::now()->addMonths(3),
            ]);

            // Création ou mise à jour de l'entreprise si type Morale
            $entreprise = null;
            if ($validated['type'] !== 'Physique') {
                $entreprise = Entreprise::firstOrCreate(
                    ['registre_commerce' => $request->input('registreCommerce')],
                    [
                        'nom_entreprise' => $request->input('nomEntreprise'),
                        'nom_representant_legal' => $request->input('representantLegal'),
                        'telephone_representant_legal' => $request->input('numeroTelephone'),
                        'compte_contribuale' => $request->input('compteContribuable'),
                        'prefecture' => $request->input('prefecture'),
                        'sous_prefecture' => $request->input('sousPrefecture'),
                        'region' => $request->input('region'),
                        'date_de_naissance_representant_legal' => $request->input('dateNaissanceRepresantant'),
                        'profession_representant_legal' => $request->input('professionRepresantant'),
                    ]
                );
            }
            //récupérer le genre pour nb_plaque
            $nbPlaque = DB::table('genre')
                ->where('nom', $request->input('genre'))
                ->value('nb_plaque');

            // Création ou mise à jour du véhicule
            $vehicule = Vehicule::updateOrCreate(
                // Critère de recherche (ici, le VIN doit être unique)
                ['vin' => $validated['vin']],

                // Données à créer ou mettre à jour
                [
                    'annee_production' => $validated['anneeProduction'] ?? null,
                    'marque' => $validated['marqueVehicule']['nom'],
                    'modele' => $validated['modelVehicule']['nom'],
                    'couleur' => $validated['couleurVehicule'],
                    'source_energie' => $validated['sourcesEnergie'],
                    'genre_vehicule' => $validated['genre'],
                    'poids_total_charge' => $validated['ptac'] ?? null,
                    'poids_utile' => $validated['pu'] ?? null,
                    'poids_vide' => $validated['pv'] ?? null,
                    'puissance_administrative' => $validated['puissance'],
                    'places_assises' => intval(preg_replace('/\D/', '', $validated['placesAssises'])),
                    'nombre_essieux' => isset($validated['nombreEssieux']) && $validated['nombreEssieux'] !== '' ? intval(preg_replace('/\D/', '', $validated['nombreEssieux'])) : null,
                    'date_mise_circulation' => $validated['dateCirculation'] ?? null,
                    'id_site' => getIdSite(),
                    'num_immatriculation_precedant' => $validated['num_immatriculation_precedant'] ?? null,
                    'carrosserie' => $validated['carrosserie'],
                    'type_technique' => $validated['typeTechnique'] ?? null,
                    'controleur_technique' => $validated['controleurTechnique'] ?? null,
                    'code_de_region' => $validated['codeRegion'],
                    'usage_vehicule' => $validated['usage'] ?? null,
                    'physique_morale' => $validated['type'],
                    'entreprise_id' => $entreprise?->id,
                    'id_client' => $client->id,
                    'model_id' => $validated['modelVehicule']['id'],
                    'marque_id' => $validated['marqueVehicule']['id'],
                    'cylindree' => $validated['cylindree'],
                    'nb_plaque' => $nbPlaque,
                    'gage' => $request->input('choixGage') ?? null,
                ]
            );

            $detail = []; // tableau vide
            $detail[] = $request->input('detail');
            $id_type_service = 0;
            if ($request->input('detail') == 1) {
                $id_type_service = 1; // Ré-immatriculation Diplomatique
            } else if ($request->input('detail') == 2) {
                $id_type_service = 2; // Ré-immatriculation Ordinaire
            }

            // Ré-immatriculation ordinaire : le service facturé dépend du genre.
            // REI01 = Auto, REI02 = Moto, REI03 = Semi-remorque.
            // La ré-immatriculation diplomatique (detail = 1) n'est pas ventilée.
            if ($request->input('detail') != 1) {
                $reiCode = match ($this->genreCategory($request->input('genre'))) {
                    'remorque' => 'REI03',
                    'moto' => 'REI02',
                    default => 'REI01',
                };

                $reiId = $this->getBillingServiceId($reiCode);
                if ($reiId) {
                    $detail = [$reiId];
                }
            }

            // Création du dossier
            $dossier = Dossier::create([
                'id_vehicule' => $vehicule->id,
                'id_user' => getConnectedUserId(),
                'num_chrono' => generateChronoNumber('REIM'),
                'id_client' => $client->id,
                'reserverNumero' => $request->input('reserverNumero') ?? null,
                'numeroDiplomatique' => $request->input('numeroDiplomatique') ?? null,
                'id_service' => 2, // service de réimmatriculation
                'id_type_service' => $id_type_service,
                'id_site' => getIdSite(),
                'detail' => json_encode($detail, JSON_UNESCAPED_UNICODE),
                'statut' => 1,
                'date_creation' => now(),
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Enregistrement réussi.',
                'data' => $dossier,
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Une erreur est survenue lors de l\'enregistrement.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function showReceiptPdcReImmatriculation($id)
    {
        //rechercher le dossier qui a id $id et le retourner
        $dossier = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_services',
            'r_dossier_services.r_service_types'
        ])->findOrFail($id);

        $vehicule = $dossier->r_dossier_vehicule;
        $client = $dossier->r_dossier_client;
        // Récupérer l'entreprise si elle existe
        $entreprise = $vehicule->entreprise_id ? Entreprise::find($vehicule->entreprise_id) : null;
        $data = [
            'receipt' => [
                'num_immatriculation' => $vehicule->num_immatriculation,
                'vin' => $vehicule->vin,
                'marqueVehicule' => ['id' => $vehicule->marque_id, 'nom' => $vehicule->marque], // Adapté à votre structure
                'modelVehicule' => ['id' => $vehicule->model_id, 'nom' => $vehicule->modele],
            ],
        ];

        // return response()->json($data);

        return inertia('Pdc/ReImmatriculation/components/receipt', ['dossier' => $dossier, 'entreprise' => $entreprise, 'vehicule' => $vehicule, 'client' => $client, 'data' => $data]);
    }

    public function showEditPdcReImmatriculation($id)
    {
        //rechercher le dossier qui a id $id et le retourner
        $dossier = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_services',
            'r_dossier_services.r_service_types'
        ])->findOrFail($id);

        $vehicule = $dossier->r_dossier_vehicule;
        // dd($vehicule);
        $client = $dossier->r_dossier_client;

        // Récupérer l'entreprise si elle existe
        $entreprise = $vehicule->entreprise_id ? Entreprise::find($vehicule->entreprise_id) : null;
        // dd($client);
        $data = [
            'immatriculation' => [
                'id' => $vehicule->id,
                'type_personne' => $vehicule->physique_morale,
                'civilite' => $client->civilite ?? null,
                'firstname' => $client->nom ?? null,
                'lastname' => $client->prenom ?? null,
                'phone' => $client->telephone ?? null,
                'adresse' => $client->adresse ?? null,
                'DateNaissance' => $client->date_naissance ?? null,
                'villeNaissance' => $client->ville_naissance ?? null,
                'email' => $client->email ?? null,
                'prefecture_client' => $client->prefecture_client ?? null,
                'sous_prefecture_client' => $client->sous_prefecture_client ?? null,
                'district_client' => $client->district_client ?? null,

                // Informations véhicule
                'vin' => $vehicule->vin,
                'marqueVehicule' => ['id' => $vehicule->marque_id, 'nom' => $vehicule->marque], // Adapté à votre structure
                'modelVehicule' => ['id' => $vehicule->model_id, 'nom' => $vehicule->modele],
                'couleurVehicule' => $vehicule->couleur,
                'carrosserie' => $vehicule->carrosserie,
                'typeTechnique' => $vehicule->type_technique,
                'typePersonne' => $vehicule->physique_morale,
                'type' => $vehicule->physique_morale,
                'genre' => $vehicule->genre_vehicule,
                'ptac' => $vehicule->poids_total_charge,
                'pu' => $vehicule->poids_utile,
                'pv' => $vehicule->poids_vide,
                'puissance' => $vehicule->puissance_administrative,
                'placesAssises' => $vehicule->places_assises,
                'usage' => $vehicule->usage_vehicule,
                'sourcesEnergie' => $vehicule->source_energie,
                'nombreEssieux' => $vehicule->nombre_essieux,
                'codeRegion' => $vehicule->code_de_region,
                'DateCirculation' => $vehicule->date_mise_circulation,
                'AnneeProduction' => $vehicule->annee_production,
                'num_immatriculation_precedant' => $vehicule->num_immatriculation_precedant,
                // Informations entreprise (si morale)
                'nomEntreprise' => $entreprise->nom_entreprise ?? null,
                'registreCommerce' => $entreprise->registre_commerce ?? null,
                'representantLegal' => $entreprise->nom_representant_legal ?? null,
                'numeroTelephone' => $entreprise->telephone_representant_legal ?? null,
                'compteContribuable' => $entreprise->compte_contribuale ?? null,
                'DateNaissanceRepresantant' => $entreprise->date_de_naissance_representant_legal ?? null,
                'ProfessionRepresantant' => $entreprise->profession_representant_legal ?? null,
                'prefecture' => $entreprise->prefecture ?? null,
                'sousPrefecture' => $entreprise->sous_prefecture ?? null,
                'region' => null,
                // 'marqueVehicule' => $vehicule->marque, // Adapté à votre structure
            ],
            'marques' => DB::table('marque')->get(), // Vous devrez importer le modèle Marque
            'modeles' => $vehicule->model_id ? DB::table('model')->where('marque_id', $vehicule->marque_id)->get() : []
        ];

        // return response()->json($data);

        return inertia('Pdc/ReImmatriculation/components/editForm', ['dossier' => $dossier, 'entreprise' => $entreprise, 'vehicule' => $vehicule, 'client' => $client, 'data' => $data]);
    }

    public function showViewPdcReImmatriculation($id)
    {
        //rechercher le dossier qui a id $id et le retourner

        $dossier = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_services',
            'r_dossier_services.r_service_types'
        ])->findOrFail($id);

        $vehicule = $dossier->r_dossier_vehicule;

        $client = $dossier->r_dossier_client;

        // Récupérer l'entreprise si elle existe
        $entreprise = $vehicule->entreprise_id ? Entreprise::find($vehicule->entreprise_id) : null;
        // dd($client);
        $data = [
            'immatriculation' => [
                'id' => $vehicule->id,
                'type_personne' => $vehicule->physique_morale,
                'civilite' => $client->civilite ?? null,
                'firstname' => $client->nom ?? null,
                'lastname' => $client->prenom ?? null,
                'phone' => $client->telephone ?? null,
                'adresse' => $client->adresse ?? null,
                'DateNaissance' => $client->date_naissance ?? null,
                'villeNaissance' => $client->ville_naissance ?? null,
                'email' => $client->email ?? null,
                'prefecture_client' => $client->prefecture_client ?? null,
                'sous_prefecture_client' => $client->sous_prefecture_client ?? null,
                'district_client' => $client->district_client ?? null,


                // Informations véhicule
                'vin' => $vehicule->vin,
                'marqueVehicule' => ['id' => $vehicule->marque_id, 'nom' => $vehicule->marque], // Adapté à votre structure
                'modelVehicule' => ['id' => $vehicule->model_id, 'nom' => $vehicule->modele],
                'couleurVehicule' => $vehicule->couleur,
                'carrosserie' => $vehicule->carrosserie,
                'typeTechnique' => $vehicule->type_technique,
                'typePersonne' => $vehicule->physique_morale,
                'type' => $vehicule->physique_morale,
                'genre' => $vehicule->genre_vehicule,
                'ptac' => $vehicule->poids_total_charge,
                'pu' => $vehicule->poids_utile,
                'pv' => $vehicule->poids_vide,
                'puissance' => $vehicule->puissance_administrative,
                'placesAssises' => $vehicule->places_assises,
                'usage' => $vehicule->usage_vehicule,
                'sourcesEnergie' => $vehicule->source_energie,
                'nombreEssieux' => $vehicule->nombre_essieux,
                'codeRegion' => $vehicule->code_de_region,
                'DateCirculation' => $vehicule->date_mise_circulation,
                'AnneeProduction' => $vehicule->annee_production,
                'num_immatriculation_precedant' => $vehicule->num_immatriculation_precedant,
                'cylindree' => $vehicule->cylindree,


                // Informations entreprise (si morale)
                'nomEntreprise' => $entreprise->nom_entreprise ?? null,
                'registreCommerce' => $entreprise->registre_commerce ?? null,
                'representantLegal' => $entreprise->nom_representant_legal ?? null,
                'numeroTelephone' => $entreprise->telephone_representant_legal ?? null,
                'compteContribuable' => $entreprise->compte_contribuale ?? null,
                'DateNaissanceRepresantant' => $entreprise->date_de_naissance_representant_legal ?? null,
                'ProfessionRepresantant' => $entreprise->profession_representant_legal ?? null,
                'prefecture' => $entreprise->prefecture ?? null,
                'sousPrefecture' => $entreprise->sous_prefecture ?? null,
                // 'marqueVehicule' => $vehicule->marque, // Adapté à votre structure
            ],
            'marques' => DB::table('marque')->get(), // Vous devrez importer le modèle Marque
            'modeles' => $vehicule->model_id ? DB::table('model')->where('marque_id', $vehicule->marque_id)->get() : []
        ];

        // return response()->json($data);

        return inertia('Pdc/ReImmatriculation/components/viewForm', ['dossier' => $dossier, 'entreprise' => $entreprise, 'vehicule' => $vehicule, 'client' => $client, 'data' => $data]);
    }

    public function updatePdcReImmatriculationData(Request $request, $id)
    {
        // dd($request->all());
        $typePersonne = $request->input('type');
        $rules = PdcImmatriculationRules::rules($typePersonne);
        $messages = PdcImmatriculationMessages::messages($typePersonne);

        $validated = $request->validate($rules, $messages);

        try {
            DB::beginTransaction();

            $vehicule = Vehicule::findOrFail($id);
            $client = $vehicule->r_vehicule_client;
            $entreprise = $vehicule->r_vehicule_entreprise;

            if ($client) {
                $client->update([
                    'nom' => $request->input('firstname'),
                    'prenom' => $request->input('lastname'),
                    'date_naissance' => $request->input('DateNaissance'),
                    'ville_naissance' => $request->input('villeNaissance'),
                    'adresse' => $request->input('adresse'),
                    'telephone' => $request->input('phone'),
                    'email' => $request->input('email'),
                    'civilite' => $request->input('sex'),
                    'district_client' => $request->input('districtClient'),
                    'prefecture_client' => $request->input('prefecture_client'),
                    'sous_prefecture_client' => $request->input('sousPrefectureClient'),
                ]);
            }

            $modificationsEntreprise = [];

            if ($request->typePersonne != 'Physique') {
                $donneesEntreprise = [
                    'nom_entreprise' => $request->input('nomEntreprise'),
                    'nom_representant_legal' => $request->input('representantLegal'),
                    'telephone_representant_legal' => $request->input('numeroTelephone'),
                    'registre_commerce' => $request->input('registreCommerce'),
                    'compte_contribuale' => $request->input('compteContribuable'),
                    'prefecture' => $request->input('prefecture'),
                    'sous_prefecture' => $request->input('sousPrefecture'),
                    'region' => $request->input('region'),
                    'date_de_naissance_representant_legal' => $request->input('dateNaissanceRepresantant'),
                    'profession_representant_legal' => $request->input('professionRepresantant'),
                ];

                if (!$entreprise) {
                    $entreprise = Entreprise::create($donneesEntreprise);
                } else {
                    $entreprise->fill($donneesEntreprise);
                    $modificationsEntreprise = $entreprise->getDirty();
                    $entreprise->update($donneesEntreprise);
                }
            }

            $vehicule->update([
                'annee_production' => $request->input('anneeProduction'),
                'vin' => $request->input('vin'),
                'marque' => $request->marqueVehicule['nom'],
                'modele' => $request->modelVehicule['nom'],
                'couleur' => $request->input('couleurVehicule'),
                'source_energie' => $request->input('sourcesEnergie'),
                'genre_vehicule' => $request->input('genre'),
                'poids_total_charge' => $request->input('ptac'),
                'poids_utile' => $request->input('pu'),
                'poids_vide' => $request->input('pv'),
                'puissance_administrative' => $request->input('puissance'),
                'places_assises' => intval(preg_replace('/\D/', '', $request->input('placesAssises'))),
                'nombre_essieux' => intval(preg_replace('/\D/', '', $request->input('nombreEssieux'))),
                'date_mise_circulation' => $request->input('dateCirculation'),
                'carrosserie' => $request->input('carrosserie'),
                'type_technique' => $request->input('typeTechnique'),
                'code_de_region' => $request->input('codeRegion'),
                'usage_vehicule' => $request->input('usage'),
                'physique_morale' => $request->input('type'),
                'model_id' => $request->modelVehicule['id'],
                'marque_id' => $request->marqueVehicule['id'],
                'entreprise_id' => $entreprise ? $entreprise->id : null,
                'num_immatriculation_precedant' => $request->num_immatriculation_precedant,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Les informations ont été mises à jour avec succès.',
                'data' => ['modificationsEntreprise' => $modificationsEntreprise, 'vehicule' => $vehicule]
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour.',
                'error' => $e->getMessage()
            ], 500);
        }
    }



    //new re-immatriculation
    public function showNewPdcReImmatriculation()
    {
        $typeServices = DB::table('type_services')->where('id_service', 2)->get();
        return inertia('Pdc/ReImmatriculation/new', compact('typeServices'));
    }

    //add re-immatriculation
    public function showNewPdcReImmatriculationAddData($vin)
    {
        // dd($vin);
        // dd('Rti/Immatriculation/new/' . $id);
        return inertia('Pdc/ReImmatriculation/components/createForm', ['vin' => $vin]);
    }

    //-----------------post immatriculation---------------//

    //show post immatriculation
    public function showPdcPostImmatriculation()
    {
        return inertia('Pdc/PostImmatriculation/index');
    }

    public function showPdcPostImmatriculationSelect()
    {
        return inertia('Pdc/PostImmatriculation/selectService');
    }


    //get post immatriculation data
    public function getPdcPostImmatriculationData(Request $request)
    {
        $query = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_documents',
            'r_dossier_services',
            'r_dossier_services.r_service_types',
            'r_dossier_transactions',
            'r_dossier_demande_modification_validee'
        ])->where('id_service', 3);

        $filtre_per_page = $request->input('filtre_per_page', 10);
        $statut = $request->input('statut');
        $filtre_type = $request->input('filtre_type');
        $search_data = $request->input('search_data');
        $date_start = $request->input('date_start');
        $date_end = $request->input('date_end');

        // Filtre par VIN (via search_data) et num_chrono
        if ($search_data) {
            $query->where(function ($q) use ($search_data) {
                $q->whereIn('id_vehicule', function ($sub) use ($search_data) {
                    $sub->select('id')->from('vehicules')->where('vin', 'like', "%{$search_data}%");
                })
                    ->orWhere('num_chrono', 'like', "%{$search_data}%");
            });
        }

        // Filtre par statut
        if ($statut) {
            $query->where("statut", $statut);
        }

        // Filtre par date de création (created_at)
        if ($date_start && $date_end) {
            // On s'assure que ce sont des dates valides
            try {
                // $start = Carbon::parse($date_start)->startOfDay();
                //  $end = Carbon::parse($date_end)->endOfDay();
                $start = $date_start;
                $end = $date_end;

                $query->whereBetween('date_creation', [$start, $end]);
            } catch (\Exception $e) {
                // Optionnel : log ou ignorer si erreur de date
            }
        }

        $dossiers = $query->latest()->paginate($filtre_per_page);

        return response()->json([
            'dossiers' => $dossiers,
            'filtres' => $request->only(
                "filtre_per_page",
                "statut",
                "search_data",
                "filtre_type",
                "date_start",
                "date_end"
            )
        ]);
    }
    //new post-immatriculation
    public function showNewPdcPostImmatriculation()
    {

        // $typeServices = DB::table('type_services')->where('id_service', 3)->get();
        $typeServices = DB::table('detail_type_services')->where('id_service', 3)->get();

        return inertia('Pdc/PostImmatriculation/new', compact('typeServices'));
    }
    //add post-immatriculation
    public function showNewPdcPostImmatriculationAddData($vin)
    {
        // 
        $vehicule = Vehicule::where('vin', $vin)->first();
        if (!$vehicule) {
            abort(404, 'Véhicule non rencontré');
        }

        $client = $vehicule->r_vehicule_client;
        $entreprise = $vehicule->entreprise_id ? Entreprise::find($vehicule->entreprise_id) : null;
        // Récupérer l'entreprise si elle existe
        $entreprise = $vehicule->entreprise_id ? Entreprise::find($vehicule->entreprise_id) : null;

        $data = [
            'immatriculation' => [
                'id' => $vehicule->id,
                'type_personne' => $vehicule->physique_morale == 1 ? 'Physique' : 'Morale',
                'civilite' => $client->civilite ?? null,
                'firstname' => $client->nom ?? null,
                'lastname' => $client->prenom ?? null,
                'phone' => $client->telephone ?? null,
                'adresse' => $client->adresse ?? null,
                'DateNaissance' => $client->date_naissance ?? null,
                'villeNaissance' => $client->ville_naissance ?? null,
                'email' => $client->email ?? null,
                'district' => $client->district_client ?? null,
                'prefecture' => $entreprise->prefecture ?? null,
                'sousPrefecture' => $entreprise->sous_prefecture ?? null,
                'region' => null,

                // Informations véhicule
                'vin' => $vehicule->vin,
                'marqueVehicule' => ['id' => $vehicule->marque_id, 'nom' => $vehicule->marque], // Adapté à votre structure
                'modelVehicule' => ['id' => $vehicule->model_id, 'nom' => $vehicule->modele],
                'couleurVehicule' => $vehicule->couleur,
                'carrosserie' => $vehicule->carrosserie,
                'typeTechnique' => $vehicule->type_technique,
                'typePersonne' => $vehicule->physique_morale,
                'type' => $vehicule->physique_morale == 1 ? 'Physique' : 'Morale',
                'genre' => $vehicule->genre_vehicule,
                'ptac' => $vehicule->poids_total_charge,
                'pu' => $vehicule->poids_utile,
                'pv' => $vehicule->poids_vide,
                'puissance' => $vehicule->puissance_administrative,
                'placesAssises' => $vehicule->places_assises,
                'usage' => $vehicule->usage_vehicule,
                'sourcesEnergie' => $vehicule->source_energie,
                'nombreEssieux' => $vehicule->nombre_essieux,
                'codeRegion' => $vehicule->code_de_region,
                'DateCirculation' => $vehicule->date_mise_circulation,
                'AnneeProduction' => $vehicule->annee_production,

                // Informations entreprise (si morale)
                'nomEntreprise' => $entreprise->nom_entreprise ?? null,
                'registreCommerce' => $entreprise->registre_commerce ?? null,
                'representantLegal' => $entreprise->nom_representant_legal ?? null,
                'numeroTelephone' => $entreprise->telephone_representant_legal ?? null,
                'compteContribuable' => $entreprise->compte_contribuale ?? null,
                'DateNaissanceRepresantant' => $entreprise->date_de_naissance_representant_legal ?? null,
                'ProfessionRepresantant' => $entreprise->profession_representant_legal ?? null,
                'gage' => $vehicule->gage ?? null,
            ],
            'marques' => DB::table('marque')->get(), // Vous devrez importer le modèle Marque
            'modeles' => $vehicule->model_id ? DB::table('model')->where('marque_id', $vehicule->marque_id)->get() : []
        ];

        $typeServices = DB::table('type_services')->get();

        return inertia('Pdc/PostImmatriculation/components/editForm', ['entreprise' => $entreprise, 'vehicule' => $vehicule, 'client' => $client, 'data' => $data, 'typeServices' => $typeServices]);
    }

    public function showPdcPostImmatriculationModificationLog1($id)
    {
        $dossier = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_services',
            'r_dossier_services.r_service_types'
        ])->findOrFail($id);
        $log_id = $dossier->modification_log_id;
        $log = DB::table('modification_logs')->where('id', $log_id)->first();
        if ($log) {
            $old = json_decode($log->old_values, true);
            $new = json_decode($log->new_values, true);
        } else {
            $old = $new = [];
        }

        return inertia('Pdc/PostImmatriculation/components/viewLog', ['log' => $log, 'old' => $old, 'new' => $new]);
    }

    public function showPdcPostImmatriculationModificationLog($id)
    {
        $dossiers = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_documents',
            'r_dossier_services',
            'r_dossier_services.r_service_types',
            'r_dossier_transactions',
        ])->findOrFail($id);

        if (!$dossiers) {
            abort(404, 'Dossier non trouvé');
        }
        $log_id = $dossiers->modification_log_id;
        $log = DB::table('modification_logs')->where('id', $log_id)->first();
        if ($log) {
            $old = json_decode($log->old_values, true);
            $new = json_decode($log->new_values, true);
        } else {
            $old = $new = [];
        }

        return inertia('Pdc/PostImmatriculation/components/viewLog', [
            'dossier' => $dossiers,
            'log' => $log,
            'old' => $old,
            'new' => $new
        ]);
    }


    public function savePostImmatriculationDraft(Request $request, $vehiculeId)
    {
        // dd($request->all());
        $typePersonne = $request->input('typePersonne') ?? $request->input('type');
        $isEntreprise = ($typePersonne && $typePersonne != 'Physique');

        // Récupération des modèles
        $vehicule = Vehicule::findOrFail($vehiculeId);
        $client = $vehicule->r_vehicule_client;
        $entreprise = $vehicule->r_vehicule_entreprise;
        if (!$entreprise && !empty($vehicule->entreprise_id)) {
            $entreprise = Entreprise::find($vehicule->entreprise_id);
        }

        // Préparer les données comme avant
        $donneesClient = [
            'nom' => $request->input('firstname'),
            'prenom' => $request->input('lastname'),
            'date_naissance' => $request->input('DateNaissance'),
            'ville_naissance' => $request->input('villeNaissance'),
            'adresse' => $request->input('adresse'),
            'district_client' => $request->input('district'),
            'prefecture_client' => $request->input('prefecture'),
            'sous_prefecture_client' => $request->input('sousPrefecture'),
            'telephone' => $request->input('phone'),
            'email' => $request->input('email'),
            'civilite' => $request->input('sex'),
        ];

        if ($isEntreprise) {
            // Pour une entreprise, les informations client ne sont pas obligatoires (repli sur '0' ou données entreprise)
            $donneesClient['nom'] = $donneesClient['nom'] ?: ($request->input('nomEntreprise') ?: '0');
            $donneesClient['prenom'] = $donneesClient['prenom'] ?: '0';
            $donneesClient['telephone'] = $donneesClient['telephone'] ?: ($request->input('numeroTelephone') ?: '0');
            $donneesClient['adresse'] = $donneesClient['adresse'] ?: ($request->input('prefecture') ?: '0');
            $donneesClient['date_naissance'] = $donneesClient['date_naissance'] ?: ($request->input('dateNaissanceRepresantant', $request->input('DateNaissanceRepresantant')) ?: '01-01-2000');
            $donneesClient['ville_naissance'] = $donneesClient['ville_naissance'] ?: ($request->input('sousPrefecture') ?: '0');
        }

        $donneesEntreprise = null;
        if ($isEntreprise) {
            $donneesEntreprise = [
                'id' => $entreprise?->id,
                'nom_entreprise' => $request->input('nomEntreprise'),
                'nom_representant_legal' => $request->input('representantLegal'),
                'telephone_representant_legal' => $request->input('numeroTelephone'),
                'registre_commerce' => $request->input('registreCommerce'),
                'compte_contribuale' => $request->input('compteContribuable'),
                'prefecture' => $request->input('prefecture'),
                'sous_prefecture' => $request->input('sousPrefecture'),
                'region' => $request->input('region'),
                'date_de_naissance_representant_legal' => $request->input('dateNaissanceRepresantant', $request->input('DateNaissanceRepresantant')),
                'profession_representant_legal' => $request->input('professionRepresantant', $request->input('ProfessionRepresantant')),
            ];

            if (!$entreprise && $request->filled('nomEntreprise')) {
                $entreprise = Entreprise::create(array_filter($donneesEntreprise));
                $donneesEntreprise['id'] = $entreprise->id;
            } elseif ($entreprise) {
                $entreprise->update(array_filter($donneesEntreprise));
            }
        }

        // Résolution de la marque et du modèle.
        // Certains véhicules importés n'ont pas de marque_id / model_id (seulement les libellés).
        $marqueRequest = $request->input('marqueVehicule');
        $modelRequest = $request->input('modelVehicule');

        $marqueNom = is_array($marqueRequest) ? ($marqueRequest['nom'] ?? null) : null;
        $marqueNom = $marqueNom ?: $vehicule->marque;
        $marqueId = is_array($marqueRequest) ? ($marqueRequest['id'] ?? null) : null;
        if (empty($marqueId) && $marqueNom) {
            $marqueId = DB::table('marque')->where('nom', $marqueNom)->value('id');
        }

        $modeleNom = is_array($modelRequest) ? ($modelRequest['nom'] ?? null) : null;
        $modeleNom = $modeleNom ?: $vehicule->modele;
        $modeleId = is_array($modelRequest) ? ($modelRequest['id'] ?? null) : null;
        if (empty($modeleId) && $modeleNom) {
            $modeleQuery = DB::table('model')->where('nom', $modeleNom);
            if ($marqueId) {
                $modeleQuery->where('marque_id', $marqueId);
            }
            $modeleId = $modeleQuery->value('id');
        }

        // Anciennes valeurs (avant toute création éventuelle de client)
        $oldClient = $client ? $client->toArray() : [];

        // Un véhicule importé peut ne pas encore avoir de client : on le crée
        // pour que le dossier soit exploitable lors de la validation.
        if (!$client) {
            if (!$isEntreprise) {
                if (!$request->filled('firstname') || !$request->filled('lastname')) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Le nom et le prénom du client sont obligatoires.',
                    ], 422);
                }

                $client = Client::create(array_merge($donneesClient, [
                    'password' => generateStrongPassword(8),
                    'statut' => 1,
                    'validite' => now()->addMonths(3),
                ]));
            } else {
                // Pour une entreprise : informations du client non obligatoires
                if ($request->filled('firstname') && $request->filled('lastname') && $request->input('firstname') !== '0') {
                    $client = Client::create(array_merge($donneesClient, [
                        'password' => generateStrongPassword(8),
                        'statut' => 1,
                        'validite' => now()->addMonths(3),
                    ]));
                }
            }
        }

        $donneesClient['id'] = $client?->id;

        $donneesVehicule = [
            'id' => $vehicule->id,
            'annee_production' => $request->input('anneeProduction', $request->input('AnneeProduction')),
            'vin' => $request->input('vin'),
            'marque' => $marqueNom,
            'modele' => $modeleNom,
            'couleur' => $request->input('couleurVehicule'),
            'source_energie' => $request->input('sourcesEnergie'),
            'genre_vehicule' => $request->input('genre'),
            'poids_total_charge' => $request->input('ptac'),
            'poids_utile' => $request->input('pu'),
            'poids_vide' => $request->input('pv'),
            'puissance_administrative' => $request->input('puissance'),
            'places_assises' => intval(preg_replace('/\D/', '', (string) $request->input('placesAssises'))),
            'nombre_essieux' => intval(preg_replace('/\D/', '', (string) $request->input('nombreEssieux'))),
            'date_mise_circulation' => $request->input('dateCirculation', $request->input('DateCirculation')),
            'carrosserie' => $request->input('carrosserie'),
            'type_technique' => $request->input('typeTechnique'),
            'code_de_region' => $request->input('codeRegion'),
            'usage_vehicule' => $request->input('usage'),
            'physique_morale' => $typePersonne,
            'model_id' => $modeleId,
            'marque_id' => $marqueId,
            'entreprise_id' => $isEntreprise && $entreprise ? $entreprise->id : $vehicule->entreprise_id,
            'id_client' => $client?->id,
            'gage' => $request->input('gage') === 'gage' ? 'gage' : null,
        ];

        // Mettre à jour les liaisons du véhicule si entreprise
        if ($isEntreprise && $entreprise) {
            $vehicule->entreprise_id = $entreprise->id;
        }
        $vehicule->physique_morale = $typePersonne;
        if ($client) {
            $vehicule->id_client = $client->id;
        }
        $vehicule->save();

        // Création du log
        $modification_log = ModificationLog::create([
            'model_type' => 'global',
            'model_id' => $vehicule->id,
            'user_id' => getConnectedUserId(),
            'old_values' => json_encode([
                'vehicule' => $vehicule->toArray(),
                'client' => $oldClient,
                'entreprise' => $entreprise ? $entreprise->toArray() : null,
            ], JSON_UNESCAPED_UNICODE),
            'new_values' => json_encode([
                'vehicule' => $donneesVehicule,
                'client' => $donneesClient,
                'entreprise' => $donneesEntreprise,
            ], JSON_UNESCAPED_UNICODE),
        ]);

        // Créer le dossier directement
        $selected = $request->selected ?? [];
        $mutation = $request->mutation ?? [];
        if (!is_array($mutation))
            $mutation = [$mutation];
        $detail = array_merge($selected, $mutation);

        $dossier = Dossier::create([
            'id_vehicule' => $vehicule->id,
            'id_user' => getConnectedUserId(),
            'id_client' => $client?->id,
            'id_service' => 3, // post immatriculation
            'detail' => json_encode($detail, JSON_UNESCAPED_UNICODE),
            'id_site' => getIdSite(),
            'modification_log_id' => $modification_log->id,
            'statut' => 1, // en cours
            'num_chrono' => generateChronoNumber('POST'),
            'date_creation' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Informations enregistré avec success.',
            'modification_log_id' => $modification_log->id,
            'dossier_id' => $dossier->id,
        ]);
    }




    public function validatePostImmatriculation($modificationLogId)
    {
        $log = ModificationLog::findOrFail($modificationLogId);
        $newValues = json_decode($log->new_values, true);

        DB::beginTransaction();
        try {
            $vehicule = Vehicule::findOrFail($newValues['vehicule']['id'] ?? $log->model_id);

            // Mise à jour (ou création) du client
            $client = null;
            if (!empty($newValues['client'])) {
                $clientData = $newValues['client'];
                $clientId = $clientData['id'] ?? null;
                unset($clientData['id']);

                $client = $clientId
                    ? Client::find($clientId)
                    : $vehicule->r_vehicule_client;

                if ($client) {
                    $client->update($clientData);
                } else {
                    $client = Client::create(array_merge($clientData, [
                        'password' => generateStrongPassword(8),
                        'statut' => 1,
                        'validite' => now()->addMonths(3),
                    ]));
                }

                $vehicule->id_client = $client->id;
            }

            // Mise à jour entreprise si nécessaire
            $entreprise = null;
            if (!empty($newValues['entreprise'])) {
                $entrepriseData = $newValues['entreprise'];
                $entrepriseId = $entrepriseData['id'] ?? null;
                unset($entrepriseData['id']);

                $entreprise = $entrepriseId
                    ? Entreprise::find($entrepriseId)
                    : $vehicule->r_vehicule_entreprise;

                if ($entreprise) {
                    $entreprise->update($entrepriseData);
                } else {
                    $entreprise = Entreprise::create($entrepriseData);
                }

                $vehicule->entreprise_id = $entreprise->id;
            }

            // Mise à jour véhicule
            $vehiculeData = $newValues['vehicule'];
            unset($vehiculeData['id']);
            $vehicule->update($vehiculeData);
            $vehicule->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Données réelles mises à jour avec succès.',
                'vehicule' => $vehicule,
                'client' => $client,
                'entreprise' => $entreprise ?? null,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la validation.',
                'error' => $e->getMessage()
            ], 500);
        }
    }


    public function showReceiptPdcPostImmatriculation($id)
    {
        //rechercher le dossier qui a id $id et le retourner
        $dossier = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_services',
            'r_dossier_services.r_service_types'
        ])->findOrFail($id);

        $vehicule = $dossier->r_dossier_vehicule;
        $client = $dossier->r_dossier_client;
        // Récupérer l'entreprise si elle existe
        $entreprise = $vehicule->entreprise_id ? Entreprise::find($vehicule->entreprise_id) : null;
        $data = [
            'receipt' => [
                'num_immatriculation' => $vehicule->num_immatriculation,
                'vin' => $vehicule->vin,
                'marqueVehicule' => ['id' => $vehicule->marque_id, 'nom' => $vehicule->marque], // Adapté à votre structure
                'modelVehicule' => ['id' => $vehicule->model_id, 'nom' => $vehicule->modele],
            ],
        ];

        // return response()->json($data);

        return inertia('Pdc/PostImmatriculation/components/receipt', ['dossier' => $dossier, 'entreprise' => $entreprise, 'vehicule' => $vehicule, 'client' => $client, 'data' => $data]);
    }

    //------------------duplicata----------------------//
    //show duplicata
    public function showPdcDuplicata()
    {
        return inertia('Pdc/Duplicata/index');
    }

    public function showPdcDuplicataSelect()
    {
        return inertia('Pdc/Duplicata/selectService');
    }

    //get immatriculation data
    public function getPdcDuplicataData(Request $request)
    {
        $query = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_documents',
            'r_dossier_services',
            'r_dossier_services.r_service_types',
            'r_dossier_transactions',
            'r_dossier_demande_modification_validee'
        ])->where('id_service', 4);

        $filtre_per_page = $request->input('filtre_per_page', 10);
        $statut = $request->input('statut');
        $filtre_type = $request->input('filtre_type');
        $search_data = $request->input('search_data');
        $date_start = $request->input('date_start');
        $date_end = $request->input('date_end');

        // Filtre par VIN (via search_data)
        if ($search_data) {
            $query->where(function ($q) use ($search_data) {
                $q->whereIn('id_vehicule', function ($sub) use ($search_data) {
                    $sub->select('id')->from('vehicules')->where('vin', 'like', "%{$search_data}%");
                })
                    ->orWhere('num_chrono', 'like', "%{$search_data}%");
            });
        }


        // Filtre par statut
        if ($statut) {
            $query->where("statut", $statut);
        }

        // Filtre par date de création (created_at)
        if ($date_start && $date_end) {
            // On s'assure que ce sont des dates valides
            try {
                $start = $date_start;
                $end = $date_end;
                $query->whereBetween('date_creation', [$start, $end]);
            } catch (\Exception $e) {
                // Optionnel : log ou ignorer si erreur de date
            }
        }

        $dossiers = $query->latest()->paginate($filtre_per_page);

        return response()->json([
            'dossiers' => $dossiers,
            'filtres' => $request->only(
                "filtre_per_page",
                "statut",
                "search_data",
                "filtre_type",
                "date_start",
                "date_end"
            )
        ]);
    }

    //savePdcImmatriculationData
    // Assurez-vous d'importer le modèle Client icila1

    public function savePdcDuplicataData(Request $request)
    {
        // dd($request->all());
        $postImtData = $request->input('postImtData');
        $payload = $request->input('payload') ?? [];

        $vehicule_id = $payload['vehicule_id'] ?? null;
        $detailPayload = $payload['detail'] ?? [];
        $client_id = $payload['client_id'] ?? null;

        // récupération selected
        $selected = $request->input('selected.0.id');
        $selected = $selected ? [$selected] : [];

        //PostImtData selected
        $postImtSelected = $postImtData['selected'] ?? [];
        $postImtSelected = $postImtSelected ? [$postImtSelected] : [];
        // dd($postImtSelected);

        // $mutation = $postImtData['mutation'] ?? null;

        // if (!is_array($mutation)) {
        //     $mutation = $mutation ? [$mutation] : [];
        // }

        $validated = $request->validate([
            'payload.vehicule_id' => 'required|integer|exists:vehicules,id',
            'payload.detail' => 'required|array|min:1',
            // Un véhicule importé peut ne pas avoir de client : le duplicata
            // doit malgré tout pouvoir être créé.
            'payload.client_id' => 'nullable|integer|exists:clients,id',
        ]);

        // Vérifier duplicata existant
        $existingDossier = Dossier::where('id_service', 4)
            ->where('id_vehicule', $validated['payload']['vehicule_id'])
            ->whereIn('statut', [1, 4])
            ->first();

        if ($existingDossier) {
            return response()->json([
                'success' => false,
                'message' => 'Oups! un duplicata est déjà en cours pour ce véhicule.'
            ], 409);
        }

        try {

            DB::beginTransaction();

            $vehicule = Vehicule::findOrFail($vehicule_id);
            $client = $vehicule->r_vehicule_client;
            $entreprise = $vehicule->r_vehicule_entreprise;

            $dossierPost = null;
            $modification_log = null;

            /*
        |--------------------------------------------------------------------------
        | POST IMMATRICULATION (OPTIONNEL)
        |--------------------------------------------------------------------------
        */

            if (!empty($postImtData)) {

                $typePersonne = $postImtData['typePersonne'] ?? 'Physique';

                /*
            |--------------------------------------------------------------------------
            | CLIENT
            |--------------------------------------------------------------------------
            */

                $donneesClient = [
                    'nom' => $postImtData['firstname'] ?? null,
                    'prenom' => $postImtData['lastname'] ?? null,
                    'date_naissance' => $postImtData['DateNaissance'] ?? null,
                    'ville_naissance' => $postImtData['villeNaissance'] ?? null,
                    'adresse' => $postImtData['adresse'] ?? null,
                    'district_client' => $postImtData['district'] ?? null,
                    'prefecture_client' => $postImtData['prefecture'] ?? null,
                    'sous_prefecture_client' => $postImtData['sousPrefecture'] ?? null,
                    'telephone' => $postImtData['phone'] ?? null,
                    'email' => $postImtData['email'] ?? null,
                    'civilite' => $postImtData['sex'] ?? null,
                ];

                $oldClientData = $client ? $client->getOriginal() : [];

                if ($client) {
                    $client->update($donneesClient);
                } elseif (!empty($donneesClient['nom']) && !empty($donneesClient['prenom'])) {
                    $client = Client::create(array_merge($donneesClient, [
                        'password' => generateStrongPassword(8),
                        'statut' => 1,
                        'validite' => now()->addMonths(3),
                    ]));
                }

                if ($client) {
                    $donneesClient['id'] = $client->id;
                }

                /*
            |--------------------------------------------------------------------------
            | ENTREPRISE (PERSONNE MORALE)
            |--------------------------------------------------------------------------
            */

                $oldEntrepriseData = null;
                $donneesEntreprise = null;

                if ($typePersonne != 'Physique') {

                    $donneesEntreprise = [
                        'id' => $entreprise?->id,
                        'nom_entreprise' => $postImtData['nomEntreprise'] ?? null,
                        'nom_representant_legal' => $postImtData['representantLegal'] ?? null,
                        'telephone_representant_legal' => $postImtData['numeroTelephone'] ?? null,
                        'registre_commerce' => $postImtData['registreCommerce'] ?? null,
                        'compte_contribuale' => $postImtData['compteContribuable'] ?? null,
                        'prefecture' => $postImtData['prefecture'] ?? null,
                        'sous_prefecture' => $postImtData['sousPrefecture'] ?? null,
                        'region' => $postImtData['region'] ?? null,
                        'date_de_naissance_representant_legal' => $postImtData['dateNaissanceRepresantant'] ?? $postImtData['DateNaissanceRepresantant'] ?? null,
                        'profession_representant_legal' => $postImtData['professionRepresantant'] ?? $postImtData['ProfessionRepresantant'] ?? null,
                    ];

                    if (!$entreprise) {
                        $entreprise = Entreprise::create($donneesEntreprise);
                    } else {
                        $oldEntrepriseData = $entreprise->getOriginal();
                        $entreprise->update($donneesEntreprise);
                    }
                }

                /*
            |--------------------------------------------------------------------------
            | VEHICULE
            |--------------------------------------------------------------------------
            */

                // Résolution de la marque et du modèle (véhicules importés sans IDs)
                $marqueRequest = $postImtData['marqueVehicule'] ?? null;
                $modelRequest = $postImtData['modelVehicule'] ?? null;

                $marqueNom = is_array($marqueRequest) ? ($marqueRequest['nom'] ?? null) : null;
                $marqueNom = $marqueNom ?: $vehicule->marque;
                $marqueId = is_array($marqueRequest) ? ($marqueRequest['id'] ?? null) : null;
                if (empty($marqueId) && $marqueNom) {
                    $marqueId = DB::table('marque')->where('nom', $marqueNom)->value('id');
                }

                $modeleNom = is_array($modelRequest) ? ($modelRequest['nom'] ?? null) : null;
                $modeleNom = $modeleNom ?: $vehicule->modele;
                $modeleId = is_array($modelRequest) ? ($modelRequest['id'] ?? null) : null;
                if (empty($modeleId) && $modeleNom) {
                    $modeleQuery = DB::table('model')->where('nom', $modeleNom);
                    if ($marqueId) {
                        $modeleQuery->where('marque_id', $marqueId);
                    }
                    $modeleId = $modeleQuery->value('id');
                }

                $donneesVehicule = [

                    'id' => $vehicule->id,
                    'annee_production' => $postImtData['AnneeProduction'] ?? $postImtData['anneeProduction'] ?? null,
                    'vin' => $postImtData['vin'] ?? null,
                    'marque' => $marqueNom,
                    'modele' => $modeleNom,
                    'couleur' => $postImtData['couleurVehicule'] ?? null,
                    'source_energie' => $postImtData['sourcesEnergie'] ?? null,
                    'genre_vehicule' => $postImtData['genre'] ?? null,
                    'poids_total_charge' => $postImtData['ptac'] ?? null,
                    'poids_utile' => $postImtData['pu'] ?? null,
                    'poids_vide' => $postImtData['pv'] ?? null,
                    'puissance_administrative' => $postImtData['puissance'] ?? null,

                    'places_assises' => intval(preg_replace('/\D/', '', (string) ($postImtData['placesAssises'] ?? '0'))),
                    'nombre_essieux' => intval(preg_replace('/\D/', '', (string) ($postImtData['nombreEssieux'] ?? '0'))),

                    'date_mise_circulation' => $postImtData['DateCirculation'] ?? $postImtData['dateCirculation'] ?? null,

                    'carrosserie' => $postImtData['carrosserie'] ?? null,
                    'type_technique' => $postImtData['typeTechnique'] ?? null,
                    'code_de_region' => $postImtData['codeRegion'] ?? null,
                    'usage_vehicule' => $postImtData['usage'] ?? null,

                    'physique_morale' => $typePersonne,

                    'model_id' => $modeleId,
                    'marque_id' => $marqueId,
                    'id_client' => $client?->id,

                    'entreprise_id' => $typePersonne != 'Physique' && $entreprise
                        ? $entreprise->id
                        : null,
                ];

                $oldVehiculeData = $vehicule->getOriginal();
                $vehicule->update($donneesVehicule);

                /*
            |--------------------------------------------------------------------------
            | LOG
            |--------------------------------------------------------------------------
            */

                $modification_log = ModificationLog::create([
                    'model_type' => 'global',
                    'model_id' => $vehicule->id,
                    'user_id' => getConnectedUserId(),

                    'old_values' => json_encode([
                        'vehicule' => $oldVehiculeData,
                        'client' => $oldClientData,
                        'entreprise' => $oldEntrepriseData,
                    ], JSON_UNESCAPED_UNICODE),

                    'new_values' => json_encode([
                        'vehicule' => $donneesVehicule,
                        'client' => $donneesClient,
                        'entreprise' => $donneesEntreprise,
                    ], JSON_UNESCAPED_UNICODE),
                ]);

                /*
            |--------------------------------------------------------------------------
            | DOSSIER POST IMMATRICULATION
            |--------------------------------------------------------------------------
            */
                // Remplacez cette ligne :
                // $detail = array_merge($postImtSelected);
                // Par :
                $detail = $postImtSelected[0] ?? []; // ou $postImtSelected si c'est déjà un tableau plat

                // Puis encodez en JSON
                $dossierPost = Dossier::create([
                    'id_vehicule' => $vehicule->id,
                    'id_user' => getConnectedUserId(),
                    'id_client' => $client?->id,
                    'id_service' => 3,
                    'detail' => json_encode($detail, JSON_UNESCAPED_UNICODE),
                    'id_site' => getIdSite(),
                    'est_lier' => 1,
                    'modification_log_id' => $modification_log->id,
                    'statut' => 1,
                    'num_chrono' => generateChronoNumber('POST'),
                    'date_creation' => now(),
                ]);
            }

            /*
        |--------------------------------------------------------------------------
        | DUPLICATA (TOUJOURS)
        |--------------------------------------------------------------------------
        */

            $detailDuplicata = !empty($detailPayload)
                ? $detailPayload
                : array_merge($selected);

            $dossierDuplicata = Dossier::create([
                'id_vehicule' => $vehicule->id,
                'id_user' => getConnectedUserId(),
                'num_chrono' => generateChronoNumber('DUPL'),
                'id_client' => $client_id ?? $client?->id,
                'id_site' => getIdSite(),
                'detail' => json_encode($detailDuplicata, JSON_UNESCAPED_UNICODE),
                'id_service' => 4,
                'statut' => 1,
                'id_dossier_lier' => $dossierPost ? $dossierPost->id : null,
                'date_creation' => now(),
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Enregistrement réussi.',
                'data' => $dossierDuplicata
            ], 201);
        } catch (\Throwable $e) {

            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }


    public function updatePdcDuplicataData(Request $request, $id)
    {
        $typePersonne = $request->input('typePersonne');
        $rules = PdcImmatriculationRules::rules($typePersonne);
        $messages = PdcImmatriculationMessages::messages($typePersonne);

        $validated = $request->validate($rules, $messages);

        try {
            DB::beginTransaction();

            $vehicule = Vehicule::findOrFail($id);
            $client = $vehicule->r_vehicule_client;
            $entreprise = $vehicule->r_vehicule_entreprise;

            $donneesClient = [
                'nom' => $request->input('firstname'),
                'prenom' => $request->input('lastname'),
                'date_naissance' => $request->input('DateNaissance'),
                'ville_naissance' => $request->input('villeNaissance'),
                'adresse' => $request->input('adresse'),
                'district_client' => $request->input('district'),
                'prefecture_client' => $request->input('prefecture'),
                'sous_prefecture_client' => $request->input('sousPrefecture'),
                'telephone' => $request->input('phone'),
                'email' => $request->input('email'),
                'civilite' => $request->input('sex'),
            ];

            if ($client) {
                $client->update($donneesClient);
            } elseif (!empty($donneesClient['nom']) && !empty($donneesClient['prenom'])) {
                $client = Client::create(array_merge($donneesClient, [
                    'password' => generateStrongPassword(8),
                    'statut' => 1,
                    'validite' => now()->addMonths(3),
                ]));
            }

            $modificationsEntreprise = [];

            if ($typePersonne && $typePersonne != 'Physique') {
                $donneesEntreprise = [
                    'nom_entreprise' => $request->input('nomEntreprise'),
                    'nom_representant_legal' => $request->input('representantLegal'),
                    'telephone_representant_legal' => $request->input('numeroTelephone'),
                    'registre_commerce' => $request->input('registreCommerce'),
                    'compte_contribuale' => $request->input('compteContribuable'),
                    'prefecture' => $request->input('prefecture'),
                    'sous_prefecture' => $request->input('sousPrefecture'),
                    'region' => $request->input('region'),
                    'date_de_naissance_representant_legal' => $request->input('dateNaissanceRepresantant', $request->input('DateNaissanceRepresantant')),
                    'profession_representant_legal' => $request->input('professionRepresantant', $request->input('ProfessionRepresantant')),
                ];

                if (!$entreprise) {
                    $entreprise = Entreprise::create($donneesEntreprise);
                } else {
                    $entreprise->fill($donneesEntreprise);
                    $modificationsEntreprise = $entreprise->getDirty();
                    $entreprise->update($donneesEntreprise);
                }
            }

            // Résolution de la marque et du modèle (véhicules importés sans IDs)
            $marqueRequest = $request->input('marqueVehicule');
            $modelRequest = $request->input('modelVehicule');

            $marqueNom = is_array($marqueRequest) ? ($marqueRequest['nom'] ?? null) : null;
            $marqueNom = $marqueNom ?: $vehicule->marque;
            $marqueId = is_array($marqueRequest) ? ($marqueRequest['id'] ?? null) : null;
            if (empty($marqueId) && $marqueNom) {
                $marqueId = DB::table('marque')->where('nom', $marqueNom)->value('id');
            }

            $modeleNom = is_array($modelRequest) ? ($modelRequest['nom'] ?? null) : null;
            $modeleNom = $modeleNom ?: $vehicule->modele;
            $modeleId = is_array($modelRequest) ? ($modelRequest['id'] ?? null) : null;
            if (empty($modeleId) && $modeleNom) {
                $modeleQuery = DB::table('model')->where('nom', $modeleNom);
                if ($marqueId) {
                    $modeleQuery->where('marque_id', $marqueId);
                }
                $modeleId = $modeleQuery->value('id');
            }

            $vehicule->update([
                'annee_production' => $request->input('anneeProduction', $request->input('AnneeProduction')),
                'vin' => $request->input('vin'),
                'marque' => $marqueNom,
                'modele' => $modeleNom,
                'couleur' => $request->input('couleurVehicule'),
                'source_energie' => $request->input('sourcesEnergie'),
                'genre_vehicule' => $request->input('genre'),
                'poids_total_charge' => $request->input('ptac'),
                'poids_utile' => $request->input('pu'),
                'poids_vide' => $request->input('pv'),
                'puissance_administrative' => $request->input('puissance'),
                'places_assises' => intval(preg_replace('/\D/', '', (string) $request->input('placesAssises'))),
                'nombre_essieux' => intval(preg_replace('/\D/', '', (string) $request->input('nombreEssieux'))),
                'date_mise_circulation' => $request->input('dateCirculation', $request->input('DateCirculation')),
                'carrosserie' => $request->input('carrosserie'),
                'type_technique' => $request->input('typeTechnique'),
                'code_de_region' => $request->input('codeRegion'),
                'usage_vehicule' => $request->input('usage'),
                'physique_morale' => $typePersonne != 'Physique' ? 2 : 1,
                'model_id' => $modeleId,
                'marque_id' => $marqueId,
                'id_client' => $client?->id,
                'entreprise_id' => $entreprise ? $entreprise->id : null
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Les informations ont été mises à jour avec succès.',
                'data' => ['modificationsEntreprise' => $modificationsEntreprise, 'vehicule' => $vehicule]
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour.',
                'error' => $e->getMessage()
            ], 500);
        }
    }


    //edit duplicata
    public function showEditDuplicata($id)
    {
        //rechercher le dossier qui a id $id et le retourner
        $dossier = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_services',
            'r_dossier_services.r_service_types'
        ])->findOrFail($id);

        $vehicule = $dossier->r_dossier_vehicule;
        $client = $dossier->r_dossier_client;

        // Récupérer l'entreprise si elle existe
        $entreprise = $vehicule->entreprise_id ? Entreprise::find($vehicule->entreprise_id) : null;

        $data = [
            'immatriculation' => [
                'id' => $vehicule->id,
                'type_personne' => $vehicule->physique_morale == 1 ? 'Physique' : 'Morale',
                'civilite' => $client->civilite ?? null,
                'firstname' => $client->nom ?? null,
                'lastname' => $client->prenom ?? null,
                'phone' => $client->telephone ?? null,
                'adresse' => $client->adresse ?? null,
                'DateNaissance' => $client->date_naissance ?? null,
                'villeNaissance' => $client->ville_naissance ?? null,
                'email' => $client->email ?? null,
                'district' => $client->district_client ?? null,


                // Informations véhicule
                'vin' => $vehicule->vin,
                'marqueVehicule' => ['id' => $vehicule->marque_id, 'nom' => $vehicule->marque], // Adapté à votre structure
                'modelVehicule' => ['id' => $vehicule->model_id, 'nom' => $vehicule->modele],
                'couleurVehicule' => $vehicule->couleur,
                'carrosserie' => $vehicule->carrosserie,
                'typeTechnique' => $vehicule->type_technique,
                'typePersonne' => $vehicule->physique_morale,
                'type' => $vehicule->physique_morale == 1 ? 'Physique' : 'Morale',
                'genre' => $vehicule->genre_vehicule,
                'ptac' => $vehicule->poids_total_charge,
                'pu' => $vehicule->poids_utile,
                'pv' => $vehicule->poids_vide,
                'puissance' => $vehicule->puissance_administrative,
                'placesAssises' => $vehicule->places_assises,
                'usage' => $vehicule->usage_vehicule,
                'sourcesEnergie' => $vehicule->source_energie,
                'nombreEssieux' => $vehicule->nombre_essieux,
                'codeRegion' => $vehicule->code_de_region,
                'DateCirculation' => $vehicule->date_mise_circulation,
                'AnneeProduction' => $vehicule->annee_production,

                // Informations entreprise (si morale)
                'nomEntreprise' => $entreprise->nom_entreprise ?? null,
                'registreCommerce' => $entreprise->registre_commerce ?? null,
                'representantLegal' => $entreprise->nom_representant_legal ?? null,
                'numeroTelephone' => $entreprise->telephone_representant_legal ?? null,
                'compteContribuable' => $entreprise->compte_contribuale ?? null,
                'DateNaissanceRepresantant' => $entreprise->date_de_naissance_representant_legal ?? null,
                'ProfessionRepresantant' => $entreprise->profession_representant_legal ?? null,
                'prefecture' => $entreprise->prefecture ?? null,
                'sousPrefecture' => $entreprise->sous_prefecture ?? null,
                'region' => null, //ici
                // 'marqueVehicule' => $vehicule->marque, // Adapté à votre structure
            ],
            'marques' => DB::table('marque')->get(), // Vous devrez importer le modèle Marque
            'modeles' => $vehicule->model_id ? DB::table('model')->where('marque_id', $vehicule->marque_id)->get() : []
        ];

        // return response()->json($data);

        return inertia('Pdc/Duplicata/components/editForm', ['dossier' => $dossier, 'entreprise' => $entreprise, 'vehicule' => $vehicule, 'client' => $client, 'data' => $data]);
    }
    public function showViewPdcDuplicata($id)
    {
        //rechercher le dossier qui a id $id et le retourner

        $dossier = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_services',
            'r_dossier_services.r_service_types'
        ])->findOrFail($id);

        $vehicule = $dossier->r_dossier_vehicule;
        $client = $dossier->r_dossier_client;

        // Récupérer l'entreprise si elle existe
        $entreprise = $vehicule->entreprise_id ? Entreprise::find($vehicule->entreprise_id) : null;

        $data = [
            'immatriculation' => [
                'id' => $vehicule->id,
                'type_personne' => $vehicule->physique_morale == 1 ? 'Physique' : 'Morale',
                'civilite' => $client->civilite ?? null,
                'firstname' => $client->nom ?? null,
                'lastname' => $client->prenom ?? null,
                'phone' => $client->telephone ?? null,
                'adresse' => $client->adresse ?? null,
                'DateNaissance' => $client->date_naissance ?? null,
                'villeNaissance' => $client->ville_naissance ?? null,
                'email' => $client->email ?? null,
                'district' => $client->district_client ?? null,
                'prefecture' => $entreprise->prefecture ?? null,
                'sousPrefecture' => $entreprise->sous_prefecture ?? null,
                'region' => null, //ici

                // Informations véhicule
                'vin' => $vehicule->vin,
                'marqueVehicule' => ['id' => $vehicule->marque_id, 'nom' => $vehicule->marque], // Adapté à votre structure
                'modelVehicule' => ['id' => $vehicule->model_id, 'nom' => $vehicule->modele],
                'couleurVehicule' => $vehicule->couleur,
                'carrosserie' => $vehicule->carrosserie,
                'typeTechnique' => $vehicule->type_technique,
                'typePersonne' => $vehicule->physique_morale,
                'type' => $vehicule->physique_morale == 1 ? 'Physique' : 'Morale',
                'genre' => $vehicule->genre_vehicule,
                'ptac' => $vehicule->poids_total_charge,
                'pu' => $vehicule->poids_utile,
                'pv' => $vehicule->poids_vide,
                'puissance' => $vehicule->puissance_administrative,
                'placesAssises' => $vehicule->places_assises,
                'usage' => $vehicule->usage_vehicule,
                'sourcesEnergie' => $vehicule->source_energie,
                'nombreEssieux' => $vehicule->nombre_essieux,
                'codeRegion' => $vehicule->code_de_region,
                'DateCirculation' => $vehicule->date_mise_circulation,
                'AnneeProduction' => $vehicule->annee_production,

                // Informations entreprise (si morale)
                'nomEntreprise' => $entreprise->nom_entreprise ?? null,
                'registreCommerce' => $entreprise->registre_commerce ?? null,
                'representantLegal' => $entreprise->nom_representant_legal ?? null,
                'numeroTelephone' => $entreprise->telephone_representant_legal ?? null,
                'compteContribuable' => $entreprise->compte_contribuale ?? null,
                'DateNaissanceRepresantant' => $entreprise->date_de_naissance_representant_legal ?? null,
                'ProfessionRepresantant' => $entreprise->profession_representant_legal ?? null,
                // 'marqueVehicule' => $vehicule->marque, // Adapté à votre structure
            ],
            'marques' => DB::table('marque')->get(), // Vous devrez importer le modèle Marque
            'modeles' => $vehicule->model_id ? DB::table('model')->where('marque_id', $vehicule->marque_id)->get() : []
        ];

        // return response()->json($data);

        return inertia('Pdc/Duplicata/components/viewForm', ['dossier' => $dossier, 'entreprise' => $entreprise, 'vehicule' => $vehicule, 'client' => $client, 'data' => $data]);
    }
    public function showReceiptPdcDuplicata($id)
    {
        // Charger le dossier principal
        $dossier = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_services',
            'r_dossier_services.r_service_types'
        ])->findOrFail($id);

        // Charger le dossier lié (post-immatriculation) seulement s'il existe
        $dossier_lier = null;

        if (!empty($dossier->id_dossier_lier)) {
            $dossier_lier = Dossier::with([
                'r_dossier_vehicule',
                'r_dossier_user',
                'r_dossier_client',
                'r_dossier_services',
                'r_dossier_services.r_service_types'
            ])->find($dossier->id_dossier_lier); // find() au lieu de findOrFail()
        }

        // Récupération véhicule / client
        $vehicule = $dossier->r_dossier_vehicule;
        $client = $dossier->r_dossier_client;

        // Charger l’entreprise seulement si elle existe. Le rattachement peut
        // être porté par le véhicule ou, à défaut, par le client.
        $entrepriseId = $vehicule?->entreprise_id ?: $client?->entreprise_id;
        $entreprise = $entrepriseId ? Entreprise::find($entrepriseId) : null;

        // Structure des données envoyées au reçu
        $data = [
            'receipt' => [
                'num_immatriculation' => $vehicule?->num_immatriculation,
                'vin' => $vehicule?->vin,
                'marqueVehicule' => [
                    'id' => $vehicule?->marque_id,
                    'nom' => $vehicule?->marque,
                ],
                'modelVehicule' => [
                    'id' => $vehicule?->model_id,
                    'nom' => $vehicule?->modele,
                ],
            ],
        ];

        return inertia('Pdc/Duplicata/components/receipt', [
            'dossier' => $dossier,
            'dossier_lier' => $dossier_lier,
            'entreprise' => $entreprise,
            'vehicule' => $vehicule,
            'client' => $client,
            'data' => $data,
        ]);
    }


    //new duplicata
    public function showNewPdcDuplicata()
    {
        return inertia('Pdc/Duplicata/new');
    }

    //add duplicata
    public function showNewPdcDuplicataAddData(Request $request)
    {
        // dd($request->all());
        $vin = $request->vin ?? null;
        $selected = $request->selected ?? [];
        $postImtData = $request->postImtData ?? null;
        $vehicule = Vehicule::with([
            'r_vehicule_client',
            'r_vehicule_entreprise',
        ])->where('vin', $vin)->first();

        if (!$vehicule) {
            abort(404, 'Véhicule non trouvé');
        }

        // dd('Rti/Immatriculation/new/' . $id);
        return inertia('Pdc/Duplicata/components/createForm', ['vehicule' => $vehicule, 'selected' => $selected, 'postImtData' => $postImtData]);
    }
    public function showViewPdcDuplicataData($vin)
    {
        // dd($vin);
        // Rechercher le véhicule avec ses relations
        $vehicule = Vehicule::with([
            'r_vehicule_client',
            'r_vehicule_entreprise',
        ])->where('vin', $vin)->first();

        // Si aucun véhicule trouvé, retourner une erreur 404
        if (!$vehicule) {
            abort(404, 'Véhicule non trouvé.');
        }

        // Récupérer le genre associé
        $genre = null;
        if (!empty($vehicule->genre_vehicule)) {
            $genre = DB::table('genre')
                ->where('nom', $vehicule->genre_vehicule)
                ->first();
        }

        // Retourner la vue Inertia avec les données
        return inertia('Pdc/Duplicata/components/detail', [
            'vehicule' => $vehicule,
            'vin' => $vin,
            'data' => [
                'immatriculation' => [
                    ...$vehicule->toArray(),
                    'genre' => $genre,
                ]
            ],
        ]);
    }

    public function showNewPdcDuplicataService($donne)
    {
        // dd($donne);
        // Décodage du JSON envoyé dans l’URL
        $donne = json_decode(urldecode($donne), true);

        // dd($donne['postImtData']);

        // Vérification sécurité : si le JSON n'est pas valide
        if (!$donne || !isset($donne['vinWithGenre'])) {
            abort(400, 'Paramètre invalide');
        }

        // Récupération vin + nb_plaque
        $vinWithGenre = $donne['vinWithGenre'];

        // Séparer vin et nb_plaque via _
        $vinParts = explode('_', $vinWithGenre);
        $vin = $vinParts[0] ?? null;
        if (!$vin) {
            abort(400, 'VIN invalide');
        }

        $vehicule = Vehicule::where('vin', $vin)->first();
        if (!$vehicule) {
            abort(404, 'Véhicule non trouvé');
        }

        $genre = $vehicule->genre_vehicule;
        $genreData = DB::table('genre')
            ->where('nom', $genre)
            ->first();

        $nb_plaque = $genreData->nb_plaque ?? $vehicule->nb_plaque ?? 1;
        // dd($genre, $nb_plaque);

        // Récupérer les élemnts de facture avec leurs détails
        $typeServices = DB::table('detail_type_services')
            ->where('id_service', 4)
            ->get();

        // Retour vers Inertia
        return inertia('Pdc/Duplicata/newService', [
            'typeServices' => $typeServices,
            'postImtData' => $donne['postImtData'] ?? null,
            'data' => [
                'vin' => $vin,
                'nb_plaque' => $nb_plaque,
                'genre' => $genre,
            ],
        ]);
    }

    public function showNewPdcDuplicataPost($vin)
    {
        // dd($vin); ici
        // $typeServices = DB::table('type_services')
        //     ->where('id_service', 3)
        //     ->whereNotIn('nom_type_service', ['Changement de Couleur', 'Usage', "Changement de zone (Code région)"])
        //     ->get();
        $typeServices = DB::table('detail_type_services')
            ->where('id_service', 3)
            ->whereNotIn('id', ['10', '25', "28"])
            // Les modifications globales (MORE1/MORE2) sont réservées au
            // parcours Post-immatriculation, pas au Duplicata > Post.
            ->where(function ($q) {
                $q->whereNull('code')->orWhereNotIn('code', ['MORE1', 'MORE2']);
            })
            ->get();

        return inertia('Pdc/Duplicata/newPost', ['typeServices' => $typeServices, 'vin' => $vin ?? null]);
    }

    public function showNewPdcDuplicataPostImmatriculationAddData(Request $request, $vin)
    {
        // dd($request->all(), $vin);
        // 
        $vehicule = Vehicule::where('vin', $vin)->first();
        if (!$vehicule) {
            abort(404, 'Véhicule non rencontré');
        }
        //selected
        $selected = $request->selected ?? [];
        $mutation = $request->mutation ?? null;

        $client = $vehicule->r_vehicule_client;
        $entreprise = $vehicule->entreprise_id ? Entreprise::find($vehicule->entreprise_id) : null;
        // Récupérer l'entreprise si elle existe
        $entreprise = $vehicule->entreprise_id ? Entreprise::find($vehicule->entreprise_id) : null;

        // On récupère le genre
        $genre = null;
        // dd($vehicule->genre_vehicule);
        if (!empty($vehicule->genre_vehicule)) {
            $genre = DB::table('genre')
                ->where('nom', $vehicule->genre_vehicule)
                ->first();
        }
        // dd($genre);

        $data = [
            'immatriculation' => [
                'id' => $vehicule->id,
                'type_personne' => $vehicule->physique_morale == 1 ? 'Physique' : 'Morale',
                'civilite' => $client->civilite ?? null,
                'firstname' => $client->nom ?? null,
                'lastname' => $client->prenom ?? null,
                'phone' => $client->telephone ?? null,
                'adresse' => $client->adresse ?? null,
                'DateNaissance' => $client->date_naissance ?? null,
                'villeNaissance' => $client->ville_naissance ?? null,
                'email' => $client->email ?? null,
                'district' => $client->district_client ?? null,
                'prefecture' => $entreprise->prefecture ?? null,
                'sousPrefecture' => $entreprise->sous_prefecture ?? null,
                'region' => null, //ici

                // Informations véhicule
                'vin' => $vehicule->vin,
                'marqueVehicule' => ['id' => $vehicule->marque_id, 'nom' => $vehicule->marque], // Adapté à votre structure
                'modelVehicule' => ['id' => $vehicule->model_id, 'nom' => $vehicule->modele],
                'couleurVehicule' => $vehicule->couleur,
                'carrosserie' => $vehicule->carrosserie,
                'typeTechnique' => $vehicule->type_technique,
                'typePersonne' => $vehicule->physique_morale,
                'type' => $vehicule->physique_morale == 1 ? 'Physique' : 'Morale',
                'genre' => $vehicule->genre_vehicule,
                'ptac' => $vehicule->poids_total_charge,
                'pu' => $vehicule->poids_utile,
                'pv' => $vehicule->poids_vide,
                'puissance' => $vehicule->puissance_administrative,
                'placesAssises' => $vehicule->places_assises,
                'usage' => $vehicule->usage_vehicule,
                'sourcesEnergie' => $vehicule->source_energie,
                'nombreEssieux' => $vehicule->nombre_essieux,
                'codeRegion' => $vehicule->code_de_region,
                'DateCirculation' => $vehicule->date_mise_circulation,
                'AnneeProduction' => $vehicule->annee_production,

                // Informations entreprise (si morale)
                'nomEntreprise' => $entreprise->nom_entreprise ?? null,
                'registreCommerce' => $entreprise->registre_commerce ?? null,
                'representantLegal' => $entreprise->nom_representant_legal ?? null,
                'numeroTelephone' => $entreprise->telephone_representant_legal ?? null,
                'compteContribuable' => $entreprise->compte_contribuale ?? null,
                'DateNaissanceRepresantant' => $entreprise->date_de_naissance_representant_legal ?? null,
                'ProfessionRepresantant' => $entreprise->profession_representant_legal ?? null,
                // 'marqueVehicule' => $vehicule->marque, // Adapté à votre structure
            ],
            'marques' => DB::table('marque')->get(), // Vous devrez importer le modèle Marque
            'modeles' => $vehicule->model_id ? DB::table('model')->where('marque_id', $vehicule->marque_id)->get() : []
        ];

        return inertia('Pdc/Duplicata/editPost', ['entreprise' => $entreprise, 'vehicule' => $vehicule, 'client' => $client, 'data' => $data, 'genreVehicule' => $genre, 'selected' => $selected, 'mutation' => $mutation]);
    }

    //correction
    //show immatriculation
    public function showPdcCorrection()
    {
        return inertia('Pdc/Correction/index');
    }

    //get immatriculation data
    public function getPdcCorrectionData(Request $request)
    {
        $query = Correction::with([
            'dossier.r_dossier_vehicule',
            'user',
            'site',
        ])->where('origine', 'caisse');

        $filtre_per_page = $request->input('filtre_per_page', 10);
        $statut = $request->input('statut');
        $filtre_type = $request->input('filtre_type');
        $search_data = $request->input('search_data');
        $date_start = $request->input('date_start');
        $date_end = $request->input('date_end');

        // Filtre par VIN (via search_data)
        // if ($search_data) {
        //     $vehicule = Vehicule::where('vin', 'like', "%{$search_data}%")->first();

        //     if ($vehicule) {
        //         $query->where('id_vehicule', $vehicule->id);
        //     } else {
        //         $query->whereRaw('0 = 1'); // Aucun résultat si pas de match
        //     }
        // }
        if ($search_data) {
            $query->where(function ($q) use ($search_data) {
                $q->whereIn('id_vehicule', function ($sub) use ($search_data) {
                    $sub->select('id')->from('vehicules')->where('vin', 'like', "%{$search_data}%");
                })
                    ->orWhere('num_chrono', 'like', "%{$search_data}%");
            });
        }


        // Filtre par statut
        if ($statut) {
            $query->where("statut", $statut);
        }

        // Filtre par date de création (created_at)
        if ($date_start && $date_end) {
            // On s'assure que ce sont des dates valides
            try {
                // $start = Carbon::parse($date_start)->startOfDay();
                //  $end = Carbon::parse($date_end)->endOfDay();
                $start = $date_start;
                $end = $date_end;

                $query->whereBetween('date_creation', [$start, $end]);
            } catch (\Exception $e) {
                // Optionnel : log ou ignorer si erreur de date
            }
        }

        $dossiers = $query->latest()->paginate($filtre_per_page);

        return response()->json([
            'dossiers' => $dossiers,
            'filtres' => $request->only(
                "filtre_per_page",
                "statut",
                "search_data",
                "filtre_type",
                "date_start",
                "date_end"
            )
        ]);
    }


    //gestion sites
    public function showPdcGestionSites()
    {
        return inertia('Pdc/GestionSite');
    }

    //gestion users
    public function showPdcGestionUsers()
    {
        return inertia('Pdc/GestionUtilisateur');
    }


    //Gestion Modification dossier primot pur encaissé les erreur DGTTC
    public function showPdcModification()
    {
        return inertia('Pdc/Modification/index');
    }

    public function showPdcModificationSelect()
    {
        return inertia('Pdc/Modification/selectService');
    }

    public function showNewPdcModification()
    {
        $genres = DB::table('genre')->orderBy('nom')->get();
        return inertia('Pdc/Modification/new', [
            'genres' => $genres,
        ]);
    }

    public function saveNewPdcModificationData(Request $request)
    {
        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'prenom' => 'required|string|max:255',
            'vin' => 'required|string|max:255',
            'num_chrono' => 'required|string|max:255',
            'genre' => 'required|string|max:255',
            'statut_plaque' => 'required|in:1,2',
        ], [
            'nom.required' => 'Le nom est obligatoire.',
            'prenom.required' => 'Le prénom est obligatoire.',
            'vin.required' => 'Le numéro de châssis est obligatoire.',
            'num_chrono.required' => 'Le N° Chrono est obligatoire.',
            'genre.required' => 'Le genre de véhicule est obligatoire.',
            'statut_plaque.required' => 'Le statut de la plaque est obligatoire.',
            'statut_plaque.in' => 'Le statut de la plaque doit être 1 (non posé) ou 2 (posé).',
        ]);

        // Récupérer nb_plaque depuis le genre
        $nbPlaque = DB::table('genre')
            ->where('nom', $validated['genre'])
            ->value('nb_plaque') ?? 0;

        // Créer ou récupérer le véhicule
        $vehicule = Vehicule::firstOrCreate(
            ['vin' => $validated['vin']],
            [
                'genre_vehicule' => $validated['genre'],
                'nb_plaque' => $nbPlaque,
            ]
        );

        // Créer le client
        $client = Client::create([
            'nom' => $validated['nom'],
            'prenom' => $validated['prenom'],
            'statut' => 1,
            'password' => generateStrongPassword(8),
            'validite' => Carbon::now()->addMonths(3),
        ]);

        // Créer le dossier
        $dossier = Dossier::create([
            'id_vehicule' => $vehicule->id,
            'id_client' => $client->id,
            'id_user' => auth()->id(),
            'id_service' => 7, // Modification
            'num_chrono' => $validated['num_chrono'],
            'detail' => '["48"]',
            'type' => "MODIFICATION",
            'id_site' => getIdSite(),
            'statut' => 1,
            'status_pose_plaque' => (int) $validated['statut_plaque'],
            'date_creation' => Carbon::now()->toDateString(),
        ]);

        return redirect()->route('show.pdc.modification')
            ->with('success', 'Dossier de modification créé avec succès.');
    }
    public function getPdcModificationData(Request $request)
    {
        $query = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_documents',
            'r_dossier_services',
            'r_dossier_services.r_service_types',
            'r_dossier_transactions'
        ])->where('id_service', 7);

        $filtre_per_page = $request->input('filtre_per_page', 10);
        $statut = $request->input('statut');
        $filtre_type = $request->input('filtre_type');
        $search_data = $request->input('search_data');
        $date_start = $request->input('date_start');
        $date_end = $request->input('date_end');

        // Filtre par VIN (via search_data)
        if ($search_data) {
            $query->where(function ($q) use ($search_data) {
                $q->whereIn('id_vehicule', function ($sub) use ($search_data) {
                    $sub->select('id')->from('vehicules')->where('vin', 'like', "%{$search_data}%");
                })
                    ->orWhere('num_chrono', 'like', "%{$search_data}%");
            });
        }


        // Filtre par statut
        if ($statut) {
            $query->where("statut", $statut);
        }

        // Filtre par date de création (created_at)
        if ($date_start && $date_end) {
            // On s'assure que ce sont des dates valides
            try {
                $start = $date_start;
                $end = $date_end;
                $query->whereBetween('date_creation', [$start, $end]);
            } catch (\Exception $e) {
                // Optionnel : log ou ignorer si erreur de date
            }
        }

        $dossiers = $query->latest()->paginate($filtre_per_page);

        return response()->json([
            'dossiers' => $dossiers,
            'filtres' => $request->only(
                "filtre_per_page",
                "statut",
                "search_data",
                "filtre_type",
                "date_start",
                "date_end"
            )
        ]);
    }

    public function showReceiptPdcModification($id)
    {
        // Charger le dossier principal
        $dossier = Dossier::with([
            'r_dossier_vehicule',
            'r_dossier_user',
            'r_dossier_client',
            'r_dossier_services',
            'r_dossier_services.r_service_types',
            'r_dossier_transactions',
        ])->findOrFail($id);


        // Charger le dossier lié (post-immatriculation) seulement s'il existe
        $dossier_lier = null;

        if (!empty($dossier->id_dossier_lier)) {
            $dossier_lier = Dossier::with([
                'r_dossier_vehicule',
                'r_dossier_user',
                'r_dossier_client',
                'r_dossier_services',
                'r_dossier_services.r_service_types'
            ])->find($dossier->id_dossier_lier); // find() au lieu de findOrFail()
        }

        // Récupération véhicule / client
        $vehicule = $dossier->r_dossier_vehicule;
        $client = $dossier->r_dossier_client;

        // Charger l’entreprise seulement si elle existe
        $entreprise = $vehicule->entreprise_id
            ? Entreprise::find($vehicule->entreprise_id)
            : null;

        // Structure des données envoyées au reçu
        $data = [
            'receipt' => [
                'num_immatriculation' => $vehicule->num_immatriculation,
                'vin' => $vehicule->vin,
                'marqueVehicule' => [
                    'id' => $vehicule->marque_id,
                    'nom' => $vehicule->marque,
                ],
                'modelVehicule' => [
                    'id' => $vehicule->model_id,
                    'nom' => $vehicule->modele,
                ],
            ],
        ];

        return inertia('Pdc/Modification/receipt', [
            'dossier' => $dossier,
            'dossier_lier' => $dossier_lier,
            'entreprise' => $entreprise,
            'vehicule' => $vehicule,
            'client' => $client,
            'data' => $data,
        ]);
    }

    //**************** FIN POOL DE CONTROLE *****************//

    /**
     * ID du service correspondant à un code métier (REI01, PRIM2, OPS01, ...).
     * Le code est posé par la migration du catalogue de ventilation.
     */
    private function getBillingServiceId(string $code): ?int
    {
        $id = DB::table('detail_type_services')->where('code', $code)->value('id');

        return $id ? (int) $id : null;
    }

    /**
     * Catégorie tarifaire déduite du genre du véhicule.
     */
    private function genreCategory(?string $genre): string
    {
        $genre = strtoupper((string) $genre);

        if (str_contains($genre, 'REMORQUE')) {
            return 'remorque';
        }

        if (str_contains($genre, 'MOTO')) {
            return 'moto';
        }

        return 'auto';
    }

    /**
     * API publique (sans authentification) : retourne les informations du dernier
     * dossier de réimmatriculation (id_service = 2) payé (statut_paiement = 2)
     * associé au VIN fourni.
     */
    public function getLastPaidReimatByVin(Request $request, ?string $vin = null)
    {
        $vin = trim((string) ($vin ?? $request->input('vin')));

        if ($vin === '') {
            return response()->json([
                'success' => false,
                'status' => 'VALIDATION_ERROR',
                'message' => 'Le paramètre vin est obligatoire.',
            ], 422);
        }

        $dossier = Dossier::with('r_dossier_vehicule')
            ->where('id_service', 2)
            ->where('statut_paiement', 2)
            ->whereHas('r_dossier_vehicule', function ($query) use ($vin) {
                $query->where('vin', $vin);
            })
            ->orderByDesc('date_paiement')
            ->orderByDesc('id')
            ->first();

        if (!$dossier) {
            return response()->json([
                'success' => false,
                'status' => 'NOT_FOUND',
                'message' => 'Aucun dossier de réimmatriculation payé trouvé pour ce VIN.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'status' => 'SUCCESS',
            'message' => 'Dernier dossier de réimmatriculation payé trouvé.',
            'data' => [
                'vin' => $dossier->r_dossier_vehicule?->vin,
                'num_chrono' => $dossier->num_chrono,
                'date_paiement' => $dossier->date_paiement,
            ],
        ], 200);
    }
}
