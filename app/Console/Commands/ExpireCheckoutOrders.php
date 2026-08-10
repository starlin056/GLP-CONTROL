<?php

namespace App\Console\Commands;

use App\Models\CheckoutOrder;
use App\Models\PaymentEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ExpireCheckoutOrders extends Command
{
    protected $signature = 'payments:expire-orders';
    protected $description = 'Vence órdenes pendientes y elimina comprobantes que ya no deben conservarse';

    public function handle(): int
    {
        $expired = 0;
        $deletedFiles = 0;

        CheckoutOrder::whereIn('status', ['pending_payment', 'pending_review'])
            ->where('expires_at', '<', now())
            ->orderBy('id')
            ->chunkById(100, function ($orders) use (&$expired, &$deletedFiles): void {
                foreach ($orders as $candidate) {
                    [$didExpire, $paths] = DB::transaction(function () use ($candidate): array {
                        $order = CheckoutOrder::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
                        if (! in_array($order->status, ['pending_payment', 'pending_review'], true) || ! $order->expires_at->isPast()) {
                            return [false, []];
                        }

                        $paths = $order->bankTransfers()->where('receipt_path', '!=', 'deleted')->pluck('receipt_path')->all();
                        $order->bankTransfers()->update([
                            'status' => 'expired',
                            'receipt_path' => 'deleted',
                            'receipt_size_bytes' => 0,
                            'scan_status' => 'deleted',
                        ]);
                        $order->payments()->whereIn('status', ['pending', 'pending_review'])->update(['status' => 'expired']);
                        $order->update(['status' => 'expired']);
                        PaymentEvent::firstOrCreate(
                            ['provider_event_id' => 'order-expired-'.$order->uuid],
                            [
                                'checkout_order_id' => $order->id,
                                'provider' => $order->payment_method,
                                'event_type' => 'order.expired',
                                'status' => 'processed',
                                'payload_hash' => hash('sha256', 'order-expired-'.$order->uuid),
                                'payload' => ['expired_at' => now()->toIso8601String()],
                                'processed_at' => now(),
                            ],
                        );

                        return [true, $paths];
                    }, 3);

                    if ($didExpire) {
                        $expired++;
                        foreach ($paths as $path) {
                            if (Storage::disk('local')->delete($path)) $deletedFiles++;
                        }
                    }
                }
            });

        $this->info("{$expired} órdenes vencidas; {$deletedFiles} comprobantes eliminados.");

        return self::SUCCESS;
    }
}
