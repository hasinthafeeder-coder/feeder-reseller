<p class="fs-13 text-body mb-0">
    Success rate = delivered ÷ (delivered + failed). Returns flagged as after-hours or duplicate are excluded,
    not counted as failures. Ranking score is the 95% Wilson lower bound of the success rate; couriers with fewer
    than {{ \Feeder\Core\Services\Courier\Performance\CourierPerformanceService::MINIMUM_SAMPLE }} delivered or
    failed orders are not ranked.
</p>
@if (($diagnostics['undated_outcomes'] ?? 0) > 0 || ($diagnostics['unattributed_outcomes'] ?? 0) > 0)
    <p class="fs-13 text-warning mb-0 mt-2">
        Not included:
        @if (($diagnostics['undated_outcomes'] ?? 0) > 0)
            {{ number_format($diagnostics['undated_outcomes']) }} delivered/returned order(s) without an outcome date (any period)
        @endif
        @if (($diagnostics['undated_outcomes'] ?? 0) > 0 && ($diagnostics['unattributed_outcomes'] ?? 0) > 0)
            and
        @endif
        @if (($diagnostics['unattributed_outcomes'] ?? 0) > 0)
            {{ number_format($diagnostics['unattributed_outcomes']) }} order(s) delivered or returned within the last
            {{ \Feeder\Core\Services\Courier\Performance\CourierPerformanceScope::WINDOW_DAYS }} days without a courier shipment
        @endif
        .
    </p>
@endif
