{{-- "Are you sure?" window for every <button data-confirm="Question?" data-confirm-note="What happens" data-confirm-yes="Delete">. Filled in by app.js. --}}
<div class="modal fade" id="confirm-action" tabindex="-1" aria-labelledby="confirm-action-title" aria-describedby="confirm-action-note" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered confirm-box">
        <div class="modal-content">
            <div class="modal-body">
                <span class="confirm-box__icon" aria-hidden="true"><i></i></span>
                <div>
                    <h2 class="confirm-box__title" id="confirm-action-title"></h2>
                    <p class="confirm-box__note" id="confirm-action-note"></p>
                </div>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-outline" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" data-confirm-go></button>
            </div>
        </div>
    </div>
</div>
