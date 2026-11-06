<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\ByteFormatter;
use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Actions\RearmTherapistUpcomingRemindersAction;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Booking\Actions\CreateBookingBlockAction;
use App\Domains\Booking\Actions\DeleteBookingBlockAction;
use App\Domains\Booking\Actions\ResetBookingLinkAction;
use App\Domains\Booking\Actions\SaveLocationSettingsAction;
use App\Domains\Booking\Actions\SaveWorkingHoursAction;
use App\Domains\Booking\Actions\UpdateBookingSettingsAction;
use App\Domains\Booking\DTO\CreateBookingBlockData;
use App\Domains\Booking\DTO\UpdateBookingSettingsData;
use App\Domains\Booking\Presentation\BookingPageStatusData;
use App\Domains\Booking\Repositories\BookingBlockRepository;
use App\Domains\Booking\Repositories\LocationSettingsRepository;
use App\Domains\Booking\Repositories\WorkingHoursRepository;
use App\Domains\Booking\Services\BookingSetupService;
use App\Domains\Booking\Support\BookingLinkBuilder;
use App\Domains\Booking\Support\BookingQrCode;
use App\Domains\Exercises\Actions\SetDefaultLibraryModeAction;
use App\Domains\Exercises\DTO\SetDefaultLibraryModeData;
use App\Domains\Exercises\Services\ExerciseVisibilityService;
use App\Domains\Exercises\Support\ExerciseRateLimiter;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Exceptions\CategoryHasTransactionsException;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Finance\Services\TransactionCategoryService;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Storage\Services\StorageService;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Therapists\Actions\RemoveTherapistPhotoAction;
use App\Domains\Therapists\Actions\UpdateTherapistCurrencyAction;
use App\Domains\Therapists\Actions\UpdateTherapistPhotoAction;
use App\Domains\Therapists\Actions\UpdateTherapistReminderSettingsAction;
use App\Domains\Therapists\Actions\UpdateTherapistTimezoneAction;
use App\Domains\Therapists\Devices\Actions\RevokeDeviceSessionAction;
use App\Domains\Therapists\Devices\Exceptions\DeviceSessionNotRevocableException;
use App\Domains\Therapists\Devices\Services\DeviceSessionService;
use App\Domains\Therapists\DTO\UpdateTherapistCurrencyData;
use App\Domains\Therapists\DTO\UpdateTherapistReminderSettingsData;
use App\Domains\Therapists\DTO\UpdateTherapistTimezoneData;
use App\Domains\Therapists\DTO\UpsertTherapistLocationData;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Exceptions\CannotDeleteDefaultLocationException;
use App\Domains\Therapists\Exceptions\CannotDeleteLastLocationException;
use App\Domains\Therapists\Exceptions\LocationHasFutureAppointmentsException;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Requests\TherapistLocationRules;
use App\Domains\Therapists\Requests\TherapistReminderSettingsRules;
use App\Domains\Therapists\Services\TherapistLocationService;
use App\Domains\Therapists\Services\TherapistPhotoService;
use App\Domains\Therapists\Support\ClinicLocationLinkResolver;
use App\Domains\Therapists\Support\GoogleMapsUrlParser;
use App\Domains\Users\Actions\UpdateAuthenticatedUserProfileAction;
use App\Domains\Users\DTO\UpdateAuthenticatedUserPasswordDTO;
use App\Domains\Users\DTO\UpdateAuthenticatedUserProfileDTO;
use App\Domains\Users\Exceptions\PasswordChangeRateLimitException;
use App\Domains\Users\Models\User;
use App\Domains\Users\Services\UserService;
use App\Domains\Users\Support\PasswordChangeGuard;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\PhoneNumberRules;
use App\Http\Controllers\Api\Physio\Support\PhysioRecords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PhysioSettingsController
{
    public function show(Request $request): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $profile = $user->therapistProfile;
        $section = $this->sectionFromQuery($request->query('section'), $user);

        return response()->json(['data' => [
            'section' => $section,
            'tabs' => $this->tabs($user),
            'profile' => [
                'first_name' => (string) $user->first_name,
                'middle_name' => (string) ($user->middle_name ?? ''),
                'last_name' => (string) $user->last_name,
                'email' => (string) $user->email,
                'phone' => (string) ($user->phone ?? ''),
                'gender' => in_array(strtolower((string) ($user->gender ?? '')), ['male', 'female'], true)
                    ? strtolower((string) $user->gender)
                    : '',
            ],
            'photo_url' => $profile === null ? null : app(TherapistPhotoService::class)->urlFor((int) $user->id, 128),
            'initials' => $user->initials(),
            'currency' => (string) ($profile?->currency ?? 'USD'),
            'lbp_rate' => number_format((int) round((float) ($profile?->lbp_rate ?? 0)), 0, '.', ','),
            'timezone' => $profile === null ? TherapistTimezone::DEFAULT : TherapistTimezone::current($profile),
            'timezones' => TherapistTimezone::pickerOptions(),
            'storage' => $this->storage($user),
            'locations' => $this->locations($user),
            'devices' => $this->devices($request, $user),
            'library_enabled' => app(ExerciseVisibilityService::class)->isDefaultLibraryEnabled((int) $user->id),
            'reminders_enabled' => app(FeatureAccessService::class)->hasAutomation((int) $user->id),
            'reminders' => $this->reminders($user),
            'booking_enabled' => (bool) config('booking.enabled') && $user->isPhysioTherapist(),
            'phone_countries' => PhoneCountryHelper::options(),
        ]]);
    }

    public function updateProfile(Request $request, UpdateAuthenticatedUserProfileAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        Gate::authorize('updateProfile', $user);

        if ($request->has('phone')) {
            $request->merge([
                'phone' => app(PhoneE164Normalizer::class)->format((string) $request->input('phone')) ?? (string) $request->input('phone'),
            ]);
        }

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => array_merge(PhoneNumberRules::required(), ['max:20', Rule::unique('users', 'phone')->ignore($user->id)]),
            'gender' => ['required', 'string', Rule::in(['male', 'female'])],
        ]);

        $action->execute($user, UpdateAuthenticatedUserProfileDTO::fromArray($data));

        return response()->json(['data' => ['saved' => true]]);
    }

    public function updatePhoto(Request $request, UpdateTherapistPhotoAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $request->validate([
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'photo.image' => 'Upload a JPEG, PNG or WebP photo.',
            'photo.mimes' => 'Upload a JPEG, PNG or WebP photo.',
            'photo.max' => 'The photo must be 10 MB or smaller.',
        ]);

        $action->execute($user, (string) file_get_contents((string) $request->file('photo')?->getRealPath()));

        return response()->json(['data' => [
            'photo_url' => app(TherapistPhotoService::class)->urlFor((int) $user->id, 128),
        ]]);
    }

    public function deletePhoto(RemoveTherapistPhotoAction $action): JsonResponse
    {
        $action->execute(PhysioRecords::therapist(requireActive: true));

        return response()->json(['data' => ['photo_url' => null]]);
    }

    public function updateCurrency(Request $request, UpdateTherapistCurrencyAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $profile = $user->therapistProfile;
        abort_if($profile === null, 403);
        Gate::authorize('update', $profile);

        $rate = $this->parseLbpRate((string) $request->input('lbp_rate', ''));

        if (! is_finite($rate) || $rate < 1) {
            throw ValidationException::withMessages([
                'lbp_rate' => 'Enter a whole number of 1 or more.',
            ]);
        }

        $action->execute(new UpdateTherapistCurrencyData(
            therapistUserId: (int) $user->id,
            currency: (string) $profile->currency,
            lbpRate: $rate,
        ));

        return response()->json(['data' => [
            'lbp_rate' => number_format((int) round($rate), 0, '.', ','),
        ]]);
    }

    public function updateTimezone(Request $request, UpdateTherapistTimezoneAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $profile = $user->therapistProfile;
        abort_if($profile === null, 403);
        Gate::authorize('update', $profile);

        $data = $request->validate([
            'timezone' => ['required', 'string', Rule::in(TherapistTimezone::identifiers())],
        ]);

        $completed = app(RearmTherapistUpcomingRemindersAction::class)->countCompletedByTimezoneChange(
            (int) $user->id,
            (string) $data['timezone'],
        );

        $action->execute(new UpdateTherapistTimezoneData(
            therapistUserId: (int) $user->id,
            timezone: (string) $data['timezone'],
        ));

        return response()->json(['data' => [
            'timezone' => $data['timezone'],
            'reminders_rearmed' => $completed,
        ]]);
    }

    public function updatePassword(Request $request, UserService $users): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        Gate::authorize('updatePassword', $user);

        try {
            PasswordChangeGuard::check((int) $user->id);
        } catch (PasswordChangeRateLimitException $e) {
            throw ValidationException::withMessages(['current_password' => $e->getMessage()]);
        }

        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', Password::default()],
            'password_confirmation' => ['required', 'string', 'same:password'],
        ], [], [
            'current_password' => 'current password',
            'password' => 'new password',
            'password_confirmation' => 'password confirmation',
        ]);

        $users->updatePassword($user, new UpdateAuthenticatedUserPasswordDTO(
            password: (string) $data['password'],
            passwordConfirmation: (string) $data['password_confirmation'],
        ));

        return response()->json(['data' => ['saved' => true]]);
    }

    public function revokeDevice(Request $request, string $device, RevokeDeviceSessionAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $id = EncryptedId::decode($device);

        try {
            $action->execute($user, $id, $request->hasSession() ? (string) $request->session()->getId() : '');
        } catch (DeviceSessionNotRevocableException $e) {
            throw ValidationException::withMessages(['device' => $e->getMessage()]);
        }

        return response()->json(['data' => ['devices' => $this->devices($request, $user)]]);
    }

    public function storeLocation(Request $request, TherapistLocationService $locations): JsonResponse
    {
        return $this->saveLocation($request, $locations, null);
    }

    public function updateLocation(Request $request, string $location, TherapistLocationService $locations): JsonResponse
    {
        return $this->saveLocation($request, $locations, EncryptedId::decode($location));
    }

    public function destroyLocation(string $location, TherapistLocationService $locations): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $row = $this->ownedLocation($user, EncryptedId::decode($location));
        abort_if($row === null, 404);
        Gate::authorize('delete', $row);

        try {
            $locations->delete($row);
        } catch (CannotDeleteLastLocationException|CannotDeleteDefaultLocationException|LocationHasFutureAppointmentsException $e) {
            throw ValidationException::withMessages(['location' => $e->getMessage()]);
        }

        return response()->json(['data' => ['locations' => $this->locations($user)]]);
    }

    public function defaultLocation(string $location, TherapistLocationService $locations): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $row = $this->ownedLocation($user, EncryptedId::decode($location));
        abort_if($row === null, 404);
        Gate::authorize('update', $row);
        $locations->setDefault($row);

        return response()->json(['data' => ['locations' => $this->locations($user)]]);
    }

    public function pinFromMaps(Request $request): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $url = trim((string) $request->input('maps_url', ''));

        if ($url === '' || mb_strlen($url) > 2048 || ! RateLimiter::attempt('physio-location-maps-pin:'.$user->id, 30, fn (): bool => true, 60)) {
            return response()->json(['data' => ['pin' => null]]);
        }

        $parsed = app(GoogleMapsUrlParser::class)->parse($url);

        if (! $parsed->wasParsed || $parsed->latitude === null || $parsed->longitude === null) {
            return response()->json(['data' => ['pin' => null]]);
        }

        return response()->json(['data' => ['pin' => [
            'latitude' => $parsed->latitude,
            'longitude' => $parsed->longitude,
        ]]]);
    }

    public function updateLibrary(Request $request, SetDefaultLibraryModeAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        abort_unless(ExerciseRateLimiter::attemptApi('setDefaultLibraryMode', 20), 429);

        $enabled = $request->boolean('enabled');
        $action->execute(new SetDefaultLibraryModeData((int) $user->id, $enabled));

        return response()->json(['data' => ['library_enabled' => $enabled]]);
    }

    public function categories(Request $request): JsonResponse
    {
        $type = $request->query('type') === 'expense' ? 'expense' : 'income';

        return response()->json(['data' => [
            'type' => $type,
            'rows' => $this->categoryRows((int) PhysioRecords::therapist(requireActive: true)->id, $type),
        ]]);
    }

    public function storeCategory(Request $request, TransactionCategoryService $categories): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        Gate::authorize('create', TransactionCategory::class);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string', Rule::in(['income', 'expense'])],
        ], [
            'name.required' => 'Category name is required.',
            'type.required' => 'Please select a category type.',
        ]);

        $categories->createCustomCategory((string) $data['name'], TransactionType::from($data['type']), (int) $user->id);

        return response()->json(['data' => ['rows' => $this->categoryRows((int) $user->id, (string) $data['type'])]], 201);
    }

    public function updateCategory(Request $request, string $category, TransactionCategoryService $categories): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $row = $categories->findById(EncryptedId::decode($category));
        abort_if($row === null, 404);
        Gate::authorize('update', $row);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ], ['name.required' => 'Category name is required.']);

        $categories->updateCustomCategory((int) $row->id, (string) $data['name'], (int) $user->id);

        return response()->json(['data' => ['rows' => $this->categoryRows((int) $user->id, $row->type->value)]]);
    }

    public function destroyCategory(string $category, TransactionCategoryService $categories): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $row = $categories->findById(EncryptedId::decode($category));
        abort_if($row === null, 404);
        Gate::authorize('delete', $row);

        try {
            $categories->deleteCustomCategory((int) $row->id, (int) $user->id);
        } catch (CategoryHasTransactionsException) {
            throw ValidationException::withMessages([
                'category' => 'Cannot be deleted — this category has transactions.',
            ]);
        }

        return response()->json(['data' => ['rows' => $this->categoryRows((int) $user->id, $row->type->value)]]);
    }

    public function updateReminders(Request $request, UpdateTherapistReminderSettingsAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        abort_unless(app(FeatureAccessService::class)->hasAutomation((int) $user->id), 403);
        $profile = $user->therapistProfile;
        abort_if($profile === null, 403);
        Gate::authorize('update', $profile);

        $data = $request->validate(TherapistReminderSettingsRules::settingsRules());
        $mode = ReminderMode::from((string) $data['formReminderMode']);

        $action->execute(new UpdateTherapistReminderSettingsData(
            therapistUserId: (int) $user->id,
            reminderDisplayName: (string) ($data['formReminderDisplayName'] ?? ''),
            reminderMode: $mode,
            reminderTime: $mode === ReminderMode::FixedTime ? (string) ($data['formReminderTime'] ?? '') : null,
        ));

        return response()->json(['data' => ['saved' => true]]);
    }

    public function booking(Request $request): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $settings = app(BookingSetupService::class)->bootstrap($user);
        $links = app(BookingLinkBuilder::class);

        return response()->json(['data' => [
            'form' => [
                'enabled' => (bool) $settings->enabled,
                'new_duration_min' => $settings->new_duration_min,
                'returning_duration_min' => $settings->returning_duration_min,
                'buffer_min' => $settings->buffer_min,
                'min_notice_hours' => $settings->min_notice_hours,
                'horizon_days' => $settings->horizon_days,
                'cancel_cutoff_hours' => $settings->cancel_cutoff_hours,
                'max_upcoming_per_phone' => $settings->max_upcoming_per_phone,
                'notify_email' => (bool) $settings->notify_email,
            ],
            'link' => [
                'url' => $links->url((string) $settings->slug),
                'display' => $links->display((string) $settings->slug),
            ],
            'locations' => $this->bookingLocations($user),
            'hours' => $this->bookingHours($user),
            'blocks' => $this->bookingBlocks($user),
            'page_status' => app(BookingPageStatusData::class)->for($user),
        ]]);
    }

    public function updateBooking(
        Request $request,
        UpdateBookingSettingsAction $settingsAction,
        SaveLocationSettingsAction $locationsAction,
        SaveWorkingHoursAction $hoursAction,
    ): JsonResponse {
        $user = PhysioRecords::therapist(requireActive: true);
        $payload = $request->validate([
            'form' => ['required', 'array'],
            'form.enabled' => ['required', 'boolean'],
            'form.new_duration_min' => ['required', 'integer'],
            'form.returning_duration_min' => ['required', 'integer'],
            'form.buffer_min' => ['required', 'integer'],
            'form.min_notice_hours' => ['required', 'integer'],
            'form.horizon_days' => ['required', 'integer'],
            'form.cancel_cutoff_hours' => ['required', 'integer'],
            'form.max_upcoming_per_phone' => ['required', 'integer'],
            'form.notify_email' => ['required', 'boolean'],
            'locations' => ['present', 'array'],
            'hours' => ['present', 'array'],
        ]);

        $locationsAction->execute(array_map(function (array $row): array {
            return [
                'location_id' => EncryptedId::decode((string) ($row['id'] ?? '')),
                'offered' => (bool) ($row['offered'] ?? false),
                'capacity' => $row['capacity'] ?? null,
            ];
        }, $payload['locations']));

        foreach ($payload['hours'] as $encodedId => $ranges) {
            $hoursAction->execute(EncryptedId::decode((string) $encodedId), is_array($ranges) ? $ranges : []);
        }

        $form = $payload['form'];
        $settingsAction->execute(new UpdateBookingSettingsData(
            enabled: (bool) $form['enabled'],
            newDurationMin: (int) $form['new_duration_min'],
            returningDurationMin: (int) $form['returning_duration_min'],
            bufferMin: (int) $form['buffer_min'],
            minNoticeHours: (int) $form['min_notice_hours'],
            horizonDays: (int) $form['horizon_days'],
            cancelCutoffHours: (int) $form['cancel_cutoff_hours'],
            maxUpcomingBookings: (int) $form['max_upcoming_per_phone'],
            notifyEmail: (bool) $form['notify_email'],
        ));

        return $this->booking($request);
    }

    public function resetBookingLink(ResetBookingLinkAction $action): JsonResponse
    {
        PhysioRecords::therapist(requireActive: true);
        $settings = $action->execute();
        $links = app(BookingLinkBuilder::class);

        return response()->json(['data' => [
            'url' => $links->url((string) $settings->slug),
            'display' => $links->display((string) $settings->slug),
        ]]);
    }

    public function storeBookingBlock(Request $request, CreateBookingBlockAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $data = $request->validate([
            'kind' => ['required', 'string'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date'],
            'start_time' => ['nullable', 'string'],
            'end_time' => ['nullable', 'string'],
            'location_id' => ['nullable', 'string'],
            'label' => ['nullable', 'string'],
        ]);

        $action->execute(new CreateBookingBlockData(
            kind: (string) $data['kind'],
            startDate: (string) $data['start_date'],
            endDate: ($data['end_date'] ?? '') === '' ? null : (string) $data['end_date'],
            startTime: ($data['start_time'] ?? '') === '' ? null : (string) $data['start_time'],
            endTime: ($data['end_time'] ?? '') === '' ? null : (string) $data['end_time'],
            locationId: empty($data['location_id']) ? null : EncryptedId::decode((string) $data['location_id']),
            label: ($data['label'] ?? '') === '' ? null : (string) $data['label'],
        ));

        return response()->json(['data' => ['blocks' => $this->bookingBlocks($user)]], 201);
    }

    public function destroyBookingBlock(string $block, DeleteBookingBlockAction $action): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $action->execute(EncryptedId::decode($block));

        return response()->json(['data' => ['blocks' => $this->bookingBlocks($user)]]);
    }

    public function bookingQr(Request $request): StreamedResponse
    {
        $format = (string) $request->query('format', 'png');
        abort_unless(in_array($format, ['png', 'svg'], true), 404);
        $settings = app(BookingSetupService::class)->bootstrap(PhysioRecords::therapist(requireActive: true));
        $url = app(BookingLinkBuilder::class)->url((string) $settings->slug);
        $body = $format === 'png' ? BookingQrCode::png($url) : BookingQrCode::svg($url);

        return response()->streamDownload(function () use ($body): void {
            echo $body;
        }, 'booking-link.'.$format, [
            'Content-Type' => $format === 'png' ? 'image/png' : 'image/svg+xml',
        ]);
    }

    /**
     * @return list<array{key: string, label: string, hint: string}>
     */
    private function tabs(User $user): array
    {
        $tabs = [
            ['key' => 'profile', 'label' => 'Profile', 'hint' => 'Name and contact'],
            ['key' => 'practice', 'label' => 'Practice', 'hint' => 'Locations and billing'],
        ];

        if ((bool) config('booking.enabled') && $user->isPhysioTherapist()) {
            $tabs[] = ['key' => 'booking', 'label' => 'Booking', 'hint' => 'Online appointments'];
        }

        if (app(FeatureAccessService::class)->hasAutomation((int) $user->id)) {
            $tabs[] = ['key' => 'reminders', 'label' => 'Reminders', 'hint' => 'WhatsApp messages'];
        }

        $tabs[] = ['key' => 'exercises', 'label' => 'Exercises', 'hint' => 'Default library'];
        $tabs[] = ['key' => 'categories', 'label' => 'Categories', 'hint' => 'Income and expenses'];
        $tabs[] = ['key' => 'security', 'label' => 'Security', 'hint' => 'Password and devices'];

        return $tabs;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function storage(User $user): ?array
    {
        $profileId = $user->therapistProfile?->id;

        if ($profileId === null) {
            return null;
        }

        $stats = app(StorageService::class)->getStats((int) $profileId);

        return [
            'used_label' => $stats['used_label'],
            'used_percent' => $stats['used_percent'],
            'status' => $stats['status'],
            'used_compact' => ByteFormatter::compact((int) $stats['used_bytes']),
            'file_count' => (int) $stats['file_count'],
            'remaining_label' => $stats['remaining_label'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function locations(User $user): array
    {
        return app(TherapistLocationService::class)
            ->locationsForTherapistUser($user)
            ->sortByDesc('is_default')
            ->values()
            ->map(fn (TherapistLocation $location): array => [
                'id' => EncryptedId::encode((int) $location->id),
                'name' => (string) $location->name,
                'address' => (string) ($location->address ?? ''),
                'phone' => (string) ($location->phone ?? ''),
                'maps_url' => (string) ($location->maps_url ?? ''),
                'latitude' => (string) ($location->latitude ?? ''),
                'longitude' => (string) ($location->longitude ?? ''),
                'is_default' => (bool) $location->is_default,
                'map_url' => app(ClinicLocationLinkResolver::class)->patientFacingUrl($location),
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function devices(Request $request, User $user): array
    {
        return array_map(fn ($device): array => [
            'id' => EncryptedId::encode($device->id),
            'label' => $device->label(),
            'is_current' => $device->isCurrent,
            'is_revocable' => $device->isRevocable,
        ], app(DeviceSessionService::class)->listForUser((int) $user->id, $request->hasSession() ? (string) $request->session()->getId() : ''));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function reminders(User $user): ?array
    {
        if (! app(FeatureAccessService::class)->hasAutomation((int) $user->id)) {
            return null;
        }

        $profile = $user->therapistProfile;
        $mode = $profile?->reminder_mode instanceof ReminderMode
            ? $profile->reminder_mode->value
            : ReminderMode::Relative->value;

        return [
            'mode' => $mode,
            'time' => is_string($profile?->reminder_time) ? substr($profile->reminder_time, 0, 5) : '',
            'display_name' => (string) ($profile?->reminderDisplayName() ?? ''),
            'timezone_label' => TherapistTimezone::label(
                $profile === null ? TherapistTimezone::DEFAULT : TherapistTimezone::current($profile),
            ),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function categoryRows(int $therapistId, string $type): array
    {
        return array_map(function (array $row): array {
            $row['id'] = EncryptedId::encode((int) $row['id']);

            return $row;
        }, app(TransactionCategoryService::class)->getCategoriesForManagement($therapistId, TransactionType::from($type)));
    }

    private function saveLocation(Request $request, TherapistLocationService $locations, ?int $locationId): JsonResponse
    {
        $user = PhysioRecords::therapist(requireActive: true);
        $profile = $user->therapistProfile;
        abort_if($profile === null, 403);

        if ($locationId !== null) {
            $existing = $this->ownedLocation($user, $locationId);
            abort_if($existing === null, 404);
            Gate::authorize('update', $existing);
        } else {
            Gate::authorize('create', TherapistLocation::class);
        }

        $data = $request->validate([
            'name' => TherapistLocationRules::locationRules()['formLocation.name'],
            'address' => TherapistLocationRules::locationRules()['formLocation.address'],
            'phone' => TherapistLocationRules::locationRules()['formLocation.phone'],
            'maps_url' => TherapistLocationRules::locationRules()['formLocation.maps_url'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'is_default' => ['boolean'],
        ]);

        $locations->upsert(new UpsertTherapistLocationData(
            therapistProfileId: (int) $profile->id,
            name: (string) $data['name'],
            address: ($data['address'] ?? '') !== '' ? (string) $data['address'] : null,
            phone: ($data['phone'] ?? '') !== '' ? (string) $data['phone'] : null,
            isDefault: (bool) ($data['is_default'] ?? false),
            mapsUrl: ($data['maps_url'] ?? '') !== '' ? (string) $data['maps_url'] : null,
            locationId: $locationId,
            latitude: ($data['latitude'] ?? '') !== '' ? (string) $data['latitude'] : null,
            longitude: ($data['longitude'] ?? '') !== '' ? (string) $data['longitude'] : null,
        ));

        return response()->json(['data' => ['locations' => $this->locations($user)]], $locationId === null ? 201 : 200);
    }

    private function ownedLocation(User $user, int $locationId): ?TherapistLocation
    {
        $location = app(TherapistLocationService::class)->find($locationId);
        $profileId = $user->therapistProfile?->id;

        if ($location === null || $profileId === null || (int) $location->therapist_profile_id !== (int) $profileId) {
            return null;
        }

        return $location;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function bookingLocations(User $user): array
    {
        $settings = app(LocationSettingsRepository::class)->settingsByLocation((int) $user->id);

        return app(LocationSettingsRepository::class)->ownedLocations((int) $user->id)
            ->map(fn ($location): array => [
                'id' => EncryptedId::encode((int) $location->id),
                'name' => (string) $location->name,
                'address' => (string) ($location->address ?? ''),
                'offered' => (bool) ($settings->get($location->id)?->offered ?? false),
                'capacity' => (int) ($settings->get($location->id)?->capacity ?? 1),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function bookingHours(User $user): array
    {
        $hours = [];

        foreach (app(LocationSettingsRepository::class)->ownedLocations((int) $user->id) as $location) {
            $hours[EncryptedId::encode((int) $location->id)] = app(WorkingHoursRepository::class)
                ->rangesForLocation((int) $user->id, (int) $location->id);
        }

        return $hours;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function bookingBlocks(User $user): array
    {
        return app(BookingBlockRepository::class)
            ->upcoming((int) $user->id, now()->toDateString())
            ->map(fn ($block): array => [
                'id' => EncryptedId::encode((int) $block->id),
                'label' => (string) ($block->label ?? ''),
                'start_date' => $block->start_date?->toDateString(),
                'end_date' => $block->end_date?->toDateString(),
                'start_time' => $block->start_time !== null ? substr((string) $block->start_time, 0, 5) : null,
                'end_time' => $block->end_time !== null ? substr((string) $block->end_time, 0, 5) : null,
            ])
            ->values()
            ->all();
    }

    private function sectionFromQuery(mixed $section, User $user): string
    {
        $reminders = app(FeatureAccessService::class)->hasAutomation((int) $user->id);
        $booking = (bool) config('booking.enabled') && $user->isPhysioTherapist();

        return match ($section) {
            'account', 'profile' => 'profile',
            'security' => 'security',
            'reminders' => $reminders ? 'reminders' : 'practice',
            'appointment', 'practice', 'locations' => 'practice',
            'exercises' => 'exercises',
            'categories' => 'categories',
            'booking' => $booking ? 'booking' : 'profile',
            default => 'profile',
        };
    }

    private function parseLbpRate(string $value): float
    {
        $normalized = trim(preg_replace('/\s+/u', '', $value) ?? $value);

        if ($normalized === '') {
            return 0.0;
        }

        if (str_contains($normalized, '.')) {
            [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');
            $normalized = preg_match('/^0+$/', $fraction) === 1 ? $whole : $normalized;
        }

        $normalized = str_replace(',', '', $normalized);

        if (preg_match('/^\d{1,3}(?:\.\d{3})+$/', $normalized) === 1) {
            $normalized = str_replace('.', '', $normalized);
        }

        if (! is_numeric($normalized)) {
            return NAN;
        }

        return (float) (int) round((float) $normalized);
    }
}
