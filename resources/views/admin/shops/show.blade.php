@extends('admin.layout') @section('title',$shop->name) @section('content')
@php $u=auth('platform_admin')->user(); $suspending=$shop->status==='active'; @endphp
<div class="adm-head"><div><a class="adm-back" href="/admin/shops">← All shops</a><h1>{{ $shop->name }}</h1></div>@include('admin._badge',['s'=>$shop->status])</div>
<section class="adm-panel"><div class="adm-panel-head"><h2>Owner and subscription</h2></div><div class="adm-panel-body"><dl class="adm-dl">
<div><dt>Owner</dt><dd>{{ $owner?->name ?? '—' }}</dd></div><div><dt>Email</dt><dd>{{ $owner?->email ?? '—' }}</dd></div><div><dt>Mobile</dt><dd>{{ $owner?->mobile_number ?? '—' }}</dd></div>
<div><dt>Active staff (limit {{ $shop->staffLimit() === -1 ? 'none' : $shop->staffLimit() }})</dt><dd>{{ $staff }}</dd></div>
<div><dt>Plan</dt><dd>{{ $current?->plan?->code ?? 'No plan' }}</dd></div><div><dt>Status</dt><dd>{{ $current?->status ?? '—' }} · access {{ $shop->hasEdition('dhiran') ? 'yes' : 'no' }}</dd></div>
<div><dt>Referred by</dt><dd>@include('admin._referrer')</dd></div><div><dt>Referred</dt><dd>{{ $shop->approvedReferralCount() }} approved {{ \Illuminate\Support\Str::plural('shop',$shop->approvedReferralCount()) }}</dd></div><div><dt>Ends</dt><dd>{{ $current?->ends_at?->format('d M Y') ?? '—' }}</dd></div><div><dt>Grace ends</dt><dd>{{ $current?->grace_ends_at?->format('d M Y') ?? '—' }}</dd></div></dl></div></section>
@if($u->isSuperAdmin())
<section class="adm-panel"><div class="adm-panel-head"><h2>Reset owner password</h2><p>For the account used to create this shop and sign in as its owner. Staff logins, roles and shop data stay unchanged.</p></div><div class="adm-panel-body">
@if($resetOwner)
<p>Owner login: <strong>{{ $resetOwner->email ?: $resetOwner->mobile_number }}</strong>. Reset only after verifying the owner's request. Existing owner sessions and reset links will stop working.</p>
<form action="/admin/shops/{{ $shop->id }}/owner-password" method="post" data-once>@csrf<input type="hidden" name="_form" value="owner-password"><div class="adm-grid">
@include('admin._field',['name'=>'password','label'=>'New owner password','type'=>'password','form'=>'owner-password','req'=>true,'help'=>'At least 12 characters. Share it securely with the owner.','attrs'=>['required'=>'required','minlength'=>'12','autocomplete'=>'new-password']])
@include('admin._field',['name'=>'password_confirmation','label'=>'Confirm new owner password','type'=>'password','form'=>'owner-password','attrs'=>['required'=>'required','minlength'=>'12','autocomplete'=>'new-password']])
@include('admin._field',['name'=>'current_password','label'=>'Your admin password','type'=>'password','form'=>'owner-password','req'=>true,'attrs'=>['required'=>'required','autocomplete'=>'current-password']])
@include('admin._field',['name'=>'reason','label'=>'Reason for reset','form'=>'owner-password','req'=>true,'attrs'=>['required'=>'required','maxlength'=>'500']])
</div><div class="adm-actions"><button class="adm-btn" type="submit">Reset owner password</button></div></form>
@else
<p>A single owner login could not be identified. Password reset is unavailable until this shop's owner account is checked.</p>
@endif
</div></section>
@endif
@if($u->hasPermission('can_suspend_shop'))<section class="adm-panel {{ $suspending ? 'adm-panel--danger' : '' }}"><div class="adm-panel-head"><h2>{{ $suspending ? 'Suspend shop' : 'Activate shop' }}</h2><p>{{ $suspending ? 'The owner and staff are locked out of this shop until it is activated again. Data is kept.' : 'Restores access for the owner and staff.' }}</p>@if(!$suspending && $shop->suspension_reason)<p><strong>Suspended reason:</strong> {{ $shop->suspension_reason }}@if($shop->suspended_at) ({{ $shop->suspended_at->format('d M Y') }})@endif</p>@endif</div><div class="adm-panel-body"><form action="/admin/shops/{{ $shop->id }}" method="post">@csrf @method('PATCH')<input type="hidden" name="_form" value="status"><input type="hidden" name="status" value="{{ $suspending ? 'suspended' : 'active' }}">
@include('admin._field',['name'=>'reason','label'=>$suspending ? 'Reason (the shop will see this)' : 'Reason','form'=>'status','attrs'=>['required'=>'required','maxlength'=>'500']])
<div class="adm-actions"><button type="submit" class="adm-btn {{ $suspending ? 'adm-btn--danger' : '' }}">{{ $suspending ? 'Suspend' : 'Activate' }}</button></div></form></div></section>@endif
@if($u->hasPermission('can_manage_subscriptions') && $shop->status==='active')<section class="adm-panel"><div class="adm-panel-head"><h2>Extend by one year</h2><p>Adds one year to the end of the current access (or from today if it already ended).</p></div><div class="adm-panel-body"><form method="post" action="/admin/shops/{{ $shop->id }}/extend" data-once>@csrf<button type="submit" class="adm-btn">Extend 1 year</button></form></div></section>@endif
@if($u->hasPermission('can_manage_subscriptions'))<section class="adm-panel"><div class="adm-panel-head"><h2>Grant or extend</h2><p>Sets the shop's access term. No payment is taken.</p></div><div class="adm-panel-body"><form action="/admin/shops/{{ $shop->id }}/subscription" method="post">@csrf<input type="hidden" name="_form" value="grant"><div class="adm-grid">
@include('admin._field',['name'=>'plan','label'=>'Plan','form'=>'grant','options'=>$plans->mapWithKeys(fn($p)=>[$p->code=>$p->code])->all(),'value'=>$current?->plan?->code])
@include('admin._field',['name'=>'billing_cycle','label'=>'Billing cycle','form'=>'grant','options'=>['monthly'=>'monthly','yearly'=>'yearly'],'value'=>$current?->billing_cycle])
@include('admin._field',['name'=>'ends_at','label'=>'Ends on','type'=>'date','form'=>'grant','value'=>$current?->ends_at?->toDateString() ?? today()->addMonth()->toDateString(),'attrs'=>['required'=>'required']])
@include('admin._field',['name'=>'reason','label'=>'Reason','form'=>'grant','attrs'=>['required'=>'required','maxlength'=>'500']])
</div><div class="adm-actions"><button type="submit" class="adm-btn">Save subscription</button></div></form></div></section>
@if($current)<section class="adm-panel adm-panel--danger"><div class="adm-panel-head"><h2>Terminate subscription</h2><p>Access ends immediately for this shop. You can grant a new subscription afterwards.</p></div><div class="adm-panel-body"><form action="/admin/shops/{{ $shop->id }}/subscription/terminate" method="post" data-rq-confirm="Terminate this shop's subscription? Access ends immediately.">@csrf<input type="hidden" name="_form" value="terminate">
@include('admin._field',['name'=>'reason','label'=>'Reason to terminate','form'=>'terminate','attrs'=>['required'=>'required','maxlength'=>'500']])
<div class="adm-actions"><button type="submit" class="adm-btn adm-btn--danger">Terminate subscription</button></div></form></div></section>@endif
@endif
<section class="adm-panel"><div class="adm-panel-head"><h2>Subscription history</h2></div><div class="adm-tablewrap"><table class="adm-table"><thead><tr><th>When</th><th>Event</th><th>Detail</th></tr></thead><tbody>@forelse($events as $e)<tr><td data-label="When" class="num">{{ $e->created_at->format('d M Y H:i') }}</td><td data-label="Event" class="adm-key">{{ $e->event_type }}</td><td data-label="Detail"><div>{{ $e->reason ?: '—' }}@if($e->after)<details><summary>Changes</summary><pre class="adm-json">{{ json_encode($e->after,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) }}</pre></details>@endif</div></td></tr>@empty<tr><td colspan="3" class="adm-empty"><strong>No events yet</strong>Grants, extensions and terminations appear here.</td></tr>@endforelse</tbody></table></div></section>
@endsection
