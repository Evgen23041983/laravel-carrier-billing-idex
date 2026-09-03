<?php

namespace App\Services\Interfaces\sub_interfaces;

interface ReportServiceInterface
{
    /**
     * @param $request
     * @return string
     */
    public function idexCallback($request): string;
}
