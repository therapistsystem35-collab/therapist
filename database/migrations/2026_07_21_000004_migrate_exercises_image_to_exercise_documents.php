<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('exercises_image')
            ->join('exercise', 'exercises_image.exercise_id', '=', 'exercise.id')
            ->whereNotNull('exercise.user_id')
            ->select([
                'exercises_image.exercise_id',
                'exercises_image.image_url',
                'exercises_image.created_at',
                'exercises_image.updated_at',
                'exercise.user_id',
            ])
            ->orderBy('exercises_image.id')
            ->each(function (object $image): void {
                $path = (string) $image->image_url;
                $basename = basename($path);
                $extension = strtolower((string) pathinfo($basename, PATHINFO_EXTENSION));

                DB::table('exercise_documents')->updateOrInsert(
                    ['exercise_id' => (int) $image->exercise_id, 'file_path' => $path],
                    [
                        'file_name' => $basename !== '' ? $basename : null,
                        'file_type' => $extension !== '' ? $extension : 'jpg',
                        'file_size' => null,
                        'formatted_file_size' => null,
                        'file_hash' => null,
                        'category' => 'image',
                        'uploaded_by' => (int) $image->user_id,
                        'created_at' => $image->created_at,
                        'updated_at' => $image->updated_at,
                    ],
                );
            });
    }

    public function down(): void
    {
        DB::table('exercise_documents')
            ->where('category', 'image')
            ->whereIn('file_path', DB::table('exercises_image')->select('image_url'))
            ->delete();
    }
};
