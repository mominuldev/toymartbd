<?php

declare(strict_types=1);

/*
 * Exception messages stay out of log calls (audit S-9, CLAUDE.md rule 20).
 *
 * A QueryException's message is the SQL with its bindings — a phone number, an address line —
 * and an HTTP client exception's message carries the provider's response body. RedactSensitiveData
 * masks phones and e-mails but cannot recognise an address. So no `Log::…(…)` / `logger(…)` call
 * in app/ may mention `getMessage()`: log `App\Support\Logging\ExceptionContext::of($e)` (class,
 * code and a message with the SQL and bodies removed), or the exception class and a reason code.
 */
it('never puts getMessage() into a log call', function (): void {
    $offenders = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
            continue;
        }
        $tokens = token_get_all((string) file_get_contents($file->getPathname()));
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (! is_array($token) || ! in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
                continue;
            }
            if (! in_array(ltrim($token[1], '\\'), ['Log', 'logger', 'Illuminate\Support\Facades\Log'], true)) {
                continue;
            }

            // The whole statement from the facade/helper to its `;`.
            $statement = '';
            $depth = 0;
            for ($j = $i + 1; $j < $count; $j++) {
                $text = is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
                if ($text === ';' && $depth === 0) {
                    break;
                }
                $depth += match ($text) {
                    '(', '[' => 1,
                    ')', ']' => -1,
                    default => 0,
                };
                $statement .= $text;
            }

            if (str_contains($statement, 'getMessage')) {
                $offenders[] = str_replace(base_path().'/', '', $file->getPathname()).':'.$token[2];
            }
        }
    }

    sort($offenders);

    expect($offenders)->toBe([], 'Log ExceptionContext::of($e) instead of $e->getMessage() (audit S-9).');
});
