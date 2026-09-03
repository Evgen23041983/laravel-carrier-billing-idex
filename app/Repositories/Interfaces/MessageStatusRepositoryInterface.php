<?php

namespace App\Repositories\Interfaces;

interface MessageStatusRepositoryInterface
{
    public function getMesaageStatus($status): ?int;
    public function getOrCreateMessageStatus(string $status): int;
    public function getMesaageStatusSub($status);
    public function getMessageStatusSub($status): ?int;
}
