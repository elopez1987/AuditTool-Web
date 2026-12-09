<?php

declare(strict_types=1);

namespace App\Http\Controllers\Receipt;

use App\Http\Controllers\BaseController;
use App\Models\Configuration\Parameters\SystemDetailParameter;
use App\Models\General\EvidencePhoto;
use App\Models\General\StorageComment;
use App\Models\Receipt\ReceiptAsn;
use App\Services\Receipt\VerificationService;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class EventReceiptController extends BaseController
{
    public function __construct(
        private readonly VerificationService $verificationService,
    ) {}

    public function cancellationReceipt(int $id)
    {
        DB::transaction(function () use ($id) {
            ReceiptAsn::where('id', $id)
                ->update([
                    'cancellationdate' => now(),
                    'statusid' => 'CA',
                ]);
        });

        return $this->successResponse('receiptasn.index');
    }

    public function goodissuedate(Request $request, int $id)
    {
        $receipt = ReceiptAsn::findOrFail($id);

        DB::transaction(function () use ($receipt) {
            $receipt->update([
                'goodissuedate' => now(),
                'statusid' => 'TR',
            ]);
        });

        return $this->redirectBackInfo();
    }

    public function kardexpdf(int $id): Response|RedirectResponse
    {

        $pathImage = SystemDetailParameter::join('systemparameters', 'systemparameters.id', 'systemdetailparameter.parameterid')
            ->where('systemparameters.parameterid', 'PARAM-IMG')->value('value01');

        if (empty($pathImage)) {
            return $this->errorResponse('El parametro PARAM-IMG no se encuentra configurado.');
        }

        $receipt = ReceiptAsn::controlAccessUser()
            ->with(['provider', 'operator'])
            ->where('receiptasn.id', $id)
            ->leftJoin('systemstatus as se', 'receiptasn.statusid', '=', 'se.statusid')
            ->select([
                'receiptasn.*',
            ])
            ->firstOrFail();

        $verificationLines = $this->verificationService->summary((int) $receipt->id);

        $images = EvidencePhoto::where('model_type', 'ReceiptAsn')
            ->where('model_id', $id)
            ->select(['id', 'path'])->get();

        $pdf = PDF::setOptions([
            'isRemoteEnabled' => true,
            'chroot' => [realpath(base_path()), realpath($pathImage)],
            'httpContext' => stream_context_create([
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true,
                ],
            ]),
        ])->loadView('Receipt.ReceiptAsn.partials.kardex',
            compact('receipt', 'images', 'verificationLines'),
        );

        return $pdf->download("Kardex de descarga - {$receipt->id}.pdf");
    }

    public function addNewCommentToReceipt(Request $request, int $id)
    {
        $request->validate([
            'comment' => ['required', 'string', 'max:500'],
        ]);

        StorageComment::createCommentary('receiptasn', $id, $request);

        return $this->redirectBackSuccessMessage('Comentario agregado con éxito.');
    }

    public function receiptasnclose(int $id)
    {
        ReceiptAsn::where('id', $id)
            ->update([
                'statusid' => 'TR',
                'goodissuedate' => now(),
            ]);

        return $this->redirectBackSuccessMessage('Descarga finalizada con éxito.');
    }
}
