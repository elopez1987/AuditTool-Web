<?php

namespace App\Http\Controllers\Configuration\WebService;

use App\Exports\Configuration\WebService\ExportLogWebService;
use App\Http\Controllers\BaseController;
use App\Models\Configuration\EDI\SystemEventWebService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Yajra\DataTables\Facades\DataTables;

class WebServiceLogController extends BaseController
{
    public function index(Request $request): View
    {
        $this->authorize('webservicelog');

        $filters = $request->only(['reference', 'servicename', 'code', 'date_in', 'date_out']);

        return view('Configuration.LogWebService.index', compact('filters'));
    }

    public function getDataLogsWs(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'reference' => ['nullable', 'string'],
            'servicename' => ['nullable', 'string'],
            'code' => ['nullable', 'string'],
            'date_in' => ['nullable', 'date_format:Y-m-d'],
            'date_out' => [
                'nullable',
                'date_format:Y-m-d',
                ...($request->filled('date_in') ? ['after_or_equal:date_in'] : []),
            ],
        ]);

        $data = SystemEventWebService::query();

        foreach (['reference', 'servicename', 'code'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $data->where('systemeventwebservice.'.$field, '=', $filters[$field]);
            }
        }

        if (! empty($filters['date_in'])) {
            $data->where('systemeventwebservice.created_at', '>=', CarbonImmutable::parse($filters['date_in'])->startOfDay());
        }

        if (! empty($filters['date_out'])) {
            $data->where('systemeventwebservice.created_at', '<', CarbonImmutable::parse($filters['date_out'])->addDay()->startOfDay());
        }

        return DataTables::of($data)
            ->addColumn('btn', 'Configuration.LogWebService.partials.buttons')
            ->rawColumns(['btn'])->toJson();
    }

    public function show($id)
    {
        $log = SystemEventWebService::findOrFail($id);

        return view('Configuration.LogWebService.show', compact('log'));
    }

    public function exportlogwebservice()
    {
        return Excel::download(new ExportLogWebService, 'Reporte de Web Service.xlsx')->deleteFileAfterSend();
    }
}
