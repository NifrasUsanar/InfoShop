@extends('installer.layout')

@section('title', 'Application Settings')
@section('step', '4')

@section('content')
<div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
    <h2 class="text-2xl font-bold text-gray-900 mb-6">Application Settings</h2>

    @if($errors->any())
        <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
            <p class="text-sm font-medium text-red-800 mb-2">Please fix the following errors:</p>
            <ul class="list-disc list-inside text-sm text-red-700 space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('installer.settings.save') }}" class="space-y-6">
        @csrf

        <div>
            <label for="app_name" class="block text-sm font-medium text-gray-700 mb-2">Application Name</label>
            <input id="app_name" name="app_name" type="text" required maxlength="255"
                value="{{ old('app_name', $app['app_name'] ?? 'InfoShop') }}"
                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                placeholder="InfoShop">
            <p class="mt-1 text-sm text-gray-500">The name of your application</p>
        </div>

        <div>
            <label for="app_url" class="block text-sm font-medium text-gray-700 mb-2">Application URL</label>
            <input id="app_url" name="app_url" type="url" required maxlength="255"
                value="{{ old('app_url', $app['app_url'] ?? url('/')) }}"
                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                placeholder="https://yourshop.com">
            <p class="mt-1 text-sm text-gray-500">The URL where your application will be accessible</p>
        </div>

        <div>
            <label for="app_env" class="block text-sm font-medium text-gray-700 mb-2">Environment</label>
            <select id="app_env" name="app_env" required
                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                <option value="production" @selected(old('app_env', $app['app_env'] ?? 'production') === 'production')>Production</option>
                <option value="local" @selected(old('app_env', $app['app_env'] ?? 'production') === 'local')>Local/Development</option>
            </select>
            <p class="mt-1 text-sm text-gray-500">Production turns debugging off automatically.</p>
        </div>

        <div>
            <label for="app_timezone" class="block text-sm font-medium text-gray-700 mb-2">Timezone</label>
            <input id="app_timezone" name="app_timezone" type="text" required list="timezone-list"
                value="{{ old('app_timezone', $app['app_timezone'] ?? 'UTC') }}"
                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                placeholder="Search or type a timezone, e.g. Asia/Colombo">
            <datalist id="timezone-list">
                @foreach($timezones as $timezone)
                    <option value="{{ $timezone }}"></option>
                @endforeach
            </datalist>
            <p class="mt-1 text-sm text-gray-500">Search and select your local timezone</p>
        </div>

        <div class="flex justify-between mt-8">
            <a href="{{ route('installer.database') }}" class="inline-flex items-center px-6 py-3 border border-gray-300 text-base font-medium rounded-lg text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition">
                <svg class="mr-2 -ml-1 w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 17l-5-5m0 0l5-5m-5 5h12"></path>
                </svg>
                Back
            </a>

            <button type="submit" class="inline-flex items-center px-6 py-3 border border-transparent text-base font-medium rounded-lg text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition">
                Next
                <svg class="ml-2 -mr-1 w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"></path>
                </svg>
            </button>
        </div>
    </form>
</div>
@endsection
