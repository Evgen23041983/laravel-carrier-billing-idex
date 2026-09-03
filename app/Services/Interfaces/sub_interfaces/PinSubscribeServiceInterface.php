<?php

namespace App\Services\Interfaces\sub_interfaces;

use Illuminate\Http\JsonResponse;

interface PinSubscribeServiceInterface
{
    public function addNumber($request, $TMTAPI): JsonResponse;

    public function checkPin($request);

    public function sendCloseSubscriptionRequest($request): JsonResponse;

    public function querySubscription($request): JsonResponse;
}
