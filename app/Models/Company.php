<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    protected $fillable = ['legal_name', 'trade_name', 'tax_id', 'phone', 'email', 'address', 'logo_path', 'selected_invoice_template_id', 'active'];
    protected function casts(): array { return ['active' => 'boolean']; }
    public function stations(): HasMany { return $this->hasMany(Station::class); }
    public function users(): HasMany { return $this->hasMany(User::class); }
    public function licenses(): HasMany { return $this->hasMany(License::class); }
    public function checkoutOrders(): HasMany { return $this->hasMany(CheckoutOrder::class); }
    public function fiscalAuthorizations(): HasMany { return $this->hasMany(FiscalAuthorization::class); }
    public function invoiceTemplates(): HasMany { return $this->hasMany(InvoiceTemplate::class); }
    public function customerTaxProfiles(): HasMany { return $this->hasMany(CustomerTaxProfile::class); }
    public function selectedInvoiceTemplate() { return $this->belongsTo(InvoiceTemplate::class, 'selected_invoice_template_id'); }
}
