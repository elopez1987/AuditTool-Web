<?php

declare(strict_types=1);

namespace App\Repositories\Receipt;

use App\Models\General\StorageComment;
use App\Models\Receipt\ReceiptAsn;
use App\Models\Receipt\ReceiptAsnData;
use App\Models\Receipt\ReceiptAsnTime;
use App\Models\Receipt\ReceiptVerification;
use App\Services\Receipt\ExpectedReceiptLine;
use App\Services\Receipt\VerificationType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

final class CountValidationRepository
{
    private const string EVENT_TYPE = 'COUNT_VALIDATION_EVENT';

    public function lockAsn(string $uuid, string $username): ?ReceiptAsn
    {
        return $this->accessibleAsn($username)->where('uuid_asn', $uuid)->lockForUpdate()->first();
    }

    public function data(int $receiptId): ?ReceiptAsnData
    {
        return ReceiptAsnData::query()->where('receiptid', $receiptId)->lockForUpdate()->first();
    }

    public function time(int $receiptId): ?ReceiptAsnTime
    {
        return ReceiptAsnTime::query()->where('receiptid', $receiptId)->lockForUpdate()->first();
    }

    public function start(int $receiptId, int $userId): void
    {
        ReceiptAsnData::query()->updateOrCreate(
            ['receiptid' => $receiptId],
            ['user_receiver' => $userId],
        );
        ReceiptAsnTime::query()->updateOrCreate(
            ['receiptid' => $receiptId],
            ['verifystartdate' => Carbon::now()],
        );
    }

    public function finish(int $receiptId): void
    {
        ReceiptAsn::query()
            ->where('id', $receiptId)
            ->update([
                'statusid' => 'TR',
                'goodissuedate' => Carbon::now(),
            ]);

        ReceiptAsnTime::query()
            ->where('receiptid', $receiptId)
            ->update(['verifyfinishdate' => Carbon::now()]);
    }

    public function isInProgress(int $receiptId): bool
    {
        return ReceiptAsnTime::query()
            ->where('receiptid', $receiptId)
            ->whereNotNull('verifystartdate')
            ->whereNull('verifyfinishdate')
            ->exists();
    }

    public function hasStarted(int $receiptId): bool
    {
        return ReceiptAsnTime::query()
            ->where('receiptid', $receiptId)
            ->whereNotNull('verifystartdate')
            ->exists();
    }

    /** @return Collection<int, StorageComment> */
    public function events(int $receiptId): Collection
    {
        return StorageComment::query()
            ->where('modeltype', 'ReceiptAsn')
            ->where('modelid', $receiptId)
            ->where('type', self::EVENT_TYPE)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /** @param array<string, mixed> $payload */
    public function recordEvent(int $receiptId, int $userId, array $payload): StorageComment
    {
        return StorageComment::query()->create([
            'modeltype' => 'ReceiptAsn',
            'modelid' => $receiptId,
            'createuser' => $userId,
            'type' => self::EVENT_TYPE,
            'comment' => json_encode($payload, JSON_THROW_ON_ERROR),
        ]);
    }

    /** @return Collection<int, ReceiptVerification> */
    public function captures(int $receiptId, ExpectedReceiptLine $line, VerificationType $type): Collection
    {
        return ReceiptVerification::query()
            ->where('receiptasn_id', $receiptId)
            ->where($line->source->foreignKey(), $line->id)
            ->where('type_id', $type->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /** @return Collection<int, ReceiptVerification> */
    public function allLineCaptures(int $receiptId, ExpectedReceiptLine $line): Collection
    {
        return ReceiptVerification::query()
            ->where('receiptasn_id', $receiptId)
            ->where($line->source->foreignKey(), $line->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    public function saveCapture(ReceiptVerification $capture): void
    {
        $capture->save();
    }

    public function createSplitCapture(ReceiptVerification $capture): ReceiptVerification
    {
        $capture->saveQuietly();

        return $capture;
    }

    /** @return Builder<ReceiptAsn> */
    private function accessibleAsn(string $username): Builder
    {
        return ReceiptAsn::query()
            ->whereExists(function (QueryBuilder $query) use ($username): void {
                $query->selectRaw('1')
                    ->from('securityaccesswarehouses')
                    ->where('username', $username)
                    ->whereColumn('securityaccesswarehouses.centerid', 'receiptasn.centerid')
                    ->whereColumn('securityaccesswarehouses.warehouseid', 'receiptasn.warehouseid');
            });
    }
}
