<form method="POST" action="{{ route('account.two-factor.main') }}" data-submit-once>
    @csrf
    @method('PATCH')
    <input type="hidden" name="method" value="{{ $method->value }}">
    <button type="submit" class="btn btn-outline btn-sm" aria-label="Make {{ $method->label() }} the main method">Make main</button>
</form>
