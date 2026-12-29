@extends('layouts.app')

@section('title', $title)
@section('crumb', 'e-KCSR')
@section('heading', $title)

@section('content')
<div class="grid min-h-[60vh] place-items-center">
    <div data-anim="card" class="card max-w-[460px] p-10 text-center">
        <div class="mx-auto mb-5 grid h-14 w-14 place-items-center rounded-2xl bg-brand-tint text-brand-deep">
            <x-icon name="hammer" class="h-7 w-7" />
        </div>
        <h1 class="text-[20px] font-bold text-ink">{{ $title }}</h1>
        <p class="mt-2 text-[13px] leading-relaxed text-muted">
            This page is under construction. It will be built in a later stage.
        </p>
        <div class="mt-5">
            <span class="badge bg-surface text-faint ring-1 ring-rule">Under construction</span>
        </div>
    </div>
</div>
@endsection
