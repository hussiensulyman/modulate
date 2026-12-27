<?php

declare(strict_types=1);

/**
 * Validates commit messages against Modulate's commit convention.
 *
 * Usage:
 *   php scripts/validate-commit-msg.php <message-file>
 *   php scripts/validate-commit-msg.php --range <base>..<head> [--allow-dependabot]
 */
const ALLOWED_TYPES = 'feat|fix|docs|chore|refactor|test|ci|perf|build|style';

const TRAILER_PATTERN = '/^(Co-authored-by|Signed-off-by|Reviewed-by|BREAKING CHANGE|Refs|Fixes|Closes): /';

/**
 * Strip git scissors section, comment lines, and outer blank lines.
 */
function normalizeCommitMessage(string $raw): string
{
    $raw = str_replace(["\r\n", "\r"], "\n", $raw);
    $scissors = '# ------------------------ >8 ------------------------';

    $scissorsPos = strpos($raw, $scissors);
    if ($scissorsPos !== false) {
        $raw = substr($raw, 0, $scissorsPos);
    }

    $kept = [];
    foreach (explode("\n", $raw) as $line) {
        if (str_starts_with($line, '#')) {
            continue;
        }
        $kept[] = $line;
    }

    while ($kept !== [] && trim($kept[0]) === '') {
        array_shift($kept);
    }
    while ($kept !== [] && trim($kept[count($kept) - 1]) === '') {
        array_pop($kept);
    }

    return implode("\n", $kept);
}

/**
 * Validate a single normalized commit message and return a list of error strings.
 *
 * @return list<string>
 */
function validateCommitMessage(string $raw, bool $allowDependabot = false): array
{
    $message = normalizeCommitMessage($raw);

    if ($message === '') {
        return ['Commit message cannot be empty.'];
    }

    $lines = explode("\n", $message);
    $subject = $lines[0];

    if (
        preg_match('/^Merge pull request #\d+/', $subject) === 1
        || str_starts_with($subject, 'Merge branch ')
        || str_starts_with($subject, 'Merge remote-tracking branch ')
        || preg_match('/^Revert ".+"$/', $subject) === 1
    ) {
        return [];
    }

    if ($allowDependabot && preg_match('/^chore\(deps(?:-dev)?\): /', $subject) === 1) {
        return [];
    }

    $errors = [];

    if (str_contains($message, "\u{2014}")) {
        $errors[] = 'Em dashes (U+2014) are not allowed in commit subjects or bodies. Use a hyphen, colon, or comma instead.';
    }

    if (preg_match('/^release:/', $subject) === 1) {
        $errors[] = 'Avoid the "release:" prefix. Use an unscoped Conventional Commit type (feat:, fix:, docs:, or chore:).';
    } elseif (preg_match('/^[a-z]+\([^)]+\):/', $subject) === 1) {
        $errors[] = 'Do not use scopes in commit prefixes (for example, write "docs:" instead of "docs(site):").';
    } elseif (preg_match('/^('.ALLOWED_TYPES.'): [^\s].*$/', $subject) !== 1) {
        $errors[] = 'Subject must start with an unscoped Conventional Commit type followed by ": " (allowed: '.str_replace('|', ', ', ALLOWED_TYPES).').';
    }

    if (str_ends_with($subject, '.')) {
        $errors[] = 'Subject line must not end with a trailing period.';
    }

    if (count($lines) < 3 || trim($lines[1]) !== '') {
        $errors[] = 'Add a blank line after the subject followed by at least one bullet line starting with "• " or "- ".';

        return $errors;
    }

    $hasBullet = false;

    foreach (array_slice($lines, 2) as $index => $line) {
        $trimmed = trim($line);
        if ($trimmed === '') {
            continue;
        }

        if (preg_match('/^(\x{2022}|-) .+$/u', $line) === 1) {
            $hasBullet = true;

            continue;
        }

        if (preg_match('/^  +\S/', $line) === 1) {
            continue;
        }

        if (preg_match(TRAILER_PATTERN, $line) === 1) {
            continue;
        }

        $lineNumber = $index + 3;
        $errors[] = sprintf(
            'Line %d must be a bullet ("• " or "- "), an indented continuation (>= 2 spaces), or a standard Git trailer: %s',
            $lineNumber,
            $line
        );
    }

    if (! $hasBullet) {
        $errors[] = 'Body must include at least one bullet line starting with "• " or "- ".';
    }

    return $errors;
}

/**
 * Print formatted validation errors for a commit label.
 *
 * @param  list<string>  $errors
 */
function printErrors(string $label, array $errors): void
{
    fwrite(STDERR, PHP_EOL."Commit message check failed ({$label}):".PHP_EOL);
    foreach ($errors as $error) {
        fwrite(STDERR, "  - {$error}".PHP_EOL);
    }
    fwrite(STDERR, PHP_EOL.'Expected format:'.PHP_EOL);
    fwrite(STDERR, '  fix: concise imperative subject without trailing period'.PHP_EOL);
    fwrite(STDERR, PHP_EOL);
    fwrite(STDERR, '  • Summarize the concrete change or reason'.PHP_EOL);
    fwrite(STDERR, '  • Add more bullets as needed (or use "- ")'.PHP_EOL.PHP_EOL);
}

/**
 * Validate every non-merge commit in a Git revision range.
 */
function validateRange(string $range, bool $allowDependabot): int
{
    $command = 'git rev-list --no-merges '.escapeshellarg($range);
    $shas = [];
    $exitCode = 0;
    exec($command, $shas, $exitCode);

    if ($exitCode !== 0) {
        fwrite(STDERR, "Failed to list commits for range: {$range}".PHP_EOL);

        return 1;
    }

    if ($shas === []) {
        fwrite(STDOUT, "No non-merge commits found in range {$range}.".PHP_EOL);

        return 0;
    }

    $failed = 0;

    foreach ($shas as $sha) {
        $sha = trim($sha);
        if ($sha === '') {
            continue;
        }

        $msgLines = [];
        $msgExit = 0;
        exec('git log -1 --format=%B '.escapeshellarg($sha), $msgLines, $msgExit);
        if ($msgExit !== 0) {
            fwrite(STDERR, "Failed to read commit message for {$sha}.".PHP_EOL);

            return 1;
        }

        $shortSha = substr($sha, 0, 7);
        $errors = validateCommitMessage(implode("\n", $msgLines), $allowDependabot);
        if ($errors !== []) {
            printErrors($shortSha, $errors);
            $failed++;
        }
    }

    if ($failed > 0) {
        fwrite(STDERR, "{$failed} commit(s) failed convention checks.".PHP_EOL);

        return 1;
    }

    fwrite(STDOUT, 'Commit message check passed ('.count($shas)." commit(s) in {$range}).".PHP_EOL);

    return 0;
}

/**
 * CLI entrypoint.
 *
 * @param  list<string>  $argv
 */
function runCommitValidatorCli(array $argv): int
{
    $args = array_slice($argv, 1);
    $allowDependabot = false;
    $range = null;
    $positional = [];

    for ($i = 0; $i < count($args); $i++) {
        $arg = $args[$i];

        if ($arg === '--allow-dependabot') {
            $allowDependabot = true;

            continue;
        }

        if ($arg === '--range') {
            $next = $args[$i + 1] ?? null;
            if ($next === null || $next === '') {
                fwrite(STDERR, 'Missing value for --range.'.PHP_EOL);

                return 2;
            }
            $range = $next;
            $i++;

            continue;
        }

        if (str_starts_with($arg, '--range=')) {
            $range = substr($arg, strlen('--range='));
            if ($range === '') {
                fwrite(STDERR, 'Missing value for --range.'.PHP_EOL);

                return 2;
            }

            continue;
        }

        $positional[] = $arg;
    }

    if ($range !== null) {
        return validateRange($range, $allowDependabot);
    }

    if (count($positional) !== 1) {
        fwrite(STDERR, 'Usage: php scripts/validate-commit-msg.php <message-file> | --range <base>..<head> [--allow-dependabot]'.PHP_EOL);

        return 2;
    }

    $file = $positional[0];
    if (! is_file($file)) {
        fwrite(STDERR, "Commit message file not found: {$file}".PHP_EOL);

        return 2;
    }

    $raw = file_get_contents($file);
    if ($raw === false) {
        fwrite(STDERR, "Unable to read commit message file: {$file}".PHP_EOL);

        return 2;
    }

    $errors = validateCommitMessage($raw, $allowDependabot);
    if ($errors !== []) {
        printErrors($file, $errors);

        return 1;
    }

    return 0;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    exit(runCommitValidatorCli($argv));
}
