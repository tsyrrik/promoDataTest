<?php

namespace App\Http\Controllers;

use App\Models\ReportProcess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportProcessController
{
    public function index(): View
    {
        $processes = ReportProcess::query()
            ->with('status')
            ->orderByDesc('rp_start_datetime')
            ->orderByDesc('rp_id')
            ->paginate(50);

        return view('report-process.index', compact('processes'));
    }

    public function download(ReportProcess $reportProcess): StreamedResponse
    {
        abort_unless(
            $reportProcess->isCompleted()
            && $reportProcess->rp_file_save_path !== null
            && Storage::disk('local')->exists($reportProcess->rp_file_save_path),
            404,
        );

        return Storage::disk('local')->download(
            $reportProcess->rp_file_save_path,
            basename($reportProcess->rp_file_save_path),
        );
    }
}
