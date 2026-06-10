<?php

namespace Modules\UserManagement\Repository\Eloquent;

use App\Repository\Eloquent\BaseRepository;
use Illuminate\Database\Eloquent\Model;
use Modules\UserManagement\Entities\UserLastLocation;
use Modules\UserManagement\Repository\UserLastLocationRepositoryInterface;

class UserLastLocationRepository extends BaseRepository implements UserLastLocationRepositoryInterface
{
    protected $lastLocation;
    public function __construct(UserLastLocation $model)
    {
        parent::__construct($model);
        $this->lastLocation = $model;
    }

    // public function getNearestDrivers($attributes): mixed
    // {
    //     return $this->lastLocation
    //         ->selectRaw("* ,( 6371 * acos(cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude)
    //         - radians(?)) + sin(radians(?)) * sin(radians(latitude)))) AS distance",
    //             [$attributes['latitude'], $attributes['longitude'], $attributes['latitude']])
    //         ->where('type', 'driver')
    //         ->where('zone_id', $attributes['zone_id'])
    //         ->having('distance', '<', $attributes['radius'])
    //         ->with(['user.vehicle.category', 'user.vehicle.categories', 'driverDetails', 'user'])
    //         ->whereHas('user', fn($query) => $query->where('is_active', true))
    //         ->whereHas('driverDetails', fn($query) => $query->where('is_online', true)
    //             ->whereNotIn('availability_status', ['unavailable', 'on_trip'])
    //         )
    //         ->whereHas('user.vehicle', fn($query) => $query->where('is_active', true))
    //         ->when(array_key_exists('vehicle_category_id', $attributes), function ($query) use ($attributes) {
    //             $categoryId = $attributes['vehicle_category_id'];
    //             $query->whereHas('user.vehicle', function ($vehicleQuery) use ($categoryId) {
    //                 $vehicleQuery->ofStatus(1)
    //                     ->where(function ($q) use ($categoryId) {
    //                         // 1. Primary category (FK column)
    //                         $q->where('category_id', $categoryId)
    //                         // 2. JSON array of categories (legacy/additional column)
    //                         ->orWhereJsonContains('category_ids', $categoryId)
    //                         // 3. Pivot table vehicle_vehicle_category (most reliable: raw EXISTS)
    //                         ->orWhereRaw(
    //                             'EXISTS (SELECT 1 FROM vehicle_vehicle_category WHERE vehicle_vehicle_category.vehicle_id = vehicles.id AND vehicle_vehicle_category.vehicle_category_id = ?)',
    //                             [$categoryId]
    //                         );
    //                         // // 2. JSON array of categories (Sécurisé pour les UUID textuels sous MySQL)
    //                         // ->orWhereJsonContains('category_ids', (string)$categoryId)

    //                         // // 3. Pivot table (Sécurisé)
    //                         // ->orWhereRaw(
    //                         //     'EXISTS (SELECT 1 FROM vehicle_vehicle_category WHERE vehicle_vehicle_category.vehicle_id = vehicles.id AND vehicle_vehicle_category.vehicle_category_id = ?)',
    //                         //     [(string)$categoryId]
    //                         // );
    //                     });
    //             });
    //         })
    //         ->when(array_key_exists('vehicle_category_id', $attributes), function ($query) use ($attributes) {
    //             // Forfait filter: active forfait drivers only receive trips in their subscribed categories
    //             $query->whereHas('driverDetails', function ($q) use ($attributes) {
    //                 $q->where(function ($outer) use ($attributes) {
    //                     // Commission mode or expired/no forfait: receives all trips
    //                     $outer->where(function ($noForfait) {
    //                         $noForfait->where('pricing_mode', '!=', 'forfait')
    //                             ->orWhereNull('pricing_mode')
    //                             ->orWhere(function ($expired) {
    //                                 $expired->where('pricing_mode', 'forfait')
    //                                     ->where(function ($dt) {
    //                                         $dt->whereNull('forfait_expires_at')
    //                                            ->orWhere('forfait_expires_at', '<=', now());
    //                                     });
    //                             });
    //                     })
    //                     // Active forfait: only if category is in subscribed categories
    //                     ->orWhere(function ($activeForfait) use ($attributes) {
    //                         $activeForfait->where('pricing_mode', 'forfait')
    //                             ->whereNotNull('forfait_expires_at')
    //                             ->where('forfait_expires_at', '>', now())
    //                             ->whereJsonContains('forfait_categories', $attributes['vehicle_category_id']);
    //                             //->whereJsonContains('forfait_categories', (string) $attributes['vehicle_category_id']);
    //                     });
    //                 });
    //             });
    //         })
    //         ->when(array_key_exists('service', $attributes),
    //             fn($query) => $query->whereHas('driverDetails',
    //                 fn($query) => $query->where(fn($query) => $query->whereNull('service')
    //                     ->orWhere(fn($query) => $query->whereNotNull('service')
    //                         ->whereJsonContains('service', $attributes['service'])
    //                     )
    //                 )
    //             )
    //         )
    //         ->when($attributes['parcel_weight_capacity'] ?? null,
    //             fn($query) => $query->whereHas('driverDetails',
    //                 fn($query) => $query->where(fn($query) => $query->whereNull('service')
    //                     ->orWhere(fn($query) => $query->whereNotNull('service')
    //                         ->whereJsonContains('service', 'parcel')
    //                     )
    //                 )
    //             )->whereHas('user.vehicle',
    //                 fn($query) => $query->whereNull('parcel_weight_capacity')
    //                     ->orWhere('parcel_weight_capacity', '>=', $attributes['parcel_weight_capacity'])
    //             )
    //         )
    //         ->orderBy('distance');
    //                 \Illuminate\Support\Facades\Log::info("=== REQUÊTE DE RECHERCHE CHAUFFEUR ancien code ===");
    //         \Illuminate\Support\Facades\Log::info("SQL : " . $query->toSql());
    //      \Illuminate\Support\Facades\Log::info("PARAMÈTRES ENVOYÉS : ", $query->getBindings());
    //         \Illuminate\Support\Facades\Log::info("=======================================");

    //         return $query->get();
    // }

//     public function getNearestDrivers($attributes): mixed
// {
//     // On extrait et on sécurise immédiatement l'ID en string propre
//     $categoryId = isset($attributes['vehicle_category_id']) ? (string)$attributes['vehicle_category_id'] : null;

//     // 1. On construit la requête sans l'exécuter immédiatement
//     $query = $this->lastLocation
//         ->selectRaw("* ,( 6371 * acos(cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude)
//         - radians(?)) + sin(radians(?)) * sin(radians(latitude)))) AS distance",
//             [$attributes['latitude'], $attributes['longitude'], $attributes['latitude']])
//         ->where('type', 'driver')
//         ->where('zone_id', $attributes['zone_id'])
//         ->having('distance', '<', $attributes['radius'])
//         ->with(['user.vehicle.category', 'user.vehicle.categories', 'driverDetails', 'user'])
//         ->whereHas('user', fn($query) => $query->where('is_active', true))
//         ->whereHas('driverDetails', fn($query) => $query->where('is_online', true)
//             ->whereNotIn('availability_status', ['unavailable', 'on_trip'])
//         )
//         ->whereHas('user.vehicle', fn($query) => $query->where('is_active', true))

//         // 1. FILTRE VÉHICULE
//         // ->when($categoryId, function ($query) use ($categoryId) {
//         //     $query->whereHas('user.vehicle', function ($vehicleQuery) use ($categoryId) {
//         //         $vehicleQuery->ofStatus(1)
//         //             ->where(function ($q) use ($categoryId) {
//         //                 $q->where('category_id', $categoryId)
//         //                   ->orWhereJsonContains('category_ids', $categoryId)
//         //                   ->orWhereRaw(
//         //                       'EXISTS (SELECT 1 FROM vehicle_vehicle_category WHERE vehicle_vehicle_category.vehicle_id = vehicles.id AND vehicle_vehicle_category.vehicle_category_id = ?)',
//         //                       [$categoryId]
//         //                   );
//         //             });
//         //     });
//         // })

//         // 1. FILTRE VÉHICULE (Version corrigée et blindée)
//         ->when($categoryId, function ($query) use ($categoryId) {
//             $query->whereHas('user.vehicle', function ($vehicleQuery) use ($categoryId) {
//                 // On applique le filtre is_active manuellement pour éviter le décalage de scope de variables bindings
//                 $vehicleQuery->where('is_active', 1)
//                     ->where(function ($q) use ($categoryId) {
//                         $q->where('category_id', $categoryId)
//                         ->orWhereJsonContains('category_ids', $categoryId)
//                         ->orWhereRaw(
//                             'EXISTS (SELECT 1 FROM vehicle_vehicle_category WHERE vehicle_vehicle_category.vehicle_id = vehicles.id AND vehicle_vehicle_category.vehicle_category_id = ?)',
//                             [$categoryId]
//                         );
//                     });
//             });
//         })

//         // 2. FILTRE FORFAIT CHAUFFEUR
//         ->when($categoryId, function ($query) use ($categoryId) {
//             $query->whereHas('driverDetails', function ($q) use ($categoryId) {
//                 $q->where(function ($outer) use ($categoryId) {
//                     $outer->where(function ($noForfait) {
//                         $noForfait->where('pricing_mode', '!=', 'forfait')
//                             ->orWhereNull('pricing_mode')
//                             ->orWhere(function ($expired) {
//                                 $expired->where('pricing_mode', 'forfait')
//                                     ->where(function ($dt) {
//                                         $dt->whereNull('forfait_expires_at')
//                                            ->orWhere('forfait_expires_at', '<=', now());
//                                     });
//                             });
//                     })
//                     ->orWhere(function ($activeForfait) use ($categoryId) {
//                         $activeForfait->where('pricing_mode', 'forfait')
//                             ->whereNotNull('forfait_expires_at')
//                             ->where('forfait_expires_at', '>', now())
//                             ->whereJsonContains('forfait_categories', $categoryId);
//                     });
//                 });
//             });
//         })

//         // 3. FILTRE SERVICES ET CAPACITÉ
//         ->when(array_key_exists('service', $attributes),
//             fn($query) => $query->whereHas('driverDetails',
//                 fn($query) => $query->where(fn($query) => $query->whereNull('service')
//                     ->orWhere(fn($query) => $query->whereNotNull('service')
//                         ->whereJsonContains('service', $attributes['service'])
//                     )
//                 )
//             )
//         )
//         ->when($attributes['parcel_weight_capacity'] ?? null,
//             fn($query) => $query->whereHas('driverDetails',
//                 fn($query) => $query->where(fn($query) => $query->whereNull('service')
//                     ->orWhere(fn($query) => $query->whereNotNull('service')
//                         ->whereJsonContains('service', 'parcel')
//                     )
//                 )
//             )->whereHas('user.vehicle',
//                 fn($query) => $query->whereNull('parcel_weight_capacity')
//                     ->orWhere('parcel_weight_capacity', '>=', $attributes['parcel_weight_capacity'])
//             )
//         )
//         ->orderBy('distance'); // ⚠️ Notez le point-virgule ici pour clore la chaîne de la requête

//     // 📝 2. On peut maintenant écrire les logs en toute sécurité sur l'objet $query
//     \Illuminate\Support\Facades\Log::info("=== REQUÊTE DE RECHERCHE CHAUFFEUR ===");
//     \Illuminate\Support\Facades\Log::info("SQL : " . $query->toSql());
//     \Illuminate\Support\Facades\Log::info("PARAMÈTRES ENVOYÉS : ", $query->getBindings());
//     \Illuminate\Support\Facades\Log::info("=======================================");

//     // 3. On exécute le get() final et on retourne les résultats
//     return $query->get();
// }

public function getNearestDrivers($attributes): mixed
{
    // On garde l'ID propre en texte brut
    $categoryId = isset($attributes['vehicle_category_id']) ? $attributes['vehicle_category_id'] : null;

    $query = $this->lastLocation
        ->selectRaw("* ,( 6371 * acos(cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude)
        - radians(?)) + sin(radians(?)) * sin(radians(latitude)))) AS distance",
            [$attributes['latitude'], $attributes['longitude'], $attributes['latitude']])
        ->where('type', 'driver')
        ->where('zone_id', $attributes['zone_id'])
        ->having('distance', '<', $attributes['radius'])
        ->with(['user.vehicle.category', 'user.vehicle.categories', 'driverDetails', 'user'])
        ->whereHas('user', fn($query) => $query->where('is_active', true))
        ->whereHas('driverDetails', fn($query) => $query->where('is_online', true)
            ->whereNotIn('availability_status', ['unavailable', 'on_trip'])
        )
        ->whereHas('user.vehicle', fn($query) => $query->where('is_active', true))

        // 1. FILTRE VÉHICULE (Version Blindée avec whereRaw)
        ->when($categoryId, function ($query) use ($categoryId) {
            $query->whereHas('user.vehicle', function ($vehicleQuery) use ($categoryId) {
                $vehicleQuery->where('is_active', 1)
                    ->where(function ($q) use ($categoryId) {
                        $q->where('category_id', $categoryId)
                          // Remplacement par du SQL brut pour éviter les doubles guillemets de Laravel
                          ->orWhereRaw("JSON_CONTAINS(category_ids, JSON_QUOTE(?))", [$categoryId])
                          ->orWhereRaw(
                              'EXISTS (SELECT 1 FROM vehicle_vehicle_category WHERE vehicle_vehicle_category.vehicle_id = vehicles.id AND vehicle_vehicle_category.vehicle_category_id = ?)',
                              [$categoryId]
                          );
                    });
            });
        })

        // 2. FILTRE FORFAIT CHAUFFEUR (Version Blindée avec whereRaw)
        ->when($categoryId, function ($query) use ($categoryId) {
            $query->whereHas('driverDetails', function ($q) use ($categoryId) {
                $q->where(function ($outer) use ($categoryId) {
                    $outer->where(function ($noForfait) {
                        $noForfait->where('pricing_mode', '!=', 'forfait')
                            ->orWhereNull('pricing_mode')
                            ->orWhere(function ($expired) {
                                $expired->where('pricing_mode', 'forfait')
                                    ->where(function ($dt) {
                                        $dt->whereNull('forfait_expires_at')
                                           ->orWhere('forfait_expires_at', '<=', now());
                                    });
                            });
                    })
                    ->orWhere(function ($activeForfait) use ($categoryId) {
                        $activeForfait->where('pricing_mode', 'forfait')
                            ->whereNotNull('forfait_expires_at')
                            ->where('forfait_expires_at', '>', now())
                            ->whereRaw("JSON_CONTAINS(forfait_categories, JSON_QUOTE(?))", [$categoryId]);
                    });
                });
            });
        })

        // 3. FILTRE SERVICES
        ->when(array_key_exists('service', $attributes),
            fn($query) => $query->whereHas('driverDetails',
                fn($query) => $query->where(fn($query) => $query->whereNull('service')
                    ->orWhere(fn($query) => $query->whereNotNull('service')
                        ->whereRaw("JSON_CONTAINS(service, JSON_QUOTE(?))", [$attributes['service']])
                    )
                )
            )
        )
        ->when($attributes['parcel_weight_capacity'] ?? null,
            fn($query) => $query->whereHas('driverDetails',
                fn($query) => $query->where(fn($query) => $query->whereNull('service')
                    ->orWhere(fn($query) => $query->whereNotNull('service')
                        ->whereRaw("JSON_CONTAINS(service, JSON_QUOTE('parcel'))")
                    )
                )
            )->whereHas('user.vehicle',
                fn($query) => $query->whereNull('parcel_weight_capacity')
                    ->orWhere('parcel_weight_capacity', '>=', $attributes['parcel_weight_capacity'])
            )
        )
        ->orderBy('distance');

        \Illuminate\Support\Facades\Log::info("=== REQUÊTE DE RECHERCHE CHAUFFEUR ===");
        \Illuminate\Support\Facades\Log::info("SQL : " . $query->toSql());
        \Illuminate\Support\Facades\Log::info("PARAMÈTRES ENVOYÉS : ", $query->getBindings());
        \Illuminate\Support\Facades\Log::info("=======================================");

    return $query->get();
}

}
