<?php

namespace Tests\Feature\Dhiran;

use App\Models\Dhiran\DhiranSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class NewLoanLimitGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_loan_blocks_invalid_or_unconfirmed_limits_before_submitting(): void
    {
        $shop = self::createDhiranShop(['name' => 'Synthetic Limit QA']);
        DhiranSettings::getForShop($shop->id)->update(['is_enabled' => true]);
        $owner = self::userWithRole($shop, ['name' => 'Synthetic Owner', 'email' => 'limit@qa.test', 'password' => 'Synthetic-pass-12345', 'email_verified_at' => now()]);
        $html = $this->actingAs($owner)->get('/dhiran/create')->assertOk()->getContent();
        $process = new Process(['node', base_path('tests/Support/new-loan-limit-check.mjs')]);
        $process->setInput($html);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
    }
}
