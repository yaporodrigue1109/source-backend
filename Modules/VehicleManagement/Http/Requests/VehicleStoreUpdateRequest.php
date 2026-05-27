<?php

namespace Modules\VehicleManagement\Http\Requests;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class VehicleStoreUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $id = $this->id;
        return [
            'brand_id' => 'required',
            'model_id' => 'required',
            'category_id' => 'sometimes',
            'category_ids' => ['required', 'array', 'min:1'],
            'category_ids.*' => ['uuid'],
            'licence_plate_number' => 'required',
            'licence_expire_date' => 'required|date',
            'vin_number' => 'nullable',
            'transmission' => 'nullable',
            'parcel_weight_capacity' => 'nullable',
            'fuel_type' => 'sometimes',
            'vehicle_year' => ['required', 'integer', 'digits:4', 'min:1980', 'max:' . ((int) now()->format('Y') + 1)],
            'vehicle_color' => ['required', 'string', 'max:100'],
            'registration_card' => ['sometimes', 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . ','
                . str_replace(['.', ' '], '', FILE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('file'))],
            'technical_inspection_document' => ['sometimes', 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . ','
                . str_replace(['.', ' '], '', FILE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('file'))],
            'technical_inspection_expiry_date' => ['required', 'date'],
            'insurance_document' => ['sometimes', 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . ','
                . str_replace(['.', ' '], '', FILE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('file'))],
            'insurance_expiry_date' => ['required', 'date'],
            'vehicle_front_image' => ['sometimes', 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('image'))],
            'vehicle_back_image' => ['sometimes', 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('image'))],
            'vehicle_left_image' => ['sometimes', 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('image'))],
            'vehicle_right_image' => ['sometimes', 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('image'))],
            'ownership' => 'required|in:admin,driver',
            'driver_id' => 'required|unique:vehicles,driver_id,' . $id,
            'existing_documents' => 'nullable|array',
            'deleted_documents' => 'nullable|array',
            'other_documents' => 'sometimes|array',
            'other_documents.*' => 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . ','
                . str_replace(['.', ' '], '', FILE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('file')),
            'type' => 'nullable'
        ];
    }

    public function messages(): array
    {
        return [
            'other_documents.*.max' => translate(key: 'Each Document must be less than {maxSize}', replace: ['maxSize' => readableUploadMaxFileSize('file')]),
        ];
    }

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return Auth::check();
    }

    protected function prepareForValidation()
    {
        if ($this->category_ids && is_string($this->category_ids)) {
            $this->merge([
                'category_ids' => array_values(array_filter(array_map('trim', explode(',', $this->category_ids))))
            ]);
        }

        if ($this->licence_expire_date) {
            $this->merge([
                'licence_expire_date' => Carbon::parse($this->licence_expire_date)->toDateString(),
            ]);
        }

        if ($this->technical_inspection_expiry_date) {
            $this->merge([
                'technical_inspection_expiry_date' => Carbon::parse($this->technical_inspection_expiry_date)->toDateString(),
            ]);
        }

        if ($this->insurance_expiry_date) {
            $this->merge([
                'insurance_expiry_date' => Carbon::parse($this->insurance_expiry_date)->toDateString(),
            ]);
        }

        showValidationMessageForUploadMaxSize(files: $this->allFiles(), isAjax: $this->ajax(), doesExpectJson: $this->expectsJson());
    }
}
