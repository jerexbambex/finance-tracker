<?php

namespace App\Services\Statements;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Statements uploaded through the mobile API, kept on the private local disk
 * so the app can preview, poll and import without sending the file again.
 * Each lives under its owner's folder and is gone a day after upload.
 */
class StatementUploads
{
    public const KEEP_HOURS = 24;

    private const DIRECTORY = 'statement-uploads';

    /** @return string The upload's id. */
    public function store(User $user, UploadedFile $file): string
    {
        $id = (string) Str::uuid();
        $extension = strtolower($file->getClientOriginalExtension());

        Storage::disk('local')->putFileAs($this->folder($user), $file, $id.'.'.$extension);

        return $id;
    }

    /** The stored file as an upload, or null if it isn't this user's or has gone. */
    public function find(User $user, string $id): ?UploadedFile
    {
        $path = $this->path($user, $id);

        return $path === null ? null : new UploadedFile(
            Storage::disk('local')->path($path),
            'statement.'.pathinfo($path, PATHINFO_EXTENSION),
            test: true,
        );
    }

    public function delete(User $user, string $id): void
    {
        if ($path = $this->path($user, $id)) {
            Storage::disk('local')->delete($path);
        }
    }

    /** Deletes uploads older than KEEP_HOURS. */
    public function prune(): int
    {
        $disk = Storage::disk('local');
        $cutoff = now()->subHours(self::KEEP_HOURS)->getTimestamp();
        $deleted = 0;

        foreach ($disk->allFiles(self::DIRECTORY) as $path) {
            if ($disk->lastModified($path) < $cutoff) {
                $disk->delete($path);
                $deleted++;
            }
        }

        return $deleted;
    }

    private function path(User $user, string $id): ?string
    {
        if (! Str::isUuid($id)) {
            return null;
        }

        foreach (Storage::disk('local')->files($this->folder($user)) as $path) {
            if (pathinfo($path, PATHINFO_FILENAME) === $id) {
                return $path;
            }
        }

        return null;
    }

    private function folder(User $user): string
    {
        return self::DIRECTORY.'/'.$user->id;
    }
}
