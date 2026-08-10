<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryPurchase extends Model
{
    protected $fillable = ['station_id', 'tank_id', 'user_id', 'supplier_id', 'document_number', 'supplier_name', 'status', 'document_type', 'invoice_number', 'invoice_date', 'gallons_ordered', 'gallons_invoiced', 'gallons_received', 'unit_cost', 'transport_cost', 'other_costs', 'subtotal', 'total_cost', 'vehicle_plate', 'trip_number', 'driver_name', 'carrier_name', 'truck_seal', 'tank_before_gallons', 'tank_after_gallons', 'received_difference_gallons', 'received_at', 'observation', 'approved_by', 'approved_at', 'rejected_by', 'rejected_at', 'rejection_reason'];
    protected function casts(): array { return ['gallons_ordered' => 'decimal:4', 'gallons_invoiced' => 'decimal:4', 'gallons_received' => 'decimal:4', 'unit_cost' => 'decimal:4', 'transport_cost' => 'decimal:2', 'other_costs' => 'decimal:2', 'subtotal' => 'decimal:2', 'total_cost' => 'decimal:2', 'tank_before_gallons' => 'decimal:4', 'tank_after_gallons' => 'decimal:4', 'received_difference_gallons' => 'decimal:4', 'invoice_date' => 'date', 'received_at' => 'datetime', 'approved_at' => 'datetime', 'rejected_at' => 'datetime']; }
    public function supplier() { return $this->belongsTo(Supplier::class); }
    public function tank() { return $this->belongsTo(Tank::class); }
    public function station() { return $this->belongsTo(Station::class); }
    public function creator() { return $this->belongsTo(User::class, 'user_id'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
    public function documents() { return $this->hasMany(PurchaseDocument::class); }
}
