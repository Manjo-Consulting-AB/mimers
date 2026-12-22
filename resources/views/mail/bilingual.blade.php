{{-- Båda språken i samma mejl (ADR-0133 § 7), se
     App\Support\Notification\BilingualMail. Samma knapp och samma adress i
     båda delarna. --}}
<x-mail::message>
@foreach ($parts as $part)
@if (! $loop->first)

---

@endif
# {{ $part['greeting'] }}

@foreach ($part['introLines'] as $line)
{{ $line }}

@endforeach
@if ($part['actionText'] !== null)
<x-mail::button :url="$actionUrl">
{{ $part['actionText'] }}
</x-mail::button>
@endif

@foreach ($part['outroLines'] as $line)
{{ $line }}

@endforeach
{{ $part['salutation'] }}<br>
{{ config('app.name') }}
@endforeach
@if ($actionText !== null)
<x-slot:subcopy>
@foreach ($parts as $part)
{{ $part['subcopy'] }} <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>

@endforeach
</x-slot:subcopy>
@endif
</x-mail::message>
