{{-- En notis på ett språk. `$lang` null är språket mejlet skrivs på; ett
     satt språk är andra delen i ett mejl med båda språken (ADR-0133 § 7).
     Adresserna räknas fram en gång av NotificationMail. --}}
@php($key = str_replace('.', '_', $type))
@php($lineKey = isset($payload['reason']) ? "notiser.{$key}.line_{$payload['reason']}" : "notiser.{$key}.line")
@php($lineKey = $type === 'container.content_moving' && ! isset($payload['moves_on']) ? "notiser.{$key}.line_no_date" : $lineKey)
{{-- Issue 1457 · varningen till det nedgraderade kontot saknar datum när
     kontot inte har någon frist; då väljer raden varianten utan datum. --}}
@php($lineKey = $type === 'account.downgrade_warning' && ! isset($payload['grace_until']) ? "notiser.{$key}.line_no_date" : $lineKey)
{{-- Issue 406 · en raderad container bär sitt innehåll med sig, men taket
     räknade den som en radering — då väljer raden varianten som säger hur
     många items som följde med. --}}
@php($lineKey = $type === 'agent.deleted' && ($payload['container_items'] ?? 0) > 0 ? "notiser.{$key}.line_containers" : $lineKey)
{{-- Issue 589 · påminnelse och sista påminnelse har egna meningar; den
     direkta begäran använder `line`. --}}
@php($lineKey = $type === 'trusted_contact.requested' && in_array($payload['stage'] ?? '', ['reminder', 'final'], true) ? "notiser.{$key}.line_{$payload['stage']}" : $lineKey)

# {{ trans("notiser.{$key}.greeting", [], $lang) }}

@php($replace = $type === 'container.content_moving' && isset($payload['bytes']) ? [...$replacements, 'bytes' => \Illuminate\Support\Number::fileSize((int) $payload['bytes'], 1)] : $replacements)

{{ $type === 'agent.deleted' ? trans_choice($lineKey, (int) ($payload['total'] ?? 0), $replace, $lang) : trans($lineKey, $replace, $lang) }}

{{-- Issue 1457 · meningen om MCP står bara med när kontot har en giltig
     agentanslutning att förlora ([[ADR-0087 MCP-server för agenter]]
     Riktning 11). `has_agents` räknas av generatorn. --}}
@if ($type === 'account.downgrade_warning' && ($payload['has_agents'] ?? false))
{{ trans('notiser.account_downgrade_warning.mcp', [], $lang) }}
@endif

{{-- Issue 882 · ADR-0138 § 7. Uppgifterna ur de vilande containrarna, närmast
     först, och knappen som säger "välj" när kontot inte valt ännu. --}}
@if ($type === 'account.containers_paused' && count($tasks) > 0)
{{ trans('notiser.account_containers_paused.tasks', [], $lang) }}

@foreach ($tasks as $task)
- {{ $task['title'] }} ({{ $task['container'] }}), {{ \Illuminate\Support\Carbon::parse($task['date'])->locale($lang ?? app()->getLocale())->isoFormat('LL') }}
@endforeach

@endif
@php($actionKey = in_array($type, ['account.containers_paused', 'account.containers_pausing'], true) && ! ($payload['has_choice'] ?? false) ? 'action_choose' : 'action')
<x-mail::button :url="$actionUrl">
{{ trans("notiser.{$key}.{$actionKey}", [], $lang) }}
</x-mail::button>

{{-- Issue 400 · den signerade bortkopplingen. Länken gäller i sju dagar; den
     finns för att en kapad session ska kunna stängas av utan inloggning
     ([[ADR-0087 MCP-server för agenter]] Riktning 12). Bara agentens egen
     ULID står i den — aldrig ett token. --}}
@if ($disconnectUrl !== null)

{{ trans('notiser.agent_connected.disconnect', [], $lang) }}

[{{ trans('notiser.agent_connected.disconnect_link', [], $lang) }}]({{ $disconnectUrl }})
@endif
