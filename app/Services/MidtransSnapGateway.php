<?php

namespace App\Services;

use App\Contracts\MidtransGateway;
use Midtrans\Config;
use Midtrans\Snap;
use Midtrans\Transaction;

class MidtransSnapGateway implements MidtransGateway
{
    public function createSnapTransaction(array $params): object
    {
        $this->configure();

        return (object) ['token' => Snap::getSnapToken($params)];
    }

    public function getTransactionStatus(string $orderId): object
    {
        $this->configure();

        return Transaction::status($orderId);
    }

    private function configure(): void
    {
        Config::$serverKey = (string) config('services.midtrans.server_key');
        Config::$isProduction = (bool) config('services.midtrans.is_production');
        Config::$isSanitized = (bool) config('services.midtrans.is_sanitized');
        Config::$is3ds = (bool) config('services.midtrans.is_3ds');
        Config::$curlOptions = [
            CURLOPT_CONNECTTIMEOUT => max(1, (int) config('services.midtrans.connect_timeout', 3)),
            CURLOPT_TIMEOUT => max(1, (int) config('services.midtrans.timeout', 8)),
            CURLOPT_HTTPHEADER => ['X-Request-Source: Stayvia'],
        ];
    }
}
