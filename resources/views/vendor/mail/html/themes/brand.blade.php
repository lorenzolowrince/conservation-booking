{{-- Laravel's default mail theme, then the website's colours (resources/css/app.css). --}}
@include('mail::themes.default')

body, .wrapper { background-color: #f5f2ea; color: #45423a; }
.wrapper-cell { padding: 24px 0; }
a { color: #2b4b34; }
h1 { color: #1a2f21; font-size: 22px; }

.brand-bar { background-color: #0e1c13; border-bottom: 4px solid #c07539; border-radius: 6px 6px 0 0; width: 570px; }
.brand-logo { padding: 18px 0 18px 32px; width: 88px; }
.brand-mark { border-radius: 10px; display: block; height: 56px; width: 56px; }
.brand-text { line-height: 1.35; padding: 18px 32px 18px 16px; text-align: left; }
.brand-name { color: #ffffff; font-size: 19px; font-weight: bold; text-decoration: none; }
.brand-by { color: #98b69e; font-size: 13px; }

.inner-body { border-radius: 0 0 6px 6px; }
.table th { border-bottom: 1px solid #e3e0d8; }
.table td { border-bottom: 1px solid #f0eee9; color: #45423a; }
.button-primary { background-color: #2b4b34; border-color: #2b4b34; }
.button-success { background-color: #a65f2b; border-color: #a65f2b; }
.footer p { color: #6e695e; }
