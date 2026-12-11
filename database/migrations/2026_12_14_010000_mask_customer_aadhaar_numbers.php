<?php

use App\Support\AadhaarMask;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

// Aadhaar Act s.29 / UIDAI: shops must not keep full Aadhaar numbers. Cut every stored customers.id_number to the masked
// last 4 ("XXXX-XXXX-1234"), still encrypted. Irreversible by design: the full numbers are not kept anywhere to restore.
return new class extends Migration {
    public function up(): void
    {
        DB::table('customers')->whereNotNull('id_number')->where('id_number', '!=', '')->select('id', 'id_number')->orderBy('id')
            ->chunkById(200, function ($rows) {
                foreach ($rows as $r) {
                    try { $plain = Crypt::decryptString($r->id_number); } catch (DecryptException) { $plain = $r->id_number; } // a stray plain value is masked too
                    if (AadhaarMask::isMasked($plain)) { continue; }
                    $masked = AadhaarMask::mask($plain);
                    DB::table('customers')->where('id', $r->id)->update(['id_number' => $masked === null ? null : Crypt::encryptString($masked)]);
                }
            });
    }

    public function down(): void
    {
        // nothing to restore: the full numbers are gone on purpose
    }
};
