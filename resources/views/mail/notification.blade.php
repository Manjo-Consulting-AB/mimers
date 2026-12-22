<x-mail::message>
@include('mail.partials.notification', ['lang' => null])
@if ($secondLocale !== null)

---

@include('mail.partials.notification', ['lang' => $secondLocale])
@endif
@if ($unsubscribeUrl !== null || $otherLanguageUrl !== null)
<x-slot:subcopy>
@if ($unsubscribeUrl !== null)
@php($link = '['.trans('notiser.unsubscribe.link').']('.$unsubscribeUrl.')')
{{ trans('notiser.unsubscribe.footer', ['link' => $link]) }}
@endif
@if ($secondLocale !== null && $unsubscribeUrl !== null)

@php($secondLink = '['.trans('notiser.unsubscribe.link', [], $secondLocale).']('.$unsubscribeUrl.')')
{{ trans('notiser.unsubscribe.footer', ['link' => $secondLink], $secondLocale) }}
@endif
@if ($otherLanguageUrl !== null)

[{{ trans('notiser.language.link', [], $otherLocale) }}]({{ $otherLanguageUrl }})
@endif
</x-slot:subcopy>
@endif
</x-mail::message>
