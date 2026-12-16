<?php

declare(strict_types=1);

use App\Exceptions\ApiBusinessRuleException;
use App\Http\Controllers\Receipt\ReceiptAsnsController;
use App\Repositories\Receipt\ReceiptAsnShowRepository;
use App\Services\Receipt\ReceiptAsnShowService;
use App\Services\Receipt\VerificationService;
use App\User;
use App\ViewModels\Receipt\ReceiptAsnShowViewModel;
use Auth0\Laravel\Middleware\AuthenticatorMiddleware;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->prepareAuthenticationSchema();
    $userId = $this->localUser(['username' => 'receipt.operator', 'name' => 'Receipt Operator']);
    $this->actingAs(User::findOrFail($userId), 'web');

    Schema::table('roles', function (Blueprint $table): void {
        $table->string('description')->nullable();
    });
    DB::table('roles')->insert([
        'id' => 1, 'name' => 'receipt.viewer', 'guard_name' => 'web', 'description' => 'Receipt Viewer',
    ]);
    DB::table('model_has_roles')->insert([
        'role_id' => 1, 'model_type' => User::class, 'model_id' => $userId,
    ]);

    Schema::create('receiptasn', function (Blueprint $table): void {
        $table->id();
        $table->uuid('uuid_asn');
        $table->string('centerid');
        $table->string('warehouseid');
        $table->string('statusid');
        $table->bigInteger('providerid')->nullable();
        $table->bigInteger('razonstatusid')->nullable();
        $table->bigInteger('stockcategoryid')->nullable();
        $table->string('shipmentid')->nullable();
    });
    Schema::create('systemcenterdistributions', function (Blueprint $table): void {
        $table->string('centerid')->primary();
        $table->string('description');
    });
    Schema::create('systemwarehouses', function (Blueprint $table): void {
        $table->string('warehouseid')->primary();
        $table->string('name');
    });
    foreach (['receiptproviders', 'storagereasons', 'inventorystockcategories'] as $name) {
        Schema::create($name, function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('description')->nullable();
        });
        DB::table($name)->insert(['id' => 1, 'name' => 'Test Name', 'description' => 'Test Description']);
    }
    Schema::create('receiptasntimes', function (Blueprint $table): void {
        $table->id();
        $table->bigInteger('receiptid');
        $table->dateTime('send_to_billing')->nullable();
    });
    Schema::create('receiptstock', function (Blueprint $table): void {
        $table->id();
        $table->bigInteger('receiptid');
        $table->string('partnumberid');
        $table->string('expirecode')->nullable();
        $table->double('quantity');
        $table->double('rotary')->nullable();
        $table->double('definitive')->nullable();
        $table->double('invoice')->nullable();
        $table->double('selled')->nullable();
        $table->double('creditnote')->nullable();
        $table->double('gifts')->nullable();
        $table->double('loaded')->nullable();
        $table->bigInteger('unitmeasureid')->nullable();
    });
    Schema::create('receipt_stock_credits', function (Blueprint $table): void {
        $table->id();
        $table->bigInteger('receiptasn_id');
        $table->bigInteger('inventorypartnumber_id');
        $table->double('quantity');
        $table->double('rotary')->nullable();
        $table->double('definitive')->nullable();
        $table->double('quantity_missing')->nullable();
        $table->bigInteger('inventoryunitsmeasure_id')->nullable();
    });
    Schema::create('receipt_verifications', function (Blueprint $table): void {
        $table->id();
        $table->bigInteger('receiptasn_id');
        $table->bigInteger('inventorypartnumber_id');
        $table->bigInteger('receiptstock_id')->nullable();
        $table->bigInteger('receipt_stock_credit_id')->nullable();
        $table->double('quantity');
        $table->string('type_id');
        $table->string('evidence_path')->nullable();
    });
    Schema::create('receiptcontainers', function (Blueprint $table): void {
        $table->id();
        $table->bigInteger('receiptid');
        $table->bigInteger('partnumberid');
        $table->integer('quantity');
    });
    Schema::create('inventorypartnumbers', function (Blueprint $table): void {
        $table->id();
        $table->string('prtnum');
        $table->string('lngdsc');
        $table->string('barcode')->nullable();
    });
    Schema::create('inventoryunitsmeasure', function (Blueprint $table): void {
        $table->id();
        $table->string('unitmeasureid')->nullable();
        $table->string('description');
    });
    Schema::create('storagecomments', function (Blueprint $table): void {
        $table->id();
        $table->bigInteger('modelid');
        $table->string('modeltype');
        $table->bigInteger('createuser')->nullable();
        $table->text('comment');
        $table->timestamps();
    });
    Schema::create('storageevidencephotos', function (Blueprint $table): void {
        $table->id();
        $table->bigInteger('model_id');
        $table->string('model_type');
        $table->bigInteger('createuser')->nullable();
        $table->string('auxiliary01');
        $table->string('path');
        $table->timestamps();
    });
    Schema::create('storagecategoryincidences', function (Blueprint $table): void {
        $table->bigInteger('categoryincid')->primary();
        $table->string('description');
    });
    Schema::create('storagecategoryincidencedetails', function (Blueprint $table): void {
        $table->bigInteger('categoryincdetailid')->primary();
        $table->string('description');
    });
    Schema::create('receiptincidencestock', function (Blueprint $table): void {
        $table->id();
        $table->bigInteger('receiptid');
        $table->bigInteger('partnumberid');
        $table->integer('quantity');
        $table->bigInteger('categoryid')->nullable();
        $table->bigInteger('categorydetailid')->nullable();
        $table->string('createuser')->nullable();
        $table->string('lpnid')->nullable();
        $table->dateTime('created_at')->nullable();
    });

    DB::table('securityaccesswarehouses')->insert([
        'username' => 'receipt.operator', 'centerid' => 'CENTER', 'warehouseid' => 'WAREHOUSE',
    ]);
    DB::table('systemcenterdistributions')->insert(['centerid' => 'CENTER', 'description' => 'Test Center']);
    DB::table('systemwarehouses')->insert(['warehouseid' => 'WAREHOUSE', 'name' => 'Test Warehouse']);
    DB::table('receiptasn')->insert([
        'id' => 1, 'uuid_asn' => 'a8d50b98-d09b-44a8-ab54-5a18449de916',
        'centerid' => 'CENTER', 'warehouseid' => 'WAREHOUSE', 'statusid' => 'PG',
        'providerid' => 1, 'razonstatusid' => 1, 'stockcategoryid' => 1, 'shipmentid' => 'ASN-001',
    ]);
    DB::table('receiptasntimes')->insert(['receiptid' => 1, 'send_to_billing' => '2026-01-01 10:00:00']);
    DB::table('inventorypartnumbers')->insert([
        ['id' => 1, 'prtnum' => 'SKU-001', 'lngdsc' => 'Material One', 'barcode' => '750000000001'],
        ['id' => 2, 'prtnum' => 'SKU-002', 'lngdsc' => 'Material Two', 'barcode' => '750000000002'],
    ]);
    DB::table('inventoryunitsmeasure')->insert(['id' => 1, 'unitmeasureid' => 'PZ', 'description' => 'Pieces']);
    DB::table('receiptstock')->insert([
        ['id' => 1, 'receiptid' => 1, 'partnumberid' => '1', 'quantity' => 7, 'rotary' => 3, 'definitive' => 4, 'unitmeasureid' => 1, 'expirecode' => 'LOT-A'],
        ['id' => 2, 'receiptid' => 1, 'partnumberid' => '2', 'quantity' => 12.5, 'rotary' => 4.5, 'definitive' => 8, 'unitmeasureid' => 1, 'expirecode' => 'LOT-B'],
    ]);
    DB::table('receiptcontainers')->insert([
        ['receiptid' => 1, 'partnumberid' => 1, 'quantity' => 3],
        ['receiptid' => 1, 'partnumberid' => 1, 'quantity' => 4],
        ['receiptid' => 2, 'partnumberid' => 1, 'quantity' => 100],
    ]);
    DB::table('storagecategoryincidences')->insert(['categoryincid' => 1, 'description' => 'Damage']);
    DB::table('storagecategoryincidencedetails')->insert(['categoryincdetailid' => 1, 'description' => 'Packaging']);
    foreach (['DES', 'INC', 'OTHER'] as $type) {
        DB::table('storageevidencephotos')->insert([
            'model_id' => 1, 'model_type' => 'ReceiptAsn', 'createuser' => $userId,
            'auxiliary01' => $type, 'path' => $type.'.jpg', 'created_at' => '2026-01-01 10:00:00',
        ]);
    }
    DB::table('storagecomments')->insert([
        'modelid' => 1, 'modeltype' => 'receiptasn', 'createuser' => $userId,
        'comment' => '<script>unsafe()</script>', 'created_at' => '2026-01-01 10:00:00',
    ]);
    DB::table('receiptincidencestock')->insert([
        'receiptid' => 1, 'partnumberid' => 1, 'quantity' => 1, 'categoryid' => 1,
        'categorydetailid' => 1, 'createuser' => 'receipt.operator',
        'created_at' => '2026-01-01 10:00:00',
    ]);
});

it('aggregates scanned stock for the requested receipt and returns zero for missing scans', function (): void {
    $stocks = $this->app->make(ReceiptAsnShowRepository::class)->stocks(1);

    expect($stocks)->toHaveCount(2);
    expect((float) $stocks[0]->quantity)->toBe(7.0);
    expect((int) $stocks[0]->totalescaneado)->toBe(7);
    expect((float) $stocks[1]->quantity)->toBe(12.5);
    expect((int) $stocks[1]->totalescaneado)->toBe(0);
    expect($stocks[0]->unidadmedida)->toBe('Pieces');
});

it('preserves stock rows and the existing per-material aggregation when the material repeats', function (): void {
    DB::table('receiptstock')->insert([
        'receiptid' => 1, 'partnumberid' => '1', 'quantity' => 8, 'expirecode' => 'OTHER-LOT',
    ]);
    $stocks = $this->app->make(ReceiptAsnShowRepository::class)->stocks(1);

    expect($stocks)->toHaveCount(3);
    expect((int) $stocks[2]->totalescaneado)->toBe(7);
});

it('compiles a filtered aggregate join with the SQL Server grammar', function (): void {
    $connection = DB::connection();
    $original = $connection->getQueryGrammar();
    $connection->setQueryGrammar(new SqlServerGrammar($connection));
    try {
        $query = $this->app->make(ReceiptAsnShowRepository::class)->stockQuery(1);
        $sql = $query->toSql();
        expect($sql)->toContain('left join (select', '[receiptcontainers]', 'group by [receiptid], [partnumberid]');
        expect($sql)->not->toContain('`', 'limit ', 'group by [inventorypartnumbers]');
        expect($query->getBindings())->toBe([1, 1]);
    } finally {
        $connection->setQueryGrammar($original);
    }
});

it('loads the receipt by UUID with all detail relationships already available', function (): void {
    $details = $this->app->make(ReceiptAsnShowService::class)->details('a8d50b98-d09b-44a8-ab54-5a18449de916');
    $receipt = $details['receipt'];

    foreach (['center', 'warehouse', 'provider', 'timereceipt'] as $relation) {
        expect($receipt->relationLoaded($relation))->toBeTrue();
    }
    expect($receipt->center->description)->toBe('Test Center');
    expect($receipt->timereceipt->send_to_billing)->not->toBeNull();
    expect($details['comments'])->toHaveCount(1);
    expect($details['evidences'])->toHaveCount(2);
    expect($details['incidences'][0]->user->name)->toBe('RECEIPT OPERATOR');
    expect($details['incidences'][0]->categoryincidence->description)->toBe('Damage');
    expect($details['incidences'][0]->subcategoryincidence->description)->toBe('Packaging');
});

it('does not load detail collections for a receipt outside the operator access', function (): void {
    DB::table('receiptasn')->where('id', 1)->update(['warehouseid' => 'NOT-ALLOWED']);
    DB::enableQueryLog();
    DB::flushQueryLog();

    expect($this->app->make(ReceiptAsnShowService::class)->details('a8d50b98-d09b-44a8-ab54-5a18449de916'))->toBeNull();
    expect(DB::getQueryLog())->toHaveCount(1);
    DB::disableQueryLog();
});

it('preserves the existing error redirect when the receipt UUID does not exist', function (): void {
    $this->withSession([]);
    $response = $this->app->make(ReceiptAsnsController::class)
        ->show('00000000-0000-0000-0000-000000000000');

    expect($response)->toBeInstanceOf(RedirectResponse::class);
    expect(session('error'))->toBe('No se encuentra el número de recibo solicitado.');
});

it('retains historical photo and comment authors after soft deletion', function (): void {
    DB::table('users')->update(['deleted_at' => '2026-01-02 10:00:00']);
    $repository = $this->app->make(ReceiptAsnShowRepository::class);

    expect($repository->comments(1)->first()->user?->name)->toBe('RECEIPT OPERATOR');
    expect($repository->evidences(1)->first()->user?->name)->toBe('RECEIPT OPERATOR');
});

it('redirects receipt detail conflicts with a web alert instead of JSON', function (float $quantity, string $type, string $message, bool $acceptJson): void {
    $this->withoutMiddleware(AuthenticatorMiddleware::class);
    DB::table('receiptstock')->where('id', 1)->update([
        'loaded' => 7,
        'gifts' => 0,
        'invoice' => 0,
        'creditnote' => 0,
    ]);
    DB::table('receipt_verifications')->insert([
        'receiptasn_id' => 1,
        'inventorypartnumber_id' => 1,
        'receiptstock_id' => 1,
        'quantity' => $quantity,
        'type_id' => $type,
    ]);

    $this->get(
        route('receiptasn.show', 'a8d50b98-d09b-44a8-ab54-5a18449de916'),
        $acceptJson ? ['Accept' => 'application/json'] : [],
    )
        ->assertRedirect(route('receiptasn.index'))
        ->assertSessionHas('error', $message)
        ->assertSessionMissing('success');
})->with([
    'negative receipt' => [-1.0, 'TRP-01', 'La línea tiene cantidades históricas negativas; requiere conciliación.'],
    'invalid classification' => [1.0, 'OTHER', 'La línea tiene clasificaciones históricas no válidas; requiere conciliación.'],
])->with([true, false]);

it('shows receipt details and a persistent alert for historical excess', function (bool $acceptJson): void {
    $this->withoutMiddleware(AuthenticatorMiddleware::class);
    DB::table('receiptstock')->update([
        'loaded' => DB::raw('quantity'),
        'gifts' => 0,
        'invoice' => 0,
        'creditnote' => 0,
    ]);
    DB::table('receipt_verifications')->insert([
        'receiptasn_id' => 1,
        'inventorypartnumber_id' => 1,
        'receiptstock_id' => 1,
        'quantity' => 8,
        'type_id' => 'TRP-01',
    ]);

    $this->get(
        route('receiptasn.show', 'a8d50b98-d09b-44a8-ab54-5a18449de916'),
        $acceptJson ? ['Accept' => 'application/json'] : [],
    )
        ->assertOk()
        ->assertViewIs('Receipt.ReceiptAsn.show')
        ->assertViewHas('verificationLines', fn (array $lines): bool => count($lines) === 2
            && $lines[0]['ExpectedTotal'] === '7.0000'
            && $lines[0]['VerifiedTotal'] === '8.0000'
            && $lines[0]['RemainingTotal'] === '-1.0000'
            && $lines[0]['RequiresReconciliation'] === true
            && $lines[0]['CanReceive'] === false)
        ->assertSee('alert alert-warning', false)
        ->assertSee('La línea tiene una recepción histórica excedida; requiere conciliación.')
        ->assertSee('No puede continuar el proceso hasta validar y conciliar las diferencias encontradas.')
        ->assertSee('SKU-001')
        ->assertSee('SKU-002')
        ->assertSessionMissing('error');

    $service = $this->app->make(VerificationService::class);
    expect(fn () => $service->summary(1))
        ->toThrow(ApiBusinessRuleException::class, 'La línea tiene una recepción histórica excedida; requiere conciliación.');
    expect(fn () => $service->confirmFinish(1, true, 'Review required.', (int) auth()->id()))
        ->toThrow(ApiBusinessRuleException::class, 'La línea tiene una recepción histórica excedida; requiere conciliación.');
    $this->assertDatabaseHas('receipt_verifications', ['receiptstock_id' => 1, 'quantity' => 8]);
    $this->assertDatabaseHas('receiptasn', ['id' => 1, 'statusid' => 'PG']);
})->with([true, false]);

it('shows receipt details without a reconciliation alert when quantities are valid', function (): void {
    $this->withoutMiddleware(AuthenticatorMiddleware::class);
    DB::table('receiptstock')->update([
        'loaded' => DB::raw('quantity'),
        'gifts' => 0,
        'invoice' => 0,
        'creditnote' => 0,
    ]);

    $this->get(route('receiptasn.show', 'a8d50b98-d09b-44a8-ab54-5a18449de916'))
        ->assertOk()
        ->assertViewHas('verificationWarnings', [])
        ->assertDontSee('El recibo requiere validación.')
        ->assertSee('SKU-001')
        ->assertSee('SKU-002');
});

it('keeps detail query counts constant as evidence comments and incidences grow', function (): void {
    $service = $this->app->make(ReceiptAsnShowService::class);
    DB::enableQueryLog();
    DB::flushQueryLog();
    $service->details('a8d50b98-d09b-44a8-ab54-5a18449de916');
    $initialCount = count(DB::getQueryLog());

    for ($index = 0; $index < 10; $index++) {
        $id = $this->localUser(['username' => 'author-'.$index, 'name' => 'Author '.$index]);
        DB::table('storagecomments')->insert([
            'modelid' => 1, 'modeltype' => 'ReceiptAsn', 'createuser' => $id, 'comment' => 'Comment',
        ]);
        DB::table('storageevidencephotos')->insert([
            'model_id' => 1, 'model_type' => 'ReceiptAsn', 'createuser' => $id,
            'auxiliary01' => 'DES', 'path' => 'photo.jpg',
        ]);
        DB::table('receiptincidencestock')->insert([
            'receiptid' => 1, 'partnumberid' => 1, 'quantity' => 1,
            'categoryid' => 1, 'categorydetailid' => 1, 'createuser' => 'author-'.$index,
        ]);
    }
    DB::flushQueryLog();
    $details = $service->details('a8d50b98-d09b-44a8-ab54-5a18449de916');
    expect(DB::getQueryLog())->toHaveCount($initialCount);

    DB::flushQueryLog();
    $data = $this->app->make(ReceiptAsnShowViewModel::class)->toArray($details);
    foreach (['coments', 'evidences', 'incidences'] as $key) {
        foreach ($data[$key] as $item) {
            expect($item->relationLoaded('user'))->toBeTrue();
            $item->user?->name;
        }
    }
    expect(DB::getQueryLog())->toBeEmpty();
    DB::disableQueryLog();
});

it('provides the data contract required by the restored original view', function (): void {
    $view = $this->app->make(ReceiptAsnsController::class)->show('a8d50b98-d09b-44a8-ab54-5a18449de916');
    expect($view->name())->toBe('Receipt.ReceiptAsn.show');
    $data = $view->getData();

    expect($data)->toHaveKeys([
        'receiptasn',
        'stocks',
        'coments',
        'evidences',
        'definitiveVerificationEvidences',
        'incidences',
        'expectedProducts',
        'verificationLines',
    ]);
    expect($data['evidences'])->toHaveCount(2);
    expect((float) $data['stocks'][0]->quantitytrue)->toBe(7.0);
    expect((float) $data['stocks'][1]->quantitytrue)->toBe(12.5);
});

it('includes route and credit-note expected lines with their verification detail', function (): void {
    DB::table('receipt_stock_credits')->insert([
        'id' => 1,
        'receiptasn_id' => 1,
        'inventorypartnumber_id' => 1,
        'quantity' => 10,
        'rotary' => 0,
        'definitive' => 10,
        'quantity_missing' => 10,
        'inventoryunitsmeasure_id' => 1,
    ]);
    DB::table('receipt_verifications')->insert([
        'receiptasn_id' => 1,
        'inventorypartnumber_id' => 1,
        'receiptstock_id' => 1,
        'quantity' => 2,
        'type_id' => 'TRP-01',
    ]);
    DB::table('receipt_verifications')->insert([
        'receiptasn_id' => 1,
        'inventorypartnumber_id' => 1,
        'receipt_stock_credit_id' => 1,
        'quantity' => 3,
        'type_id' => 'TRP-02',
    ]);

    $view = $this->app->make(ReceiptAsnsController::class)
        ->show('a8d50b98-d09b-44a8-ab54-5a18449de916');
    $data = $view->getData();

    expect($data['expectedProducts'])->toHaveCount(3)
        ->and($data['expectedProducts'][0])->toMatchArray([
            'Source' => 'StockRoute',
            'PartNumberCode' => 'SKU-001',
            'UoMBase' => 'PZ',
            'ExpectedTotal' => '7.0000',
            'ExpectedRotary' => '3.0000',
            'ExpectedDefinitive' => '4.0000',
        ])
        ->and($data['expectedProducts'][2])->toMatchArray([
            'Source' => 'CreditNote',
            'PartNumberCode' => 'SKU-001',
            'UoMBase' => 'PZ',
            'ExpectedTotal' => '10.0000',
            'ExpectedRotary' => '0.0000',
            'ExpectedDefinitive' => '10.0000',
        ])
        ->and($data['verificationLines'][0]['Source'])->toBe('StockRoute')
        ->and($data['verificationLines'][0]['VerifiedTotal'])->toBe('2.0000')
        ->and($data['verificationLines'][0]['VerifiedRotary'])->toBe('2.0000')
        ->and($data['verificationLines'][0]['VerifiedDefinitive'])->toBe('0.0000')
        ->and($data['verificationLines'][0]['RemainingTotal'])->toBe('5.0000')
        ->and($data['verificationLines'][2]['Source'])->toBe('CreditNote')
        ->and($data['verificationLines'][2]['VerifiedTotal'])->toBe('3.0000')
        ->and($data['verificationLines'][2]['VerifiedRotary'])->toBe('0.0000')
        ->and($data['verificationLines'][2]['VerifiedDefinitive'])->toBe('3.0000')
        ->and($data['verificationLines'][2]['RemainingTotal'])->toBe('7.0000');
});

it('exposes only definitive verification evidence with its product', function (): void {
    DB::table('receipt_verifications')->insert([
        'receiptasn_id' => 1,
        'inventorypartnumber_id' => 1,
        'receiptstock_id' => 1,
        'quantity' => 2,
        'type_id' => 'TRP-01',
        'evidence_path' => 'public/CENTER/receipt-verifications/rotary.png',
    ]);
    DB::table('receipt_verifications')->insert([
        'receiptasn_id' => 1,
        'inventorypartnumber_id' => 2,
        'receiptstock_id' => 2,
        'quantity' => 4,
        'type_id' => 'TRP-02',
        'evidence_path' => 'public/CENTER/receipt-verifications/definitive.png',
    ]);

    $view = $this->app->make(ReceiptAsnsController::class)
        ->show('a8d50b98-d09b-44a8-ab54-5a18449de916');
    $data = $view->getData();

    expect($data['definitiveVerificationEvidences'])->toHaveCount(1)
        ->and($data['definitiveVerificationEvidences'][0]->type_id)->toBe('TRP-02')
        ->and($data['definitiveVerificationEvidences'][0]->evidence_path)
        ->toBe('public/CENTER/receipt-verifications/definitive.png')
        ->and($data['definitiveVerificationEvidences'][0]->relationLoaded('inventorypartnumber'))->toBeTrue()
        ->and($data['definitiveVerificationEvidences'][0]->inventorypartnumber->prtnum)->toBe('SKU-002')
        ->and($data['definitiveVerificationEvidences'][0]->inventorypartnumber->lngdsc)->toBe('Material Two');
});

it('preserves receipt status for the original view action conditions', function (string $status): void {
    DB::table('receiptasn')->update(['statusid' => $status]);
    $details = $this->app->make(ReceiptAsnShowService::class)->details('a8d50b98-d09b-44a8-ab54-5a18449de916');
    $data = $this->app->make(ReceiptAsnShowViewModel::class)->toArray($details);

    expect($data['receiptasn']->statusid)->toBe($status);
})->with(['IG', 'CE']);

it('provides empty collections to the original view when no detail data exists', function (): void {
    DB::table('receiptstock')->delete();
    DB::table('storagecomments')->delete();
    DB::table('storageevidencephotos')->delete();
    DB::table('receiptincidencestock')->delete();
    $details = $this->app->make(ReceiptAsnShowService::class)->details('a8d50b98-d09b-44a8-ab54-5a18449de916');
    $data = $this->app->make(ReceiptAsnShowViewModel::class)->toArray($details);

    foreach (['stocks', 'coments', 'evidences', 'incidences'] as $key) {
        expect($data[$key])->toBeEmpty();
    }
});
