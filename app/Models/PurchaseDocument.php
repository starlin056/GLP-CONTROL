<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseDocument extends Model
{
    protected $fillable = ['inventory_purchase_id', 'uploaded_by', 'document_type', 'original_name', 'path', 'mime_type', 'size_bytes', 'sha256'];
}
