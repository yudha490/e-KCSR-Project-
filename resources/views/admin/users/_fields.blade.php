@php
    $isEdit = isset($user);
    $selectedSections = collect(old('sales_sections', $isEdit ? ($user->sales_sections ?? []) : []))->map(fn ($s) => (int) $s)->all();
@endphp

<div class="grid gap-4 sm:grid-cols-2">
    <div>
        <label for="name" class="field-label">Full Name <span class="text-bad">*</span></label>
        <input id="name" name="name" type="text" required maxlength="150"
               value="{{ old('name', $isEdit ? $user->name : '') }}" class="field">
        @error('name') <p class="mt-1 text-[11.5px] text-bad">{{ $message }}</p> @enderror
    </div>
    <div>
        <label for="email" class="field-label">Email <span class="text-bad">*</span></label>
        <input id="email" name="email" type="email" required maxlength="254"
               value="{{ old('email', $isEdit ? $user->email : '') }}" class="field">
        @error('email') <p class="mt-1 text-[11.5px] text-bad">{{ $message }}</p> @enderror
    </div>

    <div>
        <label class="field-label">Sign-in method <span class="text-bad">*</span></label>
        <div class="field flex cursor-default items-center gap-2 bg-surface text-muted">
            <x-icon name="lock" class="h-4 w-4" />
            <span>Emergency break-glass account</span>
        </div>
        <p class="mt-1 text-[11.5px] text-faint">Enterprise SSO is not configured yet. Break-glass is the only active sign-in method.</p>
    </div>
    <div>
        <label for="role" class="field-label">Role <span class="text-bad">*</span></label>
        <select id="role" name="role" required class="field">
            @foreach ($roles as $key => $label)
                <option value="{{ $key }}" @selected(old('role', $isEdit ? $user->role : 'technician') === $key)>{{ $label }}</option>
            @endforeach
        </select>
        @error('role') <p class="mt-1 text-[11.5px] text-bad">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="password" class="field-label">
            {{ $isEdit ? 'New emergency password' : 'Emergency password' }} @unless ($isEdit) <span class="text-bad">*</span> @endunless
        </label>
        <input id="password" name="password" type="password" autocomplete="new-password" class="field"
               @unless ($isEdit) required @endunless>
        @error('password') <p class="mt-1 text-[11.5px] text-bad">{{ $message }}</p> @enderror
    </div>
    <div>
        <label for="password_confirmation" class="field-label">
            Confirm password @unless ($isEdit) <span class="text-bad">*</span> @endunless
        </label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" class="field"
               @unless ($isEdit) required @endunless>
    </div>

    <div>
        <label for="supervisor_name" class="field-label">Supervisor Name</label>
        <input id="supervisor_name" name="supervisor_name" type="text" maxlength="255"
               value="{{ old('supervisor_name', $isEdit ? $user->supervisor_name : '') }}" class="field">
    </div>
    @unless ($isEdit)
        <div>
            <label for="manager_name" class="field-label">Manager Name</label>
            <input id="manager_name" name="manager_name" type="text" maxlength="255"
                   value="{{ old('manager_name') }}" class="field">
        </div>
    @endunless

    <div class="sm:col-span-2">
        <span class="field-label">Sales Sections</span>
        <div class="flex flex-wrap gap-2" role="group" aria-label="Sales Sections">
            @foreach ($sections as $n)
                <label class="cursor-pointer">
                    <input type="checkbox" name="sales_sections[]" value="{{ $n }}" class="peer sr-only"
                           @checked(in_array($n, $selectedSections, true))>
                    <span class="inline-flex h-[32px] min-w-[46px] items-center justify-center rounded-lg border border-rule bg-card px-3 text-[12px] font-semibold text-muted transition
                                 peer-checked:border-brand peer-checked:bg-brand-tint peer-checked:text-brand-deep peer-focus-visible:ring-2 peer-focus-visible:ring-brand-tint">
                        S-{{ $n }}
                    </span>
                </label>
            @endforeach
        </div>
    </div>
</div>
