<x-filament-panels::page>
    <div class="space-y-6">
        <!-- Overview Cards -->
        <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
            @foreach($this->getDummyReports()['Overview'] as $label => $value)
            <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
                <div class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ $label }}</div>
                <div class="mt-2 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ $value }}</div>
            </div>
            @endforeach
        </div>

        <!-- Recent Activity -->
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
            <h2 class="text-xl font-semibold mb-4 text-gray-900 dark:text-gray-100">Recent Activity</h2>
            <div class="space-y-3">
                @foreach($this->getDummyReports()['Recent Activity'] as $activity)
                <div class="flex items-center justify-between p-3 bg-gray-50 dark:bg-gray-900 rounded-lg">
                    <div>
                        <div class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ $activity['action'] }}</div>
                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ $activity['date'] }}</div>
                    </div>
                    <div class="text-sm font-semibold text-blue-600 dark:text-blue-400">{{ $activity['count'] }} items</div>
                </div>
                @endforeach
            </div>
        </div>

        <!-- Top Doctors -->
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
            <h2 class="text-xl font-semibold mb-4 text-gray-900 dark:text-gray-100">Top Performing Doctors</h2>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                    <thead class="bg-gray-50 dark:bg-gray-900">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Doctor</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Patients</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Sessions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach($this->getDummyReports()['Top Doctors'] as $doctor)
                        <tr>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-gray-100">{{ $doctor['name'] }}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">{{ $doctor['patients'] }}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">{{ $doctor['sessions'] }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Monthly Trends -->
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow p-6">
            <h2 class="text-xl font-semibold mb-4 text-gray-900 dark:text-gray-100">Monthly Trends</h2>
            <div class="space-y-4">
                @foreach($this->getDummyReports()['Monthly Trends'] as $month => $data)
                <div class="border-l-4 border-blue-500 pl-4">
                    <div class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ $month }}</div>
                    <div class="grid grid-cols-3 gap-4 mt-2">
                        <div>
                            <div class="text-xs text-gray-500 dark:text-gray-400">Patients</div>
                            <div class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ number_format($data['patients']) }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-gray-500 dark:text-gray-400">Sessions</div>
                            <div class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ number_format($data['sessions']) }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-gray-500 dark:text-gray-400">Revenue</div>
                            <div class="text-sm font-medium text-gray-900 dark:text-gray-100">${{ number_format($data['revenue']) }}</div>
                        </div>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
    </div>
</x-filament-panels::page>
