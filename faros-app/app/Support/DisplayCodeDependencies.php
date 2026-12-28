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
                $relative = str_replace('\\', '/', $file->getRelativePathname());
                $actual = hash_file('sha256', $file->getPathname());
                // Release metadata applies only to exact parity-tested performance
                // changes. Any unrecognized edit still invalidates cached displays.
                $equivalent = config('display_code_equivalence.files', [])[$directory.'/'.$relative][$actual] ?? $actual;
                $hash = is_string($equivalent) && preg_match('/^[a-f0-9]{64}$/D', $equivalent) ? $equivalent : $actual;
                $files[$file->getPathname()] = ['relative' => $file->getRelativePathname(), 'hash' => $hash];
            }
            $this->directories[$directory] = $files;
        }

        return $this->directories[$directory];
    }
}
