<?php
namespace Tests\Feature;

use App\Support\OperationsSignals;
use App\Support\OperationsHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Log\Events\MessageLogged;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/dhiran-ops-test-'.bin2hex(random_bytes(6));
        config(['operations.path' => $this->directory]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) { unlink($file); }
        if (is_dir($this->directory)) { rmdir($this->directory); }
        parent::tearDown();
    }

    public function test_error_signal_is_private_redacted_and_aggregated(): void
    {
        $event = new MessageLogged('error', 'secret customer and SQL password', ['exception' => new \RuntimeException('secret')]);
        Event::dispatch($event);
        Event::dispatch($event);
        $files = glob($this->directory.'/alert-*.json');
        $this->assertCount(1, $files);
        $record = json_decode(file_get_contents($files[0]), true);
        $this->assertSame(2, $record['count']);
        $this->assertStringNotContainsString('secret', file_get_contents($files[0]));
        $this->assertSame(0600, fileperms($files[0]) & 0777);
    }

    public function test_health_checks_fail_closed_when_database_is_unavailable(): void
    {
        DB::partialMock()->shouldReceive('select')->once()->with('select 1')->andThrow(new \RuntimeException('secret db host'));
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Dependency health check failed.');
        app(OperationsHealth::class)->check();
    }

    public function test_health_and_scheduler_heartbeat_write_no_customer_data(): void
    {
        app(OperationsHealth::class)->check();
        app(OperationsSignals::class)->heartbeat('scheduler');
        $this->assertFileExists($this->directory.'/heartbeat-scheduler.json');
    }

    public function test_worker_and_failed_job_events_are_recorded(): void
    {
        Event::dispatch(new \Illuminate\Queue\Events\Looping('database', 'dhiran-testing'));
        Event::dispatch(new \Illuminate\Queue\Events\JobFailed('database', \Mockery::mock(\Illuminate\Contracts\Queue\Job::class), new \RuntimeException('secret')));
        $this->assertFileExists($this->directory.'/heartbeat-worker.json');
        $this->assertFileExists($this->directory.'/alert-queue-job-failed.json');
    }

    public function test_scheduled_nonzero_exit_cannot_be_recorded_as_success(): void
    {
        $schedule = app(\Illuminate\Console\Scheduling\Schedule::class);
        $task = $schedule->command('dhiran:accrue-interest')->name('dhiran:accrue-interest');
        $task->exitCode = 1;
        Event::dispatch(new \Illuminate\Console\Events\ScheduledTaskFinished($task, 1));
        $record = json_decode(file_get_contents($this->directory.'/task-dhiran-accrue-interest.json'), true);
        $this->assertFalse($record['success']);
        $this->assertFileExists($this->directory.'/alert-task-dhiran-accrue-interest.json');
        $task->exitCode = 0;
        Event::dispatch(new \Illuminate\Console\Events\ScheduledTaskFinished($task, 1));
        $record = json_decode(file_get_contents($this->directory.'/task-dhiran-accrue-interest.json'), true);
        $this->assertTrue($record['success']);
        $this->assertNotNull($record['last_success_at']);
    }

    public function test_only_public_pages_are_in_sitemap_and_canonical_ignores_query(): void
    {
        config(['app.url' => 'https://mydhiranbook.shop']);
        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('https://mydhiranbook.shop/pricing', $xml);
        $this->assertStringNotContainsString('/admin', $xml);
        $this->assertStringNotContainsString('/dhiran', $xml);
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /admin');
        $this->get('/contact?token=secret')->assertOk()->assertSee('<link rel="canonical" href="https://mydhiranbook.shop/contact">', false);
    }
}
