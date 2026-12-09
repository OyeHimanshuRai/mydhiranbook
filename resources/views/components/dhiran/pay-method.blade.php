{{-- The payment-method select every money dialog shares (cash, UPI, card, bank transfer). The clerk must choose: there is no default, so a cash
     entry is never booked by a hurried click. The server requires it too (DhiranController::METHOD_RULE). --}}
@props(['id', 'label' => 'Payment Method', 'autofocus' => false])
<div>
    <label for="{{ $id }}">{{ $label }} <x-req /></label>
    <x-ui.select :id="$id" name="payment_method" :invalid="false" required aria-required="true" class="dh-form-control dh-native-select dd-input" :autofocus="$autofocus ? true : null">
        <option value="">Choose method</option>
        <option value="cash">Cash</option>
        <option value="upi">UPI</option>
        <option value="card">Card</option>
        <option value="bank_transfer">Bank Transfer</option>
    </x-ui.select>
</div>
