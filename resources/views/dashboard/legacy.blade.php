@extends('layouts.app')
@section('title', 'Account Review')
@section('breadcrumb', 'ACCOUNT')
@section('content')
<x-v.page-header eyebrow="Account" title="Your account" subtitle="Request a Vendigo-operated machine for your location." />
<div class="panel max-w-2xl p-6 text-sm text-zinc-300">
    <p>Tell us about your site. Vendigo will review the request and, if approved, install and operate the machine.</p>
    <div class="mt-5 flex flex-wrap gap-2"><a class="btn btn-lime" href="{{ route('applications.create') }}">Request a machine</a><a class="btn btn-dark" href="{{ route('applications.index') }}">My applications</a><a class="btn btn-dark" href="{{ route('fleet.index') }}">View Fleet Status</a></div>
</div>
@endsection
