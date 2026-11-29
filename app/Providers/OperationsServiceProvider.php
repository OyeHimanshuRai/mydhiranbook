<?php
namespace App\Providers;

use App\Support\OperationsHealth;
use App\Support\OperationsSignals;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class OperationsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(DiagnosingHealth::class, fn () => app(OperationsHealth::class)->check());
        Event::listen(MessageLogged::class, function (MessageLogged $event) {
            if (in_array($event->level, ['error', 'critical', 'alert', 'emergency'], true)) {
                app(OperationsSignals::class)->alert('application-error');
            }
        });
        Event::listen(JobFailed::class, fn () => app(OperationsSignals::class)->alert('queue-job-failed'));
        Event::listen(Looping::class, fn () => app(OperationsSignals::class)->heartbeat('worker'));
        Event::listen(ScheduledTaskFinished::class, function (ScheduledTaskFinished $event) {
            if ($event->task->description && $event->task->description !== 'operations-heartbeat') {
                app(OperationsSignals::class)->task($event->task->description, $event->task->exitCode === 0);
            }
        });
        Event::listen(ScheduledTaskFailed::class, function (ScheduledTaskFailed $event) {
            app(OperationsSignals::class)->task($event->task->description ?: 'unknown', false);
        });
    }
}
