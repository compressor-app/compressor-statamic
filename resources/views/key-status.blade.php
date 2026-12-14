@php($t = fn (string $key, array $replace = []) => __('compressor-statamic::messages.key.'.$key, $replace))
@if ($state === 'ok')
    <p>
        <strong>{{ $key ? $t('ok_named', ['name' => $key]) : $t('ok') }}</strong><br>
        {{ $fromSettings ? $t('from_settings') : $t('from_environment') }}
    </p>
    <p>
        @foreach ($figures as $figure)
            {{ $figure['label'] }}: <strong>{{ $figure['value'] }}</strong>@if ($figure['description']) ({{ $figure['description'] }})@endif<br>
        @endforeach
    </p>
@elseif ($state === 'rejected')
    <p><strong>{{ $t('rejected') }}</strong></p>
@elseif ($state === 'unreachable')
    <p>{{ $t('unreachable') }}</p>
@else
    <p>{{ $t('missing') }}</p>
@endif
