@php
    $inputClass = 'min-h-10 w-full rounded border border-graphite-700 bg-graphite-950 px-3 text-sm text-graphite-100 focus:border-playhead focus:outline-none focus:ring-2 focus:ring-playhead/40';
    $buttonClass = 'min-h-10 rounded bg-playhead px-4 text-sm font-medium text-graphite-950 transition-colors duration-150 hover:bg-graphite-50 disabled:cursor-not-allowed disabled:opacity-50';
    $jsonClass = 'max-h-72 overflow-auto whitespace-pre-wrap break-all rounded border border-graphite-700 bg-graphite-950 p-4 text-xs leading-relaxed text-graphite-100';
    $roundTrip = [
        ['anchor' => 'pre-media-api', 'name' => 'Store Media Experience Parameters', 'method' => 'POST', 'path' => route('api.store-media-experience-parameters', absolute: false), 'summary' => 'Survey server sends the assignment before redirecting.'],
        ['anchor' => 'entry-redirect', 'name' => 'Entry redirect', 'method' => 'GET', 'path' => route('respondent.experience', absolute: false).'?uuid=…&state=…', 'summary' => 'Browser plays the experience, then returns to the survey with state unchanged.'],
        ['anchor' => 'post-media-api', 'name' => 'Get Media Experience Results', 'method' => 'GET', 'path' => route('api.get-media-experience-results', absolute: false).'?respondent_id=…', 'summary' => 'Survey server reads what happened during the experience.'],
    ];
    $fieldColumns = ['Field', 'Type', 'Required', 'Usage'];
    $responseColumns = ['Status', 'Body', 'Meaning'];
    $preMediaRequest = [
        ['respondent_id', 'string, max 200', 'Yes', 'The survey\'s ID for the person. The entry link sends the same value as uuid, and the post-media API is queried with it.'],
        ['content_id', 'string', 'Yes', 'Approved Content ID, such as love_is_blind, mapped to active Content in the catalog.'],
        ['test_cell_id', 'string, max 100', 'Yes', 'Configured Test Cell ID. Selects the Creative pods and pause Creative.'],
        ['list', 'string, max 200', 'No', 'Sample list label stored with the experience. Omit or send null when unused.'],
    ];
    $preMediaResponses = [
        ['201', '{"respondent_id": "<submitted ID>"}', 'Assignment stored. Redirect the respondent to the entry link.'],
        ['422', '{"message", "errors"}', 'Rejected: missing field, unknown test cell, unmapped Content, or a schedule that cannot play.'],
    ];
    $postMediaRequest = [
        ['respondent_id', 'string, max 200', 'Yes', 'Returns results from the newest experience for this respondent, regardless of list.'],
    ];
    $postMediaResponses = [
        ['200', 'pause_creative_appeared_in_time_window: boolean', 'Whether the pause Creative first appeared at or before the run’s window of active Content playback.'],
        ['200', 'pause_creative_visible_seconds: number', 'Total seconds the pause Creative was visible, including after the window.'],
        ['404', '{"message"}', 'No experience exists for that ID.'],
        ['422', '{"message", "errors"}', 'The respondent ID is missing or invalid, or an internal experience ID was sent.'],
    ];
@endphp

<x-dev.layout title="API testing">
    <div data-respondent-tool @if ($returnedState !== null) data-returned-state="{{ $returnedState }}" @endif>
        @if ($returnedState !== null)
            <section role="status" aria-labelledby="returned-title" class="mb-6 rounded-md border border-playhead/60 bg-graphite-900 p-5">
                <h2 id="returned-title" class="text-lg font-medium">Returned from the experience</h2>
                <p class="mt-1 max-w-[72ch] text-sm text-graphite-400">This page stood in for the survey because <code class="font-mono">SURVEY_RETURN_URL</code> is empty. The survey would resume with this state:</p>
                <p class="mt-3 break-all font-mono text-sm">{{ $returnedState }}</p>
            </section>
        @endif
        <p class="max-w-[72ch] text-graphite-400">
            Act as the survey. The survey talks to this app through two separate APIs, with a browser redirect between them. Every request below calls the real endpoint; nothing is simulated.
        </p>
        <p class="mt-2 max-w-[72ch] text-sm text-caution">
            Use synthetic IDs only. Every successful pre-media call creates a new experience, even when the respondent ID is unchanged. Requests are never automatically retried.
        </p>
        <noscript><p class="mt-4 text-caution" role="alert">Enable JavaScript to send requests and inspect responses in this tool.</p></noscript>

        <ol aria-label="Survey round trip" class="mt-6 grid gap-px overflow-hidden rounded-md border border-graphite-700 bg-graphite-700 md:grid-cols-3">
            @foreach ($roundTrip as $step)
                <li class="flex min-w-0 flex-col gap-1 bg-graphite-900 p-4">
                    <a href="#{{ $step['anchor'] }}" class="font-medium underline-offset-4 hover:underline">{{ $step['name'] }}</a>
                    <p class="break-all font-mono text-xs text-graphite-400"><span class="text-graphite-100">{{ $step['method'] }}</span> {{ $step['path'] }}</p>
                    <p class="text-sm text-graphite-400">{{ $step['summary'] }}</p>
                </li>
            @endforeach
        </ol>

        <section id="pre-media-api" aria-labelledby="pre-media-title" class="mt-10 scroll-mt-16">
            <h2 id="pre-media-title" class="text-xl font-semibold">Store Media Experience Parameters</h2>
            <p class="mt-1 break-all font-mono text-sm"><span class="font-semibold text-playhead">POST</span> {{ route('api.store-media-experience-parameters') }}</p>
            <p class="mt-2 max-w-[72ch] text-sm text-graphite-400">
                Called by the survey's server before it redirects the respondent. It registers who the respondent is and what they are assigned to watch. Send JSON with <code class="font-mono">Content-Type: application/json</code> and <code class="font-mono">Accept: application/json</code>. The app plays what it is told; it does not randomize.
                Each new run keeps the <a href="{{ route('dev.index') }}#defaults" class="text-playhead underline underline-offset-4">shared playback defaults</a> in effect when it is stored.
            </p>
            <div class="mt-5 grid gap-6 xl:grid-cols-2">
                @include('dev.respondents.reference-table', ['caption' => 'Request body (JSON)', 'columns' => $fieldColumns, 'rows' => $preMediaRequest])
                @include('dev.respondents.reference-table', ['caption' => 'Responses', 'columns' => $responseColumns, 'rows' => $preMediaResponses])
            </div>

            <details class="mt-5 rounded-md border border-graphite-700 bg-graphite-900 p-4">
                <summary class="cursor-pointer font-medium">Allowed Content and Test Cell IDs</summary>
                <div class="mt-3 grid gap-4 text-sm sm:grid-cols-2">
                    <div class="flex flex-col gap-2">
                        <h3 class="font-mono font-medium">content_id</h3>
                        <p class="text-graphite-400">Approved strings. An ID must also map to active Content with a playable schedule.</p>
                        <ul class="flex flex-wrap gap-x-4 gap-y-1">
                            @foreach ($approvedContentIds as $id)
                                <li><code>{{ $id->value }}</code></li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="flex flex-col gap-2">
                        <h3 class="font-mono font-medium">test_cell_id</h3>
                        <p class="text-graphite-400">Stable strings from the <a href="{{ route('dev.test-cells.index') }}" class="text-playhead underline underline-offset-4">configured test cells</a>, not local database IDs.</p>
                        <ul class="flex flex-col gap-1">
                            @forelse ($cells as $cell)
                                <li class="break-words"><code>{{ $cell->key }}</code> <span class="text-graphite-400">· {{ $cell->label }}</span></li>
                            @empty
                                <li>No test cells configured.</li>
                            @endforelse
                        </ul>
                    </div>
                </div>
            </details>

            <form data-intake-form method="POST" action="{{ route('api.store-media-experience-parameters') }}" data-entry-url="{{ route('respondent.experience') }}" class="mt-6 grid gap-px overflow-hidden rounded-md border border-graphite-700 bg-graphite-700 lg:grid-cols-2">
                <section aria-labelledby="create-respondent-title" class="min-w-0 bg-graphite-900 p-5">
                    <h3 id="create-respondent-title" class="text-lg font-medium">Send a test assignment</h3>
                    <p class="mt-1 text-sm text-graphite-400">Choose the assignment the survey would send. Laravel does not randomize it.</p>

                    @if ($contents->isEmpty() || $cells->isEmpty())
                        <p class="mt-4 text-sm text-caution" role="status">
                            Add active Content in the <a href="{{ route('dev.catalog.index') }}" class="underline underline-offset-4">catalog</a>
                            and configure <a href="{{ route('dev.test-cells.index') }}" class="underline underline-offset-4">test cells</a> before creating an experience. The post-media API is still available below.
                        </p>
                    @endif

                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <div class="flex flex-col gap-1.5">
                            <label for="respondent-id" class="text-sm font-medium">Respondent ID</label>
                            <input id="respondent-id" name="respondent_id" value="{{ $respondentId }}" required maxlength="200" autocomplete="off" class="{{ $inputClass }}">
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="respondent-list" class="text-sm font-medium">List <span class="font-normal text-graphite-400">(optional)</span></label>
                            <input id="respondent-list" name="list" maxlength="200" autocomplete="off" aria-describedby="respondent-list-help" class="{{ $inputClass }}">
                            <p id="respondent-list-help" class="text-xs text-graphite-400">Leave blank to omit it from the JSON.</p>
                        </div>
                        <div class="flex flex-col gap-1.5 sm:col-span-2">
                            <label for="respondent-state" class="text-sm font-medium">Survey state</label>
                            <input id="respondent-state" name="state" value="{{ $state }}" required maxlength="2048" autocomplete="off" aria-describedby="respondent-state-help" class="{{ $inputClass }}">
                            <p id="respondent-state-help" class="text-xs text-graphite-400">Not part of the pre-media API call. The entry link carries it, and the return sends it back unchanged.</p>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="respondent-content" class="text-sm font-medium">Content ID</label>
                            <select id="respondent-content" name="content_id" required aria-describedby="respondent-content-help" class="{{ $inputClass }}">
                                <option value="">Choose Content</option>
                                @foreach ($contents as $content)
                                    <option value="{{ $content->content_id->value }}">{{ $content->title }} ({{ $content->content_id->value }})</option>
                                @endforeach
                            </select>
                            <p id="respondent-content-help" class="text-xs text-graphite-400">Lists active Content with an approved Content ID. Map IDs in the Content catalog.</p>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="respondent-cell" class="text-sm font-medium">Test Cell ID</label>
                            <select id="respondent-cell" name="test_cell_id" required class="{{ $inputClass }}">
                                <option value="">Choose a Test Cell ID</option>
                                @foreach ($cells as $cell)
                                    <option value="{{ $cell->key }}">{{ $cell->key }} · {{ $cell->label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <button data-submit type="submit" @disabled($contents->isEmpty() || $cells->isEmpty()) class="{{ $buttonClass }} mt-5">Send assignment</button>
                    <h3 class="mt-6 mb-2 text-sm font-medium">Payload preview</h3>
                    <pre data-payload-preview class="{{ $jsonClass }}">Enable JavaScript to preview the payload.</pre>
                </section>

                <section aria-labelledby="intake-exchange-title" class="min-w-0 bg-graphite-900 p-5">
                    <h3 id="intake-exchange-title" class="text-lg font-medium">Exchange</h3>
                    <p class="mt-1 text-sm text-graphite-400">The last request this page sent and the API's response.</p>
                    <h3 class="mt-5 mb-2 text-sm font-medium">Last sent JSON</h3>
                    <pre data-request-json class="{{ $jsonClass }}">No request sent.</pre>
                    <h3 class="mt-5 text-sm font-medium">Response</h3>
                    <p data-response-status role="status" aria-live="polite" class="mt-1 mb-2 text-sm text-graphite-400">No response yet.</p>
                    <pre data-response-json class="{{ $jsonClass }}">No response yet.</pre>
                    <h3 id="entry-redirect" class="mt-6 scroll-mt-16 text-sm font-medium">Next: browser redirect</h3>
                    <a data-entry-link hidden class="mt-2 inline-flex min-h-10 items-center rounded bg-playhead px-4 text-sm font-medium text-graphite-950 hover:bg-graphite-50">Open entry link</a>
                    <p class="mt-3 max-w-[72ch] text-sm text-graphite-400">
                        Not an API call. After a successful response, opens <code class="font-mono">/experience?uuid=…&amp;state=…</code> in this tab, as the survey redirect would. Finishing there returns to <code class="font-mono">SURVEY_RETURN_URL</code>, or to this page when it is empty.
                    </p>
                </section>
            </form>
        </section>

        <section id="post-media-api" aria-labelledby="post-media-title" class="mt-12 scroll-mt-16 border-t border-graphite-700 pt-8">
            <h2 id="post-media-title" class="text-xl font-semibold">Get Media Experience Results</h2>
            <p class="mt-1 break-all font-mono text-sm"><span class="font-semibold text-playhead">GET</span> {{ route('api.get-media-experience-results') }}?respondent_id=…</p>
            <p class="mt-2 max-w-[72ch] text-sm text-graphite-400">
                After the respondent returns, the survey sends only <code>respondent_id</code> with <code>Accept: application/json</code>. Laravel selects the latest experience internally and returns its tracked results. This call does not change the experience.
            </p>
            <div class="mt-5 grid gap-6 xl:grid-cols-2">
                @include('dev.respondents.reference-table', ['caption' => 'Query parameter', 'columns' => $fieldColumns, 'rows' => $postMediaRequest])
                @include('dev.respondents.reference-table', ['caption' => 'Responses', 'columns' => $responseColumns, 'rows' => $postMediaResponses])
            </div>

            <form data-stats-form method="GET" action="{{ route('api.get-media-experience-results') }}" class="mt-6 rounded-md border border-graphite-700 bg-graphite-900 p-5">
                <h3 class="text-lg font-medium">Query a respondent</h3>
                <p class="mt-1 max-w-[72ch] text-sm text-graphite-400">
                    Filled in after a pre-media call on this page. Query again after playback to see the values the survey would receive.
                </p>
                <div class="mt-4 flex flex-wrap items-end gap-4">
                    <div class="flex min-w-64 max-w-xl flex-1 flex-col gap-1.5">
                        <label for="stats-value" class="text-sm font-medium">Respondent ID</label>
                        <input id="stats-value" name="respondent_id" required maxlength="200" autocomplete="off" class="{{ $inputClass }}">
                    </div>
                    <button data-submit type="submit" class="{{ $buttonClass }}">Send query</button>
                </div>
                <p data-request-json class="mt-4 break-all font-mono text-xs text-graphite-400">No query sent.</p>
                <p data-response-status role="status" aria-live="polite" class="mt-2 mb-2 text-sm text-graphite-400">No response yet.</p>
                <pre data-response-json class="{{ $jsonClass }}">No response yet.</pre>
            </form>
        </section>
    </div>
</x-dev.layout>
