/**
 * Progressive batch PDF preparation + ZIP download / email workflow for accounting fiscal backups.
 * Keeps Hostinger shared-hosting requests well below HTTP execution timeouts by rendering uncached PDFs in short batches.
 */
export function initFiscalBackupForms() {
    document.querySelectorAll('form[data-fiscal-backup-form]').forEach((backupForm) => {
        if (backupForm.dataset.backupBound === '1') return;
        backupForm.dataset.backupBound = '1';

        const container = backupForm.closest('[data-fiscal-backup-container]') || backupForm.parentElement;
        const modeSelect = backupForm.querySelector('select[name="period_mode"]');
        const monthInput = backupForm.querySelector('input[name="month"]');
        const fromInput = backupForm.querySelector('input[name="date_from"]');
        const toInput = backupForm.querySelector('input[name="date_to"]');
        const emailInput = backupForm.querySelector('input[name="recipient_email"]');
        const tokenInput = backupForm.querySelector('input[name="_token"]');

        const wrap = container?.querySelector('[data-backup-progress]');
        const msgEl = container?.querySelector('[data-backup-msg]');
        const pctEl = container?.querySelector('[data-backup-pct]');
        const barEl = container?.querySelector('[data-backup-bar]');
        const linkEl = container?.querySelector('[data-backup-link]');
        const buttons = Array.from(backupForm.querySelectorAll('button[data-backup-action]'));

        let activeAction = 'download';

        const getCsrf = () => tokenInput?.value || document.querySelector('meta[name="csrf-token"]')?.content || '';

        const syncModeFromDates = () => {
            if (modeSelect && ((fromInput && fromInput.value) || (toInput && toInput.value))) {
                modeSelect.value = 'range';
            }
        };

        fromInput?.addEventListener('change', syncModeFromDates);
        toInput?.addEventListener('change', syncModeFromDates);
        monthInput?.addEventListener('change', () => {
            if (modeSelect) modeSelect.value = 'month';
            if (fromInput) fromInput.value = '';
            if (toInput) toInput.value = '';
        });
        modeSelect?.addEventListener('change', () => {
            if (modeSelect.value === 'month') {
                if (fromInput) fromInput.value = '';
                if (toInput) toInput.value = '';
            }
        });

        buttons.forEach((btn) => {
            btn.addEventListener('click', () => {
                activeAction = btn.dataset.backupAction || 'download';
            });
        });

        const setBoxState = (tone, text, pctValue) => {
            if (wrap) {
                wrap.classList.remove(
                    'hidden',
                    'border-blue-200',
                    'border-emerald-300',
                    'border-red-300',
                    'bg-red-50',
                    'bg-emerald-50',
                    'bg-white'
                );
                if (tone === 'error') {
                    wrap.classList.add('border-red-300', 'bg-red-50');
                } else if (tone === 'ok') {
                    wrap.classList.add('border-emerald-300', 'bg-emerald-50');
                } else {
                    wrap.classList.add('border-blue-200', 'bg-white');
                }
            }
            if (msgEl) {
                msgEl.textContent = text;
                msgEl.className = 'font-bold ' + (
                    tone === 'error'
                        ? 'text-red-700'
                        : (tone === 'ok' ? 'text-emerald-800' : 'text-slate-700')
                );
            }
            if (pctEl && typeof pctValue === 'number') pctEl.textContent = `${pctValue}%`;
            if (barEl && typeof pctValue === 'number') barEl.style.width = `${pctValue}%`;
        };

        const postBackupJson = async (url, payload) => {
            const resp = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getCsrf(),
                    'Accept': 'application/json',
                },
                body: JSON.stringify(payload),
            });

            const raw = await resp.text();
            let parsed = null;
            try {
                parsed = raw ? JSON.parse(raw) : null;
            } catch (_) {
                parsed = null;
            }

            if (!resp.ok || (parsed && parsed.ok === false)) {
                const firstErr = parsed?.errors ? Object.values(parsed.errors).flat()[0] : null;
                throw new Error(firstErr || parsed?.message || `Error HTTP ${resp.status} del servidor.`);
            }
            if (!parsed) {
                throw new Error('Respuesta inesperada del servidor (sesión expirada o límite de tiempo). Recargue la página e intente de nuevo.');
            }
            return parsed;
        };

        backupForm.addEventListener('submit', async (ev) => {
            ev.preventDefault();

            const submitAction = ev.submitter?.dataset?.backupAction || activeAction || 'download';
            const dateFrom = fromInput?.value || '';
            const dateTo = toInput?.value || '';

            if (dateFrom && dateTo && dateTo < dateFrom) {
                setBoxState('error', 'La fecha "Hasta" debe ser igual o posterior a la fecha "Desde".', 0);
                return;
            }

            const basePayload = {
                period_mode: (dateFrom || dateTo) ? 'range' : (modeSelect?.value || 'month'),
                month: monthInput?.value || '',
                date_from: dateFrom || null,
                date_to: dateTo || null,
                recipient_email: emailInput?.value?.trim() || null,
            };

            const origLabels = new Map(buttons.map((b) => [b, b.textContent]));
            buttons.forEach((b) => { b.disabled = true; });
            if (linkEl) linkEl.classList.add('hidden');
            setBoxState('info', 'Calculando comprobantes del período...', 2);

            try {
                let afterId = 0;
                while (true) {
                    const chunk = await postBackupJson(backupForm.dataset.prepareUrl, {
                        ...basePayload,
                        after_id: afterId,
                        render_limit: 15,
                    });
                    afterId = chunk.last_id || afterId;
                    const total = chunk.total || 0;
                    const completed = chunk.completed || 0;
                    const pct = total > 0 ? Math.min(95, Math.max(5, Math.round((completed / total) * 95))) : 95;
                    setBoxState(
                        'info',
                        total > 0
                            ? `Preparando PDFs (${chunk.from_label} al ${chunk.to_label}): ${completed} / ${total}...`
                            : `Sin comprobantes emitidos (${chunk.from_label} al ${chunk.to_label}). Empaquetando resumen...`,
                        pct
                    );
                    if (chunk.done || (chunk.remaining || 0) <= 0) break;
                }

                if (submitAction === 'email') {
                    setBoxState('info', 'Generando ZIP y enviando respaldo por correo...', 98);
                    const sent = await postBackupJson(backupForm.dataset.emailUrl, basePayload);
                    setBoxState('ok', `✓ ${sent.message || 'Respaldo enviado correctamente.'}`, 100);
                } else {
                    setBoxState('info', 'Empaquetando ZIP contable final...', 98);
                    const done = await postBackupJson(backupForm.dataset.downloadUrl, basePayload);
                    setBoxState('ok', `✓ ${done.message || 'ZIP listo. Iniciando descarga...'}`, 100);
                    if (done.download_url) {
                        if (linkEl) {
                            linkEl.href = done.download_url;
                            linkEl.download = done.file_name || 'respaldo-fiscal.zip';
                            linkEl.classList.remove('hidden');
                        }
                        const a = document.createElement('a');
                        a.href = done.download_url;
                        a.download = done.file_name || 'respaldo-fiscal.zip';
                        a.style.display = 'none';
                        document.body.appendChild(a);
                        a.click();
                        a.remove();
                    }
                }
            } catch (err) {
                setBoxState('error', err.message || 'No se pudo procesar el respaldo fiscal.', 0);
            } finally {
                buttons.forEach((b) => {
                    b.disabled = false;
                    b.textContent = origLabels.get(b) || b.textContent;
                });
            }
        });
    });
}
