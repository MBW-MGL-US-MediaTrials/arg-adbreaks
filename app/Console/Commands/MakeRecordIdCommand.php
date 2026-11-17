<?php

namespace App\Console\Commands;

use App\Support\RecordIdentifier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

#[Signature('record:id
    {kind : Record type: REQ, DEC, RUN, REL or DOC}
    {--at= : The actual UTC event time, as YYYYMMDDTHHMMSSZ (or YYYYMMDDTHHMMSS.mmmZ with recorded milliseconds)}')]
#[Description('Print a scheme v1 record ID for a record type and event time, without saving anything')]
class MakeRecordIdCommand extends Command
{
    public function handle(): int
    {
        $timestamp = $this->option('at');

        if (! is_string($timestamp) || $timestamp === '') {
            return $this->reject('Pass the actual UTC event time with --at; never invent one.');
        }

        try {
            $identifier = RecordIdentifier::make($this->argument('kind'), $timestamp, $this->existingIdentifiers());
        } catch (InvalidArgumentException $exception) {
            return $this->reject($exception->getMessage());
        }

        $this->line($identifier);

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function existingIdentifiers(): array
    {
        $identifiers = [];

        foreach (config('records.paths') as $path) {
            if (! File::isDirectory($path)) {
                continue;
            }

            foreach (File::allFiles($path, true) as $file) {
                preg_match_all('/'.RecordIdentifier::PATTERN.'/', $file->getFilename()."\n".$file->getContents(), $matches);
                array_push($identifiers, ...$matches[0]);
            }
        }

        return $identifiers;
    }

    private function reject(string $message): int
    {
        $this->output->getErrorStyle()->writeln("<error>{$message}</error>");

        return self::INVALID;
    }
}
