<?php

declare(strict_types=1);

use App\Models\Receipt\ReceiptAsn;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    view()->share('verificationLines', []);
    $this->receipt = new ReceiptAsn(['shipmentid' => 'ASN-001']);
    $this->receipt->setRelation('folio', new class extends Model
    {
        protected $attributes = ['id' => 123];
    });
    $this->receipt->setRelation('provider', new class extends Model
    {
        protected $attributes = ['providerid' => 'ROUTE-01', 'name' => 'Ruta México'];
    });
    $this->receipt->setRelation('operator', new class extends Model
    {
        protected $attributes = ['barcode' => 'OP-001', 'name' => 'José Pérez'];
    });
});

it('renders a standalone kardex with valid table structure and a local logo', function (): void {
    DB::enableQueryLog();
    DB::flushQueryLog();

    $html = view('Receipt.ReceiptAsn.partials.kardex', ['receipt' => $this->receipt])->render();
    $document = new DOMDocument;
    $document->loadHTML($html);
    $xpath = new DOMXPath($document);

    expect($html)->toContain('ASN-001', 'ROUTE-01', 'Ruta México', 'José Pérez', '123')
        ->and($xpath->query('//th[not(parent::tr)] | //td[not(parent::tr)]')->length)->toBe(0)
        ->and($xpath->query('//script | //link')->length)->toBe(0)
        ->and($xpath->query('//table[@class="download-details"]/thead/tr/th')->length)->toBe(5)
        ->and($xpath->query('//img')->item(0)->getAttribute('src'))->toBe(public_path('img/taxion-logistic.png'))
        ->and(is_file(public_path('img/taxion-logistic.png')))->toBeTrue()
        ->and(DB::getQueryLog())->toBeEmpty();

    DB::disableQueryLog();
});

it('renders the kardex when optional relationships are missing', function (): void {
    foreach (['folio', 'provider', 'operator'] as $relation) {
        $this->receipt->setRelation($relation, null);
    }

    $html = view('Receipt.ReceiptAsn.partials.kardex', ['receipt' => $this->receipt])->render();

    expect($html)->toContain('ASN-001', 'Datos de la descarga', 'VERIFICADOR LALA',
        'No hay productos para verificar en este vale de recepción.');
});

it('escapes receipt values instead of interpreting them as PDF markup', function (): void {
    $this->receipt->shipmentid = '<script>alert("shipment")</script>';
    $this->receipt->provider->name = '<img src="https://example.test/untrusted.png">';

    $html = view('Receipt.ReceiptAsn.partials.kardex', ['receipt' => $this->receipt])->render();

    expect($html)->toContain('&lt;script&gt;', '&lt;img src=')
        ->not->toContain('<script>', '<img src="https://example.test');
});

it('generates a single-page PDF without remote resources', function (bool $longDetails): void {
    if ($longDetails) {
        $this->receipt->shipmentid = str_repeat('ASN0123456789', 10);
        $this->receipt->provider->name = str_repeat('Ruta de distribución México ', 8);
        $this->receipt->operator->name = str_repeat('José Pérez ', 8);
    }

    $pdf = Pdf::setOptions([
        'isRemoteEnabled' => false,
        'isPhpEnabled' => false,
        'chroot' => public_path(),
    ])->loadView('Receipt.ReceiptAsn.partials.kardex', ['receipt' => $this->receipt]);

    $output = $pdf->output();
    $pageStyle = $pdf->getDomPDF()->getTree()->get_root()->get_style();

    expect($output)->toStartWith('%PDF-')->toContain('/Subtype /Image')
        ->and($pdf->getDomPDF()->getCanvas()->get_page_count())->toBe(1)
        ->and((float) $pageStyle->margin_left)->toBeGreaterThan(33.9)
        ->and((float) $pageStyle->margin_right)->toBeGreaterThan(33.9)
        ->and((float) $pageStyle->margin_top)->toBeGreaterThan(39.6)
        ->and((float) $pageStyle->margin_bottom)->toBeGreaterThan(39.6);
})->with([false, true]);

it('prints verified quantities separately for each source and expected line', function (): void {
    $lines = [
        [
            'Source' => 'StockRoute', 'ExpectedLineId' => 1, 'PartNumberCode' => 'SKU-001',
            'Description' => 'Leche <entera>', 'VerifiedRotary' => '2.2500', 'VerifiedDefinitive' => '3.5000',
        ],
        [
            'Source' => 'CreditNote', 'ExpectedLineId' => 1, 'PartNumberCode' => 'SKU-001',
            'Description' => 'Leche <entera>', 'VerifiedRotary' => '0.0000', 'VerifiedDefinitive' => '1.1250',
        ],
        [
            'Source' => 'StockRoute', 'ExpectedLineId' => 2, 'PartNumberCode' => 'SKU-001',
            'Description' => 'Leche <entera>', 'VerifiedRotary' => '0.0000', 'VerifiedDefinitive' => '0.0000',
        ],
    ];

    $html = view('Receipt.ReceiptAsn.partials.kardex', [
        'receipt' => $this->receipt,
        'verificationLines' => $lines,
    ])->render();
    $document = new DOMDocument;
    $document->loadHTML($html);
    $rows = (new DOMXPath($document))->query('//table[@class="download-details"]/tbody/tr');

    expect($rows->length)->toBe(3)
        ->and($html)->toContain('Leche &lt;entera&gt;')->not->toContain('No hay productos para verificar');

    foreach ($lines as $index => $line) {
        $cells = $rows->item($index)->getElementsByTagName('td');
        expect($cells->item(0)->textContent)->toBe($line['Source'])
            ->and($cells->item(1)->textContent)->toBe($line['PartNumberCode'])
            ->and($cells->item(3)->textContent)->toBe($line['VerifiedRotary'])
            ->and($cells->item(4)->textContent)->toBe($line['VerifiedDefinitive']);
    }
});

it('generates multiple PDF pages when the verified product table grows', function (): void {
    $lines = array_map(static fn (int $index): array => [
        'Source' => 'StockRoute',
        'PartNumberCode' => 'SKU-'.$index,
        'Description' => 'Producto verificado '.$index,
        'VerifiedRotary' => '2.2500',
        'VerifiedDefinitive' => '3.5000',
    ], range(1, 90));
    $pdf = Pdf::setOptions([
        'isRemoteEnabled' => false,
        'isPhpEnabled' => false,
        'chroot' => public_path(),
    ])->loadView('Receipt.ReceiptAsn.partials.kardex', [
        'receipt' => $this->receipt,
        'verificationLines' => $lines,
    ]);

    expect($pdf->output())->toStartWith('%PDF-')
        ->and($pdf->getDomPDF()->getCanvas()->get_page_count())->toBeGreaterThan(1);
});
