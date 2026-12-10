@extends('layouts.app')
@section('title', 'Edit '.$machine->code)
@section('breadcrumb', 'MACHINES / EDIT')
@section('content')
<x-v.page-header eyebrow="Fleet management" :title="'Edit '.$machine->code" subtitle="Update the machine details and confirm its navigation destination.">
    <x-slot:actions><a class="btn btn-dark" href="{{ route('machines.show', $machine) }}">Cancel</a></x-slot:actions>
</x-v.page-header>
<form method="POST" action="{{ route('machines.update', $machine) }}" data-machine-location-form class="panel">
    @csrf @method('PATCH')
    @include('machines._fields', ['application' => null])
    <div class="flex justify-end gap-2 border-t border-ink-500 p-4 sm:p-6">
        <a class="btn btn-dark" href="{{ route('machines.show', $machine) }}">Cancel</a>
        <button class="btn btn-lime">Save changes</button>
    </div>
</form>
@endsection
