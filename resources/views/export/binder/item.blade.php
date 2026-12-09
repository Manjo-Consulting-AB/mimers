<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8">@include('export.binder._style')</head>
<body>
    {{-- Pärmen skickar in beställarens datumformat; en direkt rendering av
         vyn utan det står kvar på ISO-formen, som förut. --}}
    @php($formatDate ??= fn (string $iso): string => $iso)
    @php($timezone ??= config('app.timezone'))

    <h{{ $level }}>{{ $item->name }}</h{{ $level }}>

    <table>
        @if ($item->category !== null)
            <tr><th>{{ __('export.category') }}</th><td>{{ $item->category->name }}</td></tr>
        @endif
        @if ($item->tags->isNotEmpty())
            <tr><th>{{ __('export.tags') }}</th><td>{{ $item->tags->pluck('name')->implode(', ') }}</td></tr>
        @endif
        @foreach ($fields as $field)
            @if ($field['type'] === 'series')
                {{-- Serien visar sitt senaste värde med datum och klockslag i
                     ägarens tidszon (issue 618 · [[ADR-0115 Seriefält]]
                     § 15). --}}
                @if ($field['value'] !== null)
                    {{-- Datumdelen går genom beställarens format som alla
                         andra datum (ADR-0114 § 9); klockslaget läggs till
                         efter, i ägarens tidszon. --}}
                    @php($punkt = \Illuminate\Support\Carbon::parse($field['value']['at'])->setTimezone($timezone))
                    <tr><th>{{ $field['label'] }}</th><td>{{ $formatDate($punkt->toDateString()) }} {{ $punkt->format('H:i') }}: {{ $field['value']['value'] }}</td></tr>
                @endif
            @elseif (is_bool($field['value']))
                <tr><th>{{ $field['label'] }}</th><td>{{ __($field['value'] ? 'ui.field.value.yes' : 'ui.field.value.no') }}</td></tr>
            @elseif ($field['type'] === 'text' && $field['value'] !== null)
                {{-- Ett textfält med en länk till ett item visar bara
                     länktexten i pärmen — ingen segmentritning och ingen
                     uppslagning (M134 · issue 648 · [[ADR-0120 Länkar mellan
                     items i fler fält]] § 5). --}}
                <tr><th>{{ $field['label'] }}</th><td>{{ \App\Support\ItemLinkText::plain($field['value']) }}</td></tr>
            @elseif ($field['value'] !== null)
                <tr><th>{{ $field['label'] }}</th><td>{{ $field['value'] }}</td></tr>
            @endif
        @endforeach
    </table>

    @if (filled($item->description))
        {{-- Beskrivningen kortas inte i pärmen och ritas utan segment: bara
             länktexten syns, ingen uppslagning (M134 · issue 649 ·
             [[ADR-0120 Länkar mellan items i fler fält]] § 5). --}}
        <p>{{ \App\Support\ItemLinkText::plain($item->description) }}</p>
    @endif

    @if ($notesHtml !== null)
        <h2 class="sub">{{ __('export.notes') }}</h2>
        {!! $notesHtml !!}
    @endif

    @if (in_array('relations', $sections, true) && count($relations) > 0)
        <h2 class="sub">{{ __('export.links') }}</h2>
        <table>
            @foreach ($relations as $relation)
                <tr><td>{{ __('export.relation_'.$relation['relation']) }} {{ $relation['name'] }}</td></tr>
            @endforeach
        </table>
    @endif

    @if (in_array('schedules', $sections, true) && $item->schedules->isNotEmpty())
        <h2 class="sub">{{ __('export.schedules') }}</h2>
        @foreach ($item->schedules as $schedule)
            <p><strong>{{ $schedule->title }}</strong></p>
            @if ($schedule->occurrences->isNotEmpty())
                <table>
                    @foreach ($schedule->occurrences as $occurrence)
                        <tr>
                            <td style="width: 70pt;">{{ $occurrence->completed_at === null ? '' : $formatDate($occurrence->completed_at->toDateString()) }}</td>
                            {{-- Kommentaren visas utan segment och utan
                                 uppslagning: bara länktexten, som skribenten
                                 själv skrev (M134 · issue 650 ·
                                 [[ADR-0120 Länkar mellan items i fler fält]]
                                 § 5). --}}
                            <td>{{ \App\Support\ItemLinkText::plain($occurrence->completion_note) }}</td>
                        </tr>
                    @endforeach
                </table>
            @endif
        @endforeach
    @endif

    @if ($item->loans->isNotEmpty())
        <h2 class="sub">{{ __('export.loans') }}</h2>
        <table>
            @foreach ($item->loans as $loan)
                <tr>
                    <td>{{ $loan->borrower_name }}</td>
                    <td>{{ $loan->lent_at === null ? '' : $formatDate($loan->lent_at->toDateString()) }}</td>
                    <td>{{ $loan->returned_at === null ? __('export.no_value') : $formatDate($loan->returned_at->toDateString()) }}</td>
                    {{-- Anteckningen visas utan segment och utan uppslagning:
                         bara länktexten, som skribenten själv skrev (M134 ·
                         issue 651 · [[ADR-0120 Länkar mellan items i fler
                         fält]] § 5). --}}
                    <td>{{ \App\Support\ItemLinkText::plain($loan->note) }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if (in_array('history', $sections, true) && count($history) > 0)
        <h2 class="sub">{{ __('export.history') }}</h2>
        <table>
            @foreach ($history as $row)
                <tr>
                    <td style="width: 80pt;">{{ $row['date'] }}</td>
                    <td>{{ $row['sentence'] }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if ($costs !== null)
        <h2 class="sub">{{ __('export.costs') }}</h2>
        <table>
            @foreach ($costs['rows'] as $row)
                <tr>
                    <td style="width: 70pt;">{{ $row['date'] }}</td>
                    <td>{{ __('export.kind_'.$row['kind']) }}: {{ $row['description'] }}@if ($row['supplier']) <span class="muted">({{ $row['supplier'] }})</span>@endif @if ($row['quantity'] !== null)<span class="muted">&times; {{ $row['quantity'] }}</span>@endif</td>
                    <td style="text-align: right;">{{ $row['amount'] }}</td>
                </tr>
                @if (count($row['attachments']) > 0)
                    <tr>
                        <td></td>
                        <td colspan="2" class="muted">{{ implode(', ', $row['attachments']) }}</td>
                    </tr>
                @endif
            @endforeach
            @foreach ($costs['totals'] as $total)
                @if ($costs['has_income'])
                    <tr><th colspan="2">{{ __('export.costs_expenses') }} {{ $total['currency'] }}</th><th style="text-align: right;">{{ $total['amount'] }}</th></tr>
                    <tr><th colspan="2">{{ __('export.costs_income') }} {{ $total['currency'] }}</th><th style="text-align: right;">{{ $total['income'] }}</th></tr>
                    <tr><th colspan="2">{{ __('export.costs_net') }} {{ $total['currency'] }}</th><th style="text-align: right;">{{ $total['net'] }}</th></tr>
                @else
                    <tr><th colspan="2">{{ __('export.costs_total') }} {{ $total['currency'] }}</th><th style="text-align: right;">{{ $total['amount'] }}</th></tr>
                @endif
            @endforeach
        </table>
    @endif

    @if (count($attachments) > 0)
        <h2 class="sub">{{ __('export.attachments') }}</h2>
        <table>
            @foreach ($attachments as $attachment)
                <tr>
                    <td><a href="{{ $attachment['url'] }}">{{ $attachment['filename'] }}</a>@if ($attachment['note'] !== null)<br><span class="muted">{{ $attachment['note'] }}</span>@endif</td>
                    <td style="width: 90pt;">{{ $attachment['type'] }}</td>
                    <td style="width: 50pt; text-align: right;">{{ $attachment['size'] }}</td>
                </tr>
            @endforeach
        </table>
        <p class="muted">{{ __('export.attachment_link_access') }}</p>
    @endif
</body>
</html>
