<?php
namespace App\Http\Controllers\Mobile;

use App\Models\User;
use App\Services\Dhiran\Notices;
use App\Support\MobileApi;
use Illuminate\Http\Request;

/** Today's notice lines for the phone app: the same Notices rows as the web bell and card (counts and wording only, never names or numbers). */
class NoticeController
{
    /** Notice key => the GET /loans query that lists exactly the counted loans (the same filter keys the web link uses). */
    private const LOANS_QUERY = [
        'forfeit_ready' => ['forfeit' => 'ready'], 'forfeit_notice' => ['forfeit' => 'notice'], 'forfeit_soon' => ['forfeit' => 'soon'], 'forfeit_waiting' => ['forfeit' => 'waiting'], 'interest_unpaid' => ['interest' => 'unpaid'],
        'inst_late' => ['installment' => 'late'], 'inst_w1' => ['installment' => 'w1'], 'inst_w2' => ['installment' => 'w2'], 'inst_w3' => ['installment' => 'w3'],
        'pending' => ['status' => 'pending_evidence'],
        'mat_w1' => ['maturity' => 'w1'], 'mat_w2' => ['maturity' => 'w2'], 'mat_w3' => ['maturity' => 'w3'],
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        $lines = array_map(fn (array $n) => [
            'key' => $n['key'], 'label' => $n['title'], 'title' => $n['short'], 'count' => $n['count'], 'severity' => $n['tone'], 'hint' => $n['hint'],
            'loans_query' => self::LOANS_QUERY[$n['key']] ?? null, // null = not a loan list (plan_ending: open the subscription screen)
        ], Notices::forShop((int) $user->shop_id));

        return MobileApi::ok([
            'lines' => $lines,
            'total' => count($lines),
            'unseen' => ! $user->notices_seen_on?->isToday(),
            'popup' => Notices::options((int) $user->shop_id)['popup'], // the shop's own switch for showing the card by itself
        ]);
    }

    /** The card was shown today. Touches only the signed-in user's own row; repeating it changes nothing more. */
    public function seen(Request $request)
    {
        User::whereKey($request->user()->getKey())->update(['notices_seen_on' => today()->toDateString()]);

        return MobileApi::ok(['seen' => true]);
    }
}
