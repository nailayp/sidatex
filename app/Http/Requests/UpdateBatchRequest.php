<?php

namespace App\Http\Requests;

use App\Enums\BatchStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateBatchRequest extends FormRequest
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
        return [
            'nama_file' => [
                'required',
                'string',
                'max:255',
                'regex:/^[^\/\\\\]+$/',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (str_contains((string) $value, '..')) {
                        $fail('Nama dokumen tidak boleh mengandung karakter traversal (..).');
                    }
                },
            ],
            'jenis_data' => 'required|in:Ekspor,Impor',
            // Rule status dipertahankan untuk menolak payload status non-resmi (mis. DRAFT -> 422),
            // sementara kolom data_batches.status tetap dikunci (hanya diubah via toggleRelease()).
            'status' => [
                'nullable',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== null && trim((string) $value) !== '' && !BatchStatus::isValid((string) $value)) {
                        $fail('Status data tidak valid. Hanya status PRIVATE dan RILIS yang diizinkan.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama_file.required' => 'Nama dokumen tidak boleh kosong.',
            'nama_file.regex' => 'Nama dokumen tidak boleh mengandung karakter pemisah path (/ atau \\).',
            'jenis_data.required' => 'Jenis data wajib dipilih.',
            'jenis_data.in' => 'Jenis data harus berupa Ekspor atau Impor.',
        ];
    }
}
