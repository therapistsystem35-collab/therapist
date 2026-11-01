<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function caseDocumentsUrl(int $patientId, int $caseId): string
{
    return '/api/physio/patients/'.rawurlencode(EncryptedId::encode($patientId))
        .'/cases/'.rawurlencode(EncryptedId::encode($caseId)).'/documents';
}

it('rejects a guest and another therapist on case documents', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create(['title' => 'Right shoulder']);

    $this->getJson(caseDocumentsUrl((int) $patient->id, (int) $case->id))->assertUnauthorized();

    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);
    $this->actingAs($other)->getJson(caseDocumentsUrl((int) $patient->id, (int) $case->id))->assertForbidden();
});

it('lists uploads and deletes a case document', function (): void {
    Storage::fake('local');
    Storage::fake('r2');

    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create(['title' => 'Right shoulder']);
    $url = caseDocumentsUrl((int) $patient->id, (int) $case->id);

    $this->actingAs($owner)->getJson($url)
        ->assertOk()
        ->assertJsonPath('title', 'Right shoulder')
        ->assertJsonPath('closed', false)
        ->assertJsonPath('documents', []);

    $this->postJson($url, [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['caseUploadFile']);

    $this->post($url, [
        'caseUploadFile' => UploadedFile::fake()->create('scan.pdf', 100, 'application/pdf'),
        'caseUploadCategory' => 'X-ray',
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('documents.0.file_name', 'scan.pdf')
        ->assertJsonPath('documents.0.category', 'X-ray');

    $document = InjuryDocument::query()->where('injury_id', $case->id)->first();
    expect($document)->not->toBeNull();

    $documentUrl = $url.'/'.rawurlencode(EncryptedId::encode((int) $document->id));
    $this->getJson($documentUrl.'/url')->assertOk()->assertJsonStructure(['url']);

    $this->deleteJson($documentUrl)
        ->assertOk()
        ->assertJsonPath('documents', []);

    expect(InjuryDocument::query()->where('injury_id', $case->id)->count())->toBe(0);
});

it('refuses uploads on a closed case', function (): void {
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->closed()->create();

    $this->actingAs($owner)
        ->postJson(caseDocumentsUrl((int) $patient->id, (int) $case->id), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['case']);
});
