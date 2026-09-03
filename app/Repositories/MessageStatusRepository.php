<?php

namespace App\Repositories;

use App\Repositories\Interfaces\MessageStatusRepositoryInterface;
use Illuminate\Support\Facades\DB;

class MessageStatusRepository implements MessageStatusRepositoryInterface
{
    /**
     * @param $status
     * @return int|null
     */
    public function getMesaageStatus($status): ?int
    {
        $id = DB::table('message_statuses')
            ->where('status', '=', $status)
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Возвращает id статуса, добавляя его в справочник, если его там ещё нет.
     *
     * @param string $status
     * @return int
     */
    public function getOrCreateMessageStatus(string $status): int
    {
        $id = $this->getMesaageStatus($status);

        if ($id !== null) {
            return $id;
        }

        return (int) DB::table('message_statuses')->insertGetId([
            'status' => $status,
        ]);
    }

    public function getMesaageStatusSub($status)
    {
        return DB::table('message_statuses_sub')
            ->where('status', '=', $status)
            ->value('id');
    }

    public function getMessageStatusSub($status): ?int
    {
        return $this->getMesaageStatus($status);
    }
}
