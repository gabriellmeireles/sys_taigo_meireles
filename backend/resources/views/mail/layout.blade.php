{{-- Layout dos e-mails da plataforma: sem imagens externas nem rastreamento. O logo vai anexado
     ao próprio e-mail (embed), então aparece sem o leitor precisar "mostrar imagens".
     Fora de um envio (pré-visualização), cai no nome em texto. --}}
<!doctype html>
<html lang="{{ $lang ?? 'pt-BR' }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  {{-- Pede aos leitores com modo escuro que mantenham as cores (fundo branco no cabeçalho) --}}
  <meta name="color-scheme" content="light">
  <meta name="supported-color-schemes" content="light">
  <title>{{ $title ?? 'Taigo Meireles' }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f2f1;color:#262626;font-family:'Open Sans',Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f2f1;">
    <tr><td align="center" style="padding:32px 16px;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#ffffff" style="max-width:600px;background-color:#ffffff;">
        <tr><td align="center" bgcolor="#ffffff" style="background-color:#ffffff;padding:28px 32px 24px;border-bottom:1px solid #e7e3e2;font-family:Georgia,'Times New Roman',serif;letter-spacing:0.2em;font-size:16px;">
          @if (isset($message) && $message instanceof \Illuminate\Mail\Message)
            <img src="{{ $message->embed(resource_path('mail/logo-email.png')) }}" width="210" height="70" alt="Taigo Meireles"
                 style="display:block;width:210px;height:auto;border:0;outline:none;text-decoration:none;">
          @else
            TAIGO MEIRELES
          @endif
        </td></tr>
        <tr><td style="padding:28px 32px;">@yield('content')</td></tr>
      </table>
    </td></tr>
  </table>
</body>
</html>
