{{-- E-mails do painel (convite, redefinição de senha) no mesmo layout dos e-mails do site. --}}
@extends('mail.layout', ['title' => $subject ?? 'Taigo Meireles'])
@section('content')
  @if (! empty($greeting))
    <p style="margin:0 0 16px;">{{ $greeting }}</p>
  @endif
  @foreach ($introLines as $line)
    <p style="margin:0 0 16px;">{{ $line }}</p>
  @endforeach
  @isset($actionText)
    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 24px;">
      <tr><td style="background:#262626;">
        <a href="{{ $actionUrl }}" style="display:inline-block;padding:12px 24px;color:#ffffff;text-decoration:none;font-size:13px;letter-spacing:0.14em;text-transform:uppercase;">{{ $actionText }}</a>
      </td></tr>
    </table>
  @endisset
  @foreach ($outroLines as $line)
    <p style="margin:0 0 16px;">{{ $line }}</p>
  @endforeach
  @if (! empty($salutation))
    <p style="margin:24px 0 0;color:#6f6d6e;">{{ $salutation }}</p>
  @endif
  @isset($actionText)
    <p style="margin:24px 0 0;font-size:12px;color:#6f6d6e;word-break:break-all;">
      Se o botão não funcionar, copie e cole este endereço no navegador:<br>
      <a href="{{ $actionUrl }}" style="color:#6f6d6e;">{{ $actionUrl }}</a>
    </p>
  @endisset
@endsection
