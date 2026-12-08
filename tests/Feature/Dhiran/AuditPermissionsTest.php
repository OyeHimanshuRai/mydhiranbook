<?php

namespace Tests\Feature\Dhiran;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AuditFixtures;
use Tests\TestCase;

/** Logic audit 2026-12-08, P2-5/P2-6: cancelling, importing, reversing and back-dating are not part of "create a loan". */
class AuditPermissionsTest extends TestCase
{
    use AuditFixtures, RefreshDatabase;

    private const HOST = 'http://localhost';

    protected function setUp(): void
    {
        parent::setUp();
        $this->auditShop();
    }

    public function test_the_default_roles_hold_the_new_permissions(): void
    {
        foreach (['dhiran.cancel', 'dhiran.import', 'dhiran.reverse_payment', 'dhiran.backdate'] as $p) {
            $this->assertTrue($this->in(fn () => $this->owner->can($p), $this->owner), "owner $p");
            $this->assertTrue($this->in(fn () => $this->manager->can($p), $this->manager), "manager $p");
            $this->assertFalse($this->in(fn () => $this->staff->can($p), $this->staff), "staff $p");
        }
        foreach (['dhiran.forfeit', 'dhiran.sell'] as $p) {
            $this->assertTrue($this->in(fn () => $this->owner->can($p), $this->owner), "owner $p");
            $this->assertFalse($this->in(fn () => $this->manager->can($p), $this->manager), "manager $p");
        }
    }

    public function test_staff_can_create_but_not_cancel_or_import(): void
    {
        $loan = $this->loan(['status' => 'pending_evidence']);

        $this->in(fn () => $this->post(self::HOST . "/dhiran/loans/{$loan->id}/cancel"), $this->staff)->assertForbidden();
        $this->in(fn () => $this->get(self::HOST . '/dhiran/old-loans'), $this->staff)->assertForbidden();
        $this->in(fn () => $this->get(self::HOST . "/dhiran/loans/{$loan->id}"), $this->staff)->assertOk()->assertDontSee('cancelLoanModal', false);
        $this->in(fn () => $this->get(self::HOST . '/dhiran/old-loans'), $this->manager)->assertOk();
        $this->assertSame('pending_evidence', $this->reload($loan)->status);
    }
}
