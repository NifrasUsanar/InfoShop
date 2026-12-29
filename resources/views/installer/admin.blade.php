@extends('installer.layout')

@section('title', 'Admin Account')
@section('step', '6')

@section('content')
<div class="bg-white rounded-lg shadow-sm border border-gray-200 p-8">
    <h2 class="text-2xl font-bold text-gray-900 mb-6">Create Admin Account</h2>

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
                <svg class="h-5 w-5 text-blue-400" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
                </svg>
            </div>
            <div class="ml-3">
                <h3 class="text-sm font-medium text-blue-800">Administrator Credentials</h3>
                <p class="mt-1 text-sm text-blue-700">
                    This account will have full access to all features. Keep these credentials secure.
                </p>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('installer.admin.save') }}" class="space-y-6" id="adminForm">
        @csrf

        <div>
            <label for="admin_name" class="block text-sm font-medium text-gray-700 mb-2">Full Name</label>
            <input id="admin_name" name="admin_name" type="text" required maxlength="255"
                value="{{ old('admin_name', $admin['name'] ?? '') }}"
                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" placeholder="John Doe">
        </div>

        <div>
            <label for="admin_username" class="block text-sm font-medium text-gray-700 mb-2">Username</label>
            <input id="admin_username" name="admin_username" type="text" required maxlength="255" pattern="[a-zA-Z0-9_-]+"
                value="{{ old('admin_username', $admin['username'] ?? '') }}"
                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" placeholder="admin">
            <p class="mt-1 text-sm text-gray-500">Use only letters, numbers, hyphens, and underscores</p>
        </div>

        <div>
            <label for="admin_email" class="block text-sm font-medium text-gray-700 mb-2">Email Address</label>
            <input id="admin_email" name="admin_email" type="email" required maxlength="255"
                value="{{ old('admin_email', $admin['email'] ?? '') }}"
                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" placeholder="admin@example.com">
        </div>

        <div>
            <label for="admin_password" class="block text-sm font-medium text-gray-700 mb-2">Password</label>
            <input id="admin_password" name="admin_password" type="password" required minlength="8" autocomplete="new-password"
                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" placeholder="••••••••">
            <p class="mt-1 text-sm text-gray-500">Minimum 8 characters</p>
        </div>

        <div>
            <label for="admin_password_confirmation" class="block text-sm font-medium text-gray-700 mb-2">Confirm Password</label>
            <input id="admin_password_confirmation" name="admin_password_confirmation" type="password" required minlength="8" autocomplete="new-password"
                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500" placeholder="••••••••">
        </div>

        <div class="flex justify-between mt-8">
            <a href="{{ route('installer.store') }}" class="inline-flex items-center px-6 py-3 border border-gray-300 text-base font-medium rounded-lg text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition">
                <svg class="mr-2 -ml-1 w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 17l-5-5m0 0l5-5m-5 5h12"></path>
                </svg>
                Back
            </a>

            <button type="submit" id="adminSubmitBtn"
                class="inline-flex items-center px-6 py-3 border border-transparent text-base font-medium rounded-lg text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition disabled:opacity-50 disabled:cursor-not-allowed">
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
    const form = document.getElementById('adminForm');
    const password = document.getElementById('admin_password');
    const confirmation = document.getElementById('admin_password_confirmation');
    const submit = document.getElementById('adminSubmitBtn');

    function matches() {
        return password.value !== '' && password.value === confirmation.value;
    }

    function refresh() {
        submit.disabled = !matches();
    }

    password.addEventListener('input', refresh);
    confirmation.addEventListener('input', refresh);
    form.addEventListener('submit', function (event) {
        if (!matches()) {
            event.preventDefault();
            alert('Passwords do not match!');
        }
    });
    refresh();
})();
</script>
@endsection
