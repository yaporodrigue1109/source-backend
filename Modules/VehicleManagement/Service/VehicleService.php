<?php

namespace Modules\VehicleManagement\Service;

use App\Service\BaseService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\VehicleManagement\Repository\VehicleBrandRepositoryInterface;
use Modules\VehicleManagement\Repository\VehicleCategoryRepositoryInterface;
use Modules\VehicleManagement\Repository\VehicleModelRepositoryInterface;
use Modules\VehicleManagement\Repository\VehicleRepositoryInterface;
use Modules\VehicleManagement\Service\Interfaces\VehicleServiceInterface;

class VehicleService extends BaseService implements VehicleServiceInterface
{
    protected $vehicleRepository;
    protected $vehicleModelRepository;
    protected $vehicleCategoryRepository;

    public function __construct(VehicleRepositoryInterface $vehicleRepository,
                                VehicleModelRepositoryInterface $vehicleModelRepository,
                                VehicleCategoryRepositoryInterface $vehicleCategoryRepository)
    {
        parent::__construct($vehicleRepository);
        $this->vehicleRepository = $vehicleRepository;
        $this->vehicleModelRepository = $vehicleModelRepository;
        $this->vehicleCategoryRepository = $vehicleCategoryRepository;
    }


    public function index(array $criteria = [], array $relations = [], array $whereHasRelations = [], array $orderBy = [], ?int $limit = null, ?int $offset = null, array $withCountQuery = [], array $appends = [], array $groupBy = []): Collection|LengthAwarePaginator
    {
        $data = [];
        if (array_key_exists('status', $criteria) && $criteria['status'] !== 'all') {
            $data['is_active'] = $criteria['status'] == 'active' ? 1 : 0;
        }
        if (array_key_exists('vehicle_request_status', $criteria)) {
            $data['vehicle_request_status'] = $criteria['vehicle_request_status'];
        }
        if (array_key_exists('draft', $criteria) && $criteria['draft']) {
            $data[] = ['draft', '!=', null];
        }
        $searchData = [];
        if (array_key_exists('search', $criteria) && $criteria['search'] != '') {
            $searchData['fields'] = ['licence_plate_number', 'vin_number'];
            $searchData['relations'] = [
                'driver' => ['full_name', 'first_name', 'last_name', 'email', 'phone'],
            ];
            $searchData['value'] = $criteria['search'];
        }
        $whereInCriteria = [];
        $whereBetweenCriteria = [];
        $whereHasRelations = [];
        return $this->baseRepository->getBy(criteria: $data, searchCriteria: $searchData, whereInCriteria: $whereInCriteria, whereBetweenCriteria: $whereBetweenCriteria, whereHasRelations: $whereHasRelations, relations: $relations, orderBy: $orderBy, limit: $limit, offset: $offset, withCountQuery: $withCountQuery);
    }

    public function create(array $data): ?Model
    {
        $categoryIds = [];
        if (array_key_exists('category_ids', $data) && is_array($data['category_ids'])) {
            $categoryIds = array_values(array_filter($data['category_ids']));
        } elseif (array_key_exists('category_id', $data) && $data['category_id']) {
            $categoryIds = [$data['category_id']];
        }
        $primaryCategoryId = $categoryIds[0] ?? ($data['category_id'] ?? null);

        $documents = [];
        if (array_key_exists('other_documents', $data)) {
            foreach ($data['other_documents'] as $doc) {
                $extension = $doc->getClientOriginalExtension();
                $documents[] = fileUploader('vehicle/document/', $extension, $doc);
            }
        }

        $registrationCard = null;
        if (array_key_exists('registration_card', $data) && $data['registration_card']) {
            $registrationCard = fileUploader('vehicle/document/', $data['registration_card']->getClientOriginalExtension(), $data['registration_card']);
        }

        $registrationCardBack = null;
        if (array_key_exists('registration_card_back', $data) && $data['registration_card_back']) {
            $registrationCardBack = fileUploader('vehicle/document/', $data['registration_card_back']->getClientOriginalExtension(), $data['registration_card_back']);
        }

        $technicalInspectionDocument = null;
        if (array_key_exists('technical_inspection_document', $data) && $data['technical_inspection_document']) {
            $technicalInspectionDocument = fileUploader('vehicle/document/', $data['technical_inspection_document']->getClientOriginalExtension(), $data['technical_inspection_document']);
        }

        $technicalInspectionDocumentBack = null;
        if (array_key_exists('technical_inspection_document_back', $data) && $data['technical_inspection_document_back']) {
            $technicalInspectionDocumentBack = fileUploader('vehicle/document/', $data['technical_inspection_document_back']->getClientOriginalExtension(), $data['technical_inspection_document_back']);
        }

        $insuranceDocument = null;
        if (array_key_exists('insurance_document', $data) && $data['insurance_document']) {
            $insuranceDocument = fileUploader('vehicle/document/', $data['insurance_document']->getClientOriginalExtension(), $data['insurance_document']);
        }

        $insuranceDocumentBack = null;
        if (array_key_exists('insurance_document_back', $data) && $data['insurance_document_back']) {
            $insuranceDocumentBack = fileUploader('vehicle/document/', $data['insurance_document_back']->getClientOriginalExtension(), $data['insurance_document_back']);
        }

        $patenteDocument = null;
        if (array_key_exists('patente_document', $data) && $data['patente_document']) {
            $patenteDocument = fileUploader('vehicle/document/', $data['patente_document']->getClientOriginalExtension(), $data['patente_document']);
        }

        $patenteDocumentBack = null;
        if (array_key_exists('patente_document_back', $data) && $data['patente_document_back']) {
            $patenteDocumentBack = fileUploader('vehicle/document/', $data['patente_document_back']->getClientOriginalExtension(), $data['patente_document_back']);
        }

        $vehicleFrontImage = null;
        if (array_key_exists('vehicle_front_image', $data) && $data['vehicle_front_image']) {
            $vehicleFrontImage = fileUploader('vehicle/image/', $data['vehicle_front_image']->getClientOriginalExtension(), $data['vehicle_front_image']);
        }

        $vehicleBackImage = null;
        if (array_key_exists('vehicle_back_image', $data) && $data['vehicle_back_image']) {
            $vehicleBackImage = fileUploader('vehicle/image/', $data['vehicle_back_image']->getClientOriginalExtension(), $data['vehicle_back_image']);
        }

        $vehicleLeftImage = null;
        if (array_key_exists('vehicle_left_image', $data) && $data['vehicle_left_image']) {
            $vehicleLeftImage = fileUploader('vehicle/image/', $data['vehicle_left_image']->getClientOriginalExtension(), $data['vehicle_left_image']);
        }

        $vehicleRightImage = null;
        if (array_key_exists('vehicle_right_image', $data) && $data['vehicle_right_image']) {
            $vehicleRightImage = fileUploader('vehicle/image/', $data['vehicle_right_image']->getClientOriginalExtension(), $data['vehicle_right_image']);
        }

        $storeData = [
            'brand_id' => $data['brand_id'],
            'model_id' => $data['model_id'],
            'category_id' => $primaryCategoryId,
            'category_ids' => $categoryIds,
            'licence_plate_number' => $data['licence_plate_number'],
            'licence_expire_date' => $data['licence_expire_date'] ?? null,
            'vin_number' => $data['vin_number'] ?? null,
            'transmission' => $data['transmission'] ?? null,
            'parcel_weight_capacity' => $data['parcel_weight_capacity'] ?? null,
            'fuel_type' => $data['fuel_type'] ?? 'n/a',
            'vehicle_year' => $data['vehicle_year'] ?? null,
            'vehicle_color' => $data['vehicle_color'] ?? null,
            'registration_card' => $registrationCard,
            'registration_card_back' => $registrationCardBack,
            'technical_inspection_document' => $technicalInspectionDocument,
            'technical_inspection_document_back' => $technicalInspectionDocumentBack,
            'technical_inspection_expiry_date' => $data['technical_inspection_expiry_date'] ?? null,
            'insurance_document' => $insuranceDocument,
            'insurance_document_back' => $insuranceDocumentBack,
            'insurance_expiry_date' => $data['insurance_expiry_date'] ?? null,
            'patente_document' => $patenteDocument,
            'patente_document_back' => $patenteDocumentBack,
            'patente_expiry_date' => $data['patente_expiry_date'] ?? null,
            'vehicle_front_image' => $vehicleFrontImage,
            'vehicle_back_image' => $vehicleBackImage,
            'vehicle_left_image' => $vehicleLeftImage,
            'vehicle_right_image' => $vehicleRightImage,
            'ownership' => $data['ownership'],
            'driver_id' => $data['driver_id'],
            'vehicle_request_status' => $data['vehicle_request_status'],
            'documents' => $documents,
        ];
        $vehicle = $this->vehicleRepository->create($storeData);
        $this->syncVehicleCategories($vehicle, $categoryIds);
        return $vehicle;
    }

    public function updatedByAdmin(int|string $id, array $data = []): ?Model
    {
        $categoryIds = [];
        if (array_key_exists('category_ids', $data) && is_array($data['category_ids'])) {
            $categoryIds = array_values(array_filter($data['category_ids']));
        } elseif (array_key_exists('category_id', $data) && $data['category_id']) {
            $categoryIds = [$data['category_id']];
        }
        $primaryCategoryId = $categoryIds[0] ?? ($data['category_id'] ?? null);

        $updateData = [
            'brand_id' => $data['brand_id'],
            'model_id' => $data['model_id'],
            'category_id' => $primaryCategoryId,
            'category_ids' => $categoryIds,
            'licence_plate_number' => $data['licence_plate_number'],
            'licence_expire_date' => $data['licence_expire_date'] ?? null,
            'vin_number' => $data['vin_number'] ?? null,
            'transmission' => $data['transmission'] ?? null,
            'parcel_weight_capacity' => $data['parcel_weight_capacity'] ?? null,
            'fuel_type' => $data['fuel_type'] ?? 'n/a',
            'vehicle_year' => $data['vehicle_year'] ?? null,
            'vehicle_color' => $data['vehicle_color'] ?? null,
            'technical_inspection_expiry_date' => $data['technical_inspection_expiry_date'] ?? null,
            'insurance_expiry_date' => $data['insurance_expiry_date'] ?? null,
            'patente_expiry_date' => $data['patente_expiry_date'] ?? null,
            'ownership' => $data['ownership'],
            'driver_id' => $data['driver_id'],
        ];

        if (array_key_exists('registration_card', $data) && $data['registration_card']) {
            $updateData['registration_card'] = fileUploader('vehicle/document/', $data['registration_card']->getClientOriginalExtension(), $data['registration_card']);
        }
        if (array_key_exists('registration_card_back', $data) && $data['registration_card_back']) {
            $updateData['registration_card_back'] = fileUploader('vehicle/document/', $data['registration_card_back']->getClientOriginalExtension(), $data['registration_card_back']);
        }
        if (array_key_exists('technical_inspection_document', $data) && $data['technical_inspection_document']) {
            $updateData['technical_inspection_document'] = fileUploader('vehicle/document/', $data['technical_inspection_document']->getClientOriginalExtension(), $data['technical_inspection_document']);
        }
        if (array_key_exists('technical_inspection_document_back', $data) && $data['technical_inspection_document_back']) {
            $updateData['technical_inspection_document_back'] = fileUploader('vehicle/document/', $data['technical_inspection_document_back']->getClientOriginalExtension(), $data['technical_inspection_document_back']);
        }
        if (array_key_exists('insurance_document', $data) && $data['insurance_document']) {
            $updateData['insurance_document'] = fileUploader('vehicle/document/', $data['insurance_document']->getClientOriginalExtension(), $data['insurance_document']);
        }
        if (array_key_exists('insurance_document_back', $data) && $data['insurance_document_back']) {
            $updateData['insurance_document_back'] = fileUploader('vehicle/document/', $data['insurance_document_back']->getClientOriginalExtension(), $data['insurance_document_back']);
        }
        if (array_key_exists('patente_document', $data) && $data['patente_document']) {
            $updateData['patente_document'] = fileUploader('vehicle/document/', $data['patente_document']->getClientOriginalExtension(), $data['patente_document']);
        }
        if (array_key_exists('patente_document_back', $data) && $data['patente_document_back']) {
            $updateData['patente_document_back'] = fileUploader('vehicle/document/', $data['patente_document_back']->getClientOriginalExtension(), $data['patente_document_back']);
        }
        if (array_key_exists('vehicle_front_image', $data) && $data['vehicle_front_image']) {
            $updateData['vehicle_front_image'] = fileUploader('vehicle/image/', $data['vehicle_front_image']->getClientOriginalExtension(), $data['vehicle_front_image']);
        }
        if (array_key_exists('vehicle_back_image', $data) && $data['vehicle_back_image']) {
            $updateData['vehicle_back_image'] = fileUploader('vehicle/image/', $data['vehicle_back_image']->getClientOriginalExtension(), $data['vehicle_back_image']);
        }
        if (array_key_exists('vehicle_left_image', $data) && $data['vehicle_left_image']) {
            $updateData['vehicle_left_image'] = fileUploader('vehicle/image/', $data['vehicle_left_image']->getClientOriginalExtension(), $data['vehicle_left_image']);
        }
        if (array_key_exists('vehicle_right_image', $data) && $data['vehicle_right_image']) {
            $updateData['vehicle_right_image'] = fileUploader('vehicle/image/', $data['vehicle_right_image']->getClientOriginalExtension(), $data['vehicle_right_image']);
        }

        if (array_key_exists('type', $data) && $data['type'] == 'update_and_approve') {
            $updateData['vehicle_request_status'] = APPROVED;
            $updateData['is_active'] = 1;
        }

        if (array_key_exists('type', $data) && $data['type'] == 'draft') {
            $updateData['draft'] = NULL;
        }

        $existingDocuments = array_key_exists('existing_documents', $data) ? $data['existing_documents'] : [];
        $deletedDocuments = array_key_exists('deleted_documents', $data) ? explode(',', $data['deleted_documents']) : [];

        // Remove deleted documents from the existing list
        $documents = array_diff($existingDocuments, $deletedDocuments);

        // Handle new uploads
        if ($data['other_documents'] ?? null) {
            foreach ($data['other_documents'] as $doc) {
                $extension = $doc->getClientOriginalExtension();
                $documents[] = fileUploader('vehicle/document/', $extension, $doc);
            }
        }
        $updateData['documents'] = $documents;
        $vehicle = $this->vehicleRepository->update($id, $updateData);
        $this->syncVehicleCategories($vehicle, $categoryIds);
        return $vehicle;
    }

    public function export(array $criteria = [], array $relations = [], array $orderBy = [], ?int $limit = null, ?int $offset = null, array $withCountQuery = []): Collection|LengthAwarePaginator|\Illuminate\Support\Collection
    {
        return $this->index(criteria: $criteria, relations: $relations, orderBy: $orderBy)->map(function ($item) {
            return [
                'Id' => $item['id'],
                'Driver Name' => $item?->driver?->full_name ?? $item?->driver?->first_name . ' ' . $item?->driver?->last_name,
                'Type' => ucwords(str_replace('_', ' ', $item?->category?->type ?? 'N/A')),
                'Brand' => $item?->brand?->name ?? 'N/A',
                'Model' => $item?->model?->name ?? 'N/A',
                'License' => $item['licence_plate_number'],
                'Owner' => ucwords($item['ownership']),
                'Seat Capacity' => $item?->model?->seat_capacity ?? 'N/A',
                "Hatch Bag Capacity" => $item?->model?->hatch_bag_capacity ?? 'N/A',
                "Fuel" => ucwords($item['fuel_type']),
                "Mileage" => $item?->model?->engine ?? 'N/A',
                'Status' => $item['is_active'] == 1 ? "Active" : "Inactive",
            ];
        });
    }


    public function updatedByDriver(int|string $id, array $data): ?Model
    {
        $vehicle = $this->vehicleRepository->findOneBy(criteria: ['driver_id' => $id]);
        $categoryIds = [];
        if (array_key_exists('category_ids', $data) && is_array($data['category_ids'])) {
            $categoryIds = array_values(array_filter($data['category_ids']));
        } elseif ($vehicle->category_ids) {
            $categoryIds = $vehicle->category_ids;
        } elseif ($vehicle->category_id) {
            $categoryIds = [$vehicle->category_id];
        }
        $primaryCategoryId = $categoryIds[0] ?? $vehicle->category_id;

        $vehicleLicenseExpireDate = $vehicle->licence_expire_date->toDateString();
        $updateVehicleValue = businessConfig(key: 'update_vehicle', settingsType: DRIVER_SETTINGS)?->value ?? [];
        $draftData = null;
        if ($vehicle->vehicle_request_status == APPROVED) {
            $updateVehicleStatus = businessConfig(key: 'update_vehicle_status', settingsType: DRIVER_SETTINGS)?->value ?? 0;
            if ($updateVehicleStatus == 1) {
                foreach (UPDATE_VEHICLE as $updateVehicle) {
                    if (in_array($updateVehicle, $updateVehicleValue, true)) {
                        if ($updateVehicle == 'vehicle_brand' && $vehicle?->brand_id != $data['brand_id']) {
                            $vehicleModel = $this->vehicleModelRepository->findOne(id: $data['model_id'], relations: ['brand']);
                            $draftData['brand_id'] = $vehicleModel?->brand->id;
                            $draftData['brand'] = $vehicleModel?->brand->name;
                            $draftData['model_id'] = $vehicleModel->id;
                            $draftData['model'] = $vehicleModel->name;
                        }
                        if ($updateVehicle == 'vehicle_category' && $vehicle?->category_id != $primaryCategoryId) {
                            $vehicleCategory = $this->vehicleCategoryRepository->findOne(id: $primaryCategoryId);
                            $draftData['category_id'] = $vehicleCategory->id;
                            $draftData['category'] = $vehicleCategory->name;
                        }
                        if ($updateVehicle == 'license_plate_number' && $vehicle?->licence_plate_number != $data['licence_plate_number']) {
                            $draftData['licence_plate_number'] = $data['licence_plate_number'];
                        }
                        if ($updateVehicle == 'license_expiry_date'
                            && array_key_exists('licence_expire_date', $data)
                            && $data['licence_expire_date']
                            && $vehicleLicenseExpireDate != $data['licence_expire_date']) {
                            $draftData['licence_expire_date'] = $data['licence_expire_date'];
                        }
                    }
                }
            }
        }

        $updateData = [
            'brand_id' => $vehicle->brand_id,
            'model_id' => $vehicle->model_id,
            'category_id' => $primaryCategoryId,
            'category_ids' => $categoryIds,
            'licence_plate_number' => $vehicle->licence_plate_number,
            'licence_expire_date' => $vehicle->licence_expire_date,
            'vin_number' => $data['vin_number'] ?? null,
            'transmission' => $data['transmission'] ?? null,
            'parcel_weight_capacity' => $data['parcel_weight_capacity'] ?? null,
            'fuel_type' => $data['fuel_type'] ?? ($vehicle->fuel_type ?? 'n/a'),
            'vehicle_year' => $data['vehicle_year'] ?? $vehicle->vehicle_year,
            'vehicle_color' => $data['vehicle_color'] ?? $vehicle->vehicle_color,
            'technical_inspection_expiry_date' => $data['technical_inspection_expiry_date'] ?? $vehicle->technical_inspection_expiry_date,
            'insurance_expiry_date' => $data['insurance_expiry_date'] ?? $vehicle->insurance_expiry_date,
            'patente_expiry_date' => $data['patente_expiry_date'] ?? $vehicle->patente_expiry_date,
            'ownership' => $data['ownership'],
            'draft' => $draftData,
        ];

        if (array_key_exists('registration_card', $data) && $data['registration_card']) {
            $updateData['registration_card'] = fileUploader('vehicle/document/', $data['registration_card']->getClientOriginalExtension(), $data['registration_card']);
        }
        if (array_key_exists('registration_card_back', $data) && $data['registration_card_back']) {
            $updateData['registration_card_back'] = fileUploader('vehicle/document/', $data['registration_card_back']->getClientOriginalExtension(), $data['registration_card_back']);
        }
        if (array_key_exists('technical_inspection_document', $data) && $data['technical_inspection_document']) {
            $updateData['technical_inspection_document'] = fileUploader('vehicle/document/', $data['technical_inspection_document']->getClientOriginalExtension(), $data['technical_inspection_document']);
        }
        if (array_key_exists('technical_inspection_document_back', $data) && $data['technical_inspection_document_back']) {
            $updateData['technical_inspection_document_back'] = fileUploader('vehicle/document/', $data['technical_inspection_document_back']->getClientOriginalExtension(), $data['technical_inspection_document_back']);
        }
        if (array_key_exists('insurance_document', $data) && $data['insurance_document']) {
            $updateData['insurance_document'] = fileUploader('vehicle/document/', $data['insurance_document']->getClientOriginalExtension(), $data['insurance_document']);
        }
        if (array_key_exists('insurance_document_back', $data) && $data['insurance_document_back']) {
            $updateData['insurance_document_back'] = fileUploader('vehicle/document/', $data['insurance_document_back']->getClientOriginalExtension(), $data['insurance_document_back']);
        }
        if (array_key_exists('patente_document', $data) && $data['patente_document']) {
            $updateData['patente_document'] = fileUploader('vehicle/document/', $data['patente_document']->getClientOriginalExtension(), $data['patente_document']);
        }
        if (array_key_exists('patente_document_back', $data) && $data['patente_document_back']) {
            $updateData['patente_document_back'] = fileUploader('vehicle/document/', $data['patente_document_back']->getClientOriginalExtension(), $data['patente_document_back']);
        }
        if (array_key_exists('vehicle_front_image', $data) && $data['vehicle_front_image']) {
            $updateData['vehicle_front_image'] = fileUploader('vehicle/image/', $data['vehicle_front_image']->getClientOriginalExtension(), $data['vehicle_front_image']);
        }
        if (array_key_exists('vehicle_back_image', $data) && $data['vehicle_back_image']) {
            $updateData['vehicle_back_image'] = fileUploader('vehicle/image/', $data['vehicle_back_image']->getClientOriginalExtension(), $data['vehicle_back_image']);
        }
        if (array_key_exists('vehicle_left_image', $data) && $data['vehicle_left_image']) {
            $updateData['vehicle_left_image'] = fileUploader('vehicle/image/', $data['vehicle_left_image']->getClientOriginalExtension(), $data['vehicle_left_image']);
        }
        if (array_key_exists('vehicle_right_image', $data) && $data['vehicle_right_image']) {
            $updateData['vehicle_right_image'] = fileUploader('vehicle/image/', $data['vehicle_right_image']->getClientOriginalExtension(), $data['vehicle_right_image']);
        }

        if ($vehicle->vehicle_request_status == DENIED) {
            $updateData['vehicle_request_status'] = PENDING;
        }
        $updatedVehicle = $this->vehicleRepository->update($vehicle->id, $updateData);
        $this->syncVehicleCategories($updatedVehicle, $categoryIds);
        return $updatedVehicle;
    }

    private function syncVehicleCategories(?Model $vehicle, array $categoryIds = []): void
    {
        if (!$vehicle || !method_exists($vehicle, 'categories')) {
            return;
        }

        $cleanCategoryIds = array_values(array_unique(array_filter($categoryIds)));
        if (empty($cleanCategoryIds) && !empty($vehicle->category_id)) {
            $cleanCategoryIds = [$vehicle->category_id];
        }

        $vehicle->categories()->sync($cleanCategoryIds);
    }

    public function deniedVehicleUpdateByAdmin(int|string $id, array $data = []): ?Model
    {
        $draftData = [];
        foreach ($data as $key => $value) {
            $draftData = $value;
        }

        $updateData = [
            'draft' => NULL,
        ];

        $data = array_merge($updateData, $draftData);
        return $this->vehicleRepository->update($id, $data);
    }

    public function exportUpdateVehicle(array $criteria = [], array $relations = [], array $orderBy = [], ?int $limit = null, ?int $offset = null, array $withCountQuery = []): Collection|LengthAwarePaginator|\Illuminate\Support\Collection
    {
        return $this->index(criteria: $criteria, relations: $relations, orderBy: $orderBy)->map(function ($item) {
            $afterEdit = [];

            // Check for each editable field and add it to the array if it exists in the draft
            if (array_key_exists('category_id', $item?->draft)) {
                $afterEdit['category_name'] = $item?->category?->name;
            }
            if (array_key_exists('brand_id', $item?->draft)) {
                $afterEdit['brand_name'] = $item?->brand?->name;
            }
            if (array_key_exists('model_id', $item?->draft)) {
                $afterEdit['model_name'] = $item?->model?->name;
            }
            if (array_key_exists('licence_plate_number', $item?->draft)) {
                $afterEdit['licence_plate_number'] = $item?->licence_plate_number;
            }
            if (array_key_exists('licence_expire_date', $item?->draft)) {
                $afterEdit['licence_expire_date'] =  date('Y-m-d', strtotime($item?->licence_expire_date));
            }

            return [
                'Id' => $item['id'],
                'Driver Name' => $item?->driver?->full_name ?? $item?->driver?->first_name . ' ' . $item?->driver?->last_name,
                'Date & Time' => date('d/m/Y', strtotime($item->updated_at)) . ' ' . date('h:i A', strtotime($item->updated_at)),
                'Before Edit' => is_array($item->draft) ? json_encode($item->draft) : $item->draft,
                'After Edit' => json_encode($afterEdit),
            ];
        });
    }
    }
