<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\AssessmentDictionary\Models\AssessmentCategory;
use App\Domains\AssessmentDictionary\Models\AssessmentFile;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

const DICTIONARY = '/api/admin/assessment-dictionary';

function dictionaryPhysio(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return $user;
}

function dictionaryCategory(string $name, ?AssessmentCategory $parent = null, int $order = 0): AssessmentCategory
{
    return AssessmentCategory::query()->create(['name' => $name, 'parent_id' => $parent?->id, 'sort_order' => $order]);
}

function dictionaryFile(AssessmentCategory $category, string $title, string $path = 'assessment-dictionary/2026/12/a.pdf'): AssessmentFile
{
    Storage::disk('r2')->put($path, '%PDF-1.4 test');

    return AssessmentFile::query()->create([
        'category_id' => $category->id,
        'title' => $title,
        'file_path' => $path,
        'file_name' => $title.'.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 13,
    ]);
}

function dictionaryId(int|AssessmentCategory|AssessmentFile $record): string
{
    return rawurlencode(EncryptedId::encode(is_int($record) ? $record : (int) $record->id));
}

function dictionaryPdf(string $name = 'Berg Balance Scale.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF");
}

beforeEach(function (): void {
    Storage::fake('r2');
});

it('lets only admins manage the dictionary and only physios read it', function (): void {
    $category = dictionaryCategory('Neuro');
    $file = dictionaryFile($category, 'ASIA chart');

    $patient = User::factory()->patient()->create();
    $physio = dictionaryPhysio();
    // A therapist account without a physiotherapist profile is not a physio.
    $otherTherapist = User::factory()->therapist()->create();

    // Guests are refused everywhere.
    $this->getJson('/api/physio/library')->assertUnauthorized();
    $this->getJson(DICTIONARY.'/categories')->assertUnauthorized();
    $this->getJson('/api/physio/library/files/'.dictionaryId($file).'/url')->assertUnauthorized();

    // Patients and non-physio therapists see nothing, read or write.
    foreach ([$patient, $otherTherapist] as $user) {
        $this->actingAs($user)->getJson('/api/physio/library')->assertForbidden();
        $this->actingAs($user)->getJson('/api/physio/library/files?category='.dictionaryId($category))->assertForbidden();
        $this->actingAs($user)->getJson('/api/physio/library/files/'.dictionaryId($file).'/url')->assertForbidden();
        $this->actingAs($user)->getJson(DICTIONARY.'/categories')->assertForbidden();
        $this->actingAs($user)->getJson(DICTIONARY.'/files/'.dictionaryId($file).'/url')->assertForbidden();
    }

    // Physios read and download, but every admin endpoint refuses them.
    $this->actingAs($physio)->getJson('/api/physio/library')->assertOk()->assertJsonPath('data.0.name', 'Neuro');
    $this->actingAs($physio)->getJson('/api/physio/library/files/'.dictionaryId($file).'/url')->assertOk()->assertJsonStructure(['data' => ['url']]);
    $this->actingAs($physio)->getJson(DICTIONARY.'/categories')->assertForbidden();
    $this->actingAs($physio)->getJson(DICTIONARY.'/files')->assertForbidden();
    $this->actingAs($physio)->postJson(DICTIONARY.'/categories', ['name' => 'Hack'])->assertForbidden();
    $this->actingAs($physio)->deleteJson(DICTIONARY.'/files/'.dictionaryId($file))->assertForbidden();
    $this->actingAs($physio)->post(DICTIONARY.'/files', ['category_id' => EncryptedId::encode((int) $category->id), 'title' => 'X', 'file' => dictionaryPdf()])->assertForbidden();

    // An inactive admin is refused by the policies.
    $inactiveAdmin = User::factory()->admin()->create(['is_active' => false]);
    $this->actingAs($inactiveAdmin)->getJson(DICTIONARY.'/categories')->assertForbidden();

    expect(AssessmentCategory::query()->count())->toBe(1)
        ->and(AssessmentFile::query()->count())->toBe(1);
});

it('builds, renames, moves and reorders nested categories', function (): void {
    $admin = User::factory()->admin()->create();

    $neuro = $this->actingAs($admin)->postJson(DICTIONARY.'/categories', ['name' => ' Neuro '])->assertCreated()->json('data.id');
    $spine = $this->actingAs($admin)->postJson(DICTIONARY.'/categories', ['name' => 'Spine', 'parent_id' => $neuro])->assertCreated()->json('data.id');
    $ortho = $this->actingAs($admin)->postJson(DICTIONARY.'/categories', ['name' => 'Ortho'])->assertCreated()->json('data.id');

    $rows = AssessmentCategory::query()->orderBy('id')->get();
    expect($rows->pluck('name')->all())->toBe(['Neuro', 'Spine', 'Ortho'])
        ->and($rows[1]->parent_id)->toBe($rows[0]->id)
        ->and($rows->pluck('sort_order')->all())->toBe([0, 0, 1]);

    // Rename and move Spine to the top level: it goes to the end of its new siblings.
    $this->actingAs($admin)->putJson(DICTIONARY.'/categories/'.rawurlencode($spine), ['name' => 'Spinal cord', 'parent_id' => null])
        ->assertOk()->assertExactJson(['data' => ['updated' => true]]);
    $moved = AssessmentCategory::query()->findOrFail(EncryptedId::decode($spine));
    expect($moved->name)->toBe('Spinal cord')
        ->and($moved->parent_id)->toBeNull()
        ->and($moved->sort_order)->toBe(2);

    $this->actingAs($admin)->postJson(DICTIONARY.'/categories/reorder', ['ids' => [$spine, $neuro, $ortho]])->assertOk();
    expect(AssessmentCategory::query()->orderBy('sort_order')->pluck('name')->all())->toBe(['Spinal cord', 'Neuro', 'Ortho']);

    $this->actingAs($admin)->getJson(DICTIONARY.'/categories')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Spinal cord')
        ->assertJsonPath('data.0.parent_id', null)
        ->assertJsonPath('meta.max_bytes', 20 * 1024 * 1024)
        ->assertJsonStructure(['data' => [['id', 'name', 'parent_id', 'sort_order', 'files_count', 'children_count']], 'meta' => ['extensions', 'max_bytes']]);
});

it('refuses circular categories', function (): void {
    $admin = User::factory()->admin()->create();
    $neuro = dictionaryCategory('Neuro');
    $spine = dictionaryCategory('Spine', $neuro);
    $asia = dictionaryCategory('ASIA', $spine);

    $this->actingAs($admin)->putJson(DICTIONARY.'/categories/'.dictionaryId($neuro), ['name' => 'Neuro', 'parent_id' => EncryptedId::encode((int) $neuro->id)])
        ->assertUnprocessable()
        ->assertJsonPath('errors.parent_id.0', 'A category cannot be its own parent.');

    $this->actingAs($admin)->putJson(DICTIONARY.'/categories/'.dictionaryId($neuro), ['name' => 'Neuro', 'parent_id' => EncryptedId::encode((int) $asia->id)])
        ->assertUnprocessable()
        ->assertJsonPath('errors.parent_id.0', 'A category cannot be moved under one of its own subcategories.');

    $this->actingAs($admin)->postJson(DICTIONARY.'/categories', ['name' => 'Lost', 'parent_id' => EncryptedId::encode(999_999)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['parent_id']);

    $this->actingAs($admin)->postJson(DICTIONARY.'/categories/reorder', ['ids' => [EncryptedId::encode((int) $neuro->id), EncryptedId::encode((int) $spine->id)]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['ids']);

    expect($neuro->fresh()->parent_id)->toBeNull()
        ->and($spine->fresh()->parent_id)->toBe($neuro->id);
});

it('refuses to delete a category that still has subcategories or files', function (): void {
    $admin = User::factory()->admin()->create();
    $neuro = dictionaryCategory('Neuro');
    $spine = dictionaryCategory('Spine', $neuro);
    dictionaryFile($spine, 'ASIA chart');
    $empty = dictionaryCategory('Empty');

    $this->actingAs($admin)->deleteJson(DICTIONARY.'/categories/'.dictionaryId($neuro))
        ->assertUnprocessable()
        ->assertJsonPath('errors.category.0', 'This category still holds 1 subcategory. Move or delete them first.');

    $this->actingAs($admin)->deleteJson(DICTIONARY.'/categories/'.dictionaryId($spine))
        ->assertUnprocessable()
        ->assertJsonPath('errors.category.0', 'This category still holds 1 file. Move or delete them first.');

    $this->actingAs($admin)->deleteJson(DICTIONARY.'/categories/'.dictionaryId($empty))
        ->assertOk()->assertExactJson(['data' => ['deleted' => true]]);

    expect(AssessmentCategory::query()->pluck('name')->sort()->values()->all())->toBe(['Neuro', 'Spine']);
});

it('uploads, edits, moves, replaces and deletes a document, keeping storage clean', function (): void {
    $admin = User::factory()->admin()->create();
    $neuro = dictionaryCategory('Neuro');
    $ortho = dictionaryCategory('Ortho');

    $first = $this->actingAs($admin)->post(DICTIONARY.'/files', [
        'category_id' => EncryptedId::encode((int) $neuro->id),
        'title' => 'Berg balance',
        'description' => 'Balance test',
        'file' => dictionaryPdf(),
    ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

    // The same name again never overwrites the first file.
    $this->actingAs($admin)->post(DICTIONARY.'/files', [
        'category_id' => EncryptedId::encode((int) $neuro->id),
        'title' => 'Berg balance (copy)',
        'file' => dictionaryPdf(),
    ], ['Accept' => 'application/json'])->assertCreated();

    $files = AssessmentFile::query()->orderBy('id')->get();
    expect($files)->toHaveCount(2)
        ->and($files[0]->file_path)->not->toBe($files[1]->file_path)
        ->and($files[0]->file_path)->toStartWith('assessment-dictionary/')
        ->and($files[0]->file_name)->toBe('Berg Balance Scale.pdf')
        ->and($files[0]->mime_type)->toBe('application/pdf')
        ->and($files[0]->description)->toBe('Balance test');
    Storage::disk('r2')->assertExists([$files[0]->file_path, $files[1]->file_path]);

    // Edit details and move it, without a new file: the stored document stays.
    $this->actingAs($admin)->post(DICTIONARY.'/files/'.rawurlencode($first), [
        'category_id' => EncryptedId::encode((int) $ortho->id),
        'title' => 'Berg balance scale',
        'description' => '',
        'sort_order' => 3,
    ], ['Accept' => 'application/json'])->assertOk();
    $edited = $files[0]->fresh();
    expect($edited->category_id)->toBe($ortho->id)
        ->and($edited->title)->toBe('Berg balance scale')
        ->and($edited->description)->toBeNull()
        ->and($edited->sort_order)->toBe(3)
        ->and($edited->file_path)->toBe($files[0]->file_path);

    // Replace the document: the new one is stored and the old one removed.
    $this->actingAs($admin)->post(DICTIONARY.'/files/'.rawurlencode($first), [
        'category_id' => EncryptedId::encode((int) $ortho->id),
        'title' => 'Berg balance scale',
        'file' => UploadedFile::fake()->image('scale.png', 40, 40),
    ], ['Accept' => 'application/json'])->assertOk();
    $replaced = $edited->fresh();
    expect($replaced->file_path)->not->toBe($edited->file_path)
        ->and($replaced->file_name)->toBe('scale.png')
        ->and($replaced->mime_type)->toBe('image/png');
    Storage::disk('r2')->assertMissing($edited->file_path);
    Storage::disk('r2')->assertExists($replaced->file_path);

    // Search by title and filter by category (the category includes everything under it).
    // "scale" is in one title and in the other's original file name.
    $this->actingAs($admin)->getJson(DICTIONARY.'/files?search=scale')->assertOk()->assertJsonPath('meta.total', 2);
    $this->actingAs($admin)->getJson(DICTIONARY.'/files?search=(copy)')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Berg balance (copy)')
        ->assertJsonPath('data.0.category_path', ['Neuro'])
        ->assertJsonPath('meta.total', 1);
    $this->actingAs($admin)->getJson(DICTIONARY.'/files?category='.dictionaryId($ortho))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Berg balance scale')
        ->assertJsonPath('data.0.category_path', ['Ortho']);

    $this->actingAs($admin)->deleteJson(DICTIONARY.'/files/'.rawurlencode($first))->assertOk();
    expect(AssessmentFile::query()->count())->toBe(1);
    Storage::disk('r2')->assertMissing($replaced->file_path);
});

it('validates the document type and size on the server', function (): void {
    $admin = User::factory()->admin()->create();
    $category = dictionaryCategory('Neuro');
    $post = fn (UploadedFile $file) => $this->actingAs($admin)->post(DICTIONARY.'/files', [
        'category_id' => EncryptedId::encode((int) $category->id),
        'title' => 'Doc',
        'file' => $file,
    ], ['Accept' => 'application/json']);

    $post(UploadedFile::fake()->createWithContent('script.exe', 'MZ binary'))->assertUnprocessable()->assertJsonValidationErrors(['file']);
    // A text file renamed to .pdf is refused by its content (a real upload: fakes guess the type from the name).
    $path = tempnam(sys_get_temp_dir(), 'dict');
    file_put_contents($path, 'just some text, not a PDF');
    $post(new UploadedFile($path, 'notes.pdf', null, null, true))->assertUnprocessable()->assertJsonValidationErrors(['file']);
    $post(UploadedFile::fake()->create('huge.pdf', 20_481, 'application/pdf'))->assertUnprocessable()->assertJsonValidationErrors(['file']);
    $this->actingAs($admin)->post(DICTIONARY.'/files', ['category_id' => EncryptedId::encode((int) $category->id), 'title' => 'No file'], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['file']);

    expect(AssessmentFile::query()->count())->toBe(0)
        ->and(Storage::disk('r2')->allFiles())->toBe([]);
});

it('removes the stored object when the upload succeeds but the record is not saved', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(DICTIONARY.'/files', [
        'category_id' => EncryptedId::encode(999_999),
        'title' => 'Orphan',
        'file' => dictionaryPdf(),
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.category_id.0', 'The category no longer exists.');

    expect(AssessmentFile::query()->count())->toBe(0)
        ->and(Storage::disk('r2')->allFiles())->toBe([]);
});

it('lets a physio browse a category, search across categories and download with the original name', function (): void {
    $physio = dictionaryPhysio();
    $neuro = dictionaryCategory('Neuro');
    $spine = dictionaryCategory('Spine', $neuro);
    dictionaryFile($spine, 'ASIA chart', 'assessment-dictionary/2026/12/asia.pdf');
    $berg = dictionaryFile($neuro, 'Berg balance', 'assessment-dictionary/2026/12/berg.pdf');
    $berg->update(['file_name' => 'مقياس بيرغ.pdf']);

    $this->actingAs($physio)->getJson('/api/physio/library')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.files_count', 1)
        ->assertJsonPath('data.0.children_count', 1);

    $this->actingAs($physio)->getJson('/api/physio/library/files?category='.dictionaryId($neuro))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Berg balance');

    $this->actingAs($physio)->getJson('/api/physio/library/files?search=asia')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.category_path', ['Neuro', 'Spine'])
        ->assertJsonPath('data.0.previewable', true);

    $this->actingAs($physio)->getJson('/api/physio/library/files')->assertOk()->assertJsonCount(0, 'data');

    $url = (string) $this->actingAs($physio)->getJson('/api/physio/library/files/'.dictionaryId($berg).'/url')->assertOk()->json('data.url');
    expect($url)->not->toBe('');

    Storage::disk('r2')->delete('assessment-dictionary/2026/12/berg.pdf');
    $this->actingAs($physio)->getJson('/api/physio/library/files/'.dictionaryId($berg).'/url')->assertNotFound();
    $this->actingAs($physio)->getJson('/api/physio/library/files/'.dictionaryId(999_999).'/url')->assertNotFound();
});

it('lists one folder\'s own files for the admin explorer, to admins only', function (): void {
    $admin = User::factory()->admin()->create();
    $neuro = dictionaryCategory('Neuro');
    $spine = dictionaryCategory('Spine', $neuro);
    dictionaryFile($neuro, 'Berg balance', 'assessment-dictionary/2026/12/berg.pdf');
    dictionaryFile($spine, 'ASIA chart', 'assessment-dictionary/2026/12/asia.pdf');

    $this->actingAs($admin)->getJson(DICTIONARY.'/categories/'.dictionaryId($neuro).'/files')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Berg balance')
        ->assertJsonPath('data.0.category_path', ['Neuro']);
    $this->actingAs($admin)->getJson(DICTIONARY.'/categories/'.dictionaryId($spine).'/files')
        ->assertOk()
        ->assertJsonPath('data.0.category_path', ['Neuro', 'Spine']);
    $this->actingAs($admin)->getJson(DICTIONARY.'/categories/'.dictionaryId(999_999).'/files')->assertNotFound();

    $this->actingAs(dictionaryPhysio())->getJson(DICTIONARY.'/categories/'.dictionaryId($neuro).'/files')->assertForbidden();
    $this->actingAs(User::factory()->patient()->create())->getJson(DICTIONARY.'/categories/'.dictionaryId($neuro).'/files')->assertForbidden();
});

it('gives every category a stable key that links children to parents across requests', function (): void {
    $admin = User::factory()->admin()->create();
    $neuro = dictionaryCategory('Neuro');
    $spine = dictionaryCategory('Spine', $neuro);
    dictionaryFile($spine, 'ASIA chart');

    $first = $this->actingAs($admin)->getJson(DICTIONARY.'/categories')->assertOk()->json('data');
    $second = $this->actingAs($admin)->getJson(DICTIONARY.'/categories')->assertOk()->json('data');
    $byName = static fn (array $rows): array => collect($rows)->keyBy('name')->all();
    [$a, $b] = [$byName($first), $byName($second)];

    // Encrypted ids change on every encoding; keys do not, and a child's parent_key is its parent's key.
    expect($a['Neuro']['id'])->not->toBe($b['Neuro']['id'])
        ->and($a['Neuro']['key'])->toBe($b['Neuro']['key'])
        ->and($a['Spine']['parent_key'])->toBe($a['Neuro']['key'])
        ->and($a['Neuro']['parent_key'])->toBeNull()
        ->and(EncryptedId::decode($a['Spine']['parent_id']))->toBe($neuro->id);

    $this->actingAs($admin)->getJson(DICTIONARY.'/categories/'.dictionaryId($spine).'/files')
        ->assertOk()
        ->assertJsonPath('data.0.category_key', $a['Spine']['key']);
    $this->actingAs(dictionaryPhysio())->getJson('/api/physio/library')
        ->assertOk()
        ->assertJsonPath('data.1.parent_key', $a['Neuro']['key']);
});
