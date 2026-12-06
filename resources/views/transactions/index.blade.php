@extends('layouts.app')
@section('title', 'Legacy Purchases')
@section('breadcrumb', 'PURCHASES')
@section('content')
<x-v.page-header eyebrow="Account transactions" title="Legacy Purchases" subtitle="Purchases through the older account flow. These are separate from vending machine sales." />
<div class="panel">
    <table class="rtable">
        <thead><tr><th>ID</th><th>Customer</th><th>Product</th><th>Quantity</th><th>Total (BDT)</th><th>Date</th></tr></thead>
        <tbody>
            @forelse($transactions as $transaction)
                <tr>
                    <td data-label="ID">#{{ $transaction->id }}</td>
                    <td data-label="Customer">{{ $transaction->user->name }}</td>
                    <td data-label="Product">{{ $transaction->product->name }}</td>
                    <td data-label="Quantity">{{ $transaction->quantity }}</td>
                    <td data-label="Total">৳{{ number_format($transaction->total_price, 2) }}</td>
                    <td data-label="Date">{{ $transaction->created_at->format('d M Y, H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="cell-empty">No purchases recorded yet.</td></tr>
            @endforelse
        </tbody>
    </table>
    @if($transactions->hasPages())<div class="border-t border-ink-500 p-4">{{ $transactions->links() }}</div>@endif
</div>
@endsection
