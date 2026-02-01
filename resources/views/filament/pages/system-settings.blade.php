<x-filament-panels::page>
    <div class="space-y-6">
        @foreach($this->getDummySettings() as $category => $settings)
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
            <h2 class="text-xl font-semibold mb-4 text-gray-900 dark:text-gray-100">{{ $category }} Settings</h2>
            <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                @foreach($settings as $key => $value)
                <div class="border-b border-gray-200 dark:border-gray-700 pb-3">
                    <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ $key }}</dt>
                    <dd class="mt-1 text-sm text-gray-900 dark:text-gray-100">{{ $value }}</dd>
                </div>
                @endforeach
            </dl>
        </div>
        @endforeach

        <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">System Status</h3>
                    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">All systems operational</p>
                </div>
                <div class="flex items-center">
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200">
                        <span class="w-2 h-2 bg-green-500 rounded-full mr-2"></span>
                        Healthy
                    </span>
                </div>
            </div>
        </div>
    </div>
</x-filament-panels::page>
