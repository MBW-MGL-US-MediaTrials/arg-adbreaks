@php
    $inputClass = 'min-h-10 w-full rounded border border-graphite-700 bg-graphite-950 px-3 text-sm text-graphite-100 focus:border-playhead focus:outline-none focus:ring-2 focus:ring-playhead/40';
    $buttonClass = 'min-h-10 rounded bg-playhead px-4 text-sm font-medium text-graphite-950 transition-colors duration-150 hover:bg-graphite-50 disabled:cursor-not-allowed disabled:opacity-50';
    $jsonClass = 'max-h-72 overflow-auto whitespace-pre-wrap break-all rounded border border-graphite-700 bg-graphite-950 p-4 text-xs leading-relaxed text-graphite-100';
@endphp

<x-dev.layout title="Respondents">
    <div data-respondent-tool @if ($returnedState !== null) data-returned-state="{{ $returnedState }}" @endif>
        @if ($returnedState !== null)
            <section role="status" aria-labelledby="returned-title" class="mb-6 rounded-md border border-playhead/60 bg-graphite-900 p-5">
                <h2 id="returned-title" class="text-lg font-medium">Returned from the experience</h2>
                <p class="mt-1 max-w-[72ch] text-sm text-graphite-400">This page stood in for the survey because <code class="font-mono">SURVEY_RETURN_URL</code> is empty. The survey would resume with this state:</p>
                <p class="mt-3 break-all font-mono text-sm">{{ $returnedState }}</p>
            </section>
        @endif
        <p class="max-w-[72ch] text-graphite-400">
            Act as the survey: send an assignment, open the entry link the survey redirects to, then retrieve the experience data. These are the real APIs and routes, not simulated responses.
        </p>
        <p class="mt-2 max-w-[72ch] text-sm text-caution">
            Use synthetic IDs only. Every successful submission creates a new experience, even when the ID is unchanged. Requests are never automatically retried.
        </p>
        <noscript><p class="mt-4 text-caution" role="alert">Enable JavaScript to send requests and inspect responses in this tool.</p></noscript>

        <form data-intake-form method="POST" action="{{ route('api.media-experiences.store') }}" data-entry-url="{{ route('respondent.experience') }}" class="mt-6 grid gap-px overflow-hidden rounded-md border border-graphite-700 bg-graphite-700 lg:grid-cols-2">
            <section aria-labelledby="create-respondent-title" class="min-w-0 bg-graphite-900 p-5">
                <h2 id="create-respondent-title" class="text-lg font-medium">Create a test respondent</h2>
                <p class="mt-1 text-sm text-graphite-400">Choose the assignment the survey would send. Laravel does not randomize it.</p>

                @if ($contents->isEmpty() || $cells->isEmpty())
                    <p class="mt-4 text-sm text-caution" role="status">
                        Add active Content in the <a href="{{ route('dev.catalog.index') }}" class="underline underline-offset-4">catalog</a>
                        and configure <a href="{{ route('dev.test-cells.index') }}" class="underline underline-offset-4">test cells</a> before creating an experience. Stats lookup is still available below.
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
                        <p id="respondent-state-help" class="text-xs text-graphite-400">Not part of the API call. The entry link carries it, and the return sends it back unchanged.</p>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="respondent-content" class="text-sm font-medium">Content</label>
                        <select id="respondent-content" name="content_id" required aria-describedby="respondent-content-help" class="{{ $inputClass }}">
                            <option value="">Choose Content</option>
                            @foreach ($contents as $content)
                                <option value="{{ $content->content_id->value }}">{{ $content->title }} ({{ $content->content_id->value }})</option>
                            @endforeach
                        </select>
                        <p id="respondent-content-help" class="text-xs text-graphite-400">Lists active Content with an approved Content ID. Map IDs in the Content catalog.</p>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="respondent-cell" class="text-sm font-medium">Test cell</label>
                        <select id="respondent-cell" name="test_cell" required class="{{ $inputClass }}">
                            <option value="">Choose a test cell</option>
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
                <h2 id="intake-exchange-title" class="text-lg font-medium">Intake API exchange</h2>
                <p class="mt-1 break-all font-mono text-xs text-graphite-400">POST {{ route('api.media-experiences.store') }}</p>
                <p class="mt-1 font-mono text-xs text-graphite-400">Content-Type: application/json</p>
                <h3 class="mt-5 mb-2 text-sm font-medium">Last sent JSON</h3>
                <pre data-request-json class="{{ $jsonClass }}">No request sent.</pre>
                <h3 class="mt-5 text-sm font-medium">Response</h3>
                <p data-response-status role="status" aria-live="polite" class="mt-1 mb-2 text-sm text-graphite-400">No response yet.</p>
                <pre data-response-json class="{{ $jsonClass }}">No response yet.</pre>
                <a data-entry-link hidden class="mt-5 inline-flex min-h-10 items-center rounded bg-playhead px-4 text-sm font-medium text-graphite-950 hover:bg-graphite-50">Open entry link</a>
                <p class="mt-3 max-w-[72ch] text-sm text-graphite-400">
                    Opens <code class="font-mono">/experience?uuid=…&amp;state=…</code> in this tab, as the survey redirect would. Continue there returns to <code class="font-mono">SURVEY_RETURN_URL</code>, or to this page when it is empty.
                </p>
            </section>
        </form>

        <form data-stats-form method="GET" action="{{ route('api.pause-creative-stats') }}" class="mt-8 border-t border-graphite-700 pt-6">
            <h2 class="text-lg font-medium">Retrieve experience data</h2>
            <p class="mt-1 max-w-[72ch] text-sm text-graphite-400">
                Respondent ID returns the newest experience for that respondent, regardless of list. Experience ID pins one experience. Retrieve again after playback to see the saved values the survey receives.
            </p>
            <div class="mt-4 flex flex-wrap items-end gap-4">
                <div class="flex min-w-44 flex-col gap-1.5">
                    <label for="stats-field" class="text-sm font-medium">Look up by</label>
                    <select id="stats-field" name="field" class="{{ $inputClass }}">
                        <option value="respondent_id">Respondent ID</option>
                        <option value="experience_id">Experience ID</option>
                    </select>
                </div>
                <div class="flex min-w-64 max-w-xl flex-1 flex-col gap-1.5">
                    <label for="stats-value" class="text-sm font-medium">Lookup value</label>
                    <input id="stats-value" name="value" required maxlength="200" autocomplete="off" class="{{ $inputClass }}">
                </div>
                <button data-submit type="submit" class="{{ $buttonClass }}">Retrieve stats</button>
            </div>
            <p data-request-json class="mt-4 break-all font-mono text-xs text-graphite-400">No stats request sent.</p>
            <p data-response-status role="status" aria-live="polite" class="mt-2 mb-2 text-sm text-graphite-400">No response yet.</p>
            <pre data-response-json class="{{ $jsonClass }}">No response yet.</pre>
        </form>
    </div>
</x-dev.layout>
