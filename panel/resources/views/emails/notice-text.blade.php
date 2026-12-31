@if ($heading !== '')
{{ $heading }}

@endif
{{ $body }}
@if ($button !== '' && $url !== '')

{{ $button }}: {{ $url }}
@endif
@if ($unsubscribeUrl ?? null)

Stop greeting emails: {!! $unsubscribeUrl !!}
@endif
