<div class="modal fade" id="ongoingOrderTrackingModal" tabindex="-1" aria-labelledby="ongoingOrderTrackingModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 rounded-10">
            <div class="modal-header border-bottom">
                <div>
                    <h5 class="modal-title fs-18 mb-1" id="ongoingOrderTrackingModalTitle">Track Order</h5>
                    <p class="fs-13 text-muted mb-0" id="ongoingTrackingSubtitle">Live courier tracking details</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-20">
                <div id="ongoingTrackingLoading" class="text-center py-5 d-none" role="status" aria-live="polite">
                    <div class="spinner-border text-primary mb-3" role="status"></div>
                    <div class="fs-14 text-muted">Fetching live tracking updates from courier...</div>
                </div>

                <div id="ongoingTrackingError" class="d-none" role="alert">
                    <div class="alert alert-warning border mb-0">
                        <div class="d-flex align-items-start gap-2">
                            <span class="material-symbols-outlined mt-1" style="font-size: 20px;" aria-hidden="true">warning</span>
                            <div class="flex-grow-1">
                                <div class="fw-semibold fs-14 mb-1">Tracking temporarily unavailable</div>
                                <p class="fs-13 mb-0" id="ongoingTrackingErrorMessage"></p>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="ongoingTrackingContent" class="d-none">
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <div class="fs-12 text-muted mb-1">Order Reference</div>
                            <div class="fs-15 fw-semibold" id="ongoingTrackingOrderNumber">—</div>
                        </div>
                        <div class="col-md-4">
                            <div class="fs-12 text-muted mb-1">Courier</div>
                            <div class="fs-15 fw-semibold" id="ongoingTrackingCourier">—</div>
                            <div class="fs-12 text-muted" id="ongoingTrackingService"></div>
                        </div>
                        <div class="col-md-4">
                            <div class="fs-12 text-muted mb-1">Waybill / Tracking Number</div>
                            <div class="fs-15 fw-semibold" id="ongoingTrackingWaybill">—</div>
                        </div>
                        <div class="col-md-4">
                            <div class="fs-12 text-muted mb-1">Courier Tracking Status</div>
                            <div id="ongoingTrackingCourierStatus">—</div>
                        </div>
                        <div class="col-md-4">
                            <div class="fs-12 text-muted mb-1">ERP Order Status</div>
                            <div id="ongoingTrackingErpStatus">—</div>
                        </div>
                        <div class="col-md-4">
                            <div class="fs-12 text-muted mb-1">Last Carrier Update</div>
                            <div class="fs-14 fw-medium" id="ongoingTrackingLastUpdated">—</div>
                            <div class="fs-12 text-muted" id="ongoingTrackingLastUpdatedAgo"></div>
                        </div>
                        <div class="col-md-4 d-none" id="ongoingTrackingEtaWrap">
                            <div class="fs-12 text-muted mb-1">Estimated Delivery</div>
                            <div class="fs-14 fw-medium" id="ongoingTrackingEta">—</div>
                        </div>
                    </div>

                    <div class="border-top pt-3">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h6 class="fs-15 fw-semibold mb-0">Tracking Timeline</h6>
                            <span class="fs-12 text-muted" id="ongoingTrackingOrderHint">Newest first</span>
                        </div>

                        <div id="ongoingTrackingEmpty" class="text-center py-4 bg-light rounded-8 d-none">
                            <span class="material-symbols-outlined text-muted mb-2" style="font-size: 32px;" aria-hidden="true">local_shipping</span>
                            <div class="fw-semibold fs-14 mb-1">No tracking events yet</div>
                            <p class="fs-13 text-muted mb-0">The courier has not recorded any scan events for this waybill yet.</p>
                        </div>

                        <div id="ongoingTrackingTimeline" class="d-flex flex-column gap-3"></div>
                    </div>
                </div>
            </div>

            <div class="modal-footer border-top">
                <button type="button" class="btn btn-primary text-white d-none" id="ongoingTrackingRetryBtn">Retry</button>
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
