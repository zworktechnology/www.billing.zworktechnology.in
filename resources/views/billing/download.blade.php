{{-- Takes $fileName. --}}
<div class="dropdown" data-download="{{ $fileName }}" data-image-lib="{{ asset('assets/libs/html-to-image/html-to-image.js') }}?v=2.2.3" data-pdf-lib="{{ asset('assets/libs/jspdf/jspdf.umd.min.js') }}?v=4.2.1">
    <button type="button" class="btn btn-outline" data-bs-toggle="dropdown" aria-expanded="false"><i class="ri-download-2-line"></i> Download</button>
    <div class="dropdown-menu dropdown-menu-end app-menu">
        <button type="button" class="dropdown-item" data-format="pdf"><i class="ri-file-pdf-2-line"></i> PDF</button>
        <button type="button" class="dropdown-item" data-format="jpg"><i class="ri-image-line"></i> JPG</button>
        <button type="button" class="dropdown-item" data-format="png"><i class="ri-image-2-line"></i> PNG</button>
    </div>
</div>
