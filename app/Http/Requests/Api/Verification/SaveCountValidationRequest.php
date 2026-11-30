<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Verification;

use App\Services\Receipt\CountValidationAction;
use App\Services\Receipt\VerificationSource;
use App\Services\Receipt\VerificationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCountValidationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'AsnId' => ['required', 'uuid'],
            'Source' => ['required', Rule::enum(VerificationSource::class)],
            'ExpectedLineId' => ['required', 'integer', 'min:1'],
            'TypeId' => ['required', Rule::enum(VerificationType::class)],
            'Action' => ['required', Rule::enum(CountValidationAction::class)],
            'ClientOperationId' => ['required', 'uuid'],
        ];
    }

    public function authorize(): bool
    {
        return $this->user() !== null;
    }
}
