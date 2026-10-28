@php($selectedIds = collect($selectedIds ?? [])->map(fn ($id) => (int) $id))
<div id="{{ $scope }}" class="space-y-6">
    @foreach($modules->groupBy('group_name') as $group => $groupModules)
        @php($groupId = $scope.'-'.\Illuminate\Support\Str::slug((string) $group))
        <section>
            <div class="mb-3 flex items-center justify-between gap-3">
                <h4 class="text-xs font-black uppercase tracking-wider text-slate-500">{{ $group }}</h4>
                <div class="flex gap-2">
                    <button type="button" data-check-scope="{{ $groupId }}" data-check-value="1" class="rounded-lg border border-blue-200 bg-white px-2.5 py-1 text-[11px] font-bold text-blue-700">Seleccionar grupo</button>
                    <button type="button" data-check-scope="{{ $groupId }}" data-check-value="0" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-600">Limpiar grupo</button>
                </div>
            </div>
            <div id="{{ $groupId }}" class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach($groupModules as $module)
                    <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
                        <div class="mb-3 flex items-start justify-between gap-2 border-b border-slate-100 pb-2">
                            <div>
                                <h5 class="text-xs font-black uppercase tracking-wider text-slate-800">{{ $module->name }}</h5>
                                <p class="mt-1 text-[11px] font-medium normal-case tracking-normal text-slate-500">{{ config('access.modules.'.$module->key.'.description') }}</p>
                            </div>
                            <button type="button" data-check-scope="{{ $scope }}-module-{{ $module->id }}" data-check-value="1" class="shrink-0 rounded-lg border border-slate-200 px-2 py-1 text-[11px] font-bold text-slate-600">Todos</button>
                        </div>
                        <div id="{{ $scope }}-module-{{ $module->id }}" class="space-y-1">
                            @foreach($module->permissions as $permission)
                                <label class="flex cursor-pointer items-start gap-3 rounded-lg p-1.5 text-xs font-semibold hover:bg-slate-50">
                                    <input type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked($selectedIds->contains((int) $permission->id)) class="mt-0.5 rounded border-slate-300 text-blue-600">
                                    <span>
                                        <span class="block text-slate-700">{{ $permission->name }}</span>
                                        <span class="block font-mono text-[9px] font-normal text-slate-400">{{ $permission->key }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endforeach
</div>
