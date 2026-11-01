<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\PublicIntake\TherapistLeads\Actions\CreateTherapistLeadAction;
use App\Domains\PublicIntake\TherapistLeads\Actions\UpdateTherapistLeadAction;
use App\Domains\PublicIntake\TherapistLeads\DTO\CreateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadFilterData;
use App\Domains\PublicIntake\TherapistLeads\DTO\UpdateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadSource;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadPhoneException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Repositories\TherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadStatusBadgeVariant;
use App\Domains\Users\Support\AdminUserFieldGuard;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AdminLeadController
{
    private const int PER_PAGE = 10;

    public function __construct(
        private readonly TherapistLeadRepository $leads,
        private readonly CreateTherapistLeadAction $createLead,
        private readonly UpdateTherapistLeadAction $updateLead,
        private readonly PhoneDisplayFormatter $phones,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', TherapistLead::class);

        $filters = $this->filters($request);
        $page = max(1, (int) $request->query('page', 1));
        $paginator = $this->leads->paginate($filters, self::PER_PAGE, $page);

        if ($paginator->isEmpty() && $paginator->total() > 0 && $page > 1) {
            $page = 1;
            $paginator = $this->leads->paginate($filters, self::PER_PAGE, $page);
        }

        return response()->json([
            'data' => [
                'rows' => collect($paginator->items())
                    ->map(fn (TherapistLead $lead): array => $this->row($lead))
                    ->values()
                    ->all(),
                'status_options' => $this->options(TherapistLeadStatus::options()),
                'source_options' => $this->options(TherapistLeadSource::options()),
                'phone_countries' => PhoneCountryHelper::options(),
                'filters' => [
                    'search' => $filters->search ?? '',
                    'status' => $filters->status?->value ?? 'all',
                    'source' => $filters->source?->value ?? 'all',
                    'overdue_only' => $filters->overdueOnly,
                    'has_active_filters' => $filters->search !== null
                        || $filters->status !== null
                        || $filters->source !== null
                        || $filters->overdueOnly,
                ],
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', TherapistLead::class);

        $validated = $request->validate($this->rules(), $this->messages());

        try {
            $lead = $this->createLead->execute(CreateTherapistLeadData::fromArray($validated));
        } catch (DuplicateTherapistLeadPhoneException|InvalidTherapistLeadDataException $exception) {
            throw ValidationException::withMessages([
                'phone' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'message' => 'Lead created',
            'data' => $this->row($lead),
        ]);
    }

    public function update(Request $request, string $lead): JsonResponse
    {
        $model = $this->find($lead);
        Gate::authorize('update', $model);

        $validated = $request->validate($this->rules(), $this->messages());

        try {
            $updated = $this->updateLead->execute(UpdateTherapistLeadData::fromArray([
                ...$validated,
                'lead_id' => $model->id,
            ]));
        } catch (ModelNotFoundException) {
            abort(404, 'That lead is no longer available.');
        } catch (DuplicateTherapistLeadPhoneException|InvalidTherapistLeadDataException $exception) {
            throw ValidationException::withMessages([
                'phone' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'message' => 'Lead updated',
            'data' => $this->row($updated),
        ]);
    }

    public function destroy(string $lead): JsonResponse
    {
        $model = $this->find($lead);
        Gate::authorize('delete', $model);

        if (! $this->leads->delete((int) $model->id)) {
            abort(404, 'That lead is no longer available.');
        }

        return response()->json([
            'message' => 'Lead deleted',
        ]);
    }

    private function filters(Request $request): TherapistLeadFilterData
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', 'all');
        $source = (string) $request->query('source', 'all');

        return new TherapistLeadFilterData(
            search: $search !== '' ? $search : null,
            status: TherapistLeadStatus::tryFrom($status),
            source: TherapistLeadSource::tryFrom($source),
            overdueOnly: $request->boolean('overdue'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:255'],
            'phone' => ['required', 'string', 'regex:'.AdminUserFieldGuard::E164_PATTERN],
            'status' => ['required', 'string', Rule::in(TherapistLeadStatus::values())],
            'source' => ['nullable', 'string', Rule::in(TherapistLeadSource::values())],
            'follow_up_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'name.required' => 'Name is required.',
            'phone.required' => 'Phone number is required.',
            'phone.regex' => 'Phone number must be in E.164 format.',
            'status.required' => 'Status is required.',
            'status.in' => 'Please select a valid status.',
            'source.in' => 'Please select a valid source.',
        ];
    }

    private function find(string $lead): TherapistLead
    {
        $id = EncryptedId::decode($lead);
        $model = $this->leads->find($id);

        if ($model === null) {
            abort(404, 'That lead is no longer available.');
        }

        return $model;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(TherapistLead $lead): array
    {
        $notes = $lead->notes;
        $overdue = $lead->follow_up_date !== null
            && $lead->follow_up_date->isPast()
            && ! $lead->status->isTerminal();

        return [
            'id' => EncryptedId::encode((int) $lead->id),
            'name' => $lead->name,
            'phone' => $lead->phone,
            'phone_display' => $this->phones->format($lead->phone),
            'status' => $lead->status->value,
            'status_label' => $lead->status->label(),
            'badge' => TherapistLeadStatusBadgeVariant::for($lead->status),
            'source' => $lead->source?->value ?? '',
            'source_label' => $lead->source?->label(),
            'follow_up_date' => $lead->follow_up_date?->format('Y-m-d') ?? '',
            'follow_up_label' => $lead->follow_up_date?->format('M j, Y'),
            'overdue' => $overdue,
            'notes' => (string) ($notes ?? ''),
            'notes_preview' => filled($notes) ? Str::limit((string) $notes, 80) : null,
        ];
    }

    /**
     * @param  array<string, string>  $options
     * @return list<array{value: string, label: string}>
     */
    private function options(array $options): array
    {
        $rows = [];

        foreach ($options as $value => $label) {
            $rows[] = [
                'value' => (string) $value,
                'label' => $label,
            ];
        }

        return $rows;
    }
}
