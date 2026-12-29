@extends('layouts.app')

@section('title', 'Users')
@section('crumb', 'e-KCSR · Administration')
@section('heading', 'User Management')

@section('content')
<div class="space-y-5">
    {{-- toolbar card --}}
    <section data-anim="page" class="card">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 class="text-[16px] font-semibold text-ink">Accounts</h2>
                <p class="mt-0.5 text-[12.5px] text-muted">Create, update, and delete user accounts</p>
            </div>
            <button type="button" id="openAddUser" class="btn btn-primary">
                <x-icon name="plus" class="h-4 w-4" />
                Add User
            </button>
        </div>

        <form method="GET" action="{{ route('admin.users.index') }}" class="mt-4 flex flex-wrap items-center gap-3">
            <label class="relative min-w-[240px] flex-1">
                <span class="sr-only">Search users</span>
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-faint" />
                <input type="search" name="q" value="{{ $q }}" placeholder="Search by name or email..."
                       class="field pl-9">
            </label>
            <label class="min-w-[170px]">
                <span class="sr-only">Filter by role</span>
                <select name="role" class="field" onchange="this.form.submit()">
                    <option value="">All Roles</option>
                    @foreach ($roles as $key => $label)
                        <option value="{{ $key }}" @selected($roleFilter === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="btn">Filter</button>
            @if ($q !== '' || $roleFilter !== '')
                <a href="{{ route('admin.users.index') }}" class="btn">Reset</a>
            @endif
        </form>

        @if ($errors->any())
            <div class="alert-error mt-4">{{ $errors->first() }}</div>
        @endif
    </section>

    {{-- user cards --}}
    <div class="grid gap-4 md:grid-cols-2">
        @forelse ($users as $u)
            <article data-anim="card" class="card flex flex-col gap-3">
                <div class="flex items-start gap-3">
                    <div class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-brand-tint text-[12px] font-bold text-brand-deep">
                        {{ strtoupper(mb_substr($u->name, 0, 2)) }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-[14px] font-semibold text-ink">{{ $u->name }}</div>
                        <div class="truncate text-[12px] text-muted">{{ $u->email }}</div>
                    </div>
                    <span class="badge shrink-0 bg-brand-tint text-brand-deep">{{ $u->roleLabel() }}</span>
                </div>

                <div class="space-y-1 border-t border-rule pt-3 text-[12px] text-muted">
                    <div class="flex items-center gap-2">
                        <x-icon name="lock" class="h-3.5 w-3.5 text-faint" />
                        <span>Sign-in: Emergency break-glass</span>
                    </div>
                    @if (! empty($u->sales_sections))
                        <div class="flex items-start gap-2">
                            <x-icon name="clients" class="mt-0.5 h-3.5 w-3.5 text-faint" />
                            <span>Sales Sections: {{ collect($u->sales_sections)->map(fn ($s) => 'Section-' . $s)->implode(', ') }}</span>
                        </div>
                    @endif
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-rule pt-3">
                    <a href="{{ route('admin.users.edit', $u) }}" class="btn btn-sm">
                        <x-icon name="edit" class="h-3.5 w-3.5" />
                        Edit
                    </a>
                    <form method="POST" action="{{ route('admin.users.destroy', $u) }}"
                          onsubmit="return confirm('Delete {{ addslashes($u->name) }}? This cannot be undone.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger"
                            @disabled($u->id === auth()->id() || ($u->role === 'admin' && \App\Models\User::where('role', 'admin')->where('is_active', true)->count() <= 1))>
                            <x-icon name="trash" class="h-3.5 w-3.5" />
                            Delete
                        </button>
                    </form>
                </div>
            </article>
        @empty
            <div class="card col-span-full p-10 text-center text-[13px] text-faint">
                No user matches this search.
            </div>
        @endforelse
    </div>

    <div class="flex items-center justify-between text-[12px] text-muted">
        <span>Showing {{ $users->firstItem() ?? 0 }}–{{ $users->lastItem() ?? 0 }} of {{ $users->total() }}</span>
        <div>{{ $users->links() }}</div>
    </div>
</div>

{{-- Add User dialog --}}
<div id="addUserDlg" class="fixed inset-0 z-50 hidden place-items-center bg-[rgba(16,35,58,.36)] p-6" role="dialog" aria-modal="true" aria-labelledby="addUserTitle">
    <div id="addUserPanel" class="w-full max-w-[620px] rounded-card border border-rule bg-card p-6 shadow-pop">
        <div class="mb-4 flex items-start justify-between gap-4">
            <div>
                <h2 id="addUserTitle" class="text-[17px] font-bold text-ink">Add New User</h2>
                <p class="mt-0.5 text-[12.5px] text-muted">Create a new user account with specified role and permissions.</p>
            </div>
            <button type="button" id="closeAddUser" class="grid h-8 w-8 place-items-center rounded-lg text-faint hover:bg-surface hover:text-ink" aria-label="Close">
                <x-icon name="x" class="h-4 w-4" />
            </button>
        </div>

        <form method="POST" action="{{ route('admin.users.store') }}" class="space-y-5">
            @csrf
            @include('admin.users._fields', ['roles' => $roles, 'sections' => $sections])
            <div class="flex justify-end gap-2 border-t border-rule pt-4">
                <button type="button" id="cancelAddUser" class="btn">Cancel</button>
                <button type="submit" class="btn btn-primary">Create User</button>
            </div>
        </form>
    </div>
</div>

<script>
    (function () {
        var dlg = document.getElementById('addUserDlg');
        var panel = document.getElementById('addUserPanel');
        function open() {
            dlg.classList.remove('hidden');
            dlg.classList.add('grid');
            if (window.gsap) {
                gsap.fromTo(panel, { y: 12, opacity: 0 }, { y: 0, opacity: 1, duration: 0.22, ease: 'power2.out' });
            }
            var first = dlg.querySelector('input[name=name]');
            if (first) first.focus();
        }
        function close() {
            dlg.classList.add('hidden');
            dlg.classList.remove('grid');
        }
        document.getElementById('openAddUser').addEventListener('click', open);
        document.getElementById('closeAddUser').addEventListener('click', close);
        document.getElementById('cancelAddUser').addEventListener('click', close);
        dlg.addEventListener('click', function (e) { if (e.target === dlg) close(); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !dlg.classList.contains('hidden')) close();
        });
    })();
</script>
@endsection
