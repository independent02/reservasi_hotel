<?php

namespace App\Contracts;

interface MidtransGateway
{
    public function createSnapTransaction(array $params): object;

    public function getTransactionStatus(string $orderId): object;
}
