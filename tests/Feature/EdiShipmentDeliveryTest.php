<?php

declare(strict_types=1);

use App\Jobs\Recibos\SendEdiToLalaByCloseVocuherJob;
use App\Models\Configuration\EDI\SystemEventWebService;
use App\Models\Configuration\EdiShipment;
use App\Services\Receipt\CountValidationAction;
use App\Services\Receipt\CountValidationService;
use App\Services\Receipt\SaveCountValidationData;
use App\Services\Receipt\VerificationSource;
use App\Services\Receipt\VerificationType;
use App\User;
use Auth0\Laravel\Middleware\AuthenticatorMiddleware;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    config([
        'services.lala.url' => 'http://lala.example.test/RESTAdapter/Traxion/Inventario',
        'services.lala.username' => 'test-user',
        'services.lala.password' => 'test-password',
        'queue.default' => 'sync',
    ]);

    Http::preventStrayRequests();

    Schema::create('systemeventwebservice', function (Blueprint $table): void {
        $table->id();
        $table->string('centerid', 30)->nullable();
        $table->string('warehouseid', 30)->nullable();
        $table->string('reference', 40)->nullable();
        $table->string('servicename', 60)->nullable();
        $table->dateTime('processdate')->nullable();
        $table->string('code', 510)->nullable();
        $table->string('type', 100)->nullable();
        $table->string('message', 300)->nullable();
        $table->text('messagejson')->nullable();
        $table->text('messagejsonresponse')->nullable();
        $table->timestamps();
    });

    Schema::create('edishipments', function (Blueprint $table): void {
        $table->id();
        $table->string('centerid');
        $table->string('warehouseid');
        $table->string('shipmentid');
        $table->string('external_system')->nullable();
        $table->string('reference_number')->nullable();
        $table->text('request_payload')->nullable();
        $table->text('response_payload')->nullable();
        $table->string('status');
        $table->string('error_code')->nullable();
        $table->text('error_message')->nullable();
        $table->unsignedInteger('retry_count')->default(0);
        $table->dateTime('last_retry_at')->nullable();
        $table->dateTime('processed_at')->nullable();
        $table->timestamps();
    });
});

describe('LALA EDI delivery job', function (): void {
    beforeEach(function (): void {
        $this->shipment = EdiShipment::query()->create([
            'centerid' => 'C01',
            'warehouseid' => 'W01',
            'shipmentid' => 'VOUCHER-001',
            'request_payload' => [
                'ShipmentId' => 'VOUCHER-001',
                'MessageBody' => [
                    'StockRoute' => [
                        'Items' => ['Product' => [['PartNumberId' => '000123', 'QuantityRotary' => 2.5]]],
                    ],
                ],
            ],
            'status' => 'Pending',
        ]);
    });

    it('posts the stored payload using Basic Auth and completes only on HTTP 202', function (): void {
        Http::fake(['*' => Http::response(['accepted' => true], 202)]);
        $this->shipment->update(['error_code' => '500', 'error_message' => 'Previous failure']);

        $job = new SendEdiToLalaByCloseVocuherJob((int) $this->shipment->id);
        app()->call([$job, 'handle']);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === config('services.lala.url')
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('test-user:test-password'))
            && $request->hasHeader('Content-Type', 'application/json')
            && $request->data() === $this->shipment->request_payload);
        Http::assertSentCount(1);

        $this->shipment->refresh();
        expect($this->shipment->status)->toBe('Completed')
            ->and($this->shipment->processed_at)->not->toBeNull()
            ->and($this->shipment->response_payload)->toBe(['accepted' => true])
            ->and($this->shipment->error_code)->toBeNull()
            ->and($this->shipment->error_message)->toBeNull()
            ->and((int) $this->shipment->retry_count)->toBe(1)
            ->and($this->shipment->last_retry_at)->not->toBeNull();

        $event = SystemEventWebService::query()->sole();
        expect($event->servicename)->toBe('SendToLala')
            ->and($event->type)->toBe('OUT')
            ->and($event->centerid)->toBe('C01')
            ->and($event->warehouseid)->toBe('W01')
            ->and($event->reference)->toBe('VOUCHER-001')
            ->and($event->processdate)->not->toBeNull()
            ->and($event->code)->toBe('202')
            ->and($event->message)->toBe('LALA accepted the EDI shipment.')
            ->and($event->messagejson)->toBe($this->shipment->request_payload)
            ->and($event->messagejsonresponse)->toBe(['accepted' => true]);
    });

    it('records responses other than 202 as errors without automatic retries', function (int $status): void {
        Http::fake(['*' => Http::response(['message' => 'LALA response'], $status)]);

        SendEdiToLalaByCloseVocuherJob::dispatch((int) $this->shipment->id);

        $this->shipment->refresh();
        expect($this->shipment->status)->toBe('Error')
            ->and($this->shipment->processed_at)->toBeNull()
            ->and($this->shipment->error_code)->toBe((string) $status)
            ->and($this->shipment->response_payload)->toBe(['message' => 'LALA response']);
        Http::assertSentCount(1);

        $event = SystemEventWebService::query()->sole();
        expect($event->servicename)->toBe('SendToLala')
            ->and($event->type)->toBe('OUT')
            ->and($event->code)->toBe((string) $status)
            ->and($event->message)->toBe($this->shipment->error_message)
            ->and($event->messagejsonresponse)->toBe(['message' => 'LALA response']);
    })->with([200, 201, 204, 302, 400, 401, 422, 500]);

    it('stores a non-JSON response without losing the HTTP result', function (int $status, string $body): void {
        Http::fake(['*' => Http::response($body, $status, ['Content-Type' => 'text/plain'])]);

        SendEdiToLalaByCloseVocuherJob::dispatch((int) $this->shipment->id);

        $this->shipment->refresh();
        expect($this->shipment->status)->toBe($status === 202 ? 'Completed' : 'Error')
            ->and($this->shipment->response_payload)->toBe(['body' => $body]);

        expect(SystemEventWebService::query()->sole()->messagejsonresponse)->toBe(['body' => $body]);
    })->with([[202, 'Accepted'], [202, ''], [500, 'Service unavailable']]);

    it('records connection failures without exposing exception details', function (): void {
        Http::fake(['*' => Http::failedConnection()]);

        SendEdiToLalaByCloseVocuherJob::dispatch((int) $this->shipment->id);

        $this->shipment->refresh();
        expect($this->shipment->status)->toBe('Error')
            ->and($this->shipment->processed_at)->toBeNull()
            ->and($this->shipment->error_code)->toBe('CONNECTION_ERROR')
            ->and($this->shipment->response_payload)->toBeNull()
            ->and($this->shipment->error_message)->toBe('Could not connect to the LALA endpoint.');

        $event = SystemEventWebService::query()->sole();
        expect($event->code)->toBe('CONNECTION_ERROR')
            ->and($event->type)->toBe('OUT')
            ->and($event->servicename)->toBe('SendToLala')
            ->and($event->message)->toBe($this->shipment->error_message)
            ->and($event->messagejson)->toBe($this->shipment->request_payload)
            ->and($event->messagejsonresponse)->toBeNull();
    });

    it('rejects missing or invalid configuration without an HTTP request', function (string $key, ?string $value): void {
        config(['services.lala.'.$key => $value]);
        Http::fake();

        SendEdiToLalaByCloseVocuherJob::dispatch((int) $this->shipment->id);

        expect($this->shipment->refresh()->status)->toBe('Error')
            ->and($this->shipment->error_code)->toBe('CONFIGURATION_ERROR')
            ->and((int) $this->shipment->retry_count)->toBe(0);
        Http::assertNothingSent();

        $event = SystemEventWebService::query()->sole();
        expect($event->code)->toBe('CONFIGURATION_ERROR')
            ->and($event->servicename)->toBe('SendToLala')
            ->and($event->type)->toBe('OUT')
            ->and($event->messagejsonresponse)->toBeNull();

    })->with([['url', null], ['url', 'invalid-url'], ['username', ''], ['password', null]]);

    it('rejects missing or empty stored payloads', function (?array $payload): void {
        $this->shipment->update(['request_payload' => $payload]);
        Http::fake();

        SendEdiToLalaByCloseVocuherJob::dispatch((int) $this->shipment->id);

        expect($this->shipment->refresh()->status)->toBe('Error')
            ->and($this->shipment->error_code)->toBe('INVALID_PAYLOAD');
        Http::assertNothingSent();

        $event = SystemEventWebService::query()->sole();
        expect($event->code)->toBe('INVALID_PAYLOAD')
            ->and($event->servicename)->toBe('SendToLala')
            ->and($event->type)->toBe('OUT')
            ->and($event->messagejson)->toBe($payload)
            ->and($event->messagejsonresponse)->toBeNull();
    })->with([null, [[]]]);

    it('does not resend completed or deleted shipments', function (bool $deleted): void {
        Http::fake();
        $id = (int) $this->shipment->id;

        if ($deleted) {
            $this->shipment->delete();
        } else {
            $this->shipment->update(['status' => 'Completed']);
        }

        SendEdiToLalaByCloseVocuherJob::dispatch($id);

        Http::assertNothingSent();
        expect(SystemEventWebService::query()->count())->toBe(0);
    })->with([true, false]);
});

describe('pending EDI shipment command', function (): void {
    it('completes successfully when there are no pending shipments', function (): void {
        Http::fake();

        $this->artisan('receipt:process-pending-edi-shipments')
            ->expectsOutput('Processed 0 pending EDI shipments.')
            ->assertSuccessful();

        Http::assertNothingSent();
    });

    it('sends only pending records including previously attempted shipments', function (): void {
        Http::fake(['*' => Http::response('', 202)]);

        foreach (['Pending', 'Error', 'Completed', 'Pending'] as $index => $status) {
            EdiShipment::query()->create([
                'centerid' => 'C01',
                'warehouseid' => 'W01',
                'shipmentid' => 'VOUCHER-'.$index,
                'request_payload' => ['ShipmentId' => 'VOUCHER-'.$index],
                'status' => $status,
                'retry_count' => $index,
            ]);
        }

        $this->artisan('receipt:process-pending-edi-shipments')
            ->expectsOutput('Processed 2 pending EDI shipments.')
            ->assertSuccessful();

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request['ShipmentId'] === 'VOUCHER-0');
        Http::assertSent(fn (Request $request): bool => $request['ShipmentId'] === 'VOUCHER-3');
        expect(EdiShipment::query()->orderBy('id')->pluck('status')->all())
            ->toBe(['Completed', 'Error', 'Completed', 'Completed'])
            ->and(EdiShipment::query()->where('shipmentid', 'VOUCHER-3')->value('retry_count'))->toBe(4);

        $this->artisan('receipt:process-pending-edi-shipments')
            ->expectsOutput('Processed 0 pending EDI shipments.')
            ->assertSuccessful();

        Http::assertSentCount(2);
    });

    it('does not skip records across batches while their pending status changes', function (): void {
        Http::fake(['*' => Http::response('', 202)]);

        for ($index = 1; $index <= 105; $index++) {
            EdiShipment::query()->create([
                'centerid' => 'C01',
                'warehouseid' => 'W01',
                'shipmentid' => 'VOUCHER-'.$index,
                'request_payload' => ['ShipmentId' => 'VOUCHER-'.$index],
                'status' => 'Pending',
            ]);
        }

        $this->artisan('receipt:process-pending-edi-shipments')
            ->expectsOutput('Processed 105 pending EDI shipments.')
            ->assertSuccessful();

        Http::assertSentCount(105);
        expect(EdiShipment::query()->where('status', 'Pending')->count())->toBe(0)
            ->and(EdiShipment::query()->where('status', 'Completed')->count())->toBe(105);
    });

    it('continues processing pending records after a rejected shipment', function (): void {
        Http::fakeSequence()->push(['error' => 'Rejected'], 500)->push('', 202);

        foreach ([1, 2] as $index) {
            EdiShipment::query()->create([
                'centerid' => 'C01',
                'warehouseid' => 'W01',
                'shipmentid' => 'VOUCHER-'.$index,
                'request_payload' => ['ShipmentId' => 'VOUCHER-'.$index],
                'status' => 'Pending',
            ]);
        }

        $this->artisan('receipt:process-pending-edi-shipments')
            ->expectsOutput('Processed 2 pending EDI shipments.')
            ->assertSuccessful();

        Http::assertSentCount(2);
        expect(EdiShipment::query()->orderBy('id')->pluck('status')->all())->toBe(['Error', 'Completed']);
        expect(SystemEventWebService::query()->orderBy('id')->pluck('code')->all())->toBe(['500', '202'])
            ->and(SystemEventWebService::query()->where('servicename', 'SendToLala')->where('type', 'OUT')->count())->toBe(2);
    });

    it('is scheduled every five minutes without overlapping executions', function (): void {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains($event->command ?? '', 'receipt:process-pending-edi-shipments'));

        expect($events)->toHaveCount(1)
            ->and($events->first()->expression)->toBe('*/5 * * * *')
            ->and($events->first()->withoutOverlapping)->toBeTrue();
    });
});

describe('count validation EDI dispatch', function (): void {
    beforeEach(function (): void {
        Schema::create('receiptasn', function (Blueprint $table): void {
            $table->id();
            $table->string('uuid_asn');
            $table->string('shipmentid');
            $table->string('centerid');
            $table->string('warehouseid');
            $table->unsignedBigInteger('providerid');
            $table->unsignedBigInteger('operatorid');
            $table->string('statusid');
            $table->dateTime('goodissuedate')->nullable();
            $table->timestamps();
        });
        Schema::create('securityaccesswarehouses', function (Blueprint $table): void {
            $table->string('username');
            $table->string('centerid');
            $table->string('warehouseid');
        });
        Schema::create('receiptasndata', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('receiptid');
            $table->unsignedBigInteger('user_receiver');
        });
        Schema::create('receiptasntimes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('receiptid');
            $table->dateTime('verifystartdate');
            $table->dateTime('verifyfinishdate')->nullable();
        });
        Schema::create('storagecomments', function (Blueprint $table): void {
            $table->id();
            $table->string('modeltype');
            $table->unsignedBigInteger('modelid');
            $table->unsignedBigInteger('createuser');
            $table->string('type');
            $table->text('comment');
            $table->timestamps();
        });
        Schema::create('systemwarehouses', function (Blueprint $table): void {
            $table->string('warehouseid')->primary();
            $table->string('center');
            $table->string('warehouse');
        });
        Schema::create('receiptproviders', function (Blueprint $table): void {
            $table->id();
            $table->string('providerid');
            $table->string('name');
        });
        Schema::create('storageoperators', function (Blueprint $table): void {
            $table->id();
            $table->string('barcode');
            $table->string('name');
        });
        Schema::create('inventorypartnumbers', function (Blueprint $table): void {
            $table->id();
            $table->string('prtnum');
            $table->string('lngdsc');
            $table->string('barcode');
        });
        Schema::create('inventoryunitsmeasure', function (Blueprint $table): void {
            $table->id();
            $table->string('unitmeasureid');
            $table->string('ediunitmeasurecode');
        });
        Schema::create('receiptstock', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('receiptid');
            $table->unsignedBigInteger('partnumberid');
            $table->unsignedBigInteger('unitmeasureid');
            foreach (['quantity', 'rotary', 'definitive', 'invoice', 'selled', 'creditnote', 'gifts', 'loaded'] as $column) {
                $table->decimal($column, 18, 4)->default(0);
            }
        });
        Schema::create('receipt_stock_credits', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('receiptasn_id');
        });
        Schema::create('receipt_verifications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('receiptasn_id');
            $table->unsignedBigInteger('receiptstock_id');
            $table->string('type_id');
            $table->decimal('quantity', 18, 4);
        });

        DB::table('receiptasn')->insert([
            'id' => 1, 'uuid_asn' => 'receipt-uuid', 'shipmentid' => 'VOUCHER-001',
            'centerid' => 'C01', 'warehouseid' => 'W01', 'providerid' => 1, 'operatorid' => 1, 'statusid' => 'PR',
        ]);
        DB::table('securityaccesswarehouses')->insert(['username' => 'validator', 'centerid' => 'C01', 'warehouseid' => 'W01']);
        DB::table('receiptasndata')->insert(['receiptid' => 1, 'user_receiver' => 2]);
        DB::table('receiptasntimes')->insert(['receiptid' => 1, 'verifystartdate' => now()]);
        DB::table('systemwarehouses')->insert(['warehouseid' => 'W01', 'center' => 'CENTER', 'warehouse' => 'WAREHOUSE']);
        DB::table('receiptproviders')->insert(['id' => 1, 'providerid' => 'R01', 'name' => 'Test route']);
        DB::table('storageoperators')->insert(['id' => 1, 'barcode' => 'E01', 'name' => 'Test operator']);
        DB::table('inventorypartnumbers')->insert(['id' => 1, 'prtnum' => '000123', 'lngdsc' => 'Test product', 'barcode' => '123456']);
        DB::table('inventoryunitsmeasure')->insert(['id' => 1, 'unitmeasureid' => 'PZ', 'ediunitmeasurecode' => 'PZ']);
        DB::table('receiptstock')->insert(['id' => 1, 'receiptid' => 1, 'partnumberid' => 1, 'unitmeasureid' => 1, 'quantity' => 2, 'loaded' => 2]);
        DB::table('receipt_verifications')->insert(['receiptasn_id' => 1, 'receiptstock_id' => 1, 'type_id' => VerificationType::Rotary->value, 'quantity' => 2]);

        $this->validationData = new SaveCountValidationData(
            'receipt-uuid', VerificationSource::StockRoute, 1,
            VerificationType::Rotary, CountValidationAction::Confirmed, 2, 'validator',
        );
    });

    it('sends the generated EDI only after the voucher closing transaction commits', function (): void {
        Http::fake(function (Request $request): mixed {
            expect(DB::transactionLevel())->toBe(0)
                ->and(DB::table('receiptasn')->value('statusid'))->toBe('TR')
                ->and(DB::table('receiptasntimes')->value('verifyfinishdate'))->not->toBeNull()
                ->and($request->data())->toEqual(EdiShipment::query()->firstOrFail()->request_payload);

            return Http::response('', 202);
        });

        DB::beginTransaction();
        $result = app(CountValidationService::class)->save($this->validationData);

        expect($result['completed'])->toBeTrue()
            ->and(EdiShipment::query()->sole()->status)->toBe('Pending');
        Http::assertNothingSent();
        DB::commit();

        Http::assertSentCount(1);
        expect(EdiShipment::query()->sole()->status)->toBe('Completed');
    });

    it('discards the EDI send when the enclosing transaction rolls back', function (): void {
        Http::fake();
        DB::beginTransaction();

        app(CountValidationService::class)->save($this->validationData);
        DB::rollBack();

        Http::assertNothingSent();
        expect(EdiShipment::query()->count())->toBe(0)
            ->and(DB::table('receiptasn')->value('statusid'))->toBe('PR')
            ->and(DB::table('receiptasntimes')->value('verifyfinishdate'))->toBeNull();
    });

    it('queues the exact generated shipment with after-commit enabled', function (): void {
        Queue::fake();

        app(CountValidationService::class)->save($this->validationData);

        Queue::assertPushed(SendEdiToLalaByCloseVocuherJob::class, fn (SendEdiToLalaByCloseVocuherJob $job): bool => $job->afterCommit === true
            && $job->ediShipmentId === EdiShipment::query()->sole()->id);
    });

    it('does not generate or dispatch EDI while any count still requires review', function (): void {
        Queue::fake();
        $data = $this->validationData;
        $data = new SaveCountValidationData(
            $data->asnId, $data->source, $data->lineId, $data->type,
            CountValidationAction::ReviewRequired, $data->userId, $data->username,
        );

        $result = app(CountValidationService::class)->save($data);

        expect($result['completed'])->toBeFalse()
            ->and(EdiShipment::query()->count())->toBe(0)
            ->and(DB::table('receiptasn')->value('statusid'))->toBe('PR');
        Queue::assertNothingPushed();
    });

    it('keeps the voucher closed when LALA rejects the EDI', function (): void {
        Http::fake(['*' => Http::response(['error' => 'Unavailable'], 500)]);

        $result = app(CountValidationService::class)->save($this->validationData);

        expect($result['completed'])->toBeTrue()
            ->and(DB::table('receiptasn')->value('statusid'))->toBe('TR')
            ->and(DB::table('receiptasntimes')->value('verifyfinishdate'))->not->toBeNull()
            ->and(EdiShipment::query()->sole()->status)->toBe('Error');
    });

    describe('manual web EDI generation', function (): void {
        beforeEach(function (): void {
            $this->withoutMiddleware(AuthenticatorMiddleware::class);
            $this->actingAs((new User)->forceFill(['id' => 2, 'username' => 'validator']), 'web');
            DB::table('receiptasn')->where('id', 1)->update(['statusid' => 'TR']);
            Http::fake();
            Queue::fake();
        });

        it('creates a pending EDI with the existing payload builder and returns a web success alert', function (): void {
            $this->post(route('receiptasn.generate-edi', 1))
                ->assertRedirect(route('receiptasn.show', 'receipt-uuid'))
                ->assertSessionHas('success', 'EDI generado y pendiente de envío.');

            $shipment = EdiShipment::query()->sole();
            expect($shipment->status)->toBe('Pending')
                ->and($shipment->external_system)->toBe('SICAV')
                ->and((string) $shipment->reference_number)->toBe('1')
                ->and($shipment->request_payload['ShipmentId'])->toBe('VOUCHER-001')
                ->and($shipment->request_payload['MessageBody']['StockRoute']['Items']['Product'][0]['PartNumberId'])->toBe('000123')
                ->and(DB::table('receiptasn')->value('statusid'))->toBe('TR');
            Http::assertNothingSent();
            Queue::assertNothingPushed();
        });

        it('does not create another EDI when a completed shipment already exists', function (): void {
            EdiShipment::query()->create([
                'centerid' => 'C01', 'warehouseid' => 'W01', 'shipmentid' => 'VOUCHER-001',
                'status' => 'Completed',
            ]);
            DB::table('inventorypartnumbers')->where('id', 1)->update(['prtnum' => 'INVALID']);

            $this->post(route('receiptasn.generate-edi', 1))
                ->assertRedirect(route('receiptasn.show', 'receipt-uuid'))
                ->assertSessionHas('info', 'El recibo ya tiene un EDI completado; no se generó otro registro.')
                ->assertSessionMissing('success');

            expect(EdiShipment::query()->count())->toBe(1)
                ->and(EdiShipment::query()->sole()->status)->toBe('Completed');
            Http::assertNothingSent();
        });

        it('calculates EDI sales from loaded minus verified rotary and definitive quantities', function (
            string $loaded,
            string $rotary,
            string $definitive,
            string $gifts,
            float $expectedSelled,
        ): void {
            DB::table('receiptstock')->where('id', 1)->update([
                'loaded' => $loaded,
                'gifts' => $gifts,
                'selled' => 999,
            ]);
            DB::table('receipt_verifications')->update(['quantity' => $rotary]);
            DB::table('receipt_verifications')->insert([
                'receiptasn_id' => 1,
                'receiptstock_id' => 1,
                'type_id' => VerificationType::Definitive->value,
                'quantity' => $definitive,
            ]);

            $this->post(route('receiptasn.generate-edi', 1))
                ->assertSessionHas('success');

            $product = EdiShipment::query()->sole()->request_payload['MessageBody']['StockRoute']['Items']['Product'][0];

            expect((float) $product['QuantitySelled'])->toBe($expectedSelled)
                ->and((float) $product['QuantityRotary'])->toBe((float) $rotary)
                ->and((float) $product['QuantityDefinitive'])->toBe((float) $definitive)
                ->and((float) $product['QuantityGifts'])->toBe((float) $gifts)
                ->and((float) DB::table('receiptstock')->value('selled'))->toBe(999.0);
        })->with([
            'partial return' => ['534', '450', '12', '0', 72.0],
            'complete return' => ['534', '534', '0', '0', 0.0],
            'decimal quantities' => ['10.7500', '2.2500', '1.1250', '0', 7.375],
            'gifts are not deducted from sales' => ['10', '3', '1', '2', 6.0],
        ]);

        it('rejects EDI generation when verified quantities exceed the loaded quantity', function (): void {
            DB::table('receipt_verifications')->update(['quantity' => 3]);

            $this->from(route('receiptasn.show', 'receipt-uuid'))
                ->post(route('receiptasn.generate-edi', 1))
                ->assertRedirect(route('receiptasn.show', 'receipt-uuid'))
                ->assertSessionHas('error', 'QuantitySelled no puede ser negativo en el mensaje EDI.');

            expect(EdiShipment::query()->count())->toBe(0);
        });

        it('does not confuse completed shipments from another receipt or warehouse', function (string $column, string $value): void {
            EdiShipment::query()->create([
                ...['centerid' => 'C01', 'warehouseid' => 'W01', 'shipmentid' => 'VOUCHER-001'],
                $column => $value,
                'status' => 'Completed',
            ]);

            $this->post(route('receiptasn.generate-edi', 1))
                ->assertRedirect(route('receiptasn.show', 'receipt-uuid'))
                ->assertSessionHas('success');

            expect(EdiShipment::query()->where('status', 'Pending')->count())->toBe(1);
        })->with([['centerid', 'C02'], ['warehouseid', 'W02'], ['shipmentid', 'OTHER-VOUCHER']]);

        it('allows generation when the existing EDI has not completed', function (string $status): void {
            EdiShipment::query()->create([
                'centerid' => 'C01', 'warehouseid' => 'W01', 'shipmentid' => 'VOUCHER-001',
                'status' => $status,
            ]);

            $this->post(route('receiptasn.generate-edi', 1))
                ->assertRedirect(route('receiptasn.show', 'receipt-uuid'))
                ->assertSessionHas('success');

            expect(EdiShipment::query()->count())->toBe(2);
        })->with(['Pending', 'Error']);

        it('rejects generation for receipts that are not finished with a web alert', function (string $status): void {
            DB::table('receiptasn')->where('id', 1)->update(['statusid' => $status]);

            $this->from(route('receiptasn.show', 'receipt-uuid'))
                ->post(route('receiptasn.generate-edi', 1))
                ->assertRedirect(route('receiptasn.show', 'receipt-uuid'))
                ->assertSessionHas('error', 'Solo se puede generar el EDI de un recibo terminado.');

            expect(EdiShipment::query()->count())->toBe(0);
        })->with(['PG', 'IP', 'PR', 'CA']);

        it('does not generate EDI for an inaccessible receipt', function (): void {
            DB::table('securityaccesswarehouses')->delete();

            $this->from(route('receiptasn.index'))->post(route('receiptasn.generate-edi', 1))
                ->assertRedirect(route('receiptasn.index'))
                ->assertSessionHas('error', 'Vale no encontrado.');

            expect(EdiShipment::query()->count())->toBe(0);
        });

        it('returns payload validation failures as web alerts without saving an EDI', function (): void {
            DB::table('inventorypartnumbers')->where('id', 1)->update(['prtnum' => 'INVALID']);

            $this->from(route('receiptasn.show', 'receipt-uuid'))
                ->post(route('receiptasn.generate-edi', 1))
                ->assertRedirect(route('receiptasn.show', 'receipt-uuid'))
                ->assertSessionHas('error', 'PartNumberId debe tener exactamente seis dígitos, incluidos sus ceros a la izquierda.');

            expect(EdiShipment::query()->count())->toBe(0);
        });
    });
});
