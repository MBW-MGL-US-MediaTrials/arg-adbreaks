<x-respondent.layout title="Finished">
    <h1 class="text-3xl font-semibold tracking-tight text-balance">You have finished watching.</h1>
    @unless ($returned ?? false)
        <p class="max-w-[72ch] text-graphite-400">Continue to go back to the survey.</p>
        <form method="POST" action="{{ route('respondent.return') }}">
            @csrf
            <button type="submit" class="min-h-11 rounded bg-playhead px-6 py-2 font-semibold text-graphite-950 hover:bg-graphite-50">Continue</button>
        </form>
    @endunless
</x-respondent.layout>
