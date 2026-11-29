Nova mensagem pelo site

Nome: {!! $m->name !!}
E-mail: {!! $m->email !!}
@if ($m->phone)
Telefone: {!! $m->phone !!}
@endif
Idioma: {!! $localeName !!}
@if ($artworkTitle)
Obra: {!! $artworkTitle !!}{!! $artworkUrl ? ' — '.$artworkUrl : '' !!}
@endif
Recebida em: {!! $m->created_at?->timezone(config('platform.timezone'))->format('d/m/Y H:i') !!}

{!! $m->message !!}

Para responder, basta usar "Responder" no seu programa de e-mail.
Abrir no painel: {!! $panelUrl !!}
