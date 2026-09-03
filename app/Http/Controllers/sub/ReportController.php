<?php

namespace App\Http\Controllers\sub;

use App\Http\Controllers\Controller;
use App\Services\Interfaces\sub_interfaces\ReportServiceInterface;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    protected ReportServiceInterface $reportService;
    public function __construct(ReportServiceInterface $reportService)
    {
        $this->reportService = $reportService;
    }

    public function idexCallback(Request $request): string
    {
        return $this->reportService->idexCallback($request);
    }
}
