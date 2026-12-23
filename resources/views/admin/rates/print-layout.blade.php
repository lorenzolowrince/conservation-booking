<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4 @yield('orientation', 'portrait'); margin: 12mm; }
        @media print { .no-print { display: none !important; } body { background: #fff; } }
        body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    </style>
</head>
<body class="bg-gray-100 text-gray-900 text-sm">
    <div class="no-print sticky top-0 bg-white border-b border-gray-200 px-6 py-3 flex items-center gap-3">
        <button type="button" onclick="window.print()" class="btn-primary text-sm py-2 px-4">Print / Save as PDF</button>
        <span class="text-xs text-gray-500">Choose “Save as PDF” as the printer to get a PDF.</span>
    </div>
    <main class="max-w-5xl mx-auto bg-white my-6 p-8 shadow-sm print:my-0 print:p-0 print:shadow-none print:max-w-none">
        <header class="flex items-start justify-between border-b-2 border-forest-800 pb-4 mb-6">
            <div>
                <div class="font-display text-xl font-semibold text-forest-900">Yayasan Sabah · Conservation Areas</div>
                <div class="text-xs text-gray-600">{{ config('site.contact.address') }}</div>
                <div class="text-xs text-gray-600">{{ config('site.contact.phone') }} · {{ config('site.contact.email') }}</div>
            </div>
            <div class="text-right">@yield('heading')</div>
        </header>
        @yield('content')
        <footer class="mt-8 pt-3 border-t border-gray-200 text-[11px] text-gray-500">Printed {{ now()->toMalaysia()->format('d M Y H:i') }} (Malaysia time)</footer>
    </main>
</body>
</html>
