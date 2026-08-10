<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\PaymentSetting;
use App\Services\AuditService;
use Illuminate\Http\Request;

class PaymentSettingController extends Controller
{
    public function update(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'bank_name' => ['nullable', 'required_if:bank_transfer_enabled,1', 'string', 'max:120'],
            'account_holder' => ['nullable', 'required_if:bank_transfer_enabled,1', 'string', 'max:180'],
            'account_type' => ['nullable', 'required_if:bank_transfer_enabled,1', 'string', 'max:80'],
            'account_number' => ['nullable', 'required_if:bank_transfer_enabled,1', 'string', 'max:100'],
            'identity' => ['nullable', 'string', 'max:50'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'cardnet_status' => ['required', 'in:not_requested,requested,sandbox,certification,approved,rejected,suspended'],
            'cardnet_notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $data['bank_transfer_enabled'] = $request->boolean('bank_transfer_enabled');
        $data['cardnet_requested'] = $data['cardnet_status'] !== 'not_requested';
        $data['updated_by'] = $request->user()->id;

        $settings = PaymentSetting::updateOrCreate(['id' => 1], $data);
        $audit->record($request, 'updated', 'payment_settings', $settings, [
            'bank_transfer_enabled' => $settings->bank_transfer_enabled,
            'cardnet_status' => $settings->cardnet_status,
        ]);

        return back()->with('status', 'Configuración comercial de pagos actualizada.');
    }
}
