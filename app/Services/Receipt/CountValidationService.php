<?php

declare(strict_types=1);

namespace App\Services\Receipt;

use App\Exceptions\ApiBusinessRuleException;
use App\Exceptions\ApiEntityNotFoundException;
use App\Models\General\StorageComment;
use App\Models\Receipt\ReceiptAsn;
use App\Models\Receipt\ReceiptVerification;
use App\Repositories\Receipt\CountValidationRepository;
use App\Repositories\Receipt\VerificationRepository;
use App\Services\Configuration\EdiShipmentPayloadService;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

final readonly class CountValidationService
{
    public function __construct(
        private CountValidationRepository $repository,
        private VerificationRepository $verificationRepository,
        private EdiShipmentPayloadService $ediShipmentPayloadService,
        private ConnectionInterface $connection,
    ) {}

    public function start(string $asnId, int $userId, string $username): void
    {
        $this->connection->transaction(function () use ($asnId, $userId, $username): void {
            $asn = $this->lockedPostPreDownloadAsn($asnId, $username);
            $data = $this->repository->data((int) $asn->id);
            $time = $this->repository->time((int) $asn->id);

            if ($data?->getAttribute('user_verification') !== null
                && (int) $data->getAttribute('user_verification') === $userId) {
                throw new ApiBusinessRuleException('El usuario del primer conteo no puede iniciar la validación.');
            }

            if ($time?->getAttribute('verifystartdate') !== null) {
                throw new ApiBusinessRuleException('La validación de conteos ya fue iniciada.');
            }
            if ($this->flatten($this->groups((int) $asn->id)) === []) {
                throw new ApiBusinessRuleException('El recibo no tiene cantidades verificadas para validar.');
            }

            $this->repository->start((int) $asn->id, $userId);
        }, 3);
    }

    /** @return array{StockRoute: list<array<string, mixed>>, CreditNote: list<array<string, mixed>>} */
    public function counts(string $asnId, int $userId, string $username): array
    {
        return $this->connection->transaction(function () use ($asnId, $userId, $username): array {
            $asn = $this->lockedActiveValidation($asnId, $userId, $username);

            return $this->groups((int) $asn->id);
        }, 3);
    }

    /** @return array{status: string, completed: bool, replayed: bool} */
    public function save(SaveCountValidationData $data): array
    {
        return $this->connection->transaction(function () use ($data): array {
            $asn = $this->lockedActiveValidation($data->asnId, $data->userId, $data->username);
            $groups = $this->groups((int) $asn->id);
            $key = $this->key($data->source, $data->lineId, $data->type);

            if (! isset($this->flatten($groups)[$key])) {
                throw new ApiEntityNotFoundException('El grupo de conteo no pertenece al vale.');
            }

            $events = $this->repository->events((int) $asn->id);
            $replayed = $this->assertOperation($events, $data->operationId, [
                'Action' => $data->action->value,
                'Source' => $data->source->value,
                'ExpectedLineId' => $data->lineId,
                'TypeId' => $data->type->value,
            ]);

            if (! $replayed) {
                $this->repository->recordEvent((int) $asn->id, $data->userId, [
                    'Action' => $data->action->value,
                    'Source' => $data->source->value,
                    'ExpectedLineId' => $data->lineId,
                    'TypeId' => $data->type->value,
                    'ClientOperationId' => $data->operationId,
                ]);
            }

            $completed = $this->completeIfConfirmed($asn);

            return [
                'status' => $data->action->value,
                'completed' => $completed,
                'replayed' => $replayed,
            ];
        }, 3);
    }

    /** @return array{StockRoute: list<array<string, mixed>>, CreditNote: list<array<string, mixed>>} */
    public function reviewRequired(string $asnId, int $userId, string $username): array
    {
        return $this->connection->transaction(function () use ($asnId, $userId, $username): array {
            $asn = $this->lockedActiveValidation($asnId, $userId, $username);
            $groups = $this->groups((int) $asn->id);

            return [
                VerificationSource::StockRoute->value => array_values(array_filter(
                    $groups[VerificationSource::StockRoute->value],
                    fn (array $group): bool => $group['ValidationStatus'] === CountValidationAction::ReviewRequired->value,
                )),
                VerificationSource::CreditNote->value => array_values(array_filter(
                    $groups[VerificationSource::CreditNote->value],
                    fn (array $group): bool => $group['ValidationStatus'] === CountValidationAction::ReviewRequired->value,
                )),
            ];
        }, 3);
    }

    /** @param null|Closure(ReceiptAsn): string $storeEvidence
     * @return array{status: string, completed: bool, replayed: bool}
     */
    public function reclassify(ReclassifyVerifiedCountData $data, ?Closure $storeEvidence = null): array
    {
        return $this->connection->transaction(function () use ($data, $storeEvidence): array {
            $asn = $this->lockedActiveValidation($data->asnId, $data->userId, $data->username);

            if ($data->fromType === $data->toType) {
                throw ValidationException::withMessages(['ToTypeId' => ['El tipo destino debe ser distinto al origen.']]);
            }

            $line = $this->line((int) $asn->id, $data->source, $data->lineId);
            $events = $this->repository->events((int) $asn->id);
            $replayed = $this->assertOperation($events, $data->operationId, [
                'Action' => CountValidationAction::Confirmed->value,
                'Source' => $data->source->value,
                'ExpectedLineId' => $data->lineId,
                'FromTypeId' => $data->fromType->value,
                'ToTypeId' => $data->toType->value,
                'Quantity' => $data->quantity,
            ]);

            if ($replayed) {
                return [
                    'status' => CountValidationAction::Confirmed->value,
                    'completed' => $this->completeIfConfirmed($asn),
                    'replayed' => true,
                ];
            }

            $statuses = $this->statuses($events);
            $fromKey = $this->key($data->source, $data->lineId, $data->fromType);
            if (($statuses[$fromKey] ?? 'Pending') !== CountValidationAction::ReviewRequired->value) {
                throw new ApiBusinessRuleException('El grupo origen debe estar marcado para validar antes de reclasificarse.');
            }

            $quantity = ReceiptQuantity::decimal($data->quantity);
            $this->assertUnitQuantity($line, $quantity);
            $captures = $this->repository->captures((int) $asn->id, $line, $data->fromType);
            $available = ReceiptQuantity::decimal('0');
            foreach ($captures as $capture) {
                $available = $available->plus((string) $capture->quantity);
            }

            if ($quantity->isGreaterThan($available)) {
                throw ValidationException::withMessages(['Quantity' => ['La cantidad a reclasificar excede el saldo del tipo origen.']]);
            }

            $totals = $this->totals((int) $asn->id, $line);
            $expected = ReceiptQuantity::expected($line->quantity);
            if ($totals[VerificationType::Rotary->value]->plus($totals[VerificationType::Definitive->value])->isGreaterThan($expected)) {
                throw new ApiBusinessRuleException('Los conteos de la línea exceden ExpectedTotal; requiere conciliación.');
            }

            $evidencePath = null;
            if ($data->toType === VerificationType::Definitive) {
                if ($data->categoryId === null || $data->evidencePath === null) {
                    throw ValidationException::withMessages([
                        'CategoryId' => ['La reclasificación a definitivo requiere categoría y evidencia.'],
                        'EvidencePath' => ['La reclasificación a definitivo requiere categoría y evidencia.'],
                    ]);
                }

                $evidencePath = $storeEvidence === null ? null : $storeEvidence($asn);
            }

            $remaining = $quantity;
            foreach ($captures as $capture) {
                if ($remaining->isZero()) {
                    break;
                }

                $captured = ReceiptQuantity::decimal((string) $capture->quantity);
                $moved = $captured->isGreaterThan($remaining) ? $remaining : $captured;

                if ($moved->isEqualTo($captured)) {
                    $this->updateType($capture, $data, $evidencePath);
                } else {
                    $capture->update(['quantity' => (string) $captured->minus($moved)]);
                    $this->splitCapture($capture, $moved, $data, $evidencePath);
                }

                $remaining = $remaining->minus($moved);
            }

            $projected = $this->totals((int) $asn->id, $line);
            if ($projected[VerificationType::Rotary->value]->plus($projected[VerificationType::Definitive->value])->isGreaterThan($expected)) {
                throw new ApiBusinessRuleException('La reclasificación excede ExpectedTotal.');
            }

            $this->refreshCreditBalances((int) $asn->id, $line, $projected);
            foreach ([$data->fromType, $data->toType] as $type) {
                $this->repository->recordEvent((int) $asn->id, $data->userId, [
                    'Action' => CountValidationAction::Confirmed->value,
                    'Source' => $data->source->value,
                    'ExpectedLineId' => $data->lineId,
                    'TypeId' => $type->value,
                    'FromTypeId' => $data->fromType->value,
                    'ToTypeId' => $data->toType->value,
                    'Quantity' => (string) $quantity,
                    'ClientOperationId' => $data->operationId,
                ]);
            }

            return [
                'status' => CountValidationAction::Confirmed->value,
                'completed' => $this->completeIfConfirmed($asn),
                'replayed' => false,
            ];
        }, 3);
    }

    /** @return array{StockRoute: list<array<string, mixed>>, CreditNote: list<array<string, mixed>>} */
    private function groups(int $receiptId): array
    {
        $events = $this->repository->events($receiptId);
        $statuses = $this->statuses($events);
        $groups = [
            VerificationSource::StockRoute->value => [],
            VerificationSource::CreditNote->value => [],
        ];

        foreach ($this->verificationRepository->lines($receiptId) as $line) {
            foreach (VerificationType::cases() as $type) {
                $total = $this->totals($receiptId, $line)[$type->value];
                if (! $total->isPositive()) {
                    continue;
                }

                $groups[$line->source->value][] = [
                    'Source' => $line->source->value,
                    'ExpectedLineId' => $line->id,
                    'PartNumberCode' => $line->partNumberCode,
                    'Description' => $line->description,
                    'BarCode' => $line->barcode,
                    'UnitId' => $line->unitId,
                    'UoMBase' => $line->unitCode,
                    'TypeId' => $type->value,
                    'VerifiedQuantity' => (string) $total,
                    'ExpectedTotal' => $line->quantity,
                    'ValidationStatus' => $statuses[$this->key($line->source, $line->id, $type)] ?? 'Pending',
                ];
            }
        }

        return $groups;
    }

    /** @return array<string, BigDecimal> */
    private function totals(int $receiptId, ExpectedReceiptLine $line): array
    {
        $totals = [
            VerificationType::Rotary->value => ReceiptQuantity::decimal('0'),
            VerificationType::Definitive->value => ReceiptQuantity::decimal('0'),
        ];

        foreach ($this->repository->allLineCaptures($receiptId, $line) as $capture) {
            $type = VerificationType::tryFrom((string) $capture->type_id);
            if ($type !== null) {
                $totals[$type->value] = $totals[$type->value]->plus((string) $capture->quantity);
            }
        }

        return $totals;
    }

    private function line(int $receiptId, VerificationSource $source, int $lineId): ExpectedReceiptLine
    {
        foreach ($this->verificationRepository->lines($receiptId, true) as $line) {
            if ($line->source === $source && $line->id === $lineId) {
                return $line;
            }
        }

        throw new ApiEntityNotFoundException('La línea no pertenece al vale.');
    }

    private function assertUnitQuantity(ExpectedReceiptLine $line, BigDecimal $quantity): void
    {
        if (strtoupper(trim((string) $line->unitCode)) === 'PZ' && ! $quantity->getFractionalPart()->isZero()) {
            throw ValidationException::withMessages([
                'Quantity' => ['La unidad PZ no admite cantidades fraccionadas.'],
            ]);
        }
    }

    private function lockedPostPreDownloadAsn(string $asnId, string $username): ReceiptAsn
    {
        $asn = $this->repository->lockAsn($asnId, $username);
        if ($asn === null) {
            throw new ApiEntityNotFoundException('Vale no encontrado.');
        }
        if ($asn->statusid !== 'PR') {
            throw new ApiBusinessRuleException('El recibo debe estar en PRE-DESCARGA para validar conteos.');
        }

        return $asn;
    }

    private function lockedActiveValidation(string $asnId, int $userId, string $username): ReceiptAsn
    {
        $asn = $this->lockedPostPreDownloadAsn($asnId, $username);
        $data = $this->repository->data((int) $asn->id);
        $time = $this->repository->time((int) $asn->id);

        if ($data === null || (int) $data->getAttribute('user_receiver') !== $userId
            || $time?->getAttribute('verifystartdate') === null || $time->getAttribute('verifyfinishdate') !== null) {
            throw new ApiBusinessRuleException('La validación de conteos no está activa para este usuario.');
        }

        return $asn;
    }

    /** @return array<string, string> */
    private function statuses(iterable $events): array
    {
        $statuses = [];

        foreach ($events as $event) {
            $payload = json_decode((string) $event->comment, true);
            if (! is_array($payload) || ! isset($payload['Source'], $payload['ExpectedLineId'], $payload['TypeId'], $payload['Action'])) {
                continue;
            }

            $source = VerificationSource::tryFrom((string) $payload['Source']);
            $type = VerificationType::tryFrom((string) $payload['TypeId']);
            if ($source === null || $type === null) {
                continue;
            }

            $statuses[$this->key($source, (int) $payload['ExpectedLineId'], $type)] = (string) $payload['Action'];
        }

        return $statuses;
    }

    /** @param array{StockRoute: list<array<string, mixed>>, CreditNote: list<array<string, mixed>>} $groups
     * @return array<string, array<string, mixed>>
     */
    private function flatten(array $groups): array
    {
        $result = [];
        foreach ($groups as $sourceGroups) {
            foreach ($sourceGroups as $group) {
                $result[$this->key(
                    VerificationSource::from($group['Source']),
                    $group['ExpectedLineId'],
                    VerificationType::from($group['TypeId']),
                )] = $group;
            }
        }

        return $result;
    }

    /** @param Collection<int, StorageComment> $events
     * @param  array<string, mixed>  $expected
     */
    private function assertOperation(iterable $events, string $operationId, array $expected): bool
    {
        foreach ($events as $event) {
            $payload = json_decode((string) $event->comment, true);
            if (! is_array($payload) || ($payload['ClientOperationId'] ?? null) !== $operationId) {
                continue;
            }

            foreach ($expected as $key => $value) {
                if (($payload[$key] ?? null) !== $value) {
                    throw new ApiBusinessRuleException('ClientOperationId ya fue utilizado con otros datos.');
                }
            }

            return true;
        }

        return false;
    }

    private function completeIfConfirmed(ReceiptAsn $asn): bool
    {
        $groups = $this->flatten($this->groups((int) $asn->id));
        foreach ($groups as $group) {
            if ($group['ValidationStatus'] !== CountValidationAction::Confirmed->value) {
                return false;
            }
        }

        $this->ediShipmentPayloadService->createPendingFor($asn);
        $this->repository->finish((int) $asn->id);

        return true;
    }

    private function updateType(
        ReceiptVerification $capture,
        ReclassifyVerifiedCountData $data,
        ?string $evidencePath,
    ): void {
        $attributes = ['type_id' => $data->toType->value];
        if ($data->toType === VerificationType::Definitive) {
            $attributes['catetory_incidence_id'] = $data->categoryId;
            $attributes['evidence_path'] = $evidencePath;
        }

        $capture->update($attributes);
    }

    private function splitCapture(
        ReceiptVerification $capture,
        BigDecimal $quantity,
        ReclassifyVerifiedCountData $data,
        ?string $evidencePath,
    ): void {
        $split = $capture->replicate();
        $split->quantity = (string) $quantity;
        $split->type_id = $data->toType->value;
        $split->client_operation_id = null;
        $split->request_fingerprint = null;
        $split->balance_snapshot = null;

        if ($data->toType === VerificationType::Definitive) {
            $split->catetory_incidence_id = $data->categoryId;
            $split->evidence_path = $evidencePath;
        }

        $this->repository->createSplitCapture($split);
    }

    /** @param array<string, BigDecimal> $totals */
    private function refreshCreditBalances(int $receiptId, ExpectedReceiptLine $line, array $totals): void
    {
        if ($line->source !== VerificationSource::CreditNote) {
            return;
        }

        $expected = ReceiptQuantity::expected($line->quantity);
        $this->verificationRepository->updateCreditBalances(
            $line->id,
            (string) $expected->minus($totals[VerificationType::Rotary->value])->minus($totals[VerificationType::Definitive->value]),
            (string) $totals[VerificationType::Rotary->value],
            (string) $totals[VerificationType::Definitive->value],
        );
    }

    private function key(VerificationSource $source, int $lineId, VerificationType $type): string
    {
        return $source->value.':'.$lineId.':'.$type->value;
    }
}
