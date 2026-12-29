@extends('installer.layout')

@section('title', 'Database Setup')
@section('step', '3')

@section('content')
<div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
    <h2 class="text-2xl font-bold text-gray-900 mb-2">Database Configuration</h2>
    <p class="text-gray-500 text-sm mb-6">MySQL 8.0+ required. The database must already exist and be empty.</p>

    @if(session('db_error'))
        <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
            <p class="text-sm text-red-700">{{ session('db_error') }}</p>
        </div>
    @endif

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

    <form id="databaseForm" method="POST" action="{{ route('installer.database.save') }}" class="space-y-6">
        @csrf

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label for="host" class="block text-sm font-medium text-gray-700 mb-2">Host</label>
                <input id="host" name="host" type="text" required
                    value="{{ old('host', $database['host'] ?? 'localhost') }}"
                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                    placeholder="localhost">
            </div>
            <div>
                <label for="port" class="block text-sm font-medium text-gray-700 mb-2">Port</label>
                <input id="port" name="port" type="number" min="1" max="65535" required
                    value="{{ old('port', $database['port'] ?? '3306') }}"
                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                    placeholder="3306">
            </div>
        </div>

        <div>
            <label for="database" class="block text-sm font-medium text-gray-700 mb-2">Database Name</label>
            <input id="database" name="database" type="text" required
                value="{{ old('database', $database['database'] ?? '') }}"
                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                placeholder="infoshop">
            <p class="mt-1 text-sm text-gray-500">The database must already exist on your MySQL server.</p>
        </div>

        <div>
            <label for="username" class="block text-sm font-medium text-gray-700 mb-2">Username</label>
            <input id="username" name="username" type="text" required
                value="{{ old('username', $database['username'] ?? '') }}"
                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                placeholder="root">
        </div>

        <div>
            <label for="password" class="block text-sm font-medium text-gray-700 mb-2">Password</label>
            <input id="password" name="password" type="password" autocomplete="new-password"
                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                placeholder="••••••••">
            <p class="mt-1 text-sm text-gray-500">Leave blank if the database user has no password (or to keep the previously tested password).</p>
        </div>

        <div>
            <button type="button" id="testBtn"
                class="w-full inline-flex justify-center items-center px-6 py-3 border border-transparent text-base font-medium rounded-lg text-white bg-green-600 hover:bg-green-700 transition disabled:opacity-50 disabled:cursor-not-allowed">
                <span id="testBtnText">Test Database Connection</span>
            </button>
        </div>

        <div id="testResult" class="hidden border rounded-lg p-4">
            <h3 id="testResultTitle" class="text-sm font-medium"></h3>
            <p id="testResultMessage" class="mt-1 text-sm"></p>
        </div>

        <div class="flex justify-between mt-8">
            <a href="{{ route('installer.requirements') }}"
                class="inline-flex items-center px-6 py-3 border border-gray-300 text-base font-medium rounded-lg text-gray-700 bg-white hover:bg-gray-50 transition">
                <svg class="mr-2 -ml-1 w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 17l-5-5m0 0l5-5m-5 5h12"></path>
                </svg>
                Back
            </a>

            <button type="submit" id="nextBtn"
                class="inline-flex items-center px-6 py-3 border border-transparent text-base font-medium rounded-lg text-white bg-blue-600 hover:bg-blue-700 transition">
                Next
                <svg class="ml-2 -mr-1 w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"></path>
                </svg>
            </button>
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script>
(function () {
    const testBtn = document.getElementById('testBtn');
    const testBtnText = document.getElementById('testBtnText');
    const resultBox = document.getElementById('testResult');
    const resultTitle = document.getElementById('testResultTitle');
    const resultMessage = document.getElementById('testResultMessage');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    function showResult(success, message) {
        resultBox.classList.remove('hidden', 'bg-green-50', 'border-green-200', 'bg-red-50', 'border-red-200');
        resultBox.classList.add(success ? 'bg-green-50' : 'bg-red-50', success ? 'border-green-200' : 'border-red-200');
        resultTitle.textContent = success ? 'Connection Successful' : 'Connection Failed';
        resultTitle.className = 'text-sm font-medium ' + (success ? 'text-green-800' : 'text-red-800');
        resultMessage.textContent = message;
        resultMessage.className = 'mt-1 text-sm ' + (success ? 'text-green-700' : 'text-red-700');
    }

    testBtn.addEventListener('click', function () {
        const form = document.getElementById('databaseForm');
        if (!form.reportValidity()) {
            return;
        }

        testBtn.disabled = true;
        testBtnText.textContent = 'Testing...';
        resultBox.classList.add('hidden');

        fetch(@json(route('installer.database.test')), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf
            },
            body: JSON.stringify({
                host: document.getElementById('host').value,
                port: document.getElementById('port').value,
                database: document.getElementById('database').value,
                username: document.getElementById('username').value,
                password: document.getElementById('password').value
            })
        })
        .then(function (response) {
            return response.json().then(function (data) {
                if (!response.ok) {
                    const firstError = data.errors ? Object.values(data.errors).flat()[0] : null;
                    throw new Error(firstError || data.message || 'Validation failed');
                }
                return data;
            });
        })
        .then(function (data) {
            showResult(!!data.success, data.message || '');
        })
        .catch(function (error) {
            showResult(false, error.message || 'Connection test failed. Please try again.');
        })
        .finally(function () {
            testBtn.disabled = false;
            testBtnText.textContent = 'Test Database Connection';
        });
    });
})();
</script>
@endsection
