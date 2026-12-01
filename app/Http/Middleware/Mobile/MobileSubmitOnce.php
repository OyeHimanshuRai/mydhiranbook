<?php
namespace App\Http\Middleware\Mobile;

use App\Http\Controllers\Mobile\LoanDetailController;
use App\Models\IdempotencyKey;
use App\Support\MobileApi;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * A phone money request takes effect once. Every write carries a fresh `idempotency_key`; the first accepted request claims it in the SAME
 * transaction as the money it moves. Sending it again (a retry after a dropped connection, a double tap) records nothing and answers
 * `replayed: true` with the loan's CURRENT state; the same key with other values is a 409. A refused request (validation, a business rule,
 * a period lock: any exception or non-2xx) rolls the claim back, so the corrected request goes through. Same table as the web's
 * DhiranSubmitOnce, keys namespaced "mobile:", scoped by shop and user.
 */
class MobileSubmitOnce
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->validate(['idempotency_key' => ['required', 'string', 'min:8', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/']]);

        $user = $request->user();
        $scope = ['shop_id' => (int) $user->shop_id, 'user_id' => (int) $user->id, 'key' => 'mobile:' . $request->input('idempotency_key')];
        $body = $request->except(['idempotency_key']);
        ksort($body);
        $hash = hash('sha256', $request->path() . '|' . json_encode($body));

        if ($seen = IdempotencyKey::where($scope)->first()) {
            return $this->replay($request, $seen, $hash);
        }

        DB::beginTransaction();
        try {
            $claim = IdempotencyKey::create($scope + ['request_hash' => $hash, 'response_status' => 200]);
            $response = $next($request);
        } catch (UniqueConstraintViolationException $e) {
            DB::rollBack();
            // Another request claimed this key a moment earlier (it held the row until it finished): answer from it; anything else is not ours to hide.
            return ($seen = IdempotencyKey::where($scope)->first()) ? $this->replay($request, $seen, $hash) : throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        if ($response->getStatusCode() >= 300) {
            DB::rollBack();
            return $response;
        }
        // Keep the answer so a replay can repeat it: the payment for loan routes (the loan itself is rebuilt fresh), the whole data otherwise.
        $data = json_decode($response->getContent(), true)['data'] ?? null;
        $claim->update(['response_body' => ['payment' => $data['payment'] ?? null, 'data' => $request->route('loan') ? null : $data]]);
        DB::commit();

        return $response;
    }

    private function replay(Request $request, IdempotencyKey $seen, string $hash): Response
    {
        if (! hash_equals($seen->request_hash, $hash)) {
            return MobileApi::error('idempotency_conflict', 'A request with this reference was already recorded. Check the latest records before sending another one.', 409);
        }
        $loan = $request->route('loan');
        if ($loan !== null && ! $loan instanceof \App\Models\Dhiran\DhiranLoan) { $loan = \App\Models\Dhiran\DhiranLoan::findOrFail($loan); } // tenant-scoped lookup if binding has not run yet
        if ($loan !== null) {
            return MobileApi::ok(['replayed' => true, 'payment' => $seen->response_body['payment'] ?? null,
                'loan' => app(LoanDetailController::class)->payload($loan, $request->user())]); // current state, never a stale copy
        }
        // Routes without a loan in the URL (new loan, customer, old loan): repeat what was answered; a loan in it is rebuilt fresh.
        $data = $seen->response_body['data'] ?? [];
        if (isset($data['loan']['loan']['id'])) {
            $fresh = \App\Models\Dhiran\DhiranLoan::find($data['loan']['loan']['id']);
            if ($fresh) { $data['loan'] = app(LoanDetailController::class)->payload($fresh, $request->user()); }
        }
        return MobileApi::ok(['replayed' => true] + $data);
    }
}
