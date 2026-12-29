@extends('installer.layout')

@section('title', 'Installation')
@section('step', '7')

@section('content')
<div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
    <h2 class="text-2xl font-bold text-gray-900 mb-6">Ready to Install</h2>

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

    <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-6">
        <div class="flex">
            <div class="flex-shrink-0">
                <svg class="h-5 w-5 text-blue-400" fill="currentColor" viewBox="0 0 24 24">
                    <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
                </svg>
            </div>
            <div class="ml-3">
                <h3 class="text-sm font-medium text-blue-800">Installation Process</h3>
                <p class="mt-1 text-sm text-blue-700">
                    The installation will create database tables, set up your admin account, and configure your store. This may take a few minutes.
                </p>
            </div>
        </div>
    </div>

    <div class="bg-gray-50 rounded-lg p-5 mb-6 space-y-3 text-sm">
        <div class="grid grid-cols-3 gap-2">
            <span class="text-gray-500">Application</span>
            <span class="col-span-2 font-medium text-gray-900">{{ $app['app_name'] ?? 'InfoShop' }} ({{ $app['app_env'] ?? 'production' }})</span>
        </div>
        <div class="grid grid-cols-3 gap-2">
            <span class="text-gray-500">Store</span>
            <span class="col-span-2 font-medium text-gray-900">{{ $store['store_name'] ?? '' }} — {{ $store['store_address'] ?? '' }}</span>
        </div>
        <div class="grid grid-cols-3 gap-2">
            <span class="text-gray-500">Currency</span>
            <span class="col-span-2 font-medium text-gray-900">{{ $store['currency_code'] ?? '' }} ({{ $store['currency_symbol'] ?? '' }})</span>
        </div>
        <div class="grid grid-cols-3 gap-2">
            <span class="text-gray-500">Administrator</span>
            <span class="col-span-2 font-medium text-gray-900">{{ $admin['name'] ?? '' }} ({{ $admin['email'] ?? '' }})</span>
        </div>
    </div>

    <form id="installForm" method="POST" action="{{ route('installer.process') }}" class="space-y-6">
        @csrf

        <div class="flex justify-between">
            <a href="{{ route('installer.admin') }}" class="inline-flex items-center px-6 py-3 border border-gray-300 text-base font-medium rounded-lg text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition">
                <svg class="mr-2 -ml-1 w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 17l-5-5m0 0l5-5m-5 5h12"></path>
                </svg>
                Back
            </a>

            <button type="submit" class="inline-flex items-center px-8 py-3 border border-transparent text-base font-medium rounded-lg text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition disabled:opacity-50 disabled:cursor-not-allowed" id="submitBtn">
                <svg class="mr-2 -ml-1 w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path>
                </svg>
                <span id="btnText">Install InfoShop</span>
            </button>
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script>
document.getElementById('installForm').addEventListener('submit', function () {
    const submitBtn = document.getElementById('submitBtn');
    const btnText = document.getElementById('btnText');
    submitBtn.disabled = true;
    btnText.textContent = 'Installing... Please wait...';
});
</script>
@endsection
