<?php

namespace Tests\Feature\Console\Commands;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class RecordIdCommandsTest extends TestCase
{
    private string $recordsPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->recordsPath = $this->seedDataPath.'/records';
        File::ensureDirectoryExists($this->recordsPath.'/decisions');
        config(['records.paths' => [$this->recordsPath]]);
    }

    public function test_prints_the_id_for_the_event_time(): void
    {
        $this->artisan('record:id', ['kind' => 'DEC', '--at' => '20260923T013000Z'])
            ->expectsOutput('DEC-20260923T013000Z-cobble-bridge')
            ->assertSuccessful();

        $this->assertSame([], File::allFiles($this->recordsPath));
    }

    public function test_requires_the_event_time(): void
    {
        $this->artisan('record:id', ['kind' => 'DEC'])
            ->expectsOutput('Pass the actual UTC event time with --at; never invent one.')
            ->assertExitCode(2);
    }

    public function test_refuses_a_second_already_used_by_a_record_file_name(): void
    {
        File::put($this->recordsPath.'/decisions/DEC-20260923T013000Z-cobble-bridge.md', '# Decision');

        $this->artisan('record:id', ['kind' => 'DEC', '--at' => '20260923T013000Z'])
            ->expectsOutputToContain('Identifier collision: DEC-20260923T013000Z')
            ->assertExitCode(2);
    }

    public function test_refuses_a_second_already_used_inside_a_document(): void
    {
        File::put($this->recordsPath.'/handoff.md', "Document: `DOC-20261009T172339.944Z-bronze-kettle`\n");

        $this->artisan('record:id', ['kind' => 'DOC', '--at' => '20261009T172339Z'])
            ->expectsOutputToContain('use the event\'s actual recorded milliseconds')
            ->assertExitCode(2);
    }

    public function test_confirms_a_valid_id(): void
    {
        $this->artisan('record:check-id', ['identifier' => 'DEC-20260923T013000Z-cobble-bridge', '--kind' => 'DEC'])
            ->expectsOutput('Valid scheme v1 identifier; not evidence of approval or completion')
            ->assertSuccessful();
    }

    public function test_rejects_an_id_of_the_wrong_type(): void
    {
        $this->artisan('record:check-id', ['identifier' => 'DEC-20260923T013000Z-cobble-bridge', '--kind' => 'RUN'])
            ->expectsOutput('Expected RUN identifier, got DEC')
            ->assertExitCode(2);
    }
}
