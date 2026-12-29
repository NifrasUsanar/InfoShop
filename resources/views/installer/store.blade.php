@extends('installer.layout')

@section('title', 'Store & Currency')
@section('step', '5')

@section('content')
<div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
    <h2 class="text-2xl font-bold text-gray-900 mb-6">Store & Currency Configuration</h2>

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

    @php
        $v = fn ($key, $fallback = '') => old($key, $store[$key] ?? $fallback);
    @endphp

    <form method="POST" action="{{ route('installer.store.save') }}" class="space-y-8">
        @csrf

        <!-- Store Information -->
        <div>
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Store Information</h3>
            <div class="space-y-4">
                <div>
                    <label for="store_name" class="block text-sm font-medium text-gray-700 mb-2">Store Name</label>
                    <input id="store_name" name="store_name" type="text" required maxlength="255"
                        value="{{ $v('store_name', 'Main Store') }}"
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div>
                    <label for="store_address" class="block text-sm font-medium text-gray-700 mb-2">Store Address</label>
                    <textarea id="store_address" name="store_address" required rows="3"
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">{{ $v('store_address') }}</textarea>
                </div>

                <div>
                    <label for="store_contact" class="block text-sm font-medium text-gray-700 mb-2">Contact Number</label>
                    <input id="store_contact" name="store_contact" type="text" required maxlength="20"
                        value="{{ $v('store_contact') }}"
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                </div>

                <div>
                    <label for="sale_prefix" class="block text-sm font-medium text-gray-700 mb-2">Sale Prefix</label>
                    <input id="sale_prefix" name="sale_prefix" type="text" required maxlength="10"
                        value="{{ $v('sale_prefix', 'OS') }}"
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    <p class="mt-1 text-sm text-gray-500">Invoice numbers will be: OS-0001, OS-0002, etc.</p>
                </div>
            </div>
        </div>

        <!-- Currency Settings -->
        <div>
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Currency Settings</h3>
            <div class="space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="currency_symbol" class="block text-sm font-medium text-gray-700 mb-2">Currency Symbol</label>
                        <input id="currency_symbol" name="currency_symbol" type="text" required maxlength="10"
                            value="{{ $v('currency_symbol', $defaultCurrency['currency_symbol']) }}"
                            class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    <div>
                        <label for="currency_code" class="block text-sm font-medium text-gray-700 mb-2">Currency Code</label>
                        <input id="currency_code" name="currency_code" type="text" required maxlength="10"
                            value="{{ $v('currency_code', $defaultCurrency['currency_code']) }}"
                            class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="symbol_position" class="block text-sm font-medium text-gray-700 mb-2">Symbol Position</label>
                        <select id="symbol_position" name="symbol_position" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="before" @selected($v('symbol_position', $defaultCurrency['symbol_position']) === 'before')>Before (symbol100)</option>
                            <option value="after" @selected($v('symbol_position', $defaultCurrency['symbol_position']) === 'after')>After (100symbol)</option>
                        </select>
                    </div>
                    <div>
                        <label for="decimal_places" class="block text-sm font-medium text-gray-700 mb-2">Decimal Places</label>
                        <select id="decimal_places" name="decimal_places" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="0" @selected((string) $v('decimal_places', $defaultCurrency['decimal_places']) === '0')>0 (100)</option>
                            <option value="2" @selected((string) $v('decimal_places', $defaultCurrency['decimal_places']) === '2')>2 (100.00)</option>
                            <option value="3" @selected((string) $v('decimal_places', $defaultCurrency['decimal_places']) === '3')>3 (100.000)</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="decimal_separator" class="block text-sm font-medium text-gray-700 mb-2">Decimal Separator</label>
                        <select id="decimal_separator" name="decimal_separator" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="." @selected($v('decimal_separator', $defaultCurrency['decimal_separator']) === '.')>Dot (.)</option>
                            <option value="," @selected($v('decimal_separator', $defaultCurrency['decimal_separator']) === ',')>Comma (,)</option>
                        </select>
                    </div>
                    <div>
                        <label for="thousands_separator" class="block text-sm font-medium text-gray-700 mb-2">Thousands Separator</label>
                        <select id="thousands_separator" name="thousands_separator" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="," @selected($v('thousands_separator', $defaultCurrency['thousands_separator']) === ',')>Comma (,)</option>
                            <option value="." @selected($v('thousands_separator', $defaultCurrency['thousands_separator']) === '.')>Dot (.)</option>
                            <option value=" " @selected($v('thousands_separator', $defaultCurrency['thousands_separator']) === ' ')>Space ( )</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="negative_format" class="block text-sm font-medium text-gray-700 mb-2">Negative Format</label>
                        <select id="negative_format" name="negative_format" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="minus" @selected($v('negative_format', $defaultCurrency['negative_format']) === 'minus')>Minus (-100)</option>
                            <option value="parentheses" @selected($v('negative_format', $defaultCurrency['negative_format']) === 'parentheses')>Parentheses ((100))</option>
                        </select>
                    </div>
                    <div>
                        <label for="show_currency_code" class="block text-sm font-medium text-gray-700 mb-2">Show Currency Code</label>
                        <select id="show_currency_code" name="show_currency_code" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="no" @selected($v('show_currency_code', $defaultCurrency['show_currency_code']) === 'no')>No</option>
                            <option value="yes" @selected($v('show_currency_code', $defaultCurrency['show_currency_code']) === 'yes')>Yes</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex justify-between">
            <a href="{{ route('installer.settings') }}" class="inline-flex items-center px-6 py-3 border border-gray-300 text-base font-medium rounded-lg text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition">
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
