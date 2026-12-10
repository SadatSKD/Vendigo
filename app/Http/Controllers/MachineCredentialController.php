<?php

namespace App\Http\Controllers;

use App\Models\MachineApiCredential;
use App\Models\VendingMachine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MachineCredentialController extends Controller
{
    public function index(VendingMachine $machine)
    {
        $machine->load('stocks.product');
        $credentials = MachineApiCredential::where('vending_machine_id', $machine->id)->latest()->get();
        return view('machine-stock.credentials', compact('machine', 'credentials'));
    }

    public function store(Request $request, VendingMachine $machine)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        $secret = bin2hex(random_bytes(32));
        $token = 'vm_'.$machine->id.'_'.$secret;
        MachineApiCredential::create([
            'vending_machine_id' => $machine->id,
            'issued_by' => $request->user()->id,
            'name' => $data['name'],
            'token_prefix' => substr($secret, 0, 16),
            'token_hash' => hash('sha256', $token),
        ]);
        return redirect()->route('machines.credentials.index', $machine)
            ->with('machine_token', $token)->with('success', 'Machine token issued. Copy it now; it cannot be shown again.');
    }

    public function revoke(VendingMachine $machine, MachineApiCredential $credential)
    {
        DB::transaction(function () use ($machine, $credential) {
            // Share the machine lock with report submission so a revoked token cannot race a report.
            VendingMachine::whereKey($machine->id)->lockForUpdate()->firstOrFail();
            $locked = MachineApiCredential::whereKey($credential->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->vending_machine_id === $machine->id, 404);
            if (!$locked->revoked_at) $locked->update(['revoked_at' => now()]);
        });
        return back()->with('success', 'Machine token revoked.');
    }
}
