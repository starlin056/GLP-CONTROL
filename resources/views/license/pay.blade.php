@extends($isExpiredPortal ? 'layouts.guest' : 'layouts.app')

@section('title', 'Pagar y Renovar Licencia · GLP Control')
@section('heading', 'Pagar Licencia')

@section('content')
<style nonce="{{ $cspNonce ?? '' }}">
    /* Estilos dedicados para el módulo Pagar y Renovar Licencia */
    .pay-module-wrap { max-width: 1300px; margin: 0 auto; padding: 0.5rem 0 2rem; font-family: inherit; }
    .pay-header { display: flex; flex-direction: column; gap: 0.75rem; margin-bottom: 1.75rem; }
    @media (min-width: 640px) {
        .pay-header { flex-direction: row; align-items: center; justify-content: space-between; }
    }
    .pay-title { font-size: 1.85rem; font-weight: 900; color: #0f172a; margin: 0; letter-spacing: -0.03em; line-height: 1.15; }
    .pay-subtitle { font-size: 0.875rem; color: #64748b; margin-top: 0.35rem; }
    
    .pay-status-pill { display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.4rem 0.95rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 800; }
    .pay-status-pill.expired { background: #ffe4e6; color: #9f1239; border: 1px solid #fecdd3; }
    .pay-status-pill.active { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
    .pay-dot { width: 8px; height: 8px; border-radius: 50%; }
    .pay-dot.expired { background: #e11d48; animation: pulse 2s infinite; }
    .pay-dot.active { background: #f59e0b; }

    /* Alertas */
    .pay-alert-status { border-radius: 1rem; border: 1px solid #bbf7d0; background: #f0fdf4; padding: 1rem 1.25rem; font-size: 0.875rem; font-weight: 700; color: #166534; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 0.75rem; }
    .pay-alert-error { border-radius: 1rem; border: 1px solid #fecdd3; background: #fff1f2; padding: 1rem 1.25rem; font-size: 0.875rem; font-weight: 700; color: #9f1239; margin-bottom: 1.5rem; display: flex; align-items: center; gap: 0.75rem; }

    /* Uso fiscal e-CF */
    .fiscal-usage-card { background: #ffffff; border: 1px solid #e2e8f0; border-left: 4px solid #3b82f6; border-radius: 1.25rem; padding: 1.25rem 1.5rem; margin-bottom: 1.5rem; }
    .fiscal-usage-card.overage { border-left-color: #f59e0b; background: #fffbeb; border-color: #fde68a; }
    .fiscal-usage-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem; }
    .fiscal-usage-title { font-size: 0.72rem; font-weight: 800; text-transform: uppercase; color: #64748b; letter-spacing: 0.05em; }
    .fiscal-usage-value { font-size: 1.05rem; font-weight: 900; color: #0f172a; margin-top: 0.2rem; }
    .fiscal-badge { display: inline-block; padding: 0.25rem 0.65rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 800; }
    .fiscal-badge.ok { background: #dcfce7; color: #15803d; }
    .fiscal-badge.warning { background: #fef3c7; color: #92400e; }
    .plan-price-row.fiscal-extra { color: #b45309; font-weight: 700; }

    /* Contenedor principal a 2 columnas */
    .pay-main-grid { display: grid; grid-template-columns: 1fr; gap: 1.75rem; }
    @media (min-width: 1024px) {
        .pay-main-grid { grid-template-columns: 1.25fr 0.95fr; align-items: start; }
    }

    /* Tarjetas blancas principales */
    .pay-box { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 1.5rem; padding: 1.75rem; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05), 0 2px 4px -2px rgba(0,0,0,0.05); margin-bottom: 1.5rem; }
    .pay-box-step-bar { display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.75rem; }
    .pay-step-tag { font-size: 0.72rem; font-weight: 900; text-transform: uppercase; letter-spacing: 0.05em; color: #2563eb; background: #eff6ff; padding: 0.25rem 0.65rem; border-radius: 0.5rem; }
    .pay-step-tag.green { color: #047857; background: #ecfdf5; }
    .pay-box-title { font-size: 1.2rem; font-weight: 900; color: #0f172a; margin: 0 0 0.35rem; }
    .pay-box-desc { font-size: 0.825rem; color: #64748b; margin: 0 0 1.25rem; line-height: 1.45; }

    /* Selector de planes en tarjeta */
    .plan-card-grid { display: grid; grid-template-columns: 1fr; gap: 1rem; }
    @media (min-width: 600px) {
        .plan-card-grid { grid-template-columns: 1fr 1fr; }
    }
    .plan-tier-card { position: relative; display: flex; flex-direction: column; justify-content: space-between; padding: 1.25rem; border-radius: 1.25rem; border: 2px solid #e2e8f0; background: #ffffff; cursor: pointer; transition: all 0.2s ease; }
    .plan-tier-card:hover { border-color: #3b82f6; transform: translateY(-2px); box-shadow: 0 8px 20px -4px rgba(0,0,0,0.08); }
    .plan-tier-card.selected-yearly { border-color: #10b981; background: #f0fdf4; box-shadow: 0 8px 20px -4px rgba(16,185,129,0.15); }
    .plan-tier-card.selected-monthly { border-color: #3b82f6; background: #eff6ff; box-shadow: 0 8px 20px -4px rgba(59,130,246,0.15); }
    
    .badge-discount-pill { display: inline-block; background: #10b981; color: #ffffff; font-size: 0.68rem; font-weight: 900; text-transform: uppercase; letter-spacing: 0.05em; padding: 0.25rem 0.55rem; border-radius: 0.375rem; }
    .badge-regular-pill { display: inline-block; background: #f1f5f9; color: #475569; font-size: 0.68rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; padding: 0.25rem 0.55rem; border-radius: 0.375rem; }
    .plan-tier-name { font-size: 1.1rem; font-weight: 900; color: #0f172a; margin: 0.6rem 0 0.15rem; }
    .plan-tier-sub { font-size: 0.75rem; color: #64748b; margin: 0; }

    .plan-price-block { margin-top: 1rem; padding-top: 0.85rem; border-top: 1px solid rgba(0,0,0,0.06); font-size: 0.78rem; }
    .plan-price-row { display: flex; justify-content: space-between; margin-bottom: 0.35rem; color: #64748b; }
    .plan-price-row.discount-text { color: #047857; font-weight: 700; }
    .plan-price-row.total-text { margin-top: 0.6rem; padding-top: 0.5rem; border-top: 1px dashed rgba(0,0,0,0.1); font-size: 0.85rem; font-weight: 900; color: #0f172a; align-items: baseline; }
    .plan-price-row.total-text .big-amount { font-size: 1.25rem; color: #047857; font-weight: 900; }
    .plan-price-row.total-text.monthly .big-amount { color: #0f172a; }

    /* Caja de Datos Bancarios */
    .bank-info-container { background: linear-gradient(135deg, #f8fafc 0%, #eff6ff 100%); border: 1px solid #bfdbfe; border-radius: 1.25rem; padding: 1.25rem 1.5rem; }
    .bank-info-line { display: flex; flex-direction: column; gap: 0.25rem; padding: 0.75rem 0; border-bottom: 1px solid rgba(191,219,254,0.5); }
    @media (min-width: 540px) {
        .bank-info-line { flex-direction: row; justify-content: space-between; align-items: center; }
    }
    .bank-info-line:last-child { border-bottom: none; padding-bottom: 0; }
    .bank-info-label { font-size: 0.75rem; font-weight: 700; color: #64748b; }
    .bank-info-value { font-size: 0.9rem; font-weight: 800; color: #0f172a; }
    
    .account-badge-group { display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; }
    .account-num-display { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 1.15rem; font-weight: 900; color: #1d4ed8; background: #ffffff; border: 1px solid #93c5fd; padding: 0.35rem 0.75rem; border-radius: 0.5rem; letter-spacing: 0.05em; }
    .btn-copy-account { display: inline-flex; align-items: center; gap: 0.4rem; background: #2563eb; color: #ffffff; border: none; padding: 0.45rem 0.85rem; border-radius: 0.5rem; font-size: 0.75rem; font-weight: 800; cursor: pointer; transition: background 0.2s; box-shadow: 0 2px 4px rgba(37,99,235,0.2); }
    .btn-copy-account:hover { background: #1d4ed8; }
    .whatsapp-contact-link { display: inline-flex; align-items: center; gap: 0.4rem; color: #047857; text-decoration: none; font-weight: 900; font-size: 0.85rem; }
    .whatsapp-contact-link:hover { text-decoration: underline; }
    .whatsapp-pill-tag { background: #dcfce7; color: #15803d; font-size: 0.65rem; padding: 0.15rem 0.5rem; border-radius: 9999px; }

    /* Barra lateral del formulario (Checkout) */
    .pay-checkout-side { position: sticky; top: 1.5rem; }
    .dark-summary-card { background: #0f172a; color: #ffffff; border-radius: 1.25rem; padding: 1.25rem 1.5rem; margin-bottom: 1.5rem; box-shadow: 0 12px 24px -6px rgba(15,23,42,0.3); }
    .dark-summary-top { display: flex; justify-content: space-between; align-items: center; font-size: 0.78rem; color: #94a3b8; margin-bottom: 0.75rem; }
    .dark-summary-bottom { display: flex; justify-content: space-between; align-items: baseline; border-top: 1px solid rgba(255,255,255,0.12); padding-top: 0.75rem; }
    .dark-summary-label { font-size: 0.75rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; color: #cbd5e1; }
    .dark-summary-total { font-size: 1.85rem; font-weight: 900; color: #34d399; }

    /* Campos del Formulario */
    .form-field-wrap { margin-bottom: 1.15rem; }
    .field-label { display: block; font-size: 0.72rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; color: #334155; margin-bottom: 0.4rem; }
    .field-input { width: 100%; box-sizing: border-box; padding: 0.75rem 0.95rem; border: 1px solid #cbd5e1; border-radius: 0.75rem; font-size: 0.875rem; color: #0f172a; background: #ffffff; transition: border-color 0.15s, box-shadow 0.15s; }
    .field-input:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,0.15); }
    .field-input-mono { font-family: ui-monospace, SFMono-Regular, monospace; font-weight: 700; }
    .form-dual-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; }
    @media (max-width: 480px) {
        .form-dual-row { grid-template-columns: 1fr; }
    }
    .field-help-text { font-size: 0.7rem; color: #94a3b8; margin-top: 0.35rem; }
    .btn-submit-payment { width: 100%; display: flex; justify-content: center; align-items: center; gap: 0.5rem; padding: 1rem 1.25rem; background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%); color: #ffffff; border: none; border-radius: 0.85rem; font-size: 0.95rem; font-weight: 900; cursor: pointer; transition: all 0.2s ease; box-shadow: 0 4px 14px rgba(37,99,235,0.35); }
    .btn-submit-payment:hover { background: linear-gradient(135deg, #1d4ed8 0%, #1e40af 100%); transform: translateY(-1px); box-shadow: 0 6px 18px rgba(37,99,235,0.45); }

    /* Comprobante en revisión banner */
    .pending-order-box { background: linear-gradient(135deg, #eff6ff 0%, #e0e7ff 100%); border: 1px solid #bfdbfe; border-radius: 1.25rem; padding: 1.25rem 1.5rem; margin-bottom: 1.5rem; display: flex; flex-direction: column; gap: 0.75rem; }
    @media (min-width: 640px) {
        .pending-order-box { flex-direction: row; justify-content: space-between; align-items: center; }
    }
</style>

<div class="pay-module-wrap">
    {{-- Encabezado Principal --}}
    <div class="pay-header">
        <div>
            <h1 class="pay-title">Pagar y Renovar Licencia</h1>
            <p class="pay-subtitle">
                {{ $company->legal_name }} {{ $company->trade_name ? "({$company->trade_name})" : '' }} · Plan actual: <strong style="color: #0f172a;">{{ $plan->name }}</strong>
            </p>
        </div>
        <div>
            @if($isExpiredPortal)
                <span class="pay-status-pill expired">
                    <span class="pay-dot expired"></span>
                    Cuenta Inactiva por Licencia Vencida
                </span>
            @else
                <span class="pay-status-pill active">
                    <span class="pay-dot active"></span>
                    {{ $health['label'] ?? 'Estado de Licencia' }}
                </span>
            @endif
        </div>
    </div>

    {{-- Notificaciones de Estado y Errores --}}
    @if(session('status'))
        <div class="pay-alert-status">
            <span style="display:inline-grid;place-items:center;width:24px;height:24px;border-radius:50%;background:#16a34a;color:#fff;font-weight:900;font-size:12px;">✓</span>
            <div>{{ session('status') }}</div>
        </div>
    @endif

    @if($errors->any())
        <div class="pay-alert-error">
            <span style="display:inline-grid;place-items:center;width:24px;height:24px;border-radius:50%;background:#e11d48;color:#fff;font-weight:900;font-size:12px;">!</span>
            <div>{{ $errors->first() }}</div>
        </div>
    @endif

    {{-- Orden en proceso de revisión previa --}}
    @if($pendingOrder && $pendingOrder->bankTransfers->isNotEmpty())
        @php($transfer = $pendingOrder->bankTransfers->first())
        <div class="pending-order-box">
            <div style="display:flex;align-items:center;gap:12px;">
                <div style="display:grid;place-items:center;width:42px;height:42px;border-radius:12px;background:#2563eb;color:#fff;font-size:20px;">⏱</div>
                <div>
                    <span style="font-size:11px;font-weight:900;text-transform:uppercase;color:#1d4ed8;letter-spacing:0.05em;">Comprobante en Revisión</span>
                    <div style="font-size:15px;font-weight:800;color:#0f172a;">Estamos validando su transferencia bancaria</div>
                    <div style="font-size:12px;color:#64748b;margin-top:2px;">
                        Referencia: <strong style="font-family:monospace;color:#0f172a;">{{ $transfer->reference }}</strong> ·
                        Monto: <strong style="color:#1d4ed8;">RD$ {{ number_format((float) $transfer->amount, 2) }}</strong> ·
                        Enviado: {{ $transfer->created_at->format('d/m/Y h:i A') }}
                    </div>
                </div>
            </div>
            <div style="text-align:right;">
                <span style="display:inline-block;padding:6px 12px;background:#dbeafe;color:#1e40af;border-radius:8px;font-size:12px;font-weight:800;">
                    Pendiente de Aprobación
                </span>
            </div>
        </div>
    @endif

    {{-- Cuadrícula Principal: 2 Columnas en Desktop --}}
    <div class="pay-main-grid">
        {{-- COLUMNA IZQUIERDA: Selección de Período y Datos Bancarios --}}
        <div>
            {{-- Resumen de Consumo de Comprobantes Fiscales (e-CF) --}}
            @if(isset($pricing['fiscal_included']) && $pricing['fiscal_included'] > 0)
                <div class="fiscal-usage-card {{ ($pricing['fiscal_extra_count'] ?? 0) > 0 ? 'overage' : '' }}">
                    <div class="fiscal-usage-header">
                        <div>
                            <div class="fiscal-usage-title">Consumo de Comprobantes Fiscales (e-CF)</div>
                            <div class="fiscal-usage-value">
                                {{ $pricing['fiscal_used'] }} emitidos de {{ $pricing['fiscal_included'] }} incluidos
                            </div>
                        </div>
                        <div>
                            @if(($pricing['fiscal_extra_count'] ?? 0) > 0)
                                <span class="fiscal-badge warning">
                                    +{{ $pricing['fiscal_extra_count'] }} excedentes (RD$ {{ number_format($pricing['fiscal_extra_amount'], 2) }})
                                </span>
                            @else
                                <span class="fiscal-badge ok">
                                    Dentro del cupo incluido
                                </span>
                            @endif
                        </div>
                    </div>
                    @if(($pricing['fiscal_extra_count'] ?? 0) > 0)
                        <p style="font-size: 0.78rem; color: #92400e; margin: 0.6rem 0 0; line-height: 1.45;">
                            Su plan contempla {{ $pricing['fiscal_included'] }} facturas con comprobante fiscal. Las {{ $pricing['fiscal_extra_count'] }} facturas adicionales emitidas se facturan a RD$ {{ number_format($pricing['fiscal_extra_price'], 2) }} c/u y se reflejan sumadas en el total a pagar de esta renovación.
                        </p>
                    @endif
                </div>
            @endif

            {{-- Paso 1: Período de Renovación --}}
            <div class="pay-box">
                <div class="pay-box-step-bar">
                    <span class="pay-step-tag">Paso 1 · Seleccione el período</span>
                    <span style="font-size:12px;font-weight:700;color:#64748b;">Plan asignado: {{ $plan->name }}</span>
                </div>
                <h2 class="pay-box-title">Período de renovación</h2>
                <p class="pay-box-desc">
                    Seleccione por cuánto tiempo desea renovar. ¡Obtenga un <strong style="color:#047857;font-weight:900;">10% de descuento</strong> al renovar por 1 año!
                </p>

                <div class="plan-card-grid">
                    {{-- Opción 1 Año (Recomendada con 10% de Descuento) --}}
                    <label id="card-period-yearly" class="plan-tier-card selected-yearly">
                        <div>
                            <div style="display:flex;justify-content:space-between;align-items:flex-start;">
                                <span class="badge-discount-pill">Ahorro 10%</span>
                                <input type="radio" name="plan_period_selector" value="1_year" checked style="width:18px;height:18px;accent-color:#10b981;cursor:pointer;">
                            </div>
                            <h3 class="plan-tier-name">1 Año Completo</h3>
                            <p class="plan-tier-sub">12 meses de servicio continuo</p>
                        </div>
                        <div class="plan-price-block">
                            <div class="plan-price-row">
                                <span>Subtotal regular:</span>
                                <span style="text-decoration:line-through;">RD$ {{ number_format($pricing['yearly']['subtotal'], 2) }}</span>
                            </div>
                            <div class="plan-price-row discount-text">
                                <span>Descuento (10%):</span>
                                <span>-RD$ {{ number_format($pricing['yearly']['discount'], 2) }}</span>
                            </div>
                            @if(($pricing['fiscal_extra_amount'] ?? 0) > 0)
                                <div class="plan-price-row fiscal-extra">
                                    <span>Comprobantes extra ({{ $pricing['fiscal_extra_count'] }} × RD$ {{ number_format($pricing['fiscal_extra_price'], 2) }}):</span>
                                    <span>+RD$ {{ number_format($pricing['fiscal_extra_amount'], 2) }}</span>
                                </div>
                            @endif
                            <div class="plan-price-row total-text">
                                <span>Total a Pagar:</span>
                                <span class="big-amount">RD$ {{ number_format($pricing['yearly']['total'], 2) }}</span>
                            </div>
                        </div>
                    </label>

                    {{-- Opción 1 Mes (Regular) --}}
                    <label id="card-period-monthly" class="plan-tier-card">
                        <div>
                            <div style="display:flex;justify-content:space-between;align-items:flex-start;">
                                <span class="badge-regular-pill">Mensual</span>
                                <input type="radio" name="plan_period_selector" value="1_month" style="width:18px;height:18px;accent-color:#2563eb;cursor:pointer;">
                            </div>
                            <h3 class="plan-tier-name">1 Mes</h3>
                            <p class="plan-tier-sub">Facturación regular por 30 días</p>
                        </div>
                        <div class="plan-price-block">
                            <div class="plan-price-row">
                                <span>Precio por mes:</span>
                                <span>RD$ {{ number_format($pricing['monthly']['subtotal'], 2) }}</span>
                            </div>
                            <div class="plan-price-row">
                                <span>Descuento:</span>
                                <span>0%</span>
                            </div>
                            @if(($pricing['fiscal_extra_amount'] ?? 0) > 0)
                                <div class="plan-price-row fiscal-extra">
                                    <span>Comprobantes extra ({{ $pricing['fiscal_extra_count'] }} × RD$ {{ number_format($pricing['fiscal_extra_price'], 2) }}):</span>
                                    <span>+RD$ {{ number_format($pricing['fiscal_extra_amount'], 2) }}</span>
                                </div>
                            @endif
                            <div class="plan-price-row total-text monthly">
                                <span>Total a Pagar:</span>
                                <span class="big-amount" style="color:#0f172a;">RD$ {{ number_format($pricing['monthly']['total'], 2) }}</span>
                            </div>
                        </div>
                    </label>
                </div>
            </div>

            @if(($payPalEnabled ?? false) && ($bank['enabled'] ?? true))
                <div class="pay-box">
                    <h2 class="pay-box-title">Forma de pago</h2>
                    <p class="pay-box-desc">Elija transferencia bancaria o pague al instante con PayPal {{ ($payPalSandbox ?? true) ? '(Sandbox)' : '' }}.</p>
                    <div class="plan-card-grid" style="grid-template-columns: 1fr 1fr;">
                        <label class="plan-tier-card selected-monthly" id="pay-method-transfer-card" style="cursor:pointer;">
                            <span class="pay-step-tag green">Transferencia</span>
                            <p class="plan-tier-name" style="margin-top:0.75rem;">Banco comercial</p>
                            <p class="plan-tier-sub">Adjunte comprobante · revisión Master</p>
                            <input type="radio" name="payment_channel" value="transfer" checked class="sr-only">
                        </label>
                        <label class="plan-tier-card" id="pay-method-paypal-card" style="cursor:pointer;">
                            <span class="pay-step-tag">PayPal</span>
                            <p class="plan-tier-name" style="margin-top:0.75rem;">Pago en línea</p>
                            <p class="plan-tier-sub">Activación automática al confirmar</p>
                            <input type="radio" name="payment_channel" value="paypal" class="sr-only">
                        </label>
                    </div>
                </div>
            @endif

            {{-- Paso 2: Datos Oficiales de Transferencia Bancaria --}}
            <div class="pay-box" id="transfer-bank-panel">
                <div class="pay-box-step-bar">
                    <span class="pay-step-tag green">Paso 2 · Realizar Transferencia</span>
                    <span style="font-size:11px;font-weight:800;color:#047857;background:#dcfce7;padding:3px 8px;border-radius:9999px;">
                        ✓ Datos Verificados
                    </span>
                </div>
                <h2 class="pay-box-title">Cuenta Bancaria para Transferencia</h2>
                <p class="pay-box-desc">Transfiera el monto indicado a través de su banco comercial:</p>

                <div class="bank-info-container">
                    <div class="bank-info-line">
                        <span class="bank-info-label">Entidad Bancaria:</span>
                        <span class="bank-info-value" style="color:#1e40af;font-size:1rem;">{{ $bank['bank_name'] ?: 'Cuenta no configurada' }}</span>
                    </div>

                    <div class="bank-info-line">
                        <span class="bank-info-label">Tipo de Cuenta:</span>
                        <span class="bank-info-value">{{ $bank['account_type'] ?? 'Cuenta Corriente' }}</span>
                    </div>

                    <div class="bank-info-line">
                        <span class="bank-info-label">Número de Cuenta:</span>
                        <div class="account-badge-group">
                            <span id="account-number-text" class="account-num-display">
                                {{ $bank['account_number'] ?: 'Pendiente de configuración' }}
                            </span>
                            <button type="button" id="copy-account-btn" class="btn-copy-account" title="Copiar número de cuenta al portapapeles">
                                <svg style="width:14px;height:14px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                                <span id="copy-btn-label">Copiar</span>
                            </button>
                        </div>
                    </div>

                    <div class="bank-info-line">
                        <span class="bank-info-label">Beneficiario / Titular:</span>
                        <span class="bank-info-value">{{ $bank['account_holder'] ?: 'Pendiente de configuración' }}</span>
                    </div>

                    <div class="bank-info-line">
                        <span class="bank-info-label">Teléfono / WhatsApp:</span>
                        <a href="https://wa.me/18299437780?text={{ urlencode('Hola Pedro, acabo de tramitar la renovación de licencia de ' . $company->legal_name) }}" target="_blank" rel="noopener noreferrer" class="whatsapp-contact-link">
                            <span>{{ $bank['phone'] ?? '829-943-7780' }}</span>
                            <span class="whatsapp-pill-tag">WhatsApp</span>
                        </a>
                    </div>

                    <div class="bank-info-line">
                        <span class="bank-info-label">Correo de Notificación:</span>
                        <a href="mailto:{{ $bank['email'] }}" style="color:#2563eb;font-weight:700;font-size:0.875rem;text-decoration:none;">
                            {{ $bank['email'] ?: 'Sin correo configurado' }}
                        </a>
                    </div>
                </div>

                @if(!empty($bank['instructions']))
                    <p style="margin-top:1rem;padding:0.75rem 1rem;background:#f8fafc;border:1px solid #e2e8f0;border-radius:0.75rem;font-size:0.78rem;color:#64748b;line-height:1.45;">
                        {{ $bank['instructions'] }}
                    </p>
                @endif
            </div>
        </div>

        {{-- COLUMNA DERECHA: Enviar Comprobante (Formulario de Checkout) --}}
        <div>
            @if($payPalEnabled ?? false)
                <div class="pay-box pay-checkout-side hidden" id="paypal-checkout-panel">
                    <div class="pay-box-step-bar">
                        <span class="pay-step-tag">Paso 3 · Pagar con PayPal</span>
                        <span style="font-size:12px;font-weight:800;color:#94a3b8;">Activación inmediata</span>
                    </div>
                    <h2 class="pay-box-title">Confirmar con PayPal</h2>
                    <p class="pay-box-desc">El monto se calcula en el servidor según el período seleccionado. Al aprobar el pago, la licencia se extiende automáticamente.</p>
                    <div class="dark-summary-card" style="margin-bottom:1rem;">
                        <div class="dark-summary-bottom">
                            <span class="dark-summary-label">Total PayPal:</span>
                            <span id="paypal-summary-total" class="dark-summary-total">RD$ {{ number_format($pricing['yearly']['total'], 2) }}</span>
                        </div>
                    </div>
                    <div id="paypal-button-container"></div>
                    <p id="paypal-status-message" class="field-help-text" style="margin-top:0.75rem;"></p>
                </div>
            @endif
            <div class="pay-box pay-checkout-side" id="transfer-checkout-panel">
                <div class="pay-box-step-bar">
                    <span class="pay-step-tag">Paso 3 · Enviar Comprobante</span>
                    <span style="font-size:12px;font-weight:800;color:#94a3b8;">GLP Control</span>
                </div>
                <h2 class="pay-box-title">Registrar Transferencia</h2>
                <p class="pay-box-desc">
                    Adjunte su comprobante bancario para activar o extender la licencia de inmediato:
                </p>

                {{-- Resumen del Total a Transferir --}}
                <div class="dark-summary-card">
                    <div class="dark-summary-top">
                        <span id="summary-period-label">Período: 1 Año (10% Descuento)</span>
                        <span id="summary-discount-badge" style="background:rgba(16,185,129,0.2);color:#34d399;font-weight:900;font-size:10px;padding:2px 8px;border-radius:9999px;">Ahorra 10%</span>
                    </div>
                    <div class="dark-summary-bottom">
                        <span class="dark-summary-label">Total a Transferir:</span>
                        <span id="summary-total-display" class="dark-summary-total">RD$ {{ number_format($pricing['yearly']['total'], 2) }}</span>
                    </div>
                </div>

                <form method="post" action="{{ $submitUrl }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" id="form-renewal-period" name="renewal_period" value="1_year">

                    {{-- Banco emisor --}}
                    <div class="form-field-wrap">
                        <label class="field-label" for="bank_name">
                            Banco desde el que transfirió *
                        </label>
                        <input id="bank_name" type="text" name="bank_name" value="{{ old('bank_name', $bank['bank_name'] ?? '') }}" required class="field-input">
                    </div>

                    {{-- Titular que transfirió --}}
                    <div class="form-field-wrap">
                        <label class="field-label" for="account_holder">
                            Nombre del Titular de la Cuenta Emisora *
                        </label>
                        <input id="account_holder" type="text" name="account_holder" value="{{ old('account_holder', $user->name ?? $company->legal_name) }}" required class="field-input">
                    </div>

                    {{-- Referencia de la transferencia --}}
                    <div class="form-field-wrap">
                        <label class="field-label" for="reference">
                            Número de Referencia / Confirmación *
                        </label>
                        <input id="reference" type="text" name="reference" value="{{ old('reference') }}" placeholder="Ej. 98451230" required class="field-input field-input-mono">
                    </div>

                    {{-- Fecha y Monto transferido --}}
                    <div class="form-dual-row form-field-wrap">
                        <div>
                            <label class="field-label" for="transferred_at">
                                Fecha y hora *
                            </label>
                            <input id="transferred_at" type="datetime-local" name="transferred_at" value="{{ old('transferred_at', now()->format('Y-m-d\TH:i')) }}" required class="field-input" style="font-size:0.8rem;">
                        </div>

                        <div>
                            <label class="field-label" for="amount">
                                Monto exacto (RD$) *
                            </label>
                            <input id="amount" type="number" step="0.01" min="1" name="amount" value="{{ old('amount', $pricing['yearly']['total']) }}" required class="field-input field-input-mono" style="color:#1d4ed8;font-weight:900;">
                        </div>
                    </div>

                    {{-- Archivo del comprobante --}}
                    <div class="form-field-wrap">
                        <label class="field-label" for="receipt">
                            Foto o PDF del Comprobante *
                        </label>
                        <input id="receipt" type="file" name="receipt" accept="image/jpeg,image/png,image/jpg,application/pdf" required class="field-input" style="padding:0.5rem;font-size:0.8rem;background:#f8fafc;">
                        <p class="field-help-text">Formatos aceptados: JPG, PNG o PDF (Máximo 5MB).</p>
                    </div>

                    {{-- Botón de envío --}}
                    <button type="submit" class="btn-submit-payment">
                        <span>Enviar Comprobante de Transferencia</span>
                        <span style="font-size:1.15rem;">→</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script nonce="{{ $cspNonce ?? '' }}">
(() => {
    const pricingData = @json($pricing);
    const radioInputs = document.querySelectorAll('input[name="plan_period_selector"]');
    const hiddenPeriod = document.getElementById('form-renewal-period');
    const amountInput = document.getElementById('amount');
    const summaryTotal = document.getElementById('summary-total-display');
    const summaryLabel = document.getElementById('summary-period-label');
    const summaryBadge = document.getElementById('summary-discount-badge');
    const cardYearly = document.getElementById('card-period-yearly');
    const cardMonthly = document.getElementById('card-period-monthly');

    const updateSelection = (period) => {
        const data = (period === '1_year') ? pricingData.yearly : pricingData.monthly;
        if (!data) return;

        hiddenPeriod.value = period;
        amountInput.value = Number(data.total).toFixed(2);
        summaryTotal.textContent = 'RD$ ' + Number(data.total).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        summaryLabel.textContent = 'Período: ' + data.label;

        if (period === '1_year') {
            summaryBadge?.classList.remove('hidden');
            cardYearly?.classList.add('selected-yearly');
            cardMonthly?.classList.remove('selected-monthly');
        } else {
            summaryBadge?.classList.add('hidden');
            cardMonthly?.classList.add('selected-monthly');
            cardYearly?.classList.remove('selected-yearly');
        }

        const paypalSummaryTotalEl = document.getElementById('paypal-summary-total');
        if (paypalSummaryTotalEl && data) {
            paypalSummaryTotalEl.textContent = 'RD$ ' + Number(data.total).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
    };

    radioInputs.forEach(input => {
        input.addEventListener('change', () => updateSelection(input.value));
    });

    // Copiar número de cuenta al portapapeles
    const copyBtn = document.getElementById('copy-account-btn');
    const copyLabel = document.getElementById('copy-btn-label');
    const accountText = document.getElementById('account-number-text');

    const paymentChannelInputs = document.querySelectorAll('input[name="payment_channel"]');
    const transferBankPanel = document.getElementById('transfer-bank-panel');
    const transferCheckoutPanel = document.getElementById('transfer-checkout-panel');
    const paypalCheckoutPanel = document.getElementById('paypal-checkout-panel');
    const payMethodTransferCard = document.getElementById('pay-method-transfer-card');
    const payMethodPaypalCard = document.getElementById('pay-method-paypal-card');
    const setPaymentChannel = (channel) => {
        const isPaypal = channel === 'paypal';
        transferBankPanel?.classList.toggle('hidden', isPaypal);
        transferCheckoutPanel?.classList.toggle('hidden', isPaypal);
        paypalCheckoutPanel?.classList.toggle('hidden', !isPaypal);
        payMethodTransferCard?.classList.toggle('selected-monthly', !isPaypal);
        payMethodPaypalCard?.classList.toggle('selected-yearly', isPaypal);
    };

    paymentChannelInputs.forEach((input) => {
        input.addEventListener('change', () => setPaymentChannel(input.value));
    });

    @if($payPalEnabled ?? false)
    const payPalConfig = {
        clientId: @json($payPalClientId),
        orderUrl: @json($payPalOrderUrl),
        captureUrl: @json($payPalCaptureUrl),
        csrf: @json(csrf_token()),
        sandbox: @json($payPalSandbox ?? true),
    };

    const loadPayPalSdk = () => new Promise((resolve, reject) => {
        if (window.paypal) return resolve(window.paypal);
        const script = document.createElement('script');
        script.src = `https://www.${payPalConfig.sandbox ? 'sandbox.' : ''}paypal.com/sdk/js?client-id=${encodeURIComponent(payPalConfig.clientId)}&currency=DOP&intent=capture`;
        script.async = true;
        script.onload = () => resolve(window.paypal);
        script.onerror = reject;
        document.head.appendChild(script);
    });

    const paypalStatus = document.getElementById('paypal-status-message');
    let checkoutOrderUuid = null;

    loadPayPalSdk().then((paypal) => {
        paypal.Buttons({
            style: { layout: 'vertical', color: 'blue', shape: 'rect', label: 'paypal' },
            createOrder: async () => {
                paypalStatus.textContent = 'Preparando orden segura…';
                const response = await fetch(payPalConfig.orderUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': payPalConfig.csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ renewal_period: hiddenPeriod.value }),
                });
                const payload = await response.json();
                if (!response.ok) throw new Error(payload.message || 'No se pudo crear la orden PayPal.');
                checkoutOrderUuid = payload.checkout_order_uuid;
                paypalStatus.textContent = '';
                return payload.paypal_order_id;
            },
            onApprove: async (data) => {
                paypalStatus.textContent = 'Confirmando pago…';
                const response = await fetch(payPalConfig.captureUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': payPalConfig.csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        checkout_order_uuid: checkoutOrderUuid,
                        paypal_order_id: data.orderID,
                    }),
                });
                const payload = await response.json();
                if (!response.ok) throw new Error(payload.message || 'No se pudo capturar el pago.');
                paypalStatus.textContent = payload.message || 'Pago completado.';
                if (payload.redirect) window.location.href = payload.redirect;
            },
            onError: () => {
                paypalStatus.textContent = 'PayPal no pudo completar el pago. Intente de nuevo o use transferencia.';
            },
        }).render('#paypal-button-container');
    }).catch(() => {
        if (paypalStatus) paypalStatus.textContent = 'No se pudo cargar PayPal. Use transferencia bancaria.';
    });
    @endif

    if (copyBtn && accountText) {
        copyBtn.addEventListener('click', () => {
            const raw = accountText.textContent.trim();
            navigator.clipboard.writeText(raw).then(() => {
                copyLabel.textContent = '¡Copiado!';
                copyBtn.style.background = '#059669';
                setTimeout(() => {
                    copyLabel.textContent = 'Copiar';
                    copyBtn.style.background = '#2563eb';
                }, 2000);
            }).catch(() => {
                // Fallback de copiado
                const temp = document.createElement('input');
                temp.value = raw;
                document.body.appendChild(temp);
                temp.select();
                document.execCommand('copy');
                document.body.removeChild(temp);
                copyLabel.textContent = '¡Copiado!';
                setTimeout(() => { copyLabel.textContent = 'Copiar'; }, 2000);
            });
        });
    }
})();
</script>
@endsection
