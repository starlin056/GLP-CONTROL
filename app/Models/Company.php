<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    protected $fillable = [
        'external_tenant_id',
        'zarelafact_fiscal_account_id',
        'zarelafact_production_state',
        'mseller_email',
        'mseller_password',
        'mseller_api_key_testecf',
        'mseller_api_key_certecf',
        'mseller_api_key_ecf',
        'mseller_webhook_secret',
        'mseller_environment',
        'ecf_engine_mode',
        'ecf_custom_base_url',
        'mseller_enabled',
        'mseller_monthly_req_limit',
        'mseller_requests_used_month',
        'mseller_requests_month_key',
        'taxpayer_classification',
        'tax_verified_at',
        'tax_status',
        'tax_verification_hash',
        'economic_activity',
        'payment_regime',
        'ecf_certification_status',
        'electronic_issuer_since',
        'contingency_mode',
        'contingency_started_at',
        'contingency_notes',
        'ecf_certificate_uploaded_at',
        'ecf_certificate_expires_at',
        'ecf_certificate_subject',
        'ecf_certificate_fingerprint',
        'legal_name',
        'trade_name',
        'tax_id',
        'phone',
        'email',
        'backup_email',
        'auto_email_invoices',
        'auto_email_attach_xml',
        'monthly_auto_send_enabled',
        'monthly_auto_send_package',
        'monthly_auto_send_window_start',
        'monthly_auto_send_window_end',
        'monthly_auto_send_note',
        'address',
        'municipio_code',
        'provincia_code',
        'logo_path',
        'selected_invoice_template_id',
        'active',
    ];

    protected $hidden = [
        'mseller_password',
        'mseller_api_key_testecf',
        'mseller_api_key_certecf',
        'mseller_api_key_ecf',
        'mseller_webhook_secret',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'mseller_enabled' => 'boolean',
            'auto_email_invoices' => 'boolean',
            'auto_email_attach_xml' => 'boolean',
            'monthly_auto_send_enabled' => 'boolean',
            'mseller_email' => 'encrypted',
            'mseller_password' => 'encrypted',
            'mseller_api_key_testecf' => 'encrypted',
            'mseller_api_key_certecf' => 'encrypted',
            'mseller_api_key_ecf' => 'encrypted',
            'mseller_webhook_secret' => 'encrypted',
            'mseller_monthly_req_limit' => 'integer',
            'mseller_requests_used_month' => 'integer',
            'tax_verified_at' => 'datetime',
            'electronic_issuer_since' => 'date',
            'contingency_started_at' => 'datetime',
            'ecf_certificate_uploaded_at' => 'datetime',
            'ecf_certificate_expires_at' => 'datetime',
        ];
    }

    public function ensureExternalTenantId(): string
    {
        if (blank($this->external_tenant_id)) {
            $this->update(['external_tenant_id' => 'company-'.$this->id]);
        }

        return (string) $this->external_tenant_id;
    }

    public function activeMsellerEnvironment(): string
    {
        $env = (string) ($this->mseller_environment ?: config('services.mseller.environment', 'TesteCF'));

        return in_array($env, ['TesteCF', 'CerteCF', 'eCF'], true) ? $env : 'TesteCF';
    }

    public function isSellerNetEngine(): bool
    {
        return ($this->ecf_engine_mode ?: 'sellernet') === 'sellernet';
    }

    public function ecfEngineLabel(): string
    {
        return $this->isSellerNetEngine()
            ? 'E-CF / SellerNet'
            : 'MSeller e-CF';
    }

    public function resolvedEcfBaseUrl(): string
    {
        if (! $this->isSellerNetEngine()) {
            if (
                filled($this->ecf_custom_base_url)
                && ! str_contains((string) $this->ecf_custom_base_url, '127.0.0.1')
                && ! str_contains((string) $this->ecf_custom_base_url, 'localhost')
            ) {
                return rtrim((string) $this->ecf_custom_base_url, '/');
            }

            return rtrim((string) config('services.mseller.base_url', 'https://ecf.api.mseller.app'), '/');
        }

        if (
            filled($this->ecf_custom_base_url)
            && ! str_contains((string) $this->ecf_custom_base_url, 'mseller.app')
        ) {
            return rtrim((string) $this->ecf_custom_base_url, '/');
        }

        return rtrim((string) config('services.sellernet.base_url', config('services.mseller.sellernet_url', 'http://127.0.0.1:8080')), '/');
    }

    public function activeMsellerApiKey(?string $environment = null): ?string
    {
        $env = $environment ?: $this->activeMsellerEnvironment();
        $tenantKey = match ($env) {
            'CerteCF' => $this->mseller_api_key_certecf,
            'eCF' => $this->mseller_api_key_ecf,
            default => $this->mseller_api_key_testecf,
        };

        $sellerNetDefaultKeys = [
            'glp_testecf_key_2026',
            'glp_certecf_key_2026',
            'glp_ecf_prod_key_2026',
            'glp_prod_ecf_key_2026',
            (string) config('services.sellernet.api_key_testecf'),
            (string) config('services.sellernet.api_key_certecf'),
            (string) config('services.sellernet.api_key_ecf'),
        ];

        if (! $this->isSellerNetEngine()) {
            if (filled($tenantKey) && ! in_array((string) $tenantKey, $sellerNetDefaultKeys, true)) {
                return (string) $tenantKey;
            }

            if (blank($this->mseller_email) || $this->mseller_email === 'ecf@glpcontrol.local') {
                $fallback = config('services.mseller.api_key');

                return filled($fallback) ? (string) $fallback : null;
            }

            return null;
        }

        if (filled($tenantKey)) {
            return (string) $tenantKey;
        }

        // Fallback to global .env credentials only when tenant does not have isolated credentials
        if (blank($this->mseller_email)) {
            $fallback = config('services.mseller.api_key') ?: config('services.sellernet.api_key_testecf');

            return filled($fallback) ? (string) $fallback : null;
        }

        return null;
    }

    public function resolvedMsellerEmail(): ?string
    {
        if (! $this->isSellerNetEngine()) {
            if (filled($this->mseller_email) && $this->mseller_email !== 'ecf@glpcontrol.local') {
                return (string) $this->mseller_email;
            }

            $fallback = config('services.mseller.email');

            return filled($fallback) ? (string) $fallback : null;
        }

        if (filled($this->mseller_email)) {
            return (string) $this->mseller_email;
        }

        $fallback = config('services.mseller.email') ?: config('services.sellernet.email');

        return filled($fallback) ? (string) $fallback : null;
    }

    public function resolvedMsellerPassword(): ?string
    {
        if (filled($this->mseller_password) && $this->mseller_password !== 'ChangeThisStrongPassword!2026') {
            return (string) $this->mseller_password;
        }

        $fallback = config('services.sellernet.password') ?: config('services.mseller.password');
        if (filled($fallback)) {
            return (string) $fallback;
        }

        return filled($this->mseller_password) ? (string) $this->mseller_password : null;
    }

    public function hasCustomMsellerCredentials(): bool
    {
        return filled($this->mseller_email)
            || filled($this->mseller_api_key_ecf)
            || filled($this->mseller_api_key_testecf)
            || filled($this->mseller_password);
    }

    public function hasMsellerCredentials(?string $environment = null): bool
    {
        return filled($this->resolvedMsellerEmail())
            && filled($this->resolvedMsellerPassword())
            && filled($this->activeMsellerApiKey($environment));
    }

    public function isElectronicIssuerInProduction(): bool
    {
        return in_array($this->ecf_certification_status, ['production', 'certified'], true)
            || ($this->mseller_environment === 'eCF' && $this->hasMsellerCredentials('eCF'));
    }

    public function hasActiveCertificate(): bool
    {
        return filled($this->ecf_certificate_expires_at) && $this->ecf_certificate_expires_at->isFuture();
    }

    public function certificateDaysRemaining(): ?int
    {
        if (blank($this->ecf_certificate_expires_at)) {
            return null;
        }

        return (int) now()->diffInDays($this->ecf_certificate_expires_at, false);
    }

    public function stations(): HasMany { return $this->hasMany(Station::class); }
    public function users(): HasMany { return $this->hasMany(User::class); }
    public function licenses(): HasMany { return $this->hasMany(License::class); }
    public function checkoutOrders(): HasMany { return $this->hasMany(CheckoutOrder::class); }
    public function fiscalAuthorizations(): HasMany { return $this->hasMany(FiscalAuthorization::class); }
    public function invoiceTemplates(): HasMany { return $this->hasMany(InvoiceTemplate::class); }
    public function customerTaxProfiles(): HasMany { return $this->hasMany(CustomerTaxProfile::class); }
    public function ecfDocuments(): HasMany { return $this->hasMany(EcfDocument::class); }
    public function ecfSequenceVoids(): HasMany { return $this->hasMany(EcfSequenceVoid::class); }
    public function ecfStatusLogs(): HasMany { return $this->hasMany(EcfStatusLog::class); }
    public function monthlyInvoiceRecipients(): HasMany { return $this->hasMany(CompanyMonthlyInvoiceRecipient::class); }
    public function monthlyInvoiceDispatchLogs(): HasMany { return $this->hasMany(MonthlyInvoiceDispatchLog::class); }
    public function selectedInvoiceTemplate(): BelongsTo { return $this->belongsTo(InvoiceTemplate::class, 'selected_invoice_template_id'); }
}
