@extends('layouts.admin')

@section('title', 'Edit Staff Account - AMEGA Admin')
@section('page_title', 'Edit Staff Account')

@section('content')
<div class="max-w-4xl mx-auto space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h2 class="font-heading text-xl font-bold text-dark flex items-center gap-2">
                <span class="w-3 h-3 rounded-full bg-emerald-500"></span>
                <span>Edit Staff Account: {{ $agent->name }}</span>
            </h2>
            <p class="text-xs text-dark/50">Details, login, role and permissions</p>
        </div>
        <a href="{{ route('admin.agents.index') }}" class="px-4 py-2 bg-gray-100 text-dark/70 font-bold text-xs rounded-full hover:bg-gray-200 transition-all flex items-center gap-1.5">
            <i data-lucide="arrow-left" class="w-4 h-4"></i>
            <span>Back to Staff List</span>
        </a>
    </div>

    @if (session('success'))
        <div class="p-4 rounded-2xl bg-emerald-50 text-emerald-800 text-xs font-bold border border-emerald-200">
            {{ session('success') }}
        </div>
    @endif

    @include('admin.partials._form-errors')

    <div class="bg-white rounded-3xl p-6 sm:p-8 border border-gray-200 shadow-card">
        {{-- Typed in capitals, like the client forms (the email is left as typed). --}}
        @include('admin.partials._uppercase-inputs')
        <form method="POST" data-uppercase action="{{ route('admin.agents.update', $agent) }}" class="space-y-6" x-data="{ accessRole: {{ Js::from((string) old('access_role', $currentAccessRole)) }} }">
            @csrf
            @method('PUT')

            <!-- Role: one choice sets the kind of account and what it can do (Users > Roles & Permissions) -->
            @include('admin.agents._role-select', ['current' => $currentAccessRole])

            <!-- Agent Credentials -->
            <div class="space-y-3">
                <span class="text-xs font-bold uppercase tracking-wider text-emerald-700 block">Agent Staff Info *</span>
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                    <div class="sm:col-span-4">
                        <label for="first_name" class="block text-[11px] font-bold text-dark/70 mb-1">First Name *</label>
                        <input id="first_name" type="text" name="first_name" value="{{ old('first_name', $agent->first_name ?: (str_contains(trim((string) $agent->name), ' ') ? \Illuminate\Support\Str::beforeLast(trim($agent->name), ' ') : $agent->name)) }}" required
                               class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-gray-200 text-dark text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500">
                    </div>
                    <div class="sm:col-span-3">
                        <label for="middle_name" class="block text-[11px] font-bold text-dark/70 mb-1">Middle Name</label>
                        <input id="middle_name" type="text" name="middle_name" value="{{ old('middle_name', $agent->middle_name) }}"
                               class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-gray-200 text-dark text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500">
                    </div>
                    <div class="sm:col-span-3">
                        <label for="last_name" class="block text-[11px] font-bold text-dark/70 mb-1">Last Name *</label>
                        <input id="last_name" type="text" name="last_name" value="{{ old('last_name', $agent->last_name ?: (str_contains(trim((string) $agent->name), ' ') ? \Illuminate\Support\Str::afterLast(trim($agent->name), ' ') : '')) }}" required
                               class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-gray-200 text-dark text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="suffix" class="block text-[11px] font-bold text-dark/70 mb-1">Suffix</label>
                        <select id="suffix" name="suffix" class="w-full px-2.5 py-2.5 rounded-xl bg-white border border-gray-200 text-dark text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500">
                            <option value="">None</option>
                            <option value="Jr." {{ old('suffix', $agent->suffix) === 'Jr.' ? 'selected' : '' }}>Jr.</option>
                            <option value="Sr." {{ old('suffix', $agent->suffix) === 'Sr.' ? 'selected' : '' }}>Sr.</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Email, Phone & Optional Password Change -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" x-data="{ pw: '', pw2: '' }">
                <div>
                    <label for="email" class="block text-[11px] font-bold text-dark/70 mb-1">Agent Login Email *</label>
                    <input id="email" type="email" name="email" value="{{ old('email', $agent->email) }}" required
                           class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-gray-200 text-dark text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>
                <div>
                    <label for="phone" class="block text-[11px] font-bold text-dark/70 mb-1">Phone Number *</label>
                    <input id="phone" type="text" name="phone" value="{{ old('phone', $agent->phone) }}" required
                           class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-gray-200 text-dark text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>
                <div>
                    <label for="password" class="block text-[11px] font-bold text-dark/70 mb-1">New Password (Optional)</label>
                    <input id="password" type="password" name="password" x-model="pw"
                           class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-gray-200 text-dark text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500"
                           placeholder="Leave blank to keep current">
                    @error('password') <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="password_confirmation" class="block text-[11px] font-bold text-dark/70 mb-1">Confirm New Password</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" x-model="pw2" autocomplete="new-password"
                           class="w-full px-3.5 py-2.5 rounded-xl border text-dark text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500"
                           :class="pw2 === '' ? 'bg-white border-gray-200' : (pw === pw2 ? 'bg-emerald-50 border-emerald-500' : 'bg-rose-50 border-rose-500')"
                           placeholder="Type the new password again">
                    <p x-show="pw2 !== ''" x-cloak class="text-[11px] font-semibold mt-1" :class="pw === pw2 ? 'text-emerald-600' : 'text-rose-600'"
                       x-text="pw === pw2 ? 'Passwords match.' : 'Passwords do not match.'" aria-live="polite"></p>
                </div>
            </div>

            <!-- Extra permissions on top of the role (an administrator has everything) -->
            <div x-show="accessRole && accessRole !== 'admin'" x-cloak class="p-5 rounded-2xl bg-emerald-50/60 border border-emerald-200/80 space-y-3">
                <div class="flex items-center justify-between border-b border-emerald-200/60 pb-2">
                    <div>
                        <span class="text-xs font-bold uppercase tracking-wider text-emerald-900 flex items-center gap-1.5">
                            <i data-lucide="shield-check" class="w-4 h-4 text-emerald-600"></i>
                            Extra permissions
                        </span>
                        <p class="text-[11px] text-emerald-800/70 mt-0.5">On top of the role, for this person only (optional)</p>
                    </div>
                </div>

                @include('admin.agents._access', ['agent' => $agent, 'withRole' => false])
            </div>

            <!-- Submit Button -->
            <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
                <a href="{{ route('admin.agents.index') }}" class="px-5 py-2.5 bg-gray-100 text-dark/70 font-bold text-xs rounded-xl hover:bg-gray-200 transition-all">Cancel</a>
                <button type="submit" class="px-6 py-2.5 bg-emerald-600 text-white font-bold text-xs rounded-xl hover:bg-emerald-700 transition-all shadow-md flex items-center gap-2">
                    <i data-lucide="check-circle" class="w-4 h-4"></i>
                    <span>Save Staff Account</span>
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
