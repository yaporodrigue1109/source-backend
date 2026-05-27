<?php

namespace Modules\VehicleManagement\Transformers;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\UserManagement\Transformers\DriverResource;

class VehicleResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request
     * @return array
     */
    public function toArray($request)
    {
        return [
            'brand' => VehicleBrandResource::make($this->whenLoaded('brand')),
            'model' => VehicleModelResource::make($this->whenLoaded('model')),
            'category' => VehicleCategoryResource::make($this->whenLoaded('category')),
            'category_ids' => $this->category_ids ?? [$this->category_id],
            'licence_plate_number' => $this->licence_plate_number,
            'licence_expire_date' => $this->licence_expire_date ,
            'vin_number' => $this->vin_number ,
            'transmission' => $this->transmission,
            'parcel_weight_capacity' => $this->parcel_weight_capacity,
            'fuel_type' => $this->fuel_type,
            'vehicle_year' => $this->vehicle_year,
            'vehicle_color' => $this->vehicle_color,
            'registration_card' => $this->registration_card,
            'registration_card_back' => $this->registration_card_back,
            'technical_inspection_document' => $this->technical_inspection_document,
            'technical_inspection_document_back' => $this->technical_inspection_document_back,
            'technical_inspection_expiry_date' => $this->technical_inspection_expiry_date,
            'insurance_document' => $this->insurance_document,
            'insurance_document_back' => $this->insurance_document_back,
            'insurance_expiry_date' => $this->insurance_expiry_date,
            'patente_document' => $this->patente_document,
            'patente_document_back' => $this->patente_document_back,
            'patente_expiry_date' => $this->patente_expiry_date,
            'vehicle_front_image' => $this->vehicle_front_image,
            'vehicle_back_image' => $this->vehicle_back_image,
            'vehicle_left_image' => $this->vehicle_left_image,
            'vehicle_right_image' => $this->vehicle_right_image,
            'ownership' => $this->ownership,
            'driver' => (new DriverResource($this->whenLoaded('driver'))),
            'documents' => $this->documents,
            'is_active' => $this->is_active,
            'vehicle_request_status' => $this->vehicle_request_status,
            'deny_note' => $this->deny_note,
            'created_at' => $this->created_at,

        ];
    }
}
