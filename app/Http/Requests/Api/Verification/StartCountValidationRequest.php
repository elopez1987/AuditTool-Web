<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Verification;

use Illuminate\Foundation\Http\FormRequest;

class StartCountValidationRequest extends FormRequest
{
    public function rules(): array
    {
        return ['AsnId' => ['required', 'uuid']];
    }

    public function authorize(): bool
    {
        return $this->user() !== null;
    }
}
