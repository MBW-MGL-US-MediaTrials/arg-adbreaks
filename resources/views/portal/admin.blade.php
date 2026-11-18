<x-portal.layout :title="'Admin · '.config('app.name')" section="Admin" section-route="admin.index" theme="portal-admin">
    <h1 class="text-4xl font-semibold tracking-tight text-graphite-50">Admin mission control</h1>
    <div class="mt-6 max-w-[65ch] border-t-2 border-playhead pt-5">
        <span class="rounded-sm bg-playhead/10 px-2 py-1 text-xs font-medium text-playhead">Planned</span>
        <p class="mt-3 text-graphite-400">This area will help the study team monitor live sessions, check whether respondents return to the survey, and spot playback problems. No live monitoring is available yet.</p>
        <a href="{{ config('dev.issues_url') }}/51" class="mt-5 inline-block font-medium text-playhead underline underline-offset-4 hover:text-graphite-50">Track Admin mission control on GitHub</a>
    </div>
</x-portal.layout>
