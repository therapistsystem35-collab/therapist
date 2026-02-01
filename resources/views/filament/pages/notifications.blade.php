<x-filament-panels::page>
    <div class="space-y-6">
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
            <h2 class="text-xl font-semibold mb-4 text-gray-900 dark:text-gray-100">System Notifications</h2>
            <div class="space-y-3">
                @foreach($this->getDummyNotifications() as $notification)
                <div class="flex items-start p-4 rounded-lg border 
                    {{ $notification['type'] === 'success' ? 'bg-green-50 dark:bg-green-900/20 border-green-200 dark:border-green-800' : 
                       ($notification['type'] === 'warning' ? 'bg-yellow-50 dark:bg-yellow-900/20 border-yellow-200 dark:border-yellow-800' : 
                       ($notification['type'] === 'danger' ? 'bg-red-50 dark:bg-red-900/20 border-red-200 dark:border-red-800' : 
                       'bg-blue-50 dark:bg-blue-900/20 border-blue-200 dark:border-blue-800')) }}">
                    <div class="flex-shrink-0">
                        @if($notification['type'] === 'success')
                            <svg class="h-5 w-5 text-green-400" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                            </svg>
                        @elseif($notification['type'] === 'warning')
                            <svg class="h-5 w-5 text-yellow-400" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
                            </svg>
                        @elseif($notification['type'] === 'danger')
                            <svg class="h-5 w-5 text-red-400" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                            </svg>
                        @else
                            <svg class="h-5 w-5 text-blue-400" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/>
                            </svg>
                        @endif
                    </div>
                    <div class="ml-3 flex-1">
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-medium 
                                {{ $notification['type'] === 'success' ? 'text-green-800 dark:text-green-200' : 
                                   ($notification['type'] === 'warning' ? 'text-yellow-800 dark:text-yellow-200' : 
                                   ($notification['type'] === 'danger' ? 'text-red-800 dark:text-red-200' : 
                                   'text-blue-800 dark:text-blue-200')) }}">
                                {{ $notification['title'] }}
                            </h3>
                            @if(!$notification['read'])
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200">
                                New
                            </span>
                            @endif
                        </div>
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $notification['message'] }}</p>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $notification['timestamp'] }}</p>
                    </div>
                </div>
                @endforeach
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Total Notifications</div>
                <div class="mt-2 text-3xl font-semibold text-gray-900 dark:text-gray-100">{{ count($this->getDummyNotifications()) }}</div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Unread</div>
                <div class="mt-2 text-3xl font-semibold text-blue-600 dark:text-blue-400">
                    {{ collect($this->getDummyNotifications())->where('read', false)->count() }}
                </div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Warnings</div>
                <div class="mt-2 text-3xl font-semibold text-yellow-600 dark:text-yellow-400">
                    {{ collect($this->getDummyNotifications())->where('type', 'warning')->count() }}
                </div>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">Alerts</div>
                <div class="mt-2 text-3xl font-semibold text-red-600 dark:text-red-400">
                    {{ collect($this->getDummyNotifications())->where('type', 'danger')->count() }}
                </div>
            </div>
        </div>
    </div>
</x-filament-panels::page>
