{{--
    "Hasil Aturan IM" (Trial Validation v2.0 Tahap 7c, shown on reports since 2026-12-07): the QA IM
    revision pinned to this batch and the advisory PASS / FAIL / REVIEW outcomes with any QC
    confirmation. Not part of the FR.QAC paper form; it sits after the form as an extra block.
--}}
@php
    $imPill = fn (string $outcome) => match ($outcome) {
        'PASS' => 'background:#dcfce7;color:#166534;',
        'FAIL' => 'background:#fee2e2;color:#991b1b;',
        default => 'background:#fef3c7;color:#92400e;',
    };
@endphp
<div class="im-outcomes" style="margin-top: 8px; page-break-inside: avoid;">
    <table class="record-table record-table--compact">
        {{-- Widths via colgroup: with table-layout fixed the colspan title row would otherwise split them evenly. --}}
        <colgroup>
            <col style="width: 24%;">
            <col style="width: 9%;">
            <col style="width: 32%;">
            <col>
        </colgroup>
        <thead>
            <tr>
                <th colspan="4" style="text-align: left;">
                    Hasil Aturan IM (saran sistem, keputusan tetap pada approval)
                    &middot; IM: {{ $imRulesPdf['im_number'] }} &middot; Rev {{ $imRulesPdf['revision_no'] }}
                    @if ($imRulesPdf['effective_from']) &middot; berlaku {{ $imRulesPdf['effective_from'] }} @endif
                </th>
            </tr>
            <tr>
                <th>Aturan</th>
                <th>Hasil</th>
                <th>Batas / Aktual</th>
                <th>Keterangan / Konfirmasi QC</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($imRulesPdf['outcomes'] as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td class="center">
                        <span style="display:inline-block;padding:0 6px;border-radius:8px;font-weight:700;{{ $imPill($row['outcome']) }}">{{ $row['outcome'] }}</span>
                    </td>
                    <td>
                        @if ($row['expected']) Batas: {{ $row['expected'] }} @endif
                        @if ($row['expected'] && $row['actual']) <br> @endif
                        @if ($row['actual']) Aktual: {{ $row['actual'] }} @endif
                        @if (! $row['expected'] && ! $row['actual']) &mdash; @endif
                    </td>
                    <td>
                        {{ $row['detail'] ?? '' }}
                        @if ($row['confirmation'])
                            @if ($row['detail']) <br> @endif
                            <strong>{{ $row['confirmation'] }}</strong>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4">Belum ada hasil aturan yang dihitung.</td></tr>
            @endforelse
            @if ($imRulesPdf['change_pending'])
                <tr>
                    <td colspan="4"><strong>IM berubah di tengah batch:</strong> IM efektif sekarang Rev {{ $imRulesPdf['current_revision_no'] }}; menunggu keputusan QA.</td>
                </tr>
            @endif
        </tbody>
    </table>
</div>
