<?php

namespace App\Notifications;

use App\Models\Tank;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class InventoryLevelNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Tank $tank,
        public string $alertType,
        public float $currentGallons,
        public float $reorderPointGallons,
        public float $minimumReserveGallons,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $critical = $this->alertType === 'critical';

        return [
            'title' => $critical ? 'Inventario crítico de GLP' : 'Inventario bajo: realizar pedido',
            'message' => $critical
                ? "{$this->tank->name} llegó a la reserva mínima. Solicite GLP al proveedor con prioridad."
                : "{$this->tank->name} se encuentra debajo del punto de pedido recomendado. Programe una compra.",
            'tank_id' => $this->tank->id,
            'station_id' => $this->tank->station_id,
            'alert_type' => $this->alertType,
            'current_gallons' => round($this->currentGallons, 4),
            'reorder_point_gallons' => round($this->reorderPointGallons, 4),
            'minimum_reserve_gallons' => round($this->minimumReserveGallons, 4),
            'url' => route('inventory.index'),
        ];
    }
}
