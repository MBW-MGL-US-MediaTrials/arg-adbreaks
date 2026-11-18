<x-portal.layout :title="'Respondent · '.config('app.name')" section="Respondent" section-route="respondent.index" theme="portal-respondent">
    <h1 class="text-4xl font-semibold tracking-tight text-graphite-50">Respondent journey</h1>
    <p class="mt-4 max-w-[65ch] text-graphite-400">Panelists don't start here. They enter from the survey with an assigned experience.</p>

    <ol aria-label="Journey stages" class="relative mt-8 grid max-w-3xl gap-5 before:absolute before:inset-bs-4 before:inset-be-10 before:start-3 before:w-px before:bg-playhead/45">
        <x-portal.journey-step id="survey-handoff" number="1" title="Survey handoff" :endpoint="'POST '.route('api.store-media-experience-parameters', [], false)" :open="true">
            <p class="max-w-[65ch] text-sm text-graphite-400">The survey stores the respondent's assigned Content and test cell. The API confirms the assignment by returning only the <code>respondent_id</code>.</p>
            <a href="{{ route('dev.api-testing.index') }}#pre-media-api" class="mt-4 inline-block text-sm font-semibold text-playhead underline underline-offset-4">Try Store Media Experience Parameters</a>
        </x-portal.journey-step>

        <x-portal.journey-step id="assigned-experience" number="2" title="Assigned experience" :endpoint="'GET '.route('respondent.experience', [], false)">
            <p class="max-w-[65ch] text-sm text-graphite-400">The survey redirects the browser with <code>uuid</code> (the respondent ID) and <code>state</code>. The app opens the assignment, saves the return state, and redirects to the clean playback URL. The player records events for that experience.</p>
            <code class="mt-3 block text-sm wrap-anywhere text-playhead">POST {{ route('respondent.events', [], false) }}</code>
            <div class="mt-4 flex flex-wrap gap-x-6 gap-y-2 text-sm font-semibold text-playhead">
                <a href="{{ route('dev.test-cells.index') }}" class="underline underline-offset-4">Explore test cell assignments</a>
                <a href="{{ route('dev.api-testing.index') }}#entry-redirect" class="underline underline-offset-4">Try the browser redirect</a>
            </div>
        </x-portal.journey-step>

        <x-portal.journey-step id="survey-return" number="3" title="Survey return" :endpoint="'POST '.route('respondent.return', [], false)">
            <p class="max-w-[65ch] text-sm text-graphite-400">After playback meets the completion rules, the browser returns to the survey with the original <code>state</code>. It waits for Continue by default or returns automatically if configured. Locally, with no survey return URL, it goes back to API testing.</p>
        </x-portal.journey-step>

        <x-portal.journey-step id="experience-results" number="4" title="Experience results" :endpoint="'GET '.route('api.get-media-experience-results', [], false)">
            <p class="max-w-[65ch] text-sm text-graphite-400">Back in the survey, a separate API request looks up the respondent's saved pause Creative results: whether the Creative appeared within the configured window and how long it was visible.</p>
            <a href="{{ route('dev.api-testing.index') }}#post-media-api" class="mt-4 inline-block text-sm font-semibold text-playhead underline underline-offset-4">Try Get Media Experience Results</a>
        </x-portal.journey-step>
    </ol>
</x-portal.layout>
