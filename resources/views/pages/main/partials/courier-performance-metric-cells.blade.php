<td class="text-body text-end">{{ number_format($row['delivered']) }}</td>
<td class="text-body text-end">{{ number_format($row['failed']) }}</td>
<td class="text-body text-end"
    title="After-hours: {{ number_format($row['excluded']['after_hours']) }}, duplicate: {{ number_format($row['excluded']['duplicate']) }}, both: {{ number_format($row['excluded']['after_hours_and_duplicate']) }}">
    {{ number_format($row['excluded']['total']) }}
</td>
<td class="text-body text-end">{{ number_format($row['eligible']) }}</td>
<td class="text-body text-end">{{ $row['success_rate'] !== null ? number_format($row['success_rate'], 1) . '%' : '—' }}</td>
<td class="text-body text-end">{{ $row['ranking_score'] !== null ? number_format($row['ranking_score'], 1) : '—' }}</td>
<td class="text-nowrap">
    @if ($isTotal ?? false)
        <span class="text-body">—</span>
    @elseif ($row['rank'] !== null)
        <span class="badge bg-success bg-opacity-10 text-success fw-medium">#{{ $row['rank'] }}</span>
    @else
        <span class="badge bg-secondary bg-opacity-10 text-secondary fw-medium">Insufficient sample</span>
    @endif
</td>
