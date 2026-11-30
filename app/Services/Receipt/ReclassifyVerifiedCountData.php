<?php

declare(strict_types=1);

namespace App\Services\Receipt;

final readonly class ReclassifyVerifiedCountData
{
    public function __construct(
        public string $asnId,
        public VerificationSource $source,
        public int $lineId,
        public VerificationType $fromType,
        public VerificationType $toType,
        public string $quantity,
        public ?int $categoryId,
        public ?string $evidencePath,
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
            fromType: VerificationType::from($data['FromTypeId']),
            toType: VerificationType::from($data['ToTypeId']),
            quantity: (string) $data['Quantity'],
            categoryId: isset($data['CategoryId']) ? (int) $data['CategoryId'] : null,
            evidencePath: $data['EvidencePath'] ?? null,
            operationId: strtolower($data['ClientOperationId']),
            userId: $userId,
            username: $username,
        );
    }
}
