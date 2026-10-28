<form method="post" action="{{ route('master.licenses.change-plan', $license) }}" data-cycle-from-today data-monthly-days="{{ $license->commercialPlan?->monthlyDays() ?? 30 }}" class="space-y-4 rounded-2xl border border-blue-200 bg-blue-50/40 p-4 text-left">
    @csrf
    <div>
        <h3 class="text-sm font-black text-slate-900">Cambiar tipo de licencia</h3>
        <p class="mt-1 text-xs leading-5 text-slate-600">El cambio no cobra ni reembolsa. Puede conservar la fecha, pasarla a cobro mensual o anual desde hoy, o abrir una prueba gratis. Si el plan nuevo admite menos usuarios o sucursales, marque exactamente quiénes conservan el acceso.</p>
    </div>
    <div class="grid gap-3 md:grid-cols-3">
        <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Plan</span>
            <select name="commercial_plan_id" data-term-plan required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                @foreach($plans as $plan)
                    <option value="{{ $plan->id }}" data-monthly-days="{{ $plan->monthlyDays() }}" @selected((int) old('commercial_plan_id', $license->commercial_plan_id) === (int) $plan->id)>
                        {{ $plan->name }} · {{ $plan->max_users }} usuarios · {{ $plan->max_stations }} sucursales · RD$ {{ number_format((float) $plan->price, 2) }}/mes
                    </option>
                @endforeach
            </select>
        </label>
        <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Vigencia</span>
            <select name="access_mode" data-term-cycle required class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                <option value="keep" @selected(old('access_mode', 'keep') === 'keep')>Conservar la fecha actual</option>
                <option value="monthly" @selected(old('access_mode') === 'monthly')>Cobro mensual desde hoy</option>
                <option value="annual" @selected(old('access_mode') === 'annual')>Cobro anual desde hoy</option>
                <option value="trial" @selected(old('access_mode') === 'trial')>Prueba gratis</option>
            </select>
        </label>
        <label class="block">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Días de prueba</span>
            <select name="trial_days" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">
                @foreach([7 => '7 días', 14 => '14 días', 30 => '30 días', 60 => '60 días', 90 => '90 días'] as $days => $label)
                    <option value="{{ $days }}" @selected((int) old('trial_days', 14) === $days)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </div>
    @php($assignedUsers = $license->assignments->where('status', 'active'))
    @if($assignedUsers->isNotEmpty())
        <fieldset>
            <legend class="text-xs font-bold uppercase tracking-wider text-slate-600">Usuarios que conservan acceso si el cupo baja</legend>
            <div class="mt-2 grid gap-1 sm:grid-cols-2">
                @foreach($assignedUsers as $assignment)
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-700">
                        <input type="checkbox" name="keep_user_ids[]" value="{{ $assignment->user_id }}" class="rounded border-slate-300 text-blue-600">
                        {{ $assignment->user->name ?? 'Usuario' }}
                    </label>
                @endforeach
            </div>
        </fieldset>
    @endif
    @if(($license->company->stations ?? collect())->isNotEmpty())
        <fieldset>
            <legend class="text-xs font-bold uppercase tracking-wider text-slate-600">Sucursales que conservan acceso si el cupo baja</legend>
            <div class="mt-2 grid gap-1 sm:grid-cols-2">
                @foreach($license->company->stations as $station)
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-700">
                        <input type="checkbox" name="keep_station_ids[]" value="{{ $station->id }}" class="rounded border-slate-300 text-blue-600">
                        {{ $station->name }}
                    </label>
                @endforeach
            </div>
        </fieldset>
    @endif
    <label class="block">
        <span class="text-xs font-bold uppercase tracking-wider text-slate-600">Motivo</span>
        <textarea name="reason" required minlength="8" rows="2" placeholder="Ejemplo: prueba gratis de 14 días del plan Profesional" class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-2 text-xs font-semibold text-slate-900">{{ old('reason') }}</textarea>
    </label>
    <button class="rounded-xl bg-blue-600 px-4 py-2 text-xs font-bold text-white hover:bg-blue-700">Aplicar cambio sin cobro</button>
</form>
