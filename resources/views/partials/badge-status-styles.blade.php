{{-- Same badge-status tokens as Reseller Orders call-center workspace. --}}
<style>
    .badge-status {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        font-size: 10px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        padding: 0.28rem 0.55rem;
        border-radius: 4px;
        line-height: 1.2;
        white-space: nowrap;
        background: #e9ecef;
        color: #41464b;
    }

    .badge-status.is-pending { background: rgba(239, 73, 35, 0.12); color: #ef4923; }
    .badge-status.is-confirmed { background: #cff4fc; color: #055160; }
    .badge-status.is-processing { background: #fff3cd; color: #664d03; }
    .badge-status.is-1st-attempt { background: #cfe2ff; color: #084298; }
    .badge-status.is-2nd-attempt { background: #fff3cd; color: #664d03; }
    .badge-status.is-3rd-attempt { background: rgba(239, 73, 35, 0.12); color: #c0391a; }
    .badge-status.is-hold { background: #fff3cd; color: #664d03; }
    .badge-status.is-pending-approval { background: #fff3cd; color: #664d03; }
    .badge-status.is-expiring { background: rgba(239, 73, 35, 0.12); color: #ef4923; }
    .badge-status.is-expired { background: #e9ecef; color: #41464b; }
    .badge-status.is-print,
    .badge-status.is-printed { background: #cfe2ff; color: #084298; }
    .badge-status.is-packing { background: #fff3cd; color: #664d03; }
    .badge-status.is-dispatched { background: #cff4fc; color: #055160; }
    .badge-status.is-delivered { background: #d1e7dd; color: #0f5132; }
    .badge-status.is-returned { background: #fff3cd; color: #664d03; }
    .badge-status.is-cancelled { background: #f8d7da; color: #842029; }
    .badge-status.is-settlement-pending { background: #fff3cd; color: #664d03; }
    .badge-status.is-settled { background: #d1e7dd; color: #0f5132; }
    .badge-status.is-settlement-adjustment { background: #e9ecef; color: #41464b; }
    .badge-status.is-unpaid,
    .badge-status.is-partially-paid,
    .badge-status.is-partially-offset,
    .badge-status.is-partial-and-offset { background: #fff3cd; color: #664d03; }
    .badge-status.is-paid,
    .badge-status.is-offset-settled,
    .badge-status.is-offset-and-paid { background: #d1e7dd; color: #0f5132; }
    .badge-status.is-open { background: #cfe2ff; color: #084298; }
    .badge-status.is-locked { background: #cff4fc; color: #055160; }
    .badge-status.is-closed { background: #e9ecef; color: #41464b; }
    .badge-status.is-active { background: #d1e7dd; color: #0f5132; }
    .badge-status.is-voided { background: #f8d7da; color: #842029; }

    [data-theme="dark"] .badge-status,
    [data-bs-theme="dark"] .badge-status {
        background: rgba(255, 255, 255, 0.08);
        color: #e2e8f0;
    }

    [data-theme="dark"] .badge-status.is-pending,
    [data-theme="dark"] .badge-status.is-3rd-attempt,
    [data-theme="dark"] .badge-status.is-expiring,
    [data-bs-theme="dark"] .badge-status.is-pending,
    [data-bs-theme="dark"] .badge-status.is-3rd-attempt,
    [data-bs-theme="dark"] .badge-status.is-expiring {
        background: rgba(239, 73, 35, 0.18);
        color: #ffb4a2;
    }

    [data-theme="dark"] .badge-status.is-confirmed,
    [data-theme="dark"] .badge-status.is-dispatched,
    [data-theme="dark"] .badge-status.is-locked,
    [data-bs-theme="dark"] .badge-status.is-confirmed,
    [data-bs-theme="dark"] .badge-status.is-dispatched,
    [data-bs-theme="dark"] .badge-status.is-locked {
        background: rgba(13, 202, 240, 0.16);
        color: #7ee7f5;
    }

    [data-theme="dark"] .badge-status.is-processing,
    [data-theme="dark"] .badge-status.is-2nd-attempt,
    [data-theme="dark"] .badge-status.is-hold,
    [data-theme="dark"] .badge-status.is-pending-approval,
    [data-theme="dark"] .badge-status.is-packing,
    [data-theme="dark"] .badge-status.is-returned,
    [data-theme="dark"] .badge-status.is-settlement-pending,
    [data-theme="dark"] .badge-status.is-unpaid,
    [data-theme="dark"] .badge-status.is-partially-paid,
    [data-theme="dark"] .badge-status.is-partially-offset,
    [data-theme="dark"] .badge-status.is-partial-and-offset,
    [data-bs-theme="dark"] .badge-status.is-processing,
    [data-bs-theme="dark"] .badge-status.is-2nd-attempt,
    [data-bs-theme="dark"] .badge-status.is-hold,
    [data-bs-theme="dark"] .badge-status.is-pending-approval,
    [data-bs-theme="dark"] .badge-status.is-packing,
    [data-bs-theme="dark"] .badge-status.is-returned,
    [data-bs-theme="dark"] .badge-status.is-settlement-pending,
    [data-bs-theme="dark"] .badge-status.is-unpaid,
    [data-bs-theme="dark"] .badge-status.is-partially-paid,
    [data-bs-theme="dark"] .badge-status.is-partially-offset,
    [data-bs-theme="dark"] .badge-status.is-partial-and-offset {
        background: rgba(255, 193, 7, 0.18);
        color: #ffd666;
    }

    [data-theme="dark"] .badge-status.is-1st-attempt,
    [data-theme="dark"] .badge-status.is-print,
    [data-theme="dark"] .badge-status.is-printed,
    [data-theme="dark"] .badge-status.is-open,
    [data-bs-theme="dark"] .badge-status.is-1st-attempt,
    [data-bs-theme="dark"] .badge-status.is-print,
    [data-bs-theme="dark"] .badge-status.is-printed,
    [data-bs-theme="dark"] .badge-status.is-open {
        background: rgba(13, 110, 253, 0.18);
        color: #9ec5fe;
    }

    [data-theme="dark"] .badge-status.is-delivered,
    [data-theme="dark"] .badge-status.is-settled,
    [data-theme="dark"] .badge-status.is-paid,
    [data-theme="dark"] .badge-status.is-offset-settled,
    [data-theme="dark"] .badge-status.is-offset-and-paid,
    [data-theme="dark"] .badge-status.is-active,
    [data-bs-theme="dark"] .badge-status.is-delivered,
    [data-bs-theme="dark"] .badge-status.is-settled,
    [data-bs-theme="dark"] .badge-status.is-paid,
    [data-bs-theme="dark"] .badge-status.is-offset-settled,
    [data-bs-theme="dark"] .badge-status.is-offset-and-paid,
    [data-bs-theme="dark"] .badge-status.is-active {
        background: rgba(25, 135, 84, 0.2);
        color: #75d9a5;
    }

    [data-theme="dark"] .badge-status.is-cancelled,
    [data-theme="dark"] .badge-status.is-voided,
    [data-bs-theme="dark"] .badge-status.is-cancelled,
    [data-bs-theme="dark"] .badge-status.is-voided {
        background: rgba(220, 53, 69, 0.2);
        color: #f1aeb5;
    }
</style>
