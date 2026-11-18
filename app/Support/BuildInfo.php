<?php

namespace App\Support;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ExceptionInterface;

/**
 * Identifies the running checkout: its branch, short commit, and release tag.
 *
 * APP_RELEASE wins over Git; an exact tag is only read on a detached checkout,
 * which is how the production server points at a release.
 */
class BuildInfo
{
    /**
     * @return array{branch: ?string, commit: ?string, release: ?string}
     */
    public function read(): array
    {
        $release = config('app.release') ?: null;
        $branch = $commit = null;

        if (file_exists(base_path('.git'))) {
            $commit = $this->git(['rev-parse', '--short', 'HEAD'], required: true);

            if ($commit !== null) {
                $branch = $this->git(['symbolic-ref', '--quiet', '--short', 'HEAD']);
                $release ??= $branch === null ? $this->git(['describe', '--tags', '--exact-match', 'HEAD']) : null;
            }
        }

        return ['branch' => $branch, 'commit' => $commit, 'release' => $release];
    }

    /** @param list<string> $arguments */
    private function git(array $arguments, bool $required = false): ?string
    {
        try {
            $result = Process::path(base_path())->timeout(1)->run(['git', ...$arguments]);
        } catch (ProcessTimedOutException|ExceptionInterface $exception) {
            report($exception);

            return null;
        }

        if ($result->failed()) {
            if ($required) {
                Log::notice('Could not read the Git revision.', ['exit_code' => $result->exitCode()]);
            }

            return null;
        }

        return trim($result->output()) ?: null;
    }
}
