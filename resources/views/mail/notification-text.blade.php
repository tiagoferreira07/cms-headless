{{-- Text version of mail/notification.blade.php (same variables). Plain text is not HTML, so values are not escaped. --}}
{!! $heading !!}

@foreach ($lines ?? [] as $line)
{!! $line !!}

@endforeach
@foreach ($details ?? [] as $label => $value)
{!! $label !!}: {!! $value !!}
@endforeach
@if (! empty($quote))

{!! $quote !!}

@endif
@if (! empty($action))

{!! $action['label'] !!}: {!! $action['url'] !!}

@endif
@foreach ($footer ?? [] as $line)
{!! $line !!}
@endforeach
