<?php

declare(strict_types=1);

namespace App\Services\Receipt;

final readonly class SaveCountValidationData
{
    public function __construct(
        public string $asnId,
        public VerificationSource $source,
        public int $lineId,
        public VerificationType $type,
        public CountValidationAction $action,
        public string $operationId,
        public int $userId,
        public string $username,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, int $userId, string $username): self
    {
        return new self(
            asnId: $data['AsnId'],
            source: VerificationSource::from($data['Source']),
            lineId: (int) $data['ExpectedLineId'],
            type: VerificationType::from($data['TypeId']),
            action: CountValidationAction::from($data['Action']),
            operationId: strtolower($data['ClientOperationId']),
            userId: $userId,
            username: $username,
        );
    }
}
