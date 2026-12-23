/**
 * Módulo de Exportación de Facturas Vendidas:
 * - Selección masiva por rango/filtros o selección manual por casillas
 * - Preparación progresiva por lotes para ZIP (evita timeouts HTTP en hosting compartido)
 * - Descarga directa asíncrona con enlace firmado temporal para ZIP, PDF consolidado y Excel (.xlsx)
 */
export function initInvoiceExports() {
    const page = document.querySelector('[data-invoice-export-page]');
    if (!page || page.dataset.invoiceExportsBound === '1') return;
    page.dataset.invoiceExportsBound = '1';

    const form = page.querySelector('form[data-invoice-export-form]');
    if (!form) return;

    const container = form.closest('[data-invoice-export-container]') || page;
    const checkAll = page.querySelector('[data-export-check-all]');
    const rowChecks = Array.from(page.querySelectorAll('[data-export-row-check]'));
    const idsInput = form.querySelector('[data-export-ids-input]');
    const coverToggle = form.querySelector('[data-export-cover-toggle]');
    const recipientInput = form.querySelector('[data-export-recipient-email]');
    const saveRecipientsToggle = form.querySelector('[data-export-save-recipients]');
    const emailPackageSelect = form.querySelector('[data-export-email-package]');
    const emailNoteInput = form.querySelector('[data-export-email-note]');
    const scopeLabel = page.querySelector('[data-export-scope-label]');
    const selectionBadge = page.querySelector('[data-export-selection-badge]');
    const clearBtn = page.querySelector('[data-export-clear-selection]');
    const actionButtons = Array.from(form.querySelectorAll('button[data-export-action]'));

    const progressWrap = container.querySelector('[data-export-progress]');
    const msgEl = container.querySelector('[data-export-msg]');
    const pctEl = container.querySelector('[data-export-pct]');
    const barEl = container.querySelector('[data-export-bar]');
    const linkEl = container.querySelector('[data-export-link]');
    const filesListEl = container.querySelector('[data-export-files-list]');
    const testEmailBtn = form.querySelector('[data-export-email-test]');

    const totalFiltered = parseInt(form.dataset.totalFiltered || '0', 10);
    const maxPdf = parseInt(form.dataset.maxPdf || '200', 10);
    const periodText = scopeLabel?.dataset.periodText || '';
    const tokenInput = form.querySelector('input[name="_token"]');

    let activeAction = 'zip';

    const getCsrf = () => tokenInput?.value || document.querySelector('meta[name="csrf-token"]')?.content || '';

    const getSelectedIds = () => rowChecks
        .filter((cb) => cb.checked)
        .map((cb) => parseInt(cb.value, 10))
        .filter((id) => Number.isInteger(id) && id > 0);

    const syncSelectionUi = () => {
        const selected = getSelectedIds();
        if (idsInput) {
            idsInput.value = selected.join(',');
        }

        if (checkAll && rowChecks.length > 0) {
            checkAll.checked = selected.length === rowChecks.length;
            checkAll.indeterminate = selected.length > 0 && selected.length < rowChecks.length;
        }

        if (selected.length > 0) {
            if (scopeLabel) {
                scopeLabel.innerHTML = `Se exportarán <b>${selected.length} factura(s) seleccionada(s) manualmente</b> de la tabla.`;
            }
            if (selectionBadge) {
                selectionBadge.textContent = `Modo: ${selected.length} seleccionada(s) manualmente`;
                selectionBadge.className = 'w-fit rounded-full bg-emerald-100 px-3 py-1 text-xs font-black text-emerald-800';
            }
            clearBtn?.classList.remove('hidden');
        } else {
            if (scopeLabel) {
                scopeLabel.innerHTML = totalFiltered > 0
                    ? `Se exportarán <b>todas las ${totalFiltered.toLocaleString('es-DO')} factura(s)</b> del período <b>${escapeHtml(periodText)}</b>. También puede marcar filas específicas abajo para descargar solo las seleccionadas.`
                    : `No hay facturas en el rango <b>${escapeHtml(periodText)}</b>. Ajuste las fechas o filtros para habilitar las descargas.`;
            }
            if (selectionBadge) {
                selectionBadge.textContent = `Modo: Todas las del filtro (${totalFiltered.toLocaleString('es-DO')})`;
                selectionBadge.className = 'w-fit rounded-full bg-blue-100 px-3 py-1 text-xs font-black text-blue-800';
            }
            clearBtn?.classList.add('hidden');
        }
    };

    const escapeHtml = (value) => String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');

    checkAll?.addEventListener('change', () => {
        rowChecks.forEach((cb) => {
            cb.checked = checkAll.checked;
        });
        syncSelectionUi();
    });

    rowChecks.forEach((cb) => cb.addEventListener('change', syncSelectionUi));

    clearBtn?.addEventListener('click', () => {
        rowChecks.forEach((cb) => {
            cb.checked = false;
        });
        syncSelectionUi();
    });

    actionButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            activeAction = btn.dataset.exportAction || 'zip';
        });
    });

    const setProgress = (tone, text, pctValue) => {
        if (progressWrap) {
            progressWrap.classList.remove(
                'hidden',
                'border-blue-200',
                'border-emerald-300',
                'border-red-300',
                'bg-red-50',
                'bg-emerald-50',
                'bg-white'
            );
            if (tone === 'error') {
                progressWrap.classList.add('border-red-300', 'bg-red-50');
            } else if (tone === 'ok') {
                progressWrap.classList.add('border-emerald-300', 'bg-emerald-50');
            } else {
                progressWrap.classList.add('border-blue-200', 'bg-white');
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

    const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

    const postJson = async (url, payload, maxRetries = 0) => {
        let lastErr = null;
        for (let attempt = 0; attempt <= maxRetries; attempt++) {
            try {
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
                    const err = new Error(firstErr || parsed?.message || `Error HTTP ${resp.status} del servidor.`);
                    err.status = resp.status;
                    if (attempt < maxRetries && [502, 503, 504].includes(resp.status)) {
                        lastErr = err;
                        await sleep(750 * (attempt + 1));
                        continue;
                    }
                    throw err;
                }
                if (!parsed) {
                    const err = new Error('Respuesta inesperada del servidor (sesión expirada o límite de tiempo). Recargue la página e intente de nuevo.');
                    err.status = 502;
                    if (attempt < maxRetries) {
                        lastErr = err;
                        await sleep(750 * (attempt + 1));
                        continue;
                    }
                    throw err;
                }

                return parsed;
            } catch (err) {
                lastErr = err;
                const retryable = !err?.status || [502, 503, 504].includes(err.status);
                if (attempt < maxRetries && retryable) {
                    await sleep(750 * (attempt + 1));
                    continue;
                }
                throw err;
            }
        }
        throw lastErr || new Error('No se pudo completar la solicitud al servidor.');
    };

    const triggerDownload = (url, fileName) => {
        if (linkEl) {
            linkEl.href = url;
            linkEl.download = fileName || 'exportacion';
            linkEl.textContent = `Descargar ${fileName || 'archivo'} manualmente`;
            linkEl.classList.remove('hidden');
        }
        const a = document.createElement('a');
        a.href = url;
        a.download = fileName || 'exportacion';
        a.style.display = 'none';
        document.body.appendChild(a);
        a.click();
        a.remove();
    };

    const buildBasePayload = () => {
        const readVal = (name) => form.querySelector(`input[name="${name}"]`)?.value || null;
        const selected = getSelectedIds();

        return {
            date_from: readVal('date_from'),
            date_to: readVal('date_to'),
            scope: readVal('scope') || null,
            ecf_env: readVal('ecf_env') || null,
            document_type: readVal('document_type'),
            status: readVal('status'),
            payment_method: readVal('payment_method'),
            station_id: readVal('station_id') ? parseInt(readVal('station_id'), 10) : null,
            search: readVal('search'),
            invoice_ids: selected,
            include_summary_cover: coverToggle ? coverToggle.checked : true,
            recipient_email: recipientInput?.value?.trim() || null,
            save_recipients: saveRecipientsToggle ? saveRecipientsToggle.checked : true,
            email_package: emailPackageSelect?.value || 'zip_excel',
            email_note: emailNoteInput?.value?.trim() || null,
        };
    };

    const runPrepareLoop = async (payload, labelPrefix, maxPct = 78) => {
        let afterId = 0;
        let renderLimit = 40;
        let maxSeconds = 5.5;
        let totalRendered = 0;
        const loopStartedAt = Date.now();

        while (true) {
            let chunk = null;
            for (let attempt = 0; attempt <= 2; attempt++) {
                try {
                    chunk = await postJson(form.dataset.prepareUrl, {
                        ...payload,
                        after_id: afterId,
                        render_limit: attempt === 0 ? renderLimit : Math.max(8, Math.floor(renderLimit / (attempt + 1))),
                        max_seconds: attempt === 0 ? maxSeconds : Math.max(2.5, maxSeconds - (attempt * 1.5)),
                    });
                    break;
                } catch (err) {
                    const retryable = !err?.status || [502, 503, 504].includes(err.status);
                    if (attempt < 2 && retryable) {
                        setProgress('info', `${labelPrefix}: ajustando tamaño de lote y reintentando (${attempt + 1}/2)...`);
                        await sleep(900 * (attempt + 1));
                        continue;
                    }
                    throw err;
                }
            }

            afterId = chunk.last_id || afterId;
            totalRendered += Number(chunk.rendered_now || 0);
            const total = Number(chunk.total || 0);
            const completed = Number(chunk.completed || 0);
            const remaining = Number(chunk.remaining || 0);
            const pct = total > 0 ? Math.min(maxPct, Math.max(5, Math.round((completed / total) * maxPct))) : maxPct;

            let etaHint = '';
            if (remaining > 0 && totalRendered > 0) {
                const elapsedSec = Math.max(1, (Date.now() - loopStartedAt) / 1000);
                const rate = completed / elapsedSec;
                if (rate > 0.2) {
                    const etaSec = Math.max(1, Math.round(remaining / rate));
                    etaHint = etaSec >= 60
                        ? ` · ~${Math.ceil(etaSec / 60)} min restantes`
                        : ` · ~${etaSec} s restantes`;
                }
            } else if ((chunk.cache_hits || 0) > 0 && (chunk.rendered_now || 0) === 0) {
                etaHint = ' · desde caché rápido';
            }

            setProgress(
                'info',
                `${labelPrefix} (${chunk.period_label || periodText}): ${completed.toLocaleString('es-DO')} / ${total.toLocaleString('es-DO')}${etaHint}...`,
                pct
            );
            if (chunk.done || remaining <= 0) break;
        }
    };

    const formatSize = (bytes) => {
        const n = Number(bytes || 0);
        if (n >= 1048576) return `${(n / 1048576).toFixed(2)} MB`;
        return `${(Math.max(1, n) / 1024).toFixed(1)} KB`;
    };

    const renderEmailFiles = (files) => {
        if (!filesListEl) return;
        if (!Array.isArray(files) || files.length === 0) {
            filesListEl.innerHTML = '';
            filesListEl.classList.add('hidden');
            return;
        }
        filesListEl.innerHTML = files.map((file) => {
            const badge = file.attached
                ? '<span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-black text-emerald-800">Adjunto directo</span>'
                : '<span class="rounded-full bg-blue-100 px-2 py-0.5 text-[10px] font-black text-blue-800">Enlace seguro 7 días</span>';
            return `<div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-bold text-slate-800">${escapeHtml(file.label)}</span>
                    ${badge}
                    <span class="text-slate-500">(${formatSize(file.size_bytes)})</span>
                </div>
                <a href="${escapeHtml(file.signed_url)}" download="${escapeHtml(file.file_name)}" class="font-bold text-blue-700 underline">Descargar copia</a>
            </div>`;
        }).join('');
        filesListEl.classList.remove('hidden');
    };

    testEmailBtn?.addEventListener('click', async () => {
        const url = form.dataset.emailTestUrl;
        if (!url) return;
        testEmailBtn.disabled = true;
        linkEl?.classList.add('hidden');
        renderEmailFiles([]);
        setProgress('info', 'Enviando correo de prueba SMTP...', 45);
        try {
            const res = await postJson(url, {
                recipient_email: recipientInput?.value?.trim() || null,
            });
            setProgress('ok', `✓ ${res.message || 'Correo de prueba enviado.'}`, 100);
        } catch (err) {
            setProgress('error', err.message || 'No se pudo enviar el correo de prueba.', 0);
        } finally {
            testEmailBtn.disabled = false;
        }
    });

    let isSubmitting = false;

    form.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (isSubmitting) return;

        const format = ev.submitter?.dataset?.exportAction || activeAction || 'zip';
        const payload = buildBasePayload();
        const targetCount = payload.invoice_ids.length > 0 ? payload.invoice_ids.length : totalFiltered;

        if (targetCount === 0) {
            setProgress('error', 'No hay facturas disponibles para exportar con los filtros actuales.', 0);
            return;
        }

        const needsConsolidatedPdf = format === 'pdf'
            || (format === 'email' && ['pdf_excel', 'all'].includes(payload.email_package));

        if (needsConsolidatedPdf && targetCount > maxPdf) {
            setProgress(
                'error',
                `El PDF consolidado admite hasta ${maxPdf} facturas por archivo (hay ${targetCount}). Reduzca el rango, marque hasta ${maxPdf} filas o elija el paquete ZIP + Excel.`,
                0
            );
            return;
        }

        if (format === 'email' && payload.recipient_email) {
            const emails = payload.recipient_email.split(/[\s,;]+/).filter(Boolean);
            const invalid = emails.filter((e) => !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(e));
            if (invalid.length > 0) {
                setProgress('error', `Correo(s) inválido(s): ${invalid.join(', ')}`, 0);
                return;
            }
            if (emails.length > 5) {
                setProgress('error', 'Puede enviar el paquete hasta a un máximo de 5 correos por operación.', 0);
                return;
            }
        }

        isSubmitting = true;
        form.setAttribute('aria-busy', 'true');
        actionButtons.forEach((btn) => { btn.disabled = true; });
        if (testEmailBtn) testEmailBtn.disabled = true;
        linkEl?.classList.add('hidden');
        renderEmailFiles([]);

        const builtArtifacts = [];
        try {
            if (format === 'zip') {
                setProgress('info', 'Verificando caché y preparando comprobantes PDF...', 3);
                await runPrepareLoop(payload, 'Preparando PDFs', 78);
                setProgress('info', 'Generando libro Excel (.xlsx) para incluir en el ZIP...', 85);
                const excelDone = await postJson(form.dataset.excelUrl, payload, 1);
                setProgress('info', 'Empaquetando archivo comprimido (.zip) de alta velocidad...', 93);
                const done = await postJson(form.dataset.zipUrl, {
                    ...payload,
                    existing_excel_file: excelDone.file_name || null,
                }, 1);
                setProgress('ok', `✓ ${done.message || 'ZIP listo. Iniciando descarga...'}`, 100);
                if (done.download_url) triggerDownload(done.download_url, done.file_name);
            } else if (format === 'pdf') {
                setProgress('info', `Compilando PDF consolidado con ${targetCount.toLocaleString('es-DO')} factura(s)...`, 35);
                const done = await postJson(form.dataset.pdfUrl, payload, 1);
                setProgress('ok', `✓ ${done.message || 'PDF consolidado listo. Iniciando descarga...'}`, 100);
                if (done.download_url) triggerDownload(done.download_url, done.file_name);
            } else if (format === 'excel') {
                setProgress('info', `Generando libro Excel (.xlsx) con ${targetCount.toLocaleString('es-DO')} factura(s)...`, 40);
                const done = await postJson(form.dataset.excelUrl, payload, 1);
                setProgress('ok', `✓ ${done.message || 'Libro Excel listo. Iniciando descarga...'}`, 100);
                if (done.download_url) triggerDownload(done.download_url, done.file_name);
            } else if (format === 'email') {
                const includesZip = ['zip_excel', 'all'].includes(payload.email_package);
                const includesPdf = ['pdf_excel', 'all'].includes(payload.email_package);

                if (includesZip) {
                    setProgress('info', 'Verificando caché y preparando comprobantes para el correo...', 4);
                    await runPrepareLoop(payload, 'Preparando PDFs', 72);
                }

                // Paso separado 1: Libro Excel (.xlsx)
                setProgress('info', 'Generando libro Excel (.xlsx)...', includesZip ? 78 : 35);
                const excelDone = await postJson(form.dataset.excelUrl, payload, 1);
                if (excelDone.file_name && excelDone.download_url) {
                    builtArtifacts.push({
                        label: 'Libro Excel (.xlsx)',
                        file_name: excelDone.file_name,
                        size_bytes: excelDone.size_bytes,
                        attached: true,
                        signed_url: excelDone.download_url,
                    });
                }

                // Paso separado 2: PDF Consolidado (si aplica)
                let prebuiltPdfFile = null;
                if (includesPdf) {
                    setProgress('info', 'Generando PDF consolidado...', 84);
                    const pdfDone = await postJson(form.dataset.pdfUrl, payload, 1);
                    prebuiltPdfFile = pdfDone.file_name || null;
                    if (pdfDone.file_name && pdfDone.download_url) {
                        builtArtifacts.push({
                            label: 'PDF Consolidado',
                            file_name: pdfDone.file_name,
                            size_bytes: pdfDone.size_bytes,
                            attached: false,
                            signed_url: pdfDone.download_url,
                        });
                    }
                }

                // Paso separado 3: Archivo ZIP (streaming rápido reutilizando el Excel recién creado)
                let prebuiltZipFile = null;
                if (includesZip) {
                    setProgress('info', 'Empaquetando archivo comprimido (.zip) de alta velocidad...', 90);
                    const zipDone = await postJson(form.dataset.zipUrl, {
                        ...payload,
                        existing_excel_file: excelDone.file_name || null,
                    }, 1);
                    prebuiltZipFile = zipDone.file_name || null;
                    if (zipDone.file_name && zipDone.download_url) {
                        builtArtifacts.push({
                            label: 'Archivo Comprimido (ZIP)',
                            file_name: zipDone.file_name,
                            size_bytes: zipDone.size_bytes,
                            attached: false,
                            signed_url: zipDone.download_url,
                        });
                    }
                }

                // Paso separado 4: Envío SMTP liviano reutilizando los archivos ya compilados
                setProgress('info', 'Enviando correo corporativo por SMTP...', 96);
                const done = await postJson(form.dataset.emailUrl, {
                    ...payload,
                    prebuilt_excel_file: excelDone.file_name || null,
                    prebuilt_zip_file: prebuiltZipFile,
                    prebuilt_pdf_file: prebuiltPdfFile,
                }, 1);
                setProgress('ok', `✓ ${done.message || 'Correo enviado correctamente.'}`, 100);
                renderEmailFiles(done.files || []);
            }
        } catch (err) {
            setProgress('error', err.message || 'No se pudo completar la exportación.', 0);
            if (builtArtifacts.length > 0) {
                renderEmailFiles(builtArtifacts);
            }
        } finally {
            isSubmitting = false;
            form.setAttribute('aria-busy', 'false');
            actionButtons.forEach((btn) => {
                btn.disabled = totalFiltered === 0;
            });
            if (testEmailBtn) testEmailBtn.disabled = false;
        }
    });

    syncSelectionUi();
}
