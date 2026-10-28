@php
    $pickerId = $pickerId ?? 'plan-modules';
    $selectedModuleIds = array_map('intval', $selectedModuleIds ?? []);
    $selectedPermissionIds = array_map('intval', $selectedPermissionIds ?? []);
@endphp
<input type="hidden" name="configure_modules" value="1">
<section id="{{ $pickerId }}" data-plan-modules class="rounded-2xl border border-slate-200 bg-slate-50 p-4 sm:col-span-2 lg:col-span-4">
    <div class="flex flex-col gap-3 border-b border-slate-200 pb-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-slate-600">Módulos que ve el cliente</p>
            <p class="mt-1 max-w-3xl text-xs leading-5 text-slate-500">Marque los módulos del menú. Los obligatorios no se pueden apagar. Si no marca permisos dentro de un módulo, el plan autoriza todos y el rol del usuario sigue aplicando. Cotizaciones exige Clientes; Cuentas por cobrar exige Clientes; Compras exige Proveedores.</p>
        </div>
        <div class="flex shrink-0 flex-wrap gap-2">
            <button type="button" data-check-scope="{{ $pickerId }}" data-check-selector="input[name='module_ids[]']" data-check-value="1" class="rounded-xl border border-blue-200 bg-white px-3 py-2 text-xs font-bold text-blue-700 hover:bg-blue-50">Seleccionar todos</button>
            <button type="button" data-check-scope="{{ $pickerId }}" data-check-selector="input[type='checkbox']:not(:disabled)" data-check-value="0" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100">Limpiar selección</button>
        </div>
    </div>

    <div class="mt-4 space-y-5">
        @foreach($moduleGroups as $group => $modules)
            <fieldset id="{{ $pickerId }}-{{ \Illuminate\Support\Str::slug($group) }}" class="rounded-2xl border border-slate-200 bg-white p-4">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <legend class="px-0 text-xs font-black uppercase tracking-wider text-slate-500">{{ $group }}</legend>
                    <button type="button" data-check-scope="{{ $pickerId }}-{{ \Illuminate\Support\Str::slug($group) }}" data-check-selector="input[name='module_ids[]']:not(:disabled)" data-check-value="1" class="rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] font-bold text-slate-600 hover:bg-slate-50">Seleccionar grupo</button>
                </div>
                <div class="grid gap-3 lg:grid-cols-2">
                    @foreach($modules as $module)
                        @php
                            $definition = config('access.modules.'.$module->key, []);
                            $checked = $module->is_required || in_array((int) $module->id, $selectedModuleIds, true);
                            $dependencies = collect($definition['dependencies'] ?? [])->map(fn ($key) => config("access.modules.$key.name", $key))->implode(', ');
                        @endphp
                        <article data-module-card class="rounded-xl border {{ $checked ? 'border-emerald-200 bg-emerald-50/40' : 'border-slate-200 bg-white' }} p-3">
                            <label class="flex items-start gap-3">
                                <input type="checkbox" name="module_ids[]" value="{{ $module->id }}" class="mt-1 rounded border-slate-300 text-blue-600" @checked($checked) @disabled($module->is_required)>
                                <span class="min-w-0">
                                    <span class="flex flex-wrap items-center gap-2">
                                        <strong class="text-sm text-slate-900">{{ $module->name }}</strong>
                                        @if($module->is_required)
                                            <em class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold not-italic text-slate-500">Siempre activo</em>
                                        @endif
                                    </span>
                                    <span class="mt-1 block text-xs leading-5 text-slate-500">{{ $definition['description'] ?? 'Módulo del plan comercial.' }}</span>
                                    @if($dependencies !== '')
                                        <span class="mt-1 block text-[11px] font-semibold text-amber-700">Requiere: {{ $dependencies }}</span>
                                    @endif
                                </span>
                            </label>
                            @if($module->permissions->isNotEmpty())
                                <details class="mt-3 border-t border-slate-200/80 pt-2">
                                    <summary class="cursor-pointer text-[11px] font-bold text-slate-500">Limitar permisos de este módulo ({{ $module->permissions->count() }})</summary>
                                    <div class="mt-2 grid gap-1">
                                        @foreach($module->permissions as $permission)
                                            <label class="flex items-center gap-2 text-xs font-medium text-slate-600">
                                                <input type="checkbox" name="permission_ids[]" value="{{ $permission->id }}" class="rounded border-slate-300 text-blue-600" @checked(in_array((int) $permission->id, $selectedPermissionIds, true)) @disabled($module->is_required)>
                                                {{ $permission->name }}
                                            </label>
                                        @endforeach
                                    </div>
                                </details>
                            @endif
                        </article>
                    @endforeach
                </div>
            </fieldset>
        @endforeach
    </div>
</section>
