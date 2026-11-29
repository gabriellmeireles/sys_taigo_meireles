{{-- Layout simples dos e-mails da plataforma: sem imagens externas nem rastreamento. --}}
<!doctype html>
<html lang="{{ $lang ?? 'pt-BR' }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $title ?? 'Taigo Meireles' }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f2f1;color:#262626;font-family:'Open Sans',Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f2f1;">
    <tr><td align="center" style="padding:32px 16px;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;">
        <tr><td style="padding:28px 32px;border-bottom:1px solid #e7e3e2;font-family:Georgia,'Times New Roman',serif;letter-spacing:0.2em;font-size:16px;">TAIGO MEIRELES</td></tr>
        <tr><td style="padding:28px 32px;">@yield('content')</td></tr>
      </table>
    </td></tr>
  </table>
</body>
</html>
