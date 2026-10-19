<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/*
|--------------------------------------------------------------------------
| Error-envelope single-source guardrail  (audit: consistency-1 / layering-7)
|--------------------------------------------------------------------------
|
| The error envelope has exactly ONE builder:
| App\Support\ApiResponse\ErrorEnvelope, fed by the central exception map in
| bootstrap/app.php. Controllers and services must throw a typed exception —
| never hand-roll a `['error' => [...]]` array literal, which silently drifts
| from the canonical shape (the old literals hard-coded `details: []`, a shape
| the helper deliberately omits).
|
| This is a static source scan, not a runtime path — it fails the moment a
| raw envelope literal reappears anywhere under app/.
*/

it('never hand-rolls an error-envelope literal outside ErrorEnvelope', function () {
    $offenders = collect(File::allFiles(app_path()))
        ->filter(fn ($file): bool => $file->getExtension() === 'php')
        ->reject(fn ($file): bool => $file->getFilename() === 'ErrorEnvelope.php')
        // Match an `'error' => [ ... ]` envelope literal. Log-context arrays
        // like `'error' => $e->getMessage()` use `=> $...`, not `=> [`, so
        // they are correctly ignored.
        ->filter(fn ($file): bool => preg_match('/[\'"]error[\'"]\s*=>\s*\[/', $file->getContents()) === 1)
        ->map(fn ($file): string => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});
