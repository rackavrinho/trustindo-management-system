<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="simtrust-application-name" content="{{ config('branding.application') }}">
        <meta name="simtrust-company-name" content="{{ config('branding.company') }}">
        @php($companyBranding = $page['props']['companyBranding'] ?? [])
        <link rel="icon" data-company-favicon href="{{ $companyBranding['favicon_url'] ?? asset('favicon.png?v=4') }}" type="{{ $companyBranding['favicon_type'] ?? 'image/png' }}">
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('branding.application') }} | {{ config('branding.company') }}</title>
        </x-inertia::head>
    </head>
    <body>
        <x-inertia::app />
    </body>
</html>
