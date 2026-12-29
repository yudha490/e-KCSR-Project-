@extends('layouts.app')

@section('title', 'Edit user')
@section('crumb', 'e-KCSR · Administration · Users')
@section('heading', 'Edit User')

@section('content')
<div class="mx-auto max-w-[620px]">
    <div data-anim="page" class="mb-4 flex items-center gap-3">
        <a href="{{ route('admin.users.index') }}" class="btn btn-sm">Back to users</a>
    </div>

    <form method="POST" action="{{ route('admin.users.update', $user) }}" data-anim="card" class="card space-y-5">
        @csrf
        @method('PUT')
        <div>
            <h2 class="text-[17px] font-bold text-ink">Edit User</h2>
            <p class="mt-0.5 text-[12.5px] text-muted">{{ $user->name }} · {{ $user->email }}</p>
        </div>

        @if ($errors->any())
            <div class="alert-error">{{ $errors->first() }}</div>
        @endif

        @include('admin.users._fields', ['user' => $user, 'roles' => $roles, 'sections' => $sections])

        <div class="flex justify-end gap-2 border-t border-rule pt-4">
            <a href="{{ route('admin.users.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">Save Changes</button>
        </div>
    </form>
</div>
@endsection
