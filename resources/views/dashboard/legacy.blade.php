@extends('layouts.app')
@section('title', 'Account Review')
@section('breadcrumb', 'ACCOUNT')
@section('content')
<x-v.page-header eyebrow="Account" title="Account Review" subtitle="This older account is not assigned an operations role." />
<div class="panel max-w-2xl p-6 text-sm text-zinc-300">
    <p>Your account has the legacy customer role. You can still view Fleet Status. An administrator needs to assign an operations role before you can manage machines or perform replenishment work.</p>
    <div class="mt-5 flex gap-2"><a class="btn btn-lime" href="{{ route('fleet.index') }}">View Fleet Status</a><a class="btn btn-dark" href="{{ route('profile.edit') }}">My profile</a></div>
</div>
@endsection
