<?php

namespace App\Http\Controllers;

use App\Models\MachineStockEntry;
use App\Models\User;
use App\Models\VendingMachine;
use App\Services\LowStockAlertService;
use App\Services\MachineStockService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class MachineStockController extends Controller
{
    public function edit(VendingMachine $machine)
    {
        $machine->load(['stocks.product']);
        return view('machine-stock.edit', compact('machine'));
    }

    public function update(Request $request, VendingMachine $machine, MachineStockService $stocks, LowStockAlertService $alerts)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:255'],
            'items' => ['required', 'array', 'max:100'],
            'items.*' => ['required', 'array:quantity,expected_quantity'],
            'items.*.quantity' => ['nullable', 'integer', 'min:0'],
            'items.*.expected_quantity' => ['required', 'integer', 'min:0'],
        ]);
        $count = $stocks->recordManual($machine, $request->user(), $data['items'], $data['reason'], $alerts);
        return redirect()->route('machines.show', $machine)->with('success', "Saved {$count} stock count(s).");
    }

    public function history(Request $request, VendingMachine $machine)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'source' => ['nullable', Rule::in(['initial', 'manual', 'device', 'replenishment', 'baseline_import'])],
            'actor' => ['nullable', 'integer', 'exists:users,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $query = MachineStockEntry::with('actor')->where('vending_machine_id', $machine->id);
        if (!empty($filters['q'])) $query->where('product_name', 'like', '%'.$filters['q'].'%');
        if (!empty($filters['source'])) $query->where('source', $filters['source']);
        if (!empty($filters['actor'])) $query->where('actor_user_id', $filters['actor']);
        // The filter follows the Bangladesh calendar shown in the table; storage remains UTC.
        if (!empty($filters['from'])) $query->where('received_at', '>=', Carbon::parse($filters['from'], 'Asia/Dhaka')->startOfDay()->utc());
        if (!empty($filters['to'])) $query->where('received_at', '<=', Carbon::parse($filters['to'], 'Asia/Dhaka')->endOfDay()->utc());
        $entries = $query->orderByDesc('received_at')->orderByDesc('id')->paginate(20)->withQueryString();
        $actors = User::whereIn('id', MachineStockEntry::where('vending_machine_id', $machine->id)
            ->whereNotNull('actor_user_id')->select('actor_user_id'))->orderBy('name')->get(['id', 'name']);
        return view('machine-stock.history', compact('machine', 'entries', 'actors', 'filters'));
    }
}
