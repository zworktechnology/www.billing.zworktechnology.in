{{-- Takes $document (the invoice, or a new one). Inside a customer's page: the customer's name and tabs stay above the invoice. Include after the title and actions. --}}
@if ($inside = \App\Support\DocumentLink::customer())
    @section('header')
        @include('parties.header', ['party' => $inside, 'type' => 'customer', 'module' => 'customers', 'tabs' => \App\Http\Controllers\Parties\CustomerController::visibleTabs(), 'tab' => $document::TAB])
        <div class="page-head">
            <div>
                <a href="{{ \App\Support\DocumentLink::to('index', $document) }}" class="back-link"><i class="ri-arrow-left-line" aria-hidden="true"></i> All {{ strtolower($document::LABEL) }}s</a>
                <h2 class="page-title">@yield('title')</h2>
            </div>
            @yield('actions')
        </div>
    @endsection
@endif
