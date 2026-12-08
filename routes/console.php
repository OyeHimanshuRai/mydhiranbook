<?php
use Illuminate\Support\Facades\Schedule;
Schedule::command('dhiran:accrue-interest')->name('dhiran:accrue-interest')->daily()->withoutOverlapping();
Schedule::command('dhiran:forfeiture-check')->name('dhiran:forfeiture-check')->daily()->withoutOverlapping();
Schedule::command('subscription:check-expiry')->name('subscription:check-expiry')->daily()->withoutOverlapping();
Schedule::command('dhiran:purge-old-loan-uploads')->name('dhiran:purge-old-loan-uploads')->daily()->withoutOverlapping();
Schedule::command('dhiran:prune-idempotency-keys')->name('dhiran:prune-idempotency-keys')->daily()->withoutOverlapping();
Schedule::command('dhiran:push-notices')->name('dhiran:push-notices')->dailyAt('08:30')->withoutOverlapping();

Schedule::call(fn () => app(\App\Support\OperationsSignals::class)->heartbeat('scheduler'))->name('operations-heartbeat')->everyMinute();
