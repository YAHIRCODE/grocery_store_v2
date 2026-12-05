<?php

use Illuminate\Foundation\Inspiring;
use App\Models\ClientDebt;
use App\Models\SupplierDebt;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Las deudas se crean como 'pending' y nada las pasaba a 'overdue' al llegar
// su fecha, así que los KPIs de "Vencido" siempre daban 0.
Artisan::command('debts:mark-overdue', function () {
    $today = now()->toDateString();
    $clients = ClientDebt::where('status', 'pending')->whereDate('due_date', '<', $today)->update(['status' => 'overdue']);
    $suppliers = SupplierDebt::where('status', 'pending')->whereDate('due_date', '<', $today)->update(['status' => 'overdue']);
    $this->info("Deudas marcadas como vencidas: {$clients} de clientes, {$suppliers} de proveedores.");
})->purpose('Marca como vencidas las deudas pendientes cuya fecha ya pasó');

Schedule::command('debts:mark-overdue')->dailyAt('00:05');
