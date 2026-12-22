{{-- Download and Print, for the A4 paper on the page. Takes $fileName. --}}
@include('billing.download')
<button type="button" class="btn btn-primary" data-print="{{ $fileName }}"><i class="ri-printer-line"></i> Print</button>
