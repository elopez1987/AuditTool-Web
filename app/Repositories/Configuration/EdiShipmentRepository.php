<?php

declare(strict_types=1);

namespace App\Repositories\Configuration;

use App\Models\Configuration\EDI\SystemEventWebService;
use App\Models\Configuration\EdiShipment;
use App\Models\Receipt\ReceiptAsn;
use App\Services\Configuration\EdiShipmentStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;

final class EdiShipmentRepository
{
    /** @return LazyCollection<int, EdiShipment> */
    public function pending(): LazyCollection
    {
        return EdiShipment::query()
            ->select('id')
            ->where('status', EdiShipmentStatus::Pending->value)
            ->lazyById(100);
    }

    public function findById(int $ediShipmentId): ?EdiShipment
    {
        return EdiShipment::query()->find($ediShipmentId);
    }

    public function hasCompletedFor(ReceiptAsn $receipt): bool
    {
        return EdiShipment::query()
            ->where('centerid', $receipt->centerid)
            ->where('warehouseid', $receipt->warehouseid)
            ->where('shipmentid', $receipt->shipmentid)
            ->where('status', EdiShipmentStatus::Completed->value)
            ->exists();
    }

    public function recordAttempt(EdiShipment $shipment): void
    {
        $shipment->increment('retry_count', 1, ['last_retry_at' => Carbon::now()]);
    }

    /**
     * @param  array{status: string, response_payload: array<mixed>|null, error_code: string|null, error_message: string|null, processed_at: Carbon|null}  $result
     */
    public function saveDeliveryResult(EdiShipment $shipment, array $result): void
    {
        $shipment->update($result);
    }

    /** @param array<string, mixed> $attributes */
    public function recordDeliveryEvent(array $attributes): void
    {
        SystemEventWebService::query()->create($attributes);
    }

    public function findReceiptForPayload(int $receiptId): ReceiptAsn
    {
        return ReceiptAsn::query()
            ->with([
                'warehouse',
                'provider',
                'operator',
                'stockplan.partnumber',
                'stockplan.unitmeasure',
                'stockcredits.inventorypartnumber',
                'stockcredits.inventoryunitsmeasure',
                'verifications',
            ])
            ->findOrFail($receiptId);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createPending(ReceiptAsn $receipt, array $payload): EdiShipment
    {
        return EdiShipment::query()->create([
            'centerid' => $receipt->centerid,
            'warehouseid' => $receipt->warehouseid,
            'external_system' => 'SICAV',
            'reference_number' => $receipt->id,
            'shipmentid' => $receipt->shipmentid,
            'request_payload' => $payload,
            'status' => EdiShipmentStatus::Pending->value,
        ]);
    }
}
