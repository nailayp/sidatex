<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ForceDeleteBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-data');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'alasan_hapus' => trim((string) $this->input('alasan_hapus', '')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'alasan_hapus' => 'required|string|min:10|max:500',
            'konfirmasi_hapus' => [
                'required',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== 'HAPUS PERMANEN') {
                        $fail('Teks konfirmasi harus persis HAPUS PERMANEN.');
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
            'alasan_hapus.required' => 'Alasan penghapusan permanen wajib diisi.',
            'alasan_hapus.min' => 'Alasan penghapusan permanen minimal 10 karakter.',
            'alasan_hapus.max' => 'Alasan penghapusan permanen maksimal 500 karakter.',
            'konfirmasi_hapus.required' => 'Konfirmasi teks HAPUS PERMANEN wajib diisi.',
        ];
    }
}
