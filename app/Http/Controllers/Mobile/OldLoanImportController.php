<?php
namespace App\Http\Controllers\Mobile;

use App\Services\Dhiran\DhiranOldLoans;
use App\Support\Historical\HistoricalParseException;
use App\Support\IndianNumber;
use App\Support\MobileApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Old Loans CSV import for the phone: the same template, reader, per-loan rules and bring-in as the web (DhiranOldLoans::template / read /
 * bringInAll). The file is kept privately under this shop's folder; the preview answers only a summary per loan (never PAN or Aadhaar);
 * the confirm re-reads the stored file, so the phone cannot alter what is booked. Routes add can:dhiran.create, throttle and (confirm) MobileSubmitOnce.
 */
class OldLoanImportController
{
    public function __construct(private DhiranOldLoans $oldLoans) {}

    public function template()
    {
        return MobileApi::ok([
            'filename' => 'old-loans-template.csv', 'csv' => DhiranOldLoans::template(), 'max_rows' => DhiranOldLoans::MAX_ROWS,
            'columns' => collect(DhiranOldLoans::COLUMNS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
        ]);
    }

    /** Keep the file for this shop and show what is in it; nothing is saved to the books yet. */
    public function preview(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'max:1024', 'mimes:csv,txt']], ['file.mimes' => 'Pick the Old Loans template saved as a CSV file.']);
        $path = $request->file('file')->getRealPath();
        if (str_contains((string) file_get_contents($path, false, null, 0, 4096), "\0")) { // a CSV is text; a binary renamed .csv is not
            throw ValidationException::withMessages(['file' => 'This is not a CSV file. Pick the Old Loans template saved as a CSV file.']);
        }
        $this->sweep();
        $token = (string) Str::uuid();
        Storage::disk('local')->putFileAs($this->folder(), $request->file('file'), "{$token}.csv");

        try {
            $loans = $this->oldLoans->read(Storage::disk('local')->path("{$this->folder()}/{$token}.csv"), 'csv', $this->shopId());
        } catch (\Throwable $e) { // whatever went wrong, no unreadable file stays on disk
            Storage::disk('local')->delete("{$this->folder()}/{$token}.csv");
            throw $e instanceof HistoricalParseException ? ValidationException::withMessages(['file' => $e->getMessage()]) : $e;
        }
        $this->keepNewest("{$this->folder()}/{$token}.csv");

        $ready = count(array_filter($loans, fn ($l) => ! $l['problems']));

        return MobileApi::ok(['token' => $token, 'total' => count($loans), 'ready' => $ready, 'with_problems' => count($loans) - $ready,
            'loans' => array_map(fn ($l) => self::summary($l), $loans)]);
    }

    /** Bring in every loan without problems (each on its own); skip the others. The file is used once. */
    public function confirm(string $token)
    {
        abort_unless(Str::isUuid($token), 404);
        // lock before the file check and read: a second confirm must not read the file, wait, then import it again after the first one finished
        $lock = \Illuminate\Support\Facades\Cache::lock('old-import:' . $token, 120);
        abort_unless($lock->get(), 409);
        try {
            abort_unless(Storage::disk('local')->exists($rel = "{$this->folder()}/{$token}.csv"), 404);
            try {
                $loans = $this->oldLoans->read(Storage::disk('local')->path($rel), 'csv', $this->shopId());
            } catch (HistoricalParseException $e) {
                throw ValidationException::withMessages(['file' => $e->getMessage()]);
            }
            [$in, $skipped] = $this->oldLoans->bringInAll($loans, $this->shopId());
            Storage::disk('local')->delete($rel);
        } finally {
            $lock->release();
        }

        return MobileApi::ok(['replayed' => false, 'imported' => $in, 'skipped' => count($skipped), 'skipped_tickets' => array_slice($skipped, 0, 20)]);
    }

    /** One loan for the preview: who, how much, how many items, what is wrong. No PAN, Aadhaar or other ID value. */
    private static function summary(array $l): array
    {
        $d = $l['data'];
        $money = fn ($v) => is_numeric($v) ? IndianNumber::rupee($v, 2) : null;

        return ['ticket' => $l['ticket'], 'row' => $l['rows'][0] ?? null, 'customer' => trim(($d['borrower']['first_name'] ?? '') . ' ' . ($d['borrower']['last_name'] ?? '')) ?: null,
            'lent_formatted' => $money($d['principal_amount'] ?? null), 'owed_formatted' => $money($d['principal_owed'] ?? null), 'items' => count($d['items'] ?? []),
            'problems' => array_slice($l['problems'], 0, 6), 'problem_count' => count($l['problems'])];
    }

    private function shopId(): int { return (int) auth()->user()->shop_id; }

    private function folder(): string { return 'dhiran-old-loans/' . $this->shopId() . '/' . (int) auth()->id(); } // a preview belongs to the person who uploaded it

    public const MAX_PREVIEWS = 5;

    /** At most MAX_PREVIEWS stored previews per person: once a new one is stored, the oldest others go. */
    private function keepNewest(string $current): void
    {
        $disk = Storage::disk('local');
        $others = collect($disk->files($this->folder()))->reject(fn ($f) => $f === $current)->sortBy(fn ($f) => $disk->lastModified($f))->values();
        $others->take(max(0, $others->count() - (self::MAX_PREVIEWS - 1)))->each(fn ($f) => $disk->delete($f));
    }

    /** Previews never confirmed are not kept: drop this shop's files older than a day. */
    private function sweep(): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->files($this->folder()) as $f) {
            if ($disk->lastModified($f) < now()->subDay()->getTimestamp()) { $disk->delete($f); }
        }
    }
}
