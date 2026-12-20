<?php

declare(strict_types=1);

/**
 * Line coverage of the critical directories from a Clover report (AUDIT F-16), as a Markdown
 * table on stdout and in the GitHub step summary. Reports only; no floor is enforced yet.
 *
 * Usage: php scripts/ci/coverage-summary.php <clover.xml>
 */
$clover = $argv[1] ?? null;
if ($clover === null || ! is_file($clover)) {
    fwrite(STDERR, "usage: php scripts/ci/coverage-summary.php <clover.xml>\n");
    exit(2);
}

$dirs = ['app/Domain/Ordering', 'app/Domain/Inventory', 'app/Domain/Payment', 'app/Domain/Finance'];
$totals = array_fill_keys($dirs, [0, 0]);

$xml = simplexml_load_file($clover);
foreach ($xml === false ? [] : ($xml->xpath('//file') ?: []) as $file) {
    $path = (string) $file['name'];
    foreach ($dirs as $dir) {
        if (str_contains($path, '/'.$dir.'/')) {
            $totals[$dir][0] += (int) $file->metrics['coveredstatements'];
            $totals[$dir][1] += (int) $file->metrics['statements'];
        }
    }
}

$out = "## PHP coverage — critical directories\n\n| Directory | Lines covered |\n|---|---|\n";
foreach ($totals as $dir => [$covered, $total]) {
    $out .= sprintf("| %s | %s |\n", $dir, $total > 0 ? sprintf('%.1f%% (%d/%d)', 100 * $covered / $total, $covered, $total) : 'no lines');
}

echo $out;
$summary = getenv('GITHUB_STEP_SUMMARY');
if (is_string($summary) && $summary !== '') {
    file_put_contents($summary, $out, FILE_APPEND);
}
