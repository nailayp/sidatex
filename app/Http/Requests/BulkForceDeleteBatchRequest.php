<?php

namespace App\Http\Requests;

class BulkForceDeleteBatchRequest extends ForceDeleteBatchRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(
            parent::rules(),
            BulkBatchIdsRequest::batchIdRules()
        );
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(
            parent::messages(),
            BulkBatchIdsRequest::batchIdMessages()
        );
    }
}
