<?php

namespace App\Console\Commands;

use App\Support\RecordIdentifier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('record:check-id
    {identifier : The record ID to check}
    {--kind= : Also require this record type: REQ, DEC, RUN, REL or DOC}')]
#[Description('Check that a record ID follows scheme v1')]
class CheckRecordIdCommand extends Command
{
    public function handle(): int
    {
        $kind = $this->option('kind');

        try {
            RecordIdentifier::validate($this->argument('identifier'), is_string($kind) && $kind !== '' ? $kind : null);
        } catch (InvalidArgumentException $exception) {
            $this->output->getErrorStyle()->writeln("<error>{$exception->getMessage()}</error>");

            return self::INVALID;
        }

        $this->line('Valid scheme v'.RecordIdentifier::SCHEME_VERSION.' identifier; not evidence of approval or completion');

        return self::SUCCESS;
    }
}
