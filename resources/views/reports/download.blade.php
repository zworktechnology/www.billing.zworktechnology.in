{{-- Downloads the list, with the filters that are open, as a PDF. This page stays open; see invoice-download.js.
     Takes $route (the report), $keep (the filters) and $everywhere. --}}
<a href="{{ route($route, ['branch' => $everywhere ? 'all' : 'this', 'download' => 'pdf'] + $keep) }}" class="btn btn-outline"><i class="ri-download-2-line"></i> Download report</a>
