@extends('mail.layout', ['title' => 'Nova mensagem pelo site'])
@section('content')
  <p style="margin:0 0 16px;font-size:13px;letter-spacing:0.14em;text-transform:uppercase;color:#6f6d6e;">Nova mensagem pelo site</p>
  <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 20px;font-size:14px;">
    <tr><td style="padding:2px 16px 2px 0;color:#6f6d6e;">Nome</td><td>{{ $m->name }}</td></tr>
    <tr><td style="padding:2px 16px 2px 0;color:#6f6d6e;">E-mail</td><td><a href="mailto:{{ $m->email }}" style="color:#262626;">{{ $m->email }}</a></td></tr>
    @if ($m->phone)
      <tr><td style="padding:2px 16px 2px 0;color:#6f6d6e;">Telefone</td><td>{{ $m->phone }}</td></tr>
    @endif
    <tr><td style="padding:2px 16px 2px 0;color:#6f6d6e;">Idioma</td><td>{{ $localeName }}</td></tr>
    @if ($artworkTitle)
      <tr><td style="padding:2px 16px 2px 0;color:#6f6d6e;">Obra</td><td>@if ($artworkUrl)<a href="{{ $artworkUrl }}" style="color:#262626;">{{ $artworkTitle }}</a>@else{{ $artworkTitle }}@endif</td></tr>
    @endif
    <tr><td style="padding:2px 16px 2px 0;color:#6f6d6e;">Recebida em</td><td>{{ $m->created_at?->timezone(config('platform.timezone'))->format('d/m/Y H:i') }}</td></tr>
  </table>
  <div style="padding:16px 20px;background:#f4f2f1;white-space:pre-line;">{{ $m->message }}</div>
  <p style="margin:24px 0 0;">Para responder, basta usar "Responder" no seu programa de e-mail.</p>
  <p style="margin:8px 0 0;"><a href="{{ $panelUrl }}" style="color:#262626;">Abrir no painel</a></p>
@endsection
