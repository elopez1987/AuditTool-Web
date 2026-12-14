<?php

declare(strict_types=1);

namespace App\Services\Configuration;

use App\Models\Configuration\EdiShipment;
use App\Repositories\Configuration\EdiShipmentRepository;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;

final readonly class EdiShipmentDeliveryService
{
    public function __construct(
        private EdiShipmentRepository $repository,
        private Factory $http,
        private ConfigRepository $config,
    ) {}

    public function sendPending(): int
    {
        $processed = 0;

        foreach ($this->repository->pending() as $shipment) {
            $this->send((int) $shipment->id);
            $processed++;
        }

        return $processed;
    }

    public function send(int $ediShipmentId): void
    {
        $shipment = $this->repository->findById($ediShipmentId);

        if ($shipment === null || $shipment->status === EdiShipmentStatus::Completed->value) {
            return;
        }

        $url = $this->config->get('services.lala.url');
        $username = $this->config->get('services.lala.username');
        $password = $this->config->get('services.lala.password');

        if (! is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false
            || ! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)
            || ! is_string($username) || $username === ''
            || ! is_string($password) || $password === '') {
            $this->recordError($shipment, 'CONFIGURATION_ERROR', 'LALA endpoint or credentials are not configured.');

            return;
        }

        $payload = $shipment->request_payload;

        if (! is_array($payload) || $payload === []) {
            $this->recordError($shipment, 'INVALID_PAYLOAD', 'The EDI request payload is empty or invalid.');

            return;
        }

        $this->repository->recordAttempt($shipment);

        try {
            $response = $this->http->withBasicAuth($username, $password)
                ->acceptJson()
                ->asJson()
                ->connectTimeout(10)
                ->timeout(30)
                ->withoutRedirecting()
                ->post($url, $payload);
        } catch (ConnectionException) {
            $this->recordError($shipment, 'CONNECTION_ERROR', 'Could not connect to the LALA endpoint.');

            return;
        }

        $responsePayload = $response->json();
        $responsePayload = is_array($responsePayload) ? $responsePayload : ['body' => $response->body()];
        $accepted = $response->status() === 202;

        $this->repository->saveDeliveryResult($shipment, [
            'status' => $accepted ? EdiShipmentStatus::Completed->value : EdiShipmentStatus::Error->value,
            'response_payload' => $responsePayload,
            'error_code' => $accepted ? null : (string) $response->status(),
            'error_message' => $accepted ? null : 'LALA returned HTTP '.$response->status().'; expected HTTP 202.',
            'processed_at' => $accepted ? Carbon::now() : null,
        ]);

        $this->recordDeliveryEvent(
            $shipment,
            (string) $response->status(),
            $shipment->error_message ?? 'LALA accepted the EDI shipment.',
        );
    }

    private function recordError(EdiShipment $shipment, string $code, string $message): void
    {
        $this->repository->saveDeliveryResult($shipment, [
            'status' => EdiShipmentStatus::Error->value,
            'response_payload' => null,
            'error_code' => $code,
            'error_message' => $message,
            'processed_at' => null,
        ]);

        $this->recordDeliveryEvent($shipment, $code, $message);
    }

    private function recordDeliveryEvent(EdiShipment $shipment, string $code, string $message): void
    {
        $this->repository->recordDeliveryEvent([
            'centerid' => $shipment->centerid,
            'warehouseid' => $shipment->warehouseid,
            'reference' => mb_substr((string) $shipment->shipmentid, 0, 40),
            'servicename' => 'SendToLala',
            'processdate' => Carbon::now()->format('Y-m-d H:i:s'),
            'code' => $code,
            'type' => 'OUT',
            'message' => mb_substr($message, 0, 300),
            'messagejson' => $shipment->request_payload,
            'messagejsonresponse' => $shipment->response_payload,
        ]);
    }
}
