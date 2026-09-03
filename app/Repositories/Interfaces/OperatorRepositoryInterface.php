<?php

namespace App\Repositories\Interfaces;

interface OperatorRepositoryInterface
{




    public function  selectOperatorsData(): ?array;

    public function getOperatorTypeId($sessionId);
    public function getOperatorData($code): ?array;
    public function getOperatorIdByCode($code);
    public function getOperatorIdById($id);
}
