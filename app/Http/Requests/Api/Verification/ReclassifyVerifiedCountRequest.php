<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Verification;

use App\Services\Receipt\VerificationSource;
use App\Services\Receipt\VerificationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReclassifyVerifiedCountRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'AsnId' => ['required', 'uuid'],
            'Source' => ['required', Rule::enum(VerificationSource::class)],
            'ExpectedLineId' => ['required', 'integer', 'min:1'],
            'FromTypeId' => ['required', Rule::enum(VerificationType::class)],
            'ToTypeId' => ['required', 'different:FromTypeId', Rule::enum(VerificationType::class)],
            'Quantity' => ['bail', 'required', 'numeric', 'regex:/^\d{1,14}(?:\.\d{1,4})?$/', 'gt:0'],
            'CategoryId' => ['nullable', 'integer', 'required_if:ToTypeId,TRP-02'],
            'EvidencePath' => ['nullable', 'string', 'required_if:ToTypeId,TRP-02'],
            'ClientOperationId' => ['required', 'uuid'],
        ];
    }

    public function authorize(): bool
    {
        return $this->user() !== null;
    }
}
