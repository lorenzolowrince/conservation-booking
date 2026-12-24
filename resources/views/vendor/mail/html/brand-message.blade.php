{{--
    Borneo Refugia Adventure email layout: logo and name on forest green, like
    the website's menu bar. Use <x-mail::brand-message> in place of
    <x-mail::message>, with `public $theme = 'brand';` on the Mailable.
    The plain-text version is ../text/brand-message.blade.php.
--}}
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>Borneo Refugia Adventure</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<style>
@media only screen and (max-width: 600px) {
.brand-bar, .inner-body, .footer { width: 100% !important; }
.content-cell { padding: 24px 20px !important; }
}
</style>
</head>
<body>
<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="wrapper-cell" align="center">
<table class="brand-bar" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation" bgcolor="#0e1c13">
<tr>
<td class="brand-logo" width="88"><a href="{{ config('app.url') }}"><img src="{{ asset('images/brand/borneo-refugia-mark.png') }}" width="56" height="56" alt="" class="brand-mark"></a></td>
<td class="brand-text"><a href="{{ config('app.url') }}" class="brand-name">Borneo Refugia Adventure</a><br><span class="brand-by">by Yayasan Sabah</span></td>
</tr>
</table>
<table class="inner-body" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation" bgcolor="#ffffff">
<tr>
<td class="content-cell">
{!! Illuminate\Mail\Markdown::parse($slot) !!}
</td>
</tr>
</table>
<table class="footer" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="content-cell" align="center">
<p>© {{ date('Y') }} {{ rtrim(config('site.company.name'), '.') }}. All rights reserved.</p>
</td>
</tr>
</table>
</td>
</tr>
</table>
</body>
</html>
