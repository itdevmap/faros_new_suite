<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/** Request/job-local source reads only. No source or authorization cache across requests. */
class DisplayCodeDependencies
{
    private array $directories = [];

    public function directory(string $directory): array
    {
        if (! isset($this->directories[$directory])) {
            $files = [];
            foreach (File::allFiles(app_path($directory)) as $file) {
                $files[$file->getPathname()] = ['relative' => $file->getRelativePathname(), 'hash' => hash_file('sha256', $file->getPathname())];
            }
            $this->directories[$directory] = $files;
        }

        return $this->directories[$directory];
    }
}
