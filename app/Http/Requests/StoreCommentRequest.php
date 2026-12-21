<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Gate;

class StoreCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-comments');
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Akses ditolak. Hanya Super Admin dan Viewer Eksekutif yang dapat menambahkan komentar.',
        ], 403));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'batch_id' => 'required|integer|exists:data_batches,batch_id',
            'komentar' => 'required|string|max:2000',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'batch_id.required' => 'Batch ID wajib disertakan.',
            'batch_id.exists' => 'Batch data tidak ditemukan di sistem.',
            'komentar.required' => 'Isi komentar tidak boleh kosong.',
            'komentar.max' => 'Komentar maksimal 2.000 karakter.',
        ];
    }
}
