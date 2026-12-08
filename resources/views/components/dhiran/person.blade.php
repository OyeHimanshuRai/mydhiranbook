@props(['customer' => null, 'empty' => '---'])
@if($customer)<span class="dh-person"><x-customer-avatar :customer="$customer" class="customer-avatar--sm" /><span class="dh-person-name">{{ $customer->name }}</span></span>@else{{ $empty }}@endif
