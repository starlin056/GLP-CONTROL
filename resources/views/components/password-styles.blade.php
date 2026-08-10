<style nonce="{{ $cspNonce ?? '' }}">
    .password-label { display: grid; gap: 7px; margin: 16px 0; color: #334155; font-size: 13px; font-weight: 650; }
    .password-control { position: relative; display: block; }
    .password-control input { box-sizing: border-box; width: 100%; padding-right: 92px; }
    .password-toggle { position: absolute; top: 50%; right: 8px; width: auto; padding: 7px 9px; transform: translateY(-50%); border: 0; border-radius: 7px; background: #eef2ff; color: #334155; font-size: 11px; font-weight: 750; cursor: pointer; }
    .password-toggle:hover { background: #dbeafe; color: #1d4ed8; }
    .password-toggle:focus-visible { outline: 2px solid #2563eb; outline-offset: 2px; }
    .password-security { margin: 18px 0; padding: 16px; border: 1px solid #dbe3ef; border-radius: 12px; background: #f8fafc; }
    .password-strength-header { display: flex; justify-content: space-between; gap: 12px; font-size: 12px; }
    .password-strength-header span { color: #64748b; font-weight: 750; }
    .password-strength-bars { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; margin: 10px 0 14px; }
    .password-strength-bars span { height: 5px; border-radius: 999px; background: #e2e8f0; transition: background-color .2s; }
    .password-strength-bars .is-weak { background: #ef4444; }
    .password-strength-bars .is-fair { background: #f59e0b; }
    .password-strength-bars .is-strong { background: #3b82f6; }
    .password-strength-bars .is-excellent { background: #10b981; }
    .password-rules { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 16px; margin: 0; padding: 0; list-style: none; color: #64748b; font-size: 12px; }
    .password-rules li::before { content: '○'; display: inline-block; width: 18px; color: #94a3b8; font-weight: 900; }
    .password-rules li.is-valid { color: #047857; }
    .password-rules li.is-valid::before { content: '✓'; color: #10b981; }
    .password-help { margin: 13px 0 0; color: #64748b; font-size: 11px; line-height: 1.5; }
    @media (max-width: 520px) { .password-rules { grid-template-columns: 1fr; } }
</style>
