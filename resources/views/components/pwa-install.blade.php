<style nonce="{{ $cspNonce ?? '' }}">
    .pwa-banner{position:fixed;left:max(12px,env(safe-area-inset-left));right:max(12px,env(safe-area-inset-right));bottom:max(12px,env(safe-area-inset-bottom));z-index:9998;margin:auto;max-width:520px;border:1px solid rgba(52,211,153,.28);border-radius:20px;background:rgba(2,6,23,.96);box-shadow:0 24px 60px rgba(2,6,23,.34);color:#fff;padding:16px;font-family:Segoe UI,Arial,sans-serif;backdrop-filter:blur(14px)}
    .pwa-banner[hidden]{display:none!important}.pwa-banner__title{margin:0;font-size:15px;font-weight:900}.pwa-banner__text{margin:5px 0 0;color:#cbd5e1;font-size:12px;line-height:1.55}.pwa-banner__steps{margin:10px 0 0;padding:10px;border-radius:14px;background:rgba(255,255,255,.08);color:#e2e8f0;font-size:12px;line-height:1.55}.pwa-banner__actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}.pwa-banner__button{min-height:42px;border:0;border-radius:12px;padding:10px 14px;font-size:12px;font-weight:900;cursor:pointer}.pwa-banner__button--primary{background:#34d399;color:#020617}.pwa-banner__button--ghost{border:1px solid rgba(255,255,255,.22);background:transparent;color:#e2e8f0}.pwa-banner__button[hidden],.pwa-banner__steps[hidden]{display:none!important}
    .pwa-network{position:fixed;left:max(12px,env(safe-area-inset-left));right:max(12px,env(safe-area-inset-right));top:max(12px,env(safe-area-inset-top));z-index:9997;margin:auto;max-width:520px;border-radius:16px;background:#7f1d1d;color:#fff;padding:12px 14px;font-family:Segoe UI,Arial,sans-serif;font-size:12px;font-weight:800;box-shadow:0 18px 40px rgba(127,29,29,.28)}
    .pwa-network[hidden]{display:none!important}
    @media (min-width:640px){.pwa-banner{left:auto;right:max(20px,env(safe-area-inset-right));bottom:max(20px,env(safe-area-inset-bottom));margin:0}.pwa-network{left:auto;right:max(20px,env(safe-area-inset-right));top:max(20px,env(safe-area-inset-top));margin:0}}
    @media (prefers-reduced-motion:no-preference){.pwa-banner,.pwa-network{animation:pwa-slide-up .22s ease both}@keyframes pwa-slide-up{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}}
</style>

<div data-pwa-install class="pwa-banner" hidden role="dialog" aria-live="polite" aria-label="Instalar GLP Control">
    <p class="pwa-banner__title">Instalar GLP Control</p>
    <p class="pwa-banner__text" data-pwa-install-copy>Añada la app a su pantalla de inicio para abrirla más rápido desde el teléfono.</p>
    <p class="pwa-banner__steps" data-pwa-ios-steps hidden>En iPhone o iPad: toque Compartir en Safari y elija Agregar a pantalla de inicio.</p>
    <p class="pwa-banner__steps" data-pwa-manual-steps hidden></p>
    <div class="pwa-banner__actions">
        <button type="button" class="pwa-banner__button pwa-banner__button--primary" data-pwa-install-btn>Instalar</button>
        <button type="button" class="pwa-banner__button pwa-banner__button--ghost" data-pwa-install-dismiss>Ahora no</button>
    </div>
</div>

<div data-pwa-update class="pwa-banner" hidden role="dialog" aria-live="polite" aria-label="Actualizacion de GLP Control">
    <p class="pwa-banner__title">Actualizacion disponible</p>
    <p class="pwa-banner__text">Hay una version nueva de GLP Control. Termine cualquier formulario abierto y actualice cuando este listo.</p>
    <div class="pwa-banner__actions">
        <button type="button" class="pwa-banner__button pwa-banner__button--primary" data-pwa-update-btn>Actualizar</button>
        <button type="button" class="pwa-banner__button pwa-banner__button--ghost" data-pwa-update-dismiss>Despues</button>
    </div>
</div>

<div data-pwa-network class="pwa-network" hidden>Sin conexion. Las operaciones de ventas, caja e inventario requieren internet para proteger los datos.</div>
