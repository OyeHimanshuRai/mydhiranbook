<?php

namespace Tests\Feature\Dhiran;

use App\Models\Customer;
use App\Services\Dhiran\CustomerWrites;
use App\Services\Dhiran\LoanActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\Support\AuditFixtures;
use Tests\TestCase;

class AuditCustomerTest extends TestCase
{
    use AuditFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->auditShop();
    }

    private function add(array $data)
    {
        return $this->in(fn () => $this->postJson('http://127.0.0.1:8787/dhiran/customers', $data));
    }

    private function asha(): Customer
    {
        return $this->in(fn () => Customer::findOrFail($this->customer->id));
    }

    public function test_aadhaar_is_twelve_digits(): void
    {
        foreach (['1234' => false, '12345678901' => false, 'ABCD EFGH IJKL' => false, '234567890123' => true, '2345 6789 0123' => true] as $value => $ok) {
            $v = Validator::make(['id_number' => (string) $value], ['id_number' => CustomerWrites::rules()['id_number']]);
            $this->assertSame($ok, $v->passes(), (string) $value);
        }
    }

    public function test_adding_the_same_person_again_fills_only_the_blanks(): void
    {
        $this->add(['first_name' => 'asha', 'last_name' => 'Audit', 'mobile' => '9817770002', 'address' => 'MG Road', 'id_number' => '234567890123'])->assertOk();
        $this->assertSame('MG Road', $this->asha()->address);
        $this->assertSame('XXXX-XXXX-0123', $this->asha()->id_number); // only the last 4 of an Aadhaar is kept

        $this->add(['first_name' => 'Asha', 'mobile' => '9817770002', 'address' => 'Elsewhere'])->assertOk();
        $this->assertSame('MG Road', $this->asha()->address);
    }

    public function test_another_name_on_the_same_mobile_is_warned_not_merged(): void
    {
        $this->add(['first_name' => 'Ravi', 'mobile' => '9817770002', 'address' => 'MG Road'])
            ->assertOk()->assertJsonPath('warning', fn (?string $w) => str_contains((string) $w, 'Asha Audit'));
        $this->assertNull($this->asha()->address);
    }

    public function test_kyc_counts_the_aadhaar_held_on_the_customer(): void
    {
        $this->add(['first_name' => 'Asha', 'mobile' => '9817770002', 'id_number' => '234567890123']);

        $shown = $this->in(fn () => $this->get("http://127.0.0.1:8787/dhiran/borrowers/{$this->customer->id}")->assertOk()->viewData('kycAadhaar'));

        $this->assertSame('XXXX-XXXX-0123', $shown);
    }

    public function test_a_hallmark_id_cannot_be_pledged_twice(): void
    {
        $this->loan([], ['huid' => 'AB12CD']);
        $this->refused(fn () => $this->loan([], ['huid' => 'ab12cd ']), 'AB12CD');
        $this->loan([], ['huid' => 'ZZ99ZZ']);
    }

    public function test_an_old_loan_needs_its_evidence_before_renewal(): void
    {
        $loan = $this->loan();
        DB::table('dhiran_loans')->where('id', $loan->id)->update(['brought_forward' => true]);
        self::dueForRenewal($loan);

        $reason = fn () => $this->in(fn () => LoanActions::for($this->reload($loan), $this->owner))['renew'];
        $this->assertStringContainsString('photo', (string) $reason());

        $this->attach($loan, 'item_photo');
        $this->attach($loan, 'id_proof_front');
        $this->assertNull($reason());
    }

    private function sheet(string ...$borrowers): array
    {
        [$head, $row] = explode("\n", \App\Services\Dhiran\DhiranOldLoans::template());
        $path = tempnam(sys_get_temp_dir(), 'old');
        file_put_contents($path, implode("\n", [$head, ...array_map(fn ($n, $i) => str_replace(['778', 'Asha Rao'], ["T$i", $n], $row), $borrowers, array_keys($borrowers))]));

        return $this->in(fn () => app(\App\Services\Dhiran\DhiranOldLoans::class)->read($path, 'csv', $this->shop->id));
    }

    public function test_an_import_row_with_another_name_on_a_known_mobile_is_flagged(): void
    {
        $this->in(fn () => Customer::create(['first_name' => 'Ravi', 'mobile' => '9810000001']));
        $this->assertStringContainsString('Ravi', implode(' ', $this->sheet('Asha Rao')[0]['problems']));
        $this->assertSame([], $this->sheet('Ravi')[0]['problems']);
    }

    public function test_two_names_sharing_a_new_mobile_in_one_file_are_flagged(): void
    {
        $loans = $this->sheet('Asha Rao', 'Meena Rao');
        $this->assertSame([], $loans[0]['problems']);
        $this->assertStringContainsString('Asha Rao', implode(' ', $loans[1]['problems']));
    }

    public function test_renewing_a_loan_with_a_hallmark_id_still_works(): void
    {
        $loan = $this->loan([], ['huid' => 'AB12CD']);
        self::dueForRenewal($loan);
        $this->assertNotNull($this->in(fn (\App\Services\DhiranService $s) => $s->renewLoan($this->reload($loan), 12)));
    }
}
