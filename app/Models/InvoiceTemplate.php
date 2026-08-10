<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class InvoiceTemplate extends Model { protected $fillable = ['company_id','code','name','description','paper_size','active','show_qr','show_tax_breakdown','footer_text','primary_color','accent_color']; protected function casts(): array { return ['active'=>'boolean','show_qr'=>'boolean','show_tax_breakdown'=>'boolean']; } }
