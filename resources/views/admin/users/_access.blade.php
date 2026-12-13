{{--
    Role, status, areas and permission overrides for one account.
    Expects: $user, $roles, $areas, $assigned, $overrides, $modules, $roleDefaults, $self.
--}}
@php
    $oldRole = old('role', $user->role ?? '');
    $oldAreas = collect(old('areas', $assigned))->map(fn ($id) => (int) $id)->all();
    $oldOverrides = old('overrides');
    $overrideValue = function (string $scope, string $perm) use ($oldOverrides, $overrides) {
        return $oldOverrides !== null ? ($oldOverrides[$scope][$perm] ?? 'default') : ($overrides["{$scope}:{$perm}"] ?? 'default');
    };
    $actionLabels = \App\Support\Access\Catalogue::ACTIONS;
@endphp

@if($self)
<div class="bg-blue-50 border border-blue-200 rounded-xl p-4 text-sm text-blue-800">
    This is your own account. Your role, areas, permissions and status can only be changed by another Super Administrator.
</div>
@else
<div class="bg-white rounded-xl border border-gray-200 p-6 space-y-4"
     x-data="{ role: @js($oldRole), allAreas: {{ old('all_areas', $user->all_areas) ? 'true' : 'false' }} }">
    <h2 class="font-display font-bold text-gray-900">Access</h2>

    <div>
        <label class="form-label" for="role">Role <span class="text-red-500">*</span></label>
        <select id="role" name="role" class="form-input" required x-model="role">
            <option value="">Select a role</option>
            @foreach($roles as $r)
                @if($r->key !== \App\Models\User::ROLE_SUPER_ADMIN || auth()->user()->isSuperAdmin())
                <option value="{{ $r->key }}" @selected($oldRole === $r->key)>{{ $r->name }}</option>
                @endif
            @endforeach
        </select>
        <p class="text-xs text-gray-500 mt-1">
            @foreach($roles as $r)
            <span x-show="role === @js($r->key)">{{ $r->description }}</span>
            @endforeach
            See the <a href="{{ route('admin.access-matrix') }}" class="text-forest-600 hover:underline">access matrix</a> for every role's permissions.
        </p>
    </div>

    <label class="flex items-start gap-3">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" class="mt-1 w-4 h-4 text-forest-600 rounded"
               @checked(old('is_active', $user->is_active ?? true))>
        <span>
            <span class="text-sm font-medium text-gray-900">Account active</span>
            <span class="block text-xs text-gray-500">Unticking this signs the person out at once and stops them signing in. Their records and history are kept.</span>
        </span>
    </label>

    <div x-show="role !== 'user' && role !== 'super_admin'" x-cloak>
        <div class="form-label">Conservation areas</div>
        <label class="flex items-start gap-3 mb-3">
            <input type="hidden" name="all_areas" value="0">
            <input type="checkbox" name="all_areas" value="1" x-model="allAreas" class="mt-1 w-4 h-4 text-forest-600 rounded">
            <span>
                <span class="text-sm font-medium text-gray-900">All areas</span>
                <span class="block text-xs text-gray-500">Includes areas added later. Leave unticked to choose specific areas.</span>
            </span>
        </label>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2" x-show="!allAreas">
            @foreach($areas as $area)
            <label class="flex items-center gap-2 text-sm text-gray-800">
                <input type="checkbox" name="areas[]" value="{{ $area->id }}" class="w-4 h-4 text-forest-600 rounded"
                       @checked(in_array($area->id, $oldAreas, true))>
                {{ $area->short_name }} <span class="text-xs text-gray-400">{{ $area->code }}</span>
            </label>
            @endforeach
        </div>
        <p class="text-xs text-gray-500 mt-2" x-show="!allAreas">Someone with no areas ticked can sign in to the admin panel but sees no area data.</p>
    </div>

    <details class="border-t border-gray-100 pt-4" x-show="role !== 'user' && role !== 'super_admin'" x-cloak
             @if($overrides || $oldOverrides) open @endif>
        <summary class="text-sm font-medium text-forest-700 cursor-pointer">Permission overrides (optional)</summary>
        <p class="text-xs text-gray-500 mt-2 mb-3">
            By default this person gets their role's permissions in their areas. Use <strong>Allow</strong> or <strong>Deny</strong>
            to change one permission for this person only, in all of their areas. A Super Administrator always has every permission.
        </p>
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead>
                    <tr class="text-left text-gray-500">
                        <th class="py-2 pr-3 font-semibold">Module</th>
                        <th class="py-2 pr-3 font-semibold">Permission</th>
                        <th class="py-2 pr-3 font-semibold">Role default</th>
                        <th class="py-2 font-semibold">For this person</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($modules as $module => $info)
                        @foreach($info[2] as $action)
                        @php $perm = "{$module}.{$action}"; @endphp
                        <tr>
                            <td class="py-1.5 pr-3 text-gray-900">@if($loop->first){{ $info[0] }}@endif</td>
                            <td class="py-1.5 pr-3 text-gray-700">{{ $actionLabels[$action] ?? $action }}</td>
                            <td class="py-1.5 pr-3">
                                @foreach($roleDefaults as $roleKey => $perms)
                                <span x-show="role === @js($roleKey)" class="{{ in_array('*', $perms) || in_array($perm, $perms) ? 'text-forest-700' : 'text-gray-400' }}">
                                    {{ in_array('*', $perms) || in_array($perm, $perms) ? 'Yes' : 'No' }}
                                </span>
                                @endforeach
                            </td>
                            <td class="py-1.5">
                                <select name="overrides[*][{{ $perm }}]" class="form-input py-1 text-xs w-28" aria-label="{{ $info[0] }}: {{ $actionLabels[$action] ?? $action }}">
                                    @foreach(['default' => 'Role default', 'allow' => 'Allow', 'deny' => 'Deny'] as $v => $label)
                                    <option value="{{ $v }}" @selected($overrideValue('*', $perm) === $v)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </td>
                        </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
        @php
            // Per-area overrides (set through the data layer) are kept, shown read-only here.
            $areaOverrides = collect($overrides)->filter(fn ($v, $k) => ! str_starts_with($k, '*:'));
        @endphp
        @foreach($areaOverrides as $key => $value)
            @php [$scope, $perm] = explode(':', $key, 2); @endphp
            <input type="hidden" name="overrides[{{ $scope }}][{{ $perm }}]" value="{{ $value }}">
        @endforeach
        @if($areaOverrides->isNotEmpty())
        <p class="text-xs text-gray-500 mt-2">{{ $areaOverrides->count() }} area-specific override(s) also apply and are kept.</p>
        @endif
    </details>
</div>
@endif
