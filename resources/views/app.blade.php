<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                color-scheme: light;
                background-color: #fafbfc;
            }

            html.dark {
                color-scheme: dark;
                background-color: #111418;
            }
        </style>

        @php($companyBranding = $page['props']['companyBranding'] ?? [])
        <link rel="icon" data-company-favicon href="{{ $companyBranding['favicon_url'] ?? asset('favicon.png?v=4') }}" type="{{ $companyBranding['favicon_type'] ?? 'image/png' }}">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png" sizes="180x180">

        <meta name="simtrust-application-name" content="{{ config('branding.application') }}">
        <meta name="simtrust-company-name" content="{{ config('branding.company') }}">

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <script src="https://mcp.figma.com/mcp/html-to-design/capture.js" async></script>
        <x-inertia::head>
            <title>{{ config('branding.application') }} | {{ config('branding.company') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
