<x-mail::message>
@if ($isLocked)
# Пришла заявка, но она скрыта

В форме «{{ $formName }}» новая заявка, но лимит заявок вашего тарифа исчерпан. Контакты откроются сразу после повышения тарифа — заявка не потеряется.

<x-mail::button :url="$tariffUrl">
Открыть заявку
</x-mail::button>
@else
# Новая заявка

Форма «{{ $formName }}».

<x-mail::panel>
@foreach ($answers as $answer)
**{{ $answer['label'] }}:** {{ $answer['value'] }}<br>
@endforeach
@if ($source !== '')
**Источник:** {{ $source }}
@endif
</x-mail::panel>

<x-mail::button :url="$leadsUrl">
Все заявки формы
</x-mail::button>
@endif

Письма о заявках отключаются в [настройках формы]({{ $settingsUrl }}), блок «Уведомления».
</x-mail::message>
