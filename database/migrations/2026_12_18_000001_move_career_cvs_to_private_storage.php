<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /**
     * CVs used to be stored on the public disk, reachable by anyone with the
     * URL. Move every file under applications/ to the private disk, keeping
     * the same relative path so cv_path values stay valid. Files with no
     * matching application are moved too, so none are left public.
     */
    public function up(): void
    {
        $this->move(from: 'public', to: 'local');
    }

    public function down(): void
    {
        $this->move(from: 'local', to: 'public');
    }

    private function move(string $from, string $to): void
    {
        $source = Storage::disk($from);
        $target = Storage::disk($to);

        foreach ($source->allFiles('applications') as $path) {
            if (! $target->exists($path)) {
                $target->writeStream($path, $source->readStream($path));
            }

            if ($target->exists($path) && $target->size($path) === $source->size($path)) {
                $source->delete($path);
            }
        }
    }
};
