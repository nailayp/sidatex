<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class BulkBatchIdsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-data');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return self::batchIdRules();
    }

    /**
     * @return array<string, mixed>
     */
    public static function batchIdRules(): array
    {
        return [
            'batch_ids' => ['required', 'array', 'min:1', 'max:500'],
            'batch_ids.*' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::batchIdMessages();
    }

    /**
     * @return array<string, string>
     */
    public static function batchIdMessages(): array
    {
        return [
            'batch_ids.required' => 'Pilih minimal 1 data untuk diproses.',
            'batch_ids.array' => 'Format daftar ID data tidak valid.',
            'batch_ids.min' => 'Pilih minimal 1 data untuk diproses.',
            'batch_ids.max' => 'Maksimal 500 data dapat diproses dalam satu kali aksi massal.',
            'batch_ids.*.integer' => 'Terdapat ID data yang tidak valid.',
            'batch_ids.*.min' => 'Terdapat ID data yang tidak valid.',
        ];
    }
}
