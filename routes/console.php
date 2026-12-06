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

// Reinicia la demo pública: borra todo y vuelve a sembrar los datos ficticios.
Artisan::command('demo:reset', function () {
    if (! config('app.demo')) {
        $this->error('El modo demo no está activo (DEMO_MODE=true).');

        return 1;
    }

    Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);
    $this->info(Artisan::output());

    return 0;
})->purpose('Reinicia la base de la demo (borra todo y vuelve a sembrar)');

Schedule::command('demo:reset')
    ->dailyAt('04:00')
    ->timezone('America/Mexico_City')
    ->when(fn () => config('app.demo'));

// Lo usa docker/start.sh: "si" cuando la base todavía no tiene la demo sembrada.
Artisan::command('demo:empty', function () {
    $vacia = ! \Illuminate\Support\Facades\Schema::hasTable('users')
        || \Illuminate\Support\Facades\DB::table('users')->count() === 0;
    $this->line($vacia ? 'si' : 'no');
})->purpose('Indica si la base de la demo está vacía (si/no)');
