<x-mail::message>
# {{ trans('notiser.digest.greeting') }}

{{ trans('notiser.digest.intro') }}

@foreach ($items as $item)
@php($key = str_replace('.', '_', $item['type']))
- {{ trans("notiser.{$key}.line", $item['payload']) }}
@endforeach

@if ($moreCount > 0)
{{ trans('notiser.digest.more', ['count' => $moreCount]) }}
@endif
@if ($otherLanguageUrl !== null)
<x-slot:subcopy>
[{{ trans('notiser.language.link', [], $otherLocale) }}]({{ $otherLanguageUrl }})
</x-slot:subcopy>
@endif
</x-mail::message>
