<?php

namespace Modules\VehicleManagement\Http\Requests;

use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class VehicleApiStoreUpdateRequest extends FormRequest
{
    public function rules()
    {
        $id = $this->id;

        return [
            'brand_id' => 'required',
            'model_id' => 'required',
            'category_id' => 'sometimes',
            'category_ids' => [Rule::requiredIf(empty($id)), 'array', 'min:1'],
            'category_ids.*' => ['uuid'],
            'driver_id' => Rule::requiredIf(empty($id)),
            'ownership' => Rule::requiredIf(empty($id)),
            'licence_plate_number' => 'required',
            'licence_expire_date' => 'nullable|date',
            'vin_number' => 'sometimes',
            'transmission' => 'sometimes',
            'parcel_weight_capacity' => 'sometimes',
            'fuel_type' => 'sometimes',
            'vehicle_year' => [Rule::requiredIf(empty($id)), 'integer', 'digits:4', 'min:1980', 'max:' . ((int) now()->format('Y') + 1)],
            'vehicle_color' => [Rule::requiredIf(empty($id)), 'string', 'max:100'],

            'registration_card' => [Rule::requiredIf(empty($id)), 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . ','
                . str_replace(['.', ' '], '', FILE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('file'))],
            'registration_card_back' => ['sometimes', 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . ','
                . str_replace(['.', ' '], '', FILE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('file'))],

            'technical_inspection_document' => [Rule::requiredIf(empty($id)), 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . ','
                . str_replace(['.', ' '], '', FILE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('file'))],
            'technical_inspection_document_back' => ['sometimes', 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . ','
                . str_replace(['.', ' '], '', FILE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('file'))],
            'technical_inspection_expiry_date' => [Rule::requiredIf(empty($id)), 'date'],

            'insurance_document' => [Rule::requiredIf(empty($id)), 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . ','
                . str_replace(['.', ' '], '', FILE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('file'))],
            'insurance_document_back' => ['sometimes', 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . ','
                . str_replace(['.', ' '], '', FILE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('file'))],
            'insurance_expiry_date' => [Rule::requiredIf(empty($id)), 'date'],

            'patente_document' => ['sometimes', 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . ','
                . str_replace(['.', ' '], '', FILE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('file'))],
            'patente_document_back' => ['sometimes', 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . ','
                . str_replace(['.', ' '], '', FILE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('file'))],
            'patente_expiry_date' => ['sometimes', 'date'],

            'vehicle_front_image' => [Rule::requiredIf(empty($id)), 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('image'))],
            'vehicle_back_image' => [Rule::requiredIf(empty($id)), 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('image'))],
            'vehicle_left_image' => [Rule::requiredIf(empty($id)), 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('image'))],
            'vehicle_right_image' => [Rule::requiredIf(empty($id)), 'file', 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('image'))],

            'other_documents' => ['sometimes', 'array'],
            'other_documents.*' => 'mimes:'
                . str_replace(['.', ' '], '', IMAGE_ACCEPTED_EXTENSIONS)
                . ','
                . str_replace(['.', ' '], '', FILE_ACCEPTED_EXTENSIONS)
                . '|max:' . convertBytesToKiloBytes(maxUploadSize('file')),
        ];
    }

    public function authorize()
    {
        return Auth::check();
    }

    public function messages()
    {
        return [
            'other_documents.*.max' => translate(key: 'Each document must be less than {maxSize}', replace: ['maxSize' => readableUploadMaxFileSize('image')]),
        ];
    }

    public function prepareForValidation()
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

        if ($this->patente_expiry_date) {
            $this->merge([
                'patente_expiry_date' => Carbon::parse($this->patente_expiry_date)->toDateString(),
            ]);
        }

        showValidationMessageForUploadMaxSize(files: $this->allFiles(), isAjax: $this->ajax(), doesExpectJson: $this->expectsJson());
    }

    protected function failedValidation(Validator $validator)
    {
        $error = $validator->errors()->toArray();
        $key = key($error);
        $message = $error[$key][0] ?? null;
        $fieldName = str_contains($key, '.') ? explode('.', $key)[0] : $key;

        throw new HttpResponseException(response()->json([
            'errors' => [['error_code' => $fieldName, 'message' => $message]],
        ], 403));
    }

}
