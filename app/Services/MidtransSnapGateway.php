<?php

namespace App\Services;

use App\Contracts\MidtransGateway;
use Midtrans\Config;
use Midtrans\Snap;

class MidtransSnapGateway implements MidtransGateway
{
    public function createSnapTransaction(array $params): object
    {
        Config::$serverKey = (string) config('services.midtrans.server_key');
        Config::$isProduction = (bool) config('services.midtrans.is_production');
        Config::$isSanitized = (bool) config('services.midtrans.is_sanitized');
        Config::$is3ds = (bool) config('services.midtrans.is_3ds');

        return Snap::createTransaction($params);
    }
}
