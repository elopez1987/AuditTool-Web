<?php

declare(strict_types=1);

namespace App\Http\Controllers\Apis\Verification;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Verification\ReclassifyVerifiedCountRequest;
use App\Http\Requests\Api\Verification\SaveCountValidationRequest;
use App\Http\Requests\Api\Verification\StartCountValidationRequest;
use App\Http\Requests\Api\Verification\VerifiedCountsRequest;
use App\Models\Receipt\ReceiptAsn;
use App\Models\Receipt\ReceiptVerification;
use App\Services\Receipt\CountValidationService;
use App\Services\Receipt\ReclassifyVerifiedCountData;
use App\Services\Receipt\SaveCountValidationData;
use App\Traits\Api\ModernApiResponse;
use App\Traits\Web\General\EvidencePhotoTrait;
use Illuminate\Http\JsonResponse;

/**
 * Segunda validación opcional de conteos.
 *
 * @tags Verificación de recibos
 */
class CountValidationController extends Controller
{
    use EvidencePhotoTrait, ModernApiResponse;

    public function __construct(private readonly CountValidationService $service) {}

    /** @operationId startCountValidation */
    public function start(StartCountValidationRequest $request): JsonResponse
    {
        $this->service->start(
            $request->validated('AsnId'),
            (int) $request->user()->getAuthIdentifier(),
            (string) $request->user()->username,
        );

        return $this->modernSuccessResponse(data: []);
    }

    /** @operationId listVerifiedCounts */
    public function counts(VerifiedCountsRequest $request): JsonResponse
    {
        return $this->modernSuccessResponse(data: $this->service->counts(
            $request->validated('AsnId'),
            (int) $request->user()->getAuthIdentifier(),
            (string) $request->user()->username,
        ));
    }

    /** @operationId saveCountValidation */
    public function save(SaveCountValidationRequest $request): JsonResponse
    {
        $result = $this->service->save(SaveCountValidationData::fromArray(
            $request->validated(),
            (int) $request->user()->getAuthIdentifier(),
            (string) $request->user()->username,
        ));

        return $this->modernSuccessResponse(
            data: $result,
            message: 'Validación de conteo procesada exitosamente',
            serviceName: 'save-count-validation',
            httpStatus: 201,
        );
    }

    /** @operationId listReviewRequiredCounts */
    public function reviewRequired(VerifiedCountsRequest $request): JsonResponse
    {
        return $this->modernSuccessResponse(data: $this->service->reviewRequired(
            $request->validated('AsnId'),
            (int) $request->user()->getAuthIdentifier(),
            (string) $request->user()->username,
        ));
    }

    /** @operationId reclassifyVerifiedCount */
    public function reclassify(ReclassifyVerifiedCountRequest $request): JsonResponse
    {
        $data = ReclassifyVerifiedCountData::fromArray(
            $request->validated(),
            (int) $request->user()->getAuthIdentifier(),
            (string) $request->user()->username,
        );
        $result = $this->service->reclassify(
            $data,
            $data->evidencePath === null ? null : function (ReceiptAsn $asn) use ($data): string {
                return $this->saveFileToModelBase64(
                    $data->evidencePath,
                    ReceiptVerification::class,
                    $asn,
                    'receipt-verifications',
                    $data->toType->value,
                    'ReceiptVerification',
                );
            },
            function (ReceiptAsn $asn, ReceiptVerification $verification, string $path) use ($data): void {
                $this->createEvidencePhoto(
                    ReceiptVerification::class,
                    $verification->getKey(),
                    $path,
                    $data->toType->value,
                    $asn,
                );
            },
        );

        return $this->modernSuccessResponse(
            data: $result,
            message: 'Reclasificación procesada exitosamente',
            serviceName: 'reclassify-verified-count',
            httpStatus: 201,
        );
    }
}
