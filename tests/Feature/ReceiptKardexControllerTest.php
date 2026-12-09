<?php

declare(strict_types=1);

use App\Http\Controllers\Receipt\EventReceiptController;
use App\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as PdfDocument;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->prepareAuthenticationSchema();
    $this->actingAs(User::findOrFail($this->localUser()), 'web');

    Schema::create('systemparameters', function (Blueprint $table): void {
        $table->id();
        $table->string('parameterid');
    });
    Schema::create('systemdetailparameter', function (Blueprint $table): void {
        $table->id();
        $table->bigInteger('parameterid');
        $table->string('value01');
    });
    Schema::create('systemstatus', function (Blueprint $table): void {
        $table->string('statusid');
    });
    Schema::create('receiptasn', function (Blueprint $table): void {
        $table->id();
        $table->string('shipmentid');
        $table->string('centerid');
        $table->string('warehouseid');
        $table->string('statusid');
        $table->bigInteger('providerid')->nullable();
        $table->bigInteger('operatorid')->nullable();
    });
    Schema::create('storageevidencephotos', function (Blueprint $table): void {
        $table->id();
        $table->bigInteger('model_id');
        $table->string('model_type');
        $table->string('path');
    });
    Schema::create('inventorypartnumbers', function (Blueprint $table): void {
        $table->id();
        $table->string('prtnum');
        $table->string('lngdsc');
        $table->string('barcode')->nullable();
    });
    Schema::create('inventoryunitsmeasure', function (Blueprint $table): void {
        $table->id();
        $table->string('unitmeasureid');
    });
    Schema::create('receiptstock', function (Blueprint $table): void {
        $table->id();
        $table->bigInteger('receiptid');
        $table->bigInteger('partnumberid');
        $table->bigInteger('unitmeasureid');
        foreach (['quantity', 'rotary', 'definitive', 'loaded', 'gifts', 'invoice', 'creditnote'] as $column) {
            $table->decimal($column, 18, 4);
        }
    });
    Schema::create('receipt_stock_credits', function (Blueprint $table): void {
        $table->id();
        $table->bigInteger('receiptasn_id');
        $table->bigInteger('inventorypartnumber_id');
        $table->bigInteger('inventoryunitsmeasure_id');
        foreach (['quantity', 'rotary', 'definitive', 'quantity_missing'] as $column) {
            $table->decimal($column, 18, 4);
        }
    });
    Schema::create('receipt_verifications', function (Blueprint $table): void {
        $table->id();
        $table->bigInteger('receiptasn_id');
        $table->bigInteger('inventorypartnumber_id');
        $table->bigInteger('receiptstock_id')->nullable();
        $table->bigInteger('receipt_stock_credit_id')->nullable();
        $table->string('type_id');
        $table->decimal('quantity', 18, 4);
    });

    DB::table('systemparameters')->insert(['id' => 1, 'parameterid' => 'PARAM-IMG']);
    DB::table('systemdetailparameter')->insert(['parameterid' => 1, 'value01' => public_path()]);
    DB::table('securityaccesswarehouses')->insert([
        'username' => 'mobile.user', 'centerid' => 'CENTER', 'warehouseid' => 'WAREHOUSE',
    ]);
    DB::table('receiptasn')->insert([
        'id' => 1, 'shipmentid' => 'ASN-001', 'centerid' => 'CENTER',
        'warehouseid' => 'WAREHOUSE', 'statusid' => 'TR',
    ]);
    DB::table('inventorypartnumbers')->insert(['id' => 1, 'prtnum' => 'SKU-001', 'lngdsc' => 'Leche entera']);
    DB::table('inventoryunitsmeasure')->insert(['id' => 1, 'unitmeasureid' => 'KG']);
    foreach ([1, 2] as $id) {
        DB::table('receiptstock')->insert([
            'id' => $id, 'receiptid' => 1, 'partnumberid' => 1, 'unitmeasureid' => 1,
            'quantity' => 10, 'rotary' => 4, 'definitive' => 6,
            'loaded' => 20, 'gifts' => 2, 'invoice' => 10, 'creditnote' => 2,
        ]);
    }
    DB::table('receipt_stock_credits')->insert([
        'id' => 1, 'receiptasn_id' => 1, 'inventorypartnumber_id' => 1,
        'inventoryunitsmeasure_id' => 1, 'quantity' => 5, 'rotary' => 0,
        'definitive' => 1.125, 'quantity_missing' => 3.875,
    ]);
    foreach ([
        [1, 1, null, 'TRP-01', '1.0000'],
        [1, 1, null, 'TRP-01', '1.2500'],
        [1, 1, null, 'TRP-02', '3.5000'],
        [1, null, 1, 'TRP-02', '1.1250'],
        [2, 1, null, 'TRP-01', '100.0000'],
    ] as [$receiptId, $stockId, $creditId, $type, $quantity]) {
        DB::table('receipt_verifications')->insert([
            'receiptasn_id' => $receiptId, 'inventorypartnumber_id' => 1,
            'receiptstock_id' => $stockId, 'receipt_stock_credit_id' => $creditId,
            'type_id' => $type, 'quantity' => $quantity,
        ]);
    }
});

it('passes the same per-line verification summary used by show to the PDF view', function (): void {
    $pdf = Mockery::mock(PdfDocument::class);
    Pdf::shouldReceive('setOptions')->once()->andReturn($pdf);
    $pdf->shouldReceive('loadView')->once()
        ->with('Receipt.ReceiptAsn.partials.kardex', Mockery::on(function (array $data): bool {
            expect($data['receipt']->id)->toBe(1)
                ->and($data['receipt']->relationLoaded('provider'))->toBeTrue()
                ->and($data['receipt']->relationLoaded('operator'))->toBeTrue()
                ->and($data['verificationLines'])->toHaveCount(3)
                ->and($data['verificationLines'][0])->toMatchArray([
                    'Source' => 'StockRoute', 'ExpectedLineId' => 1, 'PartNumberCode' => 'SKU-001',
                    'Description' => 'Leche entera', 'VerifiedRotary' => '2.2500', 'VerifiedDefinitive' => '3.5000',
                ])
                ->and($data['verificationLines'][1])->toMatchArray([
                    'Source' => 'StockRoute', 'ExpectedLineId' => 2,
                    'VerifiedRotary' => '0.0000', 'VerifiedDefinitive' => '0.0000',
                ])
                ->and($data['verificationLines'][2])->toMatchArray([
                    'Source' => 'CreditNote', 'ExpectedLineId' => 1, 'PartNumberCode' => 'SKU-001',
                    'VerifiedRotary' => '0.0000', 'VerifiedDefinitive' => '1.1250',
                ]);

            return true;
        }))->andReturnSelf();
    $pdf->shouldReceive('download')->once()->with('Kardex de descarga - 1.pdf')->andReturn(new Response('PDF'));

    $response = $this->app->make(EventReceiptController::class)->kardexpdf(1);

    expect($response->getContent())->toBe('PDF');
});

it('downloads a real PDF with verified products', function (): void {
    $response = $this->app->make(EventReceiptController::class)->kardexpdf(1);

    expect($response->getContent())->toStartWith('%PDF-')
        ->and($response->headers->get('content-type'))->toBe('application/pdf');
});

it('does not query verification quantities for an inaccessible receipt', function (): void {
    DB::table('receiptasn')->where('id', 1)->update(['warehouseid' => 'NOT-ALLOWED']);
    Pdf::shouldReceive('setOptions')->never();
    DB::enableQueryLog();
    DB::flushQueryLog();

    try {
        $this->app->make(EventReceiptController::class)->kardexpdf(1);
        $this->fail('An inaccessible receipt must not be exported.');
    } catch (ModelNotFoundException) {
        $queries = array_column(DB::getQueryLog(), 'query');
        expect(implode(' ', $queries))->not->toContain('receipt_verifications');
    } finally {
        DB::disableQueryLog();
    }
});

it('exports an empty product table when the receipt has no expected lines', function (): void {
    DB::table('receipt_verifications')->delete();
    DB::table('receiptstock')->delete();
    DB::table('receipt_stock_credits')->delete();

    $response = $this->app->make(EventReceiptController::class)->kardexpdf(1);

    expect($response->getContent())->toStartWith('%PDF-');
});
