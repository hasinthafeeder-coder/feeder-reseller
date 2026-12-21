<script>
(function () {
    'use strict';

    const page = document.getElementById('resellerOngoingOrdersPage');
    if (!page) {
        return;
    }

    const tableBody = document.getElementById('ongoingOrdersTableBody');
    const resultsMeta = document.getElementById('ongoingOrdersResultsMeta');
    const paginationHost = document.getElementById('ongoingOrdersPaginationHost');
    const filterForm = document.getElementById('ongoingOrdersFilterForm');
    const searchInput = document.getElementById('ongoingFilterSearch');
    const statusSelect = document.getElementById('ongoingFilterStatus');
    const productSelect = document.getElementById('ongoingFilterProduct');
    const courierSelect = document.getElementById('ongoingFilterCourier');
    const dateFromInput = document.getElementById('ongoingFilterDateFrom');
    const dateToInput = document.getElementById('ongoingFilterDateTo');
    const clearBtn = document.getElementById('ongoingOrdersClearFilters');
    const resetBtn = document.getElementById('ongoingOrdersResetFilters');
    const statusChips = Array.from(page.querySelectorAll('#ongoingStatusChips .filter-chip'));
    const summaryCards = Array.from(page.querySelectorAll('.ongoing-summary-card[data-status-filter]'));
    const alertHost = document.getElementById('ongoingOrdersAlertHost');

    let workspaceOrders = [];
    try {
        workspaceOrders = JSON.parse(page.dataset.orders || '[]');
    } catch (error) {
        workspaceOrders = [];
    }

    const state = {
        page: 1,
        perPage: parseInt(page.dataset.perPage || '25', 10) || 25,
        filters: {
            search: '',
            status: '',
            product_id: '',
            courier_id: '',
            date_from: '',
            date_to: '',
        },
    };

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function showAlert(type, message) {
        if (!alertHost) {
            return;
        }
        alertHost.className = 'alert alert-' + type;
        alertHost.textContent = message;
        alertHost.classList.remove('d-none');
    }

    function clearAlert() {
        if (!alertHost) {
            return;
        }
        alertHost.classList.add('d-none');
        alertHost.textContent = '';
    }

    function statusBadge(status) {
        const value = String(status || '').toUpperCase();
        const css = value.toLowerCase().replace(/_/g, '-');
        return '<span class="badge-status is-' + escapeHtml(css) + '">' + escapeHtml(value || '—') + '</span>';
    }

    function formatCod(order) {
        const amount = order.cod_amount;
        if (amount === null || amount === undefined || amount === '') {
            return '—';
        }
        const code = order.currency_code ? (escapeHtml(order.currency_code) + ' ') : '';
        return code + escapeHtml(amount);
    }

    function emptyMessage() {
        const hasSearch = Boolean(state.filters.search);
        const hasProduct = Boolean(state.filters.product_id);
        const hasCourier = Boolean(state.filters.courier_id);
        const hasDates = Boolean(state.filters.date_from || state.filters.date_to);

        if (hasSearch || hasProduct || hasCourier || hasDates) {
            return page.dataset.emptyMessageSearch || 'No ongoing orders match your filters.';
        }

        const status = String(state.filters.status || '').toUpperCase();
        if (status === 'PRINT') {
            return page.dataset.emptyMessagePrint || 'No orders are currently waiting for printing.';
        }
        if (status === 'PRINTED') {
            return page.dataset.emptyMessagePrinted || 'No printed orders are waiting for packing.';
        }
        if (status === 'PACKING') {
            return page.dataset.emptyMessagePacking || 'No orders are currently being packed.';
        }
        if (status === 'DISPATCHED') {
            return page.dataset.emptyMessageDispatched || 'No dispatched orders are currently in progress.';
        }

        return page.dataset.emptyMessageAll || 'No orders are currently in fulfillment.';
    }

    function readFiltersFromForm() {
        const formData = new FormData(filterForm);
        state.filters = {
            search: (formData.get('search') || '').toString().trim(),
            status: (formData.get('status') || '').toString(),
            product_id: (formData.get('product_id') || '').toString(),
            courier_id: (formData.get('courier_id') || '').toString(),
            date_from: (formData.get('date_from') || '').toString(),
            date_to: (formData.get('date_to') || '').toString(),
        };
    }

    function syncStatusUi() {
        const active = String(state.filters.status || '').toUpperCase();

        statusChips.forEach(function (chip) {
            const chipStatus = String(chip.dataset.statusChip || '').toUpperCase();
            const isActive = chipStatus === active;
            chip.classList.toggle('is-active', isActive);
        });

        summaryCards.forEach(function (card) {
            const cardStatus = String(card.dataset.statusFilter || '').toUpperCase();
            const isActive = active !== '' && cardStatus === active;
            card.classList.toggle('is-active', isActive);
            card.setAttribute('aria-pressed', isActive ? 'true' : 'false');
        });

        if (statusSelect) {
            statusSelect.value = state.filters.status || '';
        }
    }

    function setStatusFilter(status) {
        state.filters.status = status || '';
        state.page = 1;
        syncStatusUi();
        render();
    }

    function matchesFilters(order) {
        const search = state.filters.search.toLowerCase();
        if (search) {
            const haystack = [
                order.order_number,
                order.customer_name,
                order.primary_phone,
                order.waybill,
                order.product,
            ].join(' ').toLowerCase();

            if (!haystack.includes(search)) {
                return false;
            }
        }

        if (state.filters.status && String(order.status).toUpperCase() !== state.filters.status.toUpperCase()) {
            return false;
        }

        if (state.filters.product_id && !orderMatchesId(order, state.filters.product_id, 'product_id', 'product_ids')) {
            return false;
        }

        if (state.filters.courier_id && !orderMatchesId(order, state.filters.courier_id, 'courier_id', null)) {
            return false;
        }

        const orderDate = order.updated_date || '';
        if (state.filters.date_from && orderDate && orderDate < state.filters.date_from) {
            return false;
        }
        if (state.filters.date_to && orderDate && orderDate > state.filters.date_to) {
            return false;
        }

        return true;
    }

    function orderMatchesId(order, wanted, field, listField) {
        const value = String(wanted || '');
        if (!value) {
            return true;
        }
        if (listField && Array.isArray(order[listField]) && order[listField].map(String).indexOf(value) !== -1) {
            return true;
        }
        return String(order[field] || '') === value;
    }

    function filteredOrders() {
        return workspaceOrders.filter(matchesFilters);
    }

    function renderRows(orders) {
        if (!orders.length) {
            tableBody.innerHTML =
                '<tr><td colspan="10" class="text-center text-muted py-5">' +
                '<div class="empty-state mb-0">' +
                '<span class="material-symbols-outlined">inventory_2</span>' +
                '<h4 class="fs-16 mt-2 mb-1">No ongoing orders</h4>' +
                '<p class="mb-0">' + escapeHtml(emptyMessage()) + '</p>' +
                '</div></td></tr>';
            return;
        }

        tableBody.innerHTML = orders.map(function (order) {
            let trackActionHtml = '';

            if (order.can_track_order && order.track_order_url) {
                trackActionHtml =
                    '<button type="button" ' +
                    'class="bg-transparent p-0 border-0 d-inline-flex align-items-center order-track-btn" ' +
                    'data-bs-toggle="tooltip" data-bs-placement="top" ' +
                    'data-bs-title="Track Order" ' +
                    'title="Track Order" aria-label="Track Order" ' +
                    'data-tracking-url="' + escapeHtml(order.track_order_url) + '" ' +
                    'data-order-number="' + escapeHtml(order.order_number || '') + '" ' +
                    'data-waybill="' + escapeHtml(order.waybill || '') + '">' +
                    '<i class="material-symbols-outlined fs-16 fw-normal text-success">local_shipping</i></button>';
            }

            let ticketActionsHtml = '';

            if (order.view_ticket_url) {
                const activeCount = Number(order.active_ticket_count || 0);
                const viewTitle = activeCount > 1
                    ? ('View Active Tickets (' + activeCount + ')')
                    : ('View Ticket' + (order.active_ticket_reference ? (' (' + order.active_ticket_reference + ')') : ''));

                ticketActionsHtml +=
                    '<a href="' + escapeHtml(order.view_ticket_url) + '" ' +
                    'class="bg-transparent p-0 border-0 d-inline-flex align-items-center text-decoration-none order-view-ticket-btn" ' +
                    'data-bs-toggle="tooltip" data-bs-placement="top" ' +
                    'data-bs-title="' + escapeHtml(viewTitle) + '" ' +
                    'title="' + escapeHtml(viewTitle) + '" ' +
                    'aria-label="' + escapeHtml(viewTitle) + '">' +
                    '<i class="material-symbols-outlined fs-16 fw-normal text-info">confirmation_number</i></a>';
            }

            if (order.can_create_ticket && order.create_ticket_url) {
                const createTitle = 'Create Courier Ticket';

                ticketActionsHtml +=
                    '<a href="' + escapeHtml(order.create_ticket_url) + '" ' +
                    'class="bg-transparent p-0 border-0 d-inline-flex align-items-center text-decoration-none order-create-ticket-btn" ' +
                    'data-bs-toggle="tooltip" data-bs-placement="top" ' +
                    'data-bs-title="' + escapeHtml(createTitle) + '" ' +
                    'title="' + escapeHtml(createTitle) + '" ' +
                    'aria-label="' + escapeHtml(createTitle) + '">' +
                    '<i class="material-symbols-outlined fs-16 fw-normal text-danger">support_agent</i></a>';
            }

            return '<tr>' +
                '<td><div class="order-number">' + escapeHtml(order.order_number || '—') + '</div></td>' +
                '<td><div class="customer-name">' + escapeHtml(order.customer_name || '—') + '</div></td>' +
                '<td>' + escapeHtml(order.primary_phone || '—') + '</td>' +
                '<td>' + escapeHtml(order.product || '—') + '</td>' +
                '<td>' + escapeHtml(order.courier || '—') + '</td>' +
                '<td>' + escapeHtml(order.waybill || '—') + '</td>' +
                '<td><div class="amount-value">' + formatCod(order) + '</div></td>' +
                '<td>' + statusBadge(order.status) + '</td>' +
                '<td>' + escapeHtml(order.updated_at || '—') + '</td>' +
                '<td class="text-center">' +
                '<div class="d-flex justify-content-center align-items-center" style="gap: 12px;">' +
                '<button type="button" class="bg-transparent p-0 border-0 order-view-btn" ' +
                'data-bs-toggle="tooltip" data-bs-placement="top" data-bs-title="View Order" ' +
                'title="View Order" aria-label="View Order" ' +
                'data-order-number="' + escapeHtml(order.order_number || '') + '" ' +
                'data-detail-url="' + escapeHtml(order.detail_url || '') + '">' +
                '<i class="material-symbols-outlined fs-16 fw-normal text-primary">visibility</i></button>' +
                trackActionHtml +
                ticketActionsHtml +
                '</div></td></tr>';
        }).join('');

        if (window.bootstrap && window.bootstrap.Tooltip) {
            tableBody.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
                window.bootstrap.Tooltip.getOrCreateInstance(el);
            });
        }
    }

    function renderPagination(total, currentPage, perPage) {
        if (!paginationHost) {
            return;
        }

        if (total === 0) {
            paginationHost.innerHTML = '';
            if (resultsMeta) {
                resultsMeta.textContent = '';
            }
            return;
        }

        const lastPage = Math.max(1, Math.ceil(total / perPage));
        const safePage = Math.min(Math.max(currentPage, 1), lastPage);
        const from = ((safePage - 1) * perPage) + 1;
        const to = Math.min(safePage * perPage, total);

        if (resultsMeta) {
            resultsMeta.textContent = 'Showing ' + from + '–' + to + ' of ' + total + ' ongoing orders';
        }

        paginationHost.innerHTML =
            '<div class="orders-pagination">' +
            '<div class="orders-pagination-meta">Showing ' + from + '–' + to + ' of ' + total + ' ongoing orders</div>' +
            '<div class="orders-pagination-actions">' +
            '<button type="button" class="btn btn-sm btn-light border" data-page-nav="prev"' +
            (safePage <= 1 ? ' disabled' : '') + '>Previous</button>' +
            '<span class="orders-pagination-meta">Page ' + safePage + ' of ' + lastPage + '</span>' +
            '<button type="button" class="btn btn-sm btn-light border" data-page-nav="next"' +
            (safePage >= lastPage ? ' disabled' : '') + '>Next</button>' +
            '</div></div>';

        state.page = safePage;
    }

    function render() {
        const filtered = filteredOrders();
        const lastPage = Math.max(1, Math.ceil(filtered.length / state.perPage));
        if (state.page > lastPage) {
            state.page = lastPage;
        }

        const start = (state.page - 1) * state.perPage;
        const pageRows = filtered.slice(start, start + state.perPage);

        renderRows(pageRows);
        renderPagination(filtered.length, state.page, state.perPage);
        syncStatusUi();
    }

    function applyFormFilters(resetPage) {
        readFiltersFromForm();
        if (resetPage) {
            state.page = 1;
        }
        clearAlert();
        render();
    }

    filterForm.addEventListener('submit', function (event) {
        event.preventDefault();
        applyFormFilters(true);
    });

    [statusSelect, productSelect, courierSelect, dateFromInput, dateToInput].forEach(function (el) {
        if (!el) {
            return;
        }
        el.addEventListener('change', function () {
            applyFormFilters(true);
        });
    });

    statusChips.forEach(function (chip) {
        chip.addEventListener('click', function () {
            setStatusFilter(chip.dataset.statusChip || '');
        });
    });

    summaryCards.forEach(function (card) {
        card.addEventListener('click', function () {
            const next = String(card.dataset.statusFilter || '');
            const current = String(state.filters.status || '');
            setStatusFilter(current === next ? '' : next);
        });
    });

    if (clearBtn) {
        clearBtn.addEventListener('click', function () {
            searchInput.value = '';
            applyFormFilters(true);
        });
    }

    if (resetBtn) {
        resetBtn.addEventListener('click', function () {
            filterForm.reset();
            state.filters = {
                search: '',
                status: '',
                product_id: '',
                courier_id: '',
                date_from: '',
                date_to: '',
            };
            state.page = 1;
            clearAlert();
            render();
        });
    }

    if (paginationHost) {
        paginationHost.addEventListener('click', function (event) {
            const btn = event.target.closest('[data-page-nav]');
            if (!btn || btn.disabled) {
                return;
            }
            const dir = btn.getAttribute('data-page-nav');
            if (dir === 'prev') {
                state.page -= 1;
            } else if (dir === 'next') {
                state.page += 1;
            }
            render();
        });
    }

    const trackingModalEl = document.getElementById('ongoingOrderTrackingModal');
    const trackingLoadingEl = document.getElementById('ongoingTrackingLoading');
    const trackingErrorEl = document.getElementById('ongoingTrackingError');
    const trackingErrorMsgEl = document.getElementById('ongoingTrackingErrorMessage');
    const trackingContentEl = document.getElementById('ongoingTrackingContent');
    const trackingSubtitleEl = document.getElementById('ongoingTrackingSubtitle');
    const trackingOrderNumberEl = document.getElementById('ongoingTrackingOrderNumber');
    const trackingCourierEl = document.getElementById('ongoingTrackingCourier');
    const trackingServiceEl = document.getElementById('ongoingTrackingService');
    const trackingWaybillEl = document.getElementById('ongoingTrackingWaybill');
    const trackingCourierStatusEl = document.getElementById('ongoingTrackingCourierStatus');
    const trackingErpStatusEl = document.getElementById('ongoingTrackingErpStatus');
    const trackingLastUpdatedEl = document.getElementById('ongoingTrackingLastUpdated');
    const trackingLastUpdatedAgoEl = document.getElementById('ongoingTrackingLastUpdatedAgo');
    const trackingEtaWrapEl = document.getElementById('ongoingTrackingEtaWrap');
    const trackingEtaEl = document.getElementById('ongoingTrackingEta');
    const trackingEmptyEl = document.getElementById('ongoingTrackingEmpty');
    const trackingTimelineEl = document.getElementById('ongoingTrackingTimeline');
    const trackingOrderHintEl = document.getElementById('ongoingTrackingOrderHint');
    const trackingRetryBtn = document.getElementById('ongoingTrackingRetryBtn');

    let activeTrackingContext = null;

    function trackingBadgeHtml(label, hexColor) {
        const safeLabel = escapeHtml(label || 'Unknown');
        if (hexColor && /^#[0-9A-Fa-f]{3,8}$/.test(hexColor)) {
            return '<span class="badge rounded-pill px-2 py-1 text-white" style="background-color: ' + escapeHtml(hexColor) + ';">' + safeLabel + '</span>';
        }
        return '<span class="badge bg-secondary-subtle text-secondary rounded-pill px-2 py-1">' + safeLabel + '</span>';
    }

    function setTrackingViewState(mode, errorMessage, retryable) {
        if (trackingLoadingEl) {
            trackingLoadingEl.classList.toggle('d-none', mode !== 'loading');
        }
        if (trackingErrorEl) {
            trackingErrorEl.classList.toggle('d-none', mode !== 'error');
        }
        if (trackingContentEl) {
            trackingContentEl.classList.toggle('d-none', mode !== 'content');
        }
        if (trackingErrorMsgEl && mode === 'error') {
            trackingErrorMsgEl.textContent = errorMessage || 'Tracking is temporarily unavailable. Please try again shortly.';
        }
        if (trackingRetryBtn) {
            trackingRetryBtn.classList.toggle('d-none', !(mode === 'error' && retryable));
        }
    }

    function renderTrackingPayload(data) {
        const orderInfo = data.order || {};
        const tracking = data.tracking || {};

        if (trackingOrderNumberEl) {
            trackingOrderNumberEl.textContent = orderInfo.order_number || '—';
        }
        if (trackingCourierEl) {
            trackingCourierEl.textContent = tracking.courier_name || '—';
        }
        if (trackingServiceEl) {
            trackingServiceEl.textContent = tracking.service_name || '';
        }
        if (trackingWaybillEl) {
            trackingWaybillEl.textContent = tracking.tracking_number || '—';
        }
        if (trackingCourierStatusEl) {
            trackingCourierStatusEl.innerHTML = trackingBadgeHtml(tracking.current_status, tracking.current_status_color);
        }
        if (trackingErpStatusEl) {
            trackingErpStatusEl.innerHTML = statusBadge(orderInfo.erp_status || '');
        }
        if (trackingLastUpdatedEl) {
            trackingLastUpdatedEl.textContent = tracking.last_updated_at_formatted || '—';
        }
        if (trackingLastUpdatedAgoEl) {
            trackingLastUpdatedAgoEl.textContent = tracking.last_updated_ago || '';
        }
        if (trackingEtaWrapEl && trackingEtaEl) {
            if (tracking.estimated_delivery_date) {
                trackingEtaEl.textContent = tracking.estimated_delivery_date;
                trackingEtaWrapEl.classList.remove('d-none');
            } else {
                trackingEtaEl.textContent = '—';
                trackingEtaWrapEl.classList.add('d-none');
            }
        }

        const events = Array.isArray(tracking.events) ? tracking.events : [];
        if (trackingOrderHintEl) {
            trackingOrderHintEl.classList.toggle('d-none', events.length === 0);
        }

        if (!events.length) {
            if (trackingEmptyEl) {
                trackingEmptyEl.classList.remove('d-none');
            }
            if (trackingTimelineEl) {
                trackingTimelineEl.innerHTML = '';
            }
            return;
        }

        if (trackingEmptyEl) {
            trackingEmptyEl.classList.add('d-none');
        }

        if (trackingTimelineEl) {
            trackingTimelineEl.innerHTML = events.map(function (ev, idx) {
                const metaParts = [];
                if (ev.occurred_at_formatted) {
                    metaParts.push(escapeHtml(ev.occurred_at_formatted));
                }
                if (ev.relative_time) {
                    metaParts.push('(' + escapeHtml(ev.relative_time) + ')');
                }
                const detailParts = [];
                if (ev.location) {
                    detailParts.push('<div class="fs-13 text-body mt-1"><strong>Location:</strong> ' + escapeHtml(ev.location) + '</div>');
                }
                if (ev.remarks) {
                    detailParts.push('<div class="fs-13 text-body mt-1"><strong>Remarks:</strong> ' + escapeHtml(ev.remarks) + '</div>');
                }
                if (ev.actor) {
                    detailParts.push('<div class="fs-12 text-muted mt-1">Updated by: ' + escapeHtml(ev.actor) + '</div>');
                }

                return '<div class="border rounded-8 p-3 ' + (idx === 0 ? 'border-primary bg-light' : 'bg-white') + '">' +
                    '<div class="d-flex justify-content-between align-items-start flex-wrap gap-2">' +
                    '<div>' + trackingBadgeHtml(ev.status, ev.status_color) + '</div>' +
                    '<div class="fs-12 text-muted">' + (metaParts.join(' ') || '—') + '</div>' +
                    '</div>' +
                    detailParts.join('') +
                    '</div>';
            }).join('');
        }
    }

    async function fetchOrderTracking(context) {
        if (!context || !context.url) {
            return;
        }

        activeTrackingContext = context;
        if (trackingSubtitleEl) {
            const parts = [];
            if (context.orderNumber) {
                parts.push('Order #' + context.orderNumber);
            }
            if (context.waybill) {
                parts.push('Waybill ' + context.waybill);
            }
            trackingSubtitleEl.textContent = parts.join(' • ') || 'Live courier tracking details';
        }

        setTrackingViewState('loading');

        try {
            const response = await fetch(context.url, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });

            const payload = await response.json().catch(function () { return {}; });

            if (!response.ok) {
                const retryable = payload && typeof payload.retryable === 'boolean'
                    ? payload.retryable
                    : response.status >= 500;
                setTrackingViewState(
                    'error',
                    (payload && payload.message) || 'Tracking is temporarily unavailable. Please try again shortly.',
                    retryable
                );
                return;
            }

            renderTrackingPayload((payload && payload.data) || {});
            setTrackingViewState('content');
        } catch (error) {
            setTrackingViewState(
                'error',
                'Unable to reach the tracking service. Please check your connection and retry.',
                true
            );
        }
    }

    if (trackingRetryBtn) {
        trackingRetryBtn.addEventListener('click', function () {
            if (activeTrackingContext) {
                fetchOrderTracking(activeTrackingContext);
            }
        });
    }

    tableBody.addEventListener('click', function (event) {
        const trackBtn = event.target.closest('.order-track-btn');
        if (trackBtn) {
            const trackingUrl = trackBtn.getAttribute('data-tracking-url') || '';
            if (!trackingUrl) {
                return;
            }
            if (trackingModalEl && window.bootstrap && window.bootstrap.Modal) {
                window.bootstrap.Modal.getOrCreateInstance(trackingModalEl).show();
            }
            fetchOrderTracking({
                url: trackingUrl,
                orderNumber: trackBtn.getAttribute('data-order-number') || '',
                waybill: trackBtn.getAttribute('data-waybill') || '',
            });
            return;
        }

        const btn = event.target.closest('.order-view-btn');
        if (!btn) {
            return;
        }
        const detailUrl = btn.getAttribute('data-detail-url') || '';
        if (detailUrl) {
            window.location.assign(detailUrl);
            return;
        }
        showAlert('info', 'Order detail is unavailable.');
    });

    render();
})();
</script>
