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
  {{-- Modo escuro: o logo preto sumia no fundo escuro. Quem entende a regra (Apple Mail, Outlook) troca o
       cabeçalho para escuro com o logo branco; nos outros fica o logo preto sobre fundo branco. --}}
  <style>
    @media (prefers-color-scheme: dark) {
      .tm-head { background-color: #1f1f1f !important; border-bottom-color: #333333 !important; }
      .tm-logo-light { display: none !important; }
      .tm-logo-dark { display: block !important; max-height: none !important; overflow: visible !important; }
    }
    [data-ogsb] .tm-head { background-color: #1f1f1f !important; }
    [data-ogsc] .tm-logo-light { display: none !important; }
    [data-ogsc] .tm-logo-dark { display: block !important; max-height: none !important; overflow: visible !important; }
  </style>
</head>
<body style="margin:0;padding:0;background:#f4f2f1;color:#262626;font-family:'Open Sans',Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f2f1;">
    <tr><td align="center" style="padding:32px 16px;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#ffffff" style="max-width:600px;background-color:#ffffff;">
        <tr><td class="tm-head" align="center" bgcolor="#ffffff" style="background-color:#ffffff;padding:28px 32px 24px;border-bottom:1px solid #e7e3e2;font-family:Georgia,'Times New Roman',serif;letter-spacing:0.2em;font-size:16px;">
          @if (isset($message) && $message instanceof \Illuminate\Mail\Message)
            <img class="tm-logo-light" src="{{ $message->embed(resource_path('mail/logo-email.png')) }}" width="210" height="70" alt="Taigo Meireles"
                 style="display:block;width:210px;height:auto;border:0;outline:none;text-decoration:none;">
            <!--[if !mso]><!-->
            <div class="tm-logo-dark" style="display:none;max-height:0;overflow:hidden;mso-hide:all;">
              <img src="{{ $message->embed(resource_path('mail/logo-email-dark.png')) }}" width="210" height="70" alt="Taigo Meireles"
                   style="display:block;width:210px;height:auto;border:0;outline:none;text-decoration:none;">
            </div>
            <!--<![endif]-->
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
