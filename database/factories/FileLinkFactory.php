<?php

namespace Database\Factories;

use App\Models\File;
use App\Models\FileLink;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FileLink>
 */
class FileLinkFactory extends Factory
{
    /**
     * Define the model's default state: a link to the current version of a file.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'folder_id' => Folder::factory(),
            'file_id' => File::factory()->withVersion(),
            'file_version_id' => fn (array $attributes): int => File::query()->findOrFail($attributes['file_id'])->current_version_id,
            'created_by' => User::factory(),
        ];
    }
}
