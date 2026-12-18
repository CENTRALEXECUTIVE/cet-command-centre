{{-- Account details, shared by "New business account" and "Edit details". --}}
@php $a = $account ?? null; @endphp
<div class="grid grid-2">
    <div class="field"><label for="name">Company name <span class="req">*</span></label>
        <input id="name" name="name" required value="{{ old('name', $a?->name) }}">@error('name')<div class="error">{{ $message }}</div>@enderror</div>
    <div class="field"><label for="company_number">Companies House number</label>
        <input id="company_number" name="company_number" value="{{ old('company_number', $a?->company_number) }}"></div>
    <div class="field"><label for="billing_email">Invoices go to (email)</label>
        <input id="billing_email" name="billing_email" type="email" value="{{ old('billing_email', $a?->billing_email) }}" placeholder="{{ $a ? '' : 'Blank = the main contact\'s email' }}">@error('billing_email')<div class="error">{{ $message }}</div>@enderror</div>
    <div class="field"><label for="phone">Company phone</label>
        <input id="phone" name="phone" value="{{ old('phone', $a?->phone) }}"></div>
    <div class="field"><label for="vat_number">VAT number</label>
        <input id="vat_number" name="vat_number" value="{{ old('vat_number', $a?->vat_number) }}"></div>
    <div class="field"><label for="payment_terms_days">Payment terms (days) <span class="req">*</span></label>
        <input id="payment_terms_days" name="payment_terms_days" type="number" min="0" max="120" required value="{{ old('payment_terms_days', $a?->payment_terms_days ?? 30) }}"></div>
</div>
<div class="field"><label for="billing_address">Billing address <span class="req">*</span></label>
    <textarea id="billing_address" name="billing_address" rows="3" required>{{ old('billing_address', $a?->billing_address) }}</textarea>@error('billing_address')<div class="error">{{ $message }}</div>@enderror</div>
<div class="field"><label><input type="hidden" name="cost_code_required" value="0"><input type="checkbox" name="cost_code_required" value="1" @checked(old('cost_code_required', $a?->cost_code_required))> Ask for a cost code / PO on their bookings</label></div>
<div class="field"><label for="notes">Notes (office only)</label>
    <textarea id="notes" name="notes" rows="2">{{ old('notes', $a?->notes) }}</textarea></div>
