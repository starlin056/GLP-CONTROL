<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class FiscalAuthorization extends Model { protected $fillable = ['company_id','document_type','series','authorized_from','authorized_to','used_count','registered_at','valid_until','document_path','active']; protected function casts(): array { return ['registered_at'=>'date','valid_until'=>'date','active'=>'boolean']; } public function getRemainingCountAttribute(): int { return max(0, $this->authorized_to - $this->authorized_from + 1 - $this->used_count); } }
