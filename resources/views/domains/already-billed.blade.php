@use('App\Models\Domain')
@use('App\Support\Money')

{{-- Asks which bill the renewal is on. $payable: this customer's bills, newest first. --}}
@php($chosen = old('bill', $payable->isEmpty() ? 'other' : ''))
<div class="modal fade" id="already-billed" tabindex="-1" aria-labelledby="already-billed-title" aria-hidden="true" @if ($errors->any()) data-open @endif>
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('domains.mark', $domain) }}" class="modal-content" data-submit-once novalidate>
            @csrf
            <div class="modal-body party-form">
                <h2 class="panel__title" id="already-billed-title">Already billed</h2>
                <p class="panel__desc mb-3">Choose the bill for this renewal. The reminder goes away until next year.</p>

                <div class="choice-grid mb-3">
                    @foreach ($toBill as $service)
                        @php($due = $domain->nextDue($service)->format('Y-m-d'))
                        <label class="choice">
                            <input type="checkbox" name="renew[{{ $service }}]" value="{{ $due }}" data-service="{{ $service }}" @checked(old("renew.{$service}") === $due)>
                            <span><strong>{{ Domain::SERVICES[$service] }}</strong><small>Renews {{ $domain->nextDue($service)->format('d M Y') }}</small></span>
                        </label>
                    @endforeach
                </div>
                @error('renew') <div class="invalid-feedback d-block mb-3">{{ $message }}</div> @enderror

                <div class="mb-3">
                    <label for="billed_with" class="form-label">Bill number <span class="text-danger">*</span></label>
                    <select id="billed_with" name="bill" class="form-select @error('bill') is-invalid @enderror" data-empty="No bill found">
                        <option value="">Choose the bill</option>
                        @foreach ($payable as $document)
                            <option value="{{ $document->uid }}" data-note="{{ $document::LABEL }} · {{ $document->invoice_date->format('d M Y') }} · {{ Money::inr($document->net) }}" @selected($chosen === $document->uid)>{{ $document->number }}</option>
                        @endforeach
                        <option value="other" data-note="Type its number" @selected($chosen === 'other')>Bill made outside this software</option>
                    </select>
                    @error('bill') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div @class(['mb-3', 'd-none' => $chosen !== 'other']) data-other-bill>
                    <label for="bill_number" class="form-label">Number on that bill <span class="text-danger">*</span></label>
                    <input type="text" id="bill_number" name="bill_number" value="{{ old('bill_number') }}" maxlength="60" autocomplete="off" class="form-control @error('bill_number') is-invalid @enderror">
                    @error('bill_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <label class="form-check mt-3 mb-0"><input type="checkbox" class="form-check-input" name="paid" value="1" @checked(old('paid'))> <span class="form-check-label">The customer already paid it</span></label>
                </div>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-outline" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>
