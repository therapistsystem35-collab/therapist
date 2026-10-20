<?php

declare(strict_types=1);

namespace App\Filament\Physio\Livewire;

use App\Core\Filament\TheraLinkUiAvatarsProvider;
use App\Domains\Therapists\Actions\RemoveTherapistPhotoAction;
use App\Domains\Therapists\Actions\UpdateTherapistPhotoAction;
use App\Domains\Therapists\Services\TherapistPhotoService;
use App\Domains\Users\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The optional profile photo on Profile settings. Saved on upload: it is cropped to a square, its
 * orientation fixed and its metadata stripped, then shown on the booking pages and as the panel avatar.
 */
final class PhysioProfilePhoto extends Component
{
    use WithFileUploads;

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);
    }

    public function updatedPhoto(UpdateTherapistPhotoAction $action): void
    {
        $this->validate(['photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240']], [
            'photo.image' => 'Upload a JPEG, PNG or WebP photo.',
            'photo.mimes' => 'Upload a JPEG, PNG or WebP photo.',
            'photo.max' => 'The photo must be 10 MB or smaller.',
        ]);

        /** @var UploadedFile $file */
        $file = $this->photo;
        $previous = $this->panelAvatarUrl();

        try {
            $action->execute($this->therapist(), (string) file_get_contents($file->getRealPath()));
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        } finally {
            $this->photo = null;
        }

        $this->announcePhotoChange($previous);
        Notification::make()->title('Photo saved')->success()->send();
    }

    public function removePhoto(RemoveTherapistPhotoAction $action): void
    {
        $previous = $this->panelAvatarUrl();
        $action->execute($this->therapist());
        $this->announcePhotoChange($previous);

        Notification::make()->title('Photo removed')->success()->send();
    }

    public function render(): View
    {
        $therapist = $this->therapist();

        return view('filament.physio.livewire.physio-profile-photo', [
            'photoUrl' => app(TherapistPhotoService::class)->urlFor((int) $therapist->id, 128),
            'photoLargeUrl' => app(TherapistPhotoService::class)->urlFor((int) $therapist->id, 512),
            'initials' => $therapist->initials(),
        ]);
    }

    /**
     * Tells the page (and other tabs of this browser, such as an open booking page) about the new photo, so the
     * panel avatars and the booking header change without a reload.
     */
    private function announcePhotoChange(string $previousPanelAvatar): void
    {
        $therapist = $this->therapist();

        $this->dispatch(
            'therapist-photo-changed',
            therapistId: (int) $therapist->id,
            previousAvatar: $previousPanelAvatar,
            avatar: $this->panelAvatarUrl(),
            bookingPhoto: app(TherapistPhotoService::class)->urlFor((int) $therapist->id, 512),
            initials: $therapist->initials(),
        );
    }

    private function panelAvatarUrl(): string
    {
        return app(TheraLinkUiAvatarsProvider::class)->get($this->therapist());
    }

    private function therapist(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
