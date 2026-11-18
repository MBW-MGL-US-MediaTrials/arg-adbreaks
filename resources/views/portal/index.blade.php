@php
    $appName = config('app.name');
    $ref = $branch ?? $release ?? $commit;
@endphp

<x-portal.layout :title="$ref === null ? $appName : $ref.' · '.$appName">
    <h1 class="text-4xl font-semibold tracking-tight wrap-anywhere text-graphite-50 sm:text-6xl">{{ $appName }}</h1>
    <dl aria-label="Build information" class="mt-4 flex flex-wrap items-baseline gap-x-5 gap-y-2 text-sm text-graphite-400">
        <div class="rounded-sm bg-emerald-500/10 px-2 py-1 font-semibold text-emerald-800 dark:text-emerald-300">
            <dt class="sr-only">Environment</dt>
            <dd>{{ app()->environment() }}</dd>
        </div>
        @foreach (['Branch' => $branch, 'Release' => $release, 'Commit' => $commit] as $label => $value)
            @if ($value !== null)
                <div class="flex min-w-0 items-baseline gap-2">
                    <dt>{{ $label }}</dt>
                    <dd class="min-w-0 font-mono wrap-anywhere text-graphite-100">{{ $value }}</dd>
                </div>
            @endif
        @endforeach
    </dl>
    <p class="mt-4 max-w-[65ch] text-graphite-400">Set up the study, see what's planned for live monitoring, or review the respondent journey.</p>

    <div data-explorer class="mt-8 grid items-start gap-x-0 gap-y-4 md:min-h-[40rem] md:grid-cols-2">
        <div>
            <nav aria-label="Study areas" class="study-dial relative mx-auto max-w-[26rem]">
                <svg viewBox="0 0 360 360" class="block w-full">
                    <a href="{{ route('dev.index') }}" class="study-dial-sector" data-area="dev" data-explorer-trigger="portal-dev-menu" aria-label="Dev: Study setup">
                        <path d="M 43.2,101 A 158,158 0 0 1 316.8,101 L 251.9,138.5 A 83,83 0 0 0 108.1,138.5 Z" />
                        <text x="180" y="61" aria-hidden="true">Dev</text>
                    </a>
                    <a href="{{ route('admin.index') }}" class="study-dial-sector portal-admin" data-area="admin" data-explorer-trigger="portal-admin-menu" aria-label="Admin: Planned live monitoring">
                        <path d="M 316.8,101 A 158,158 0 0 1 180,338 L 180,263 A 83,83 0 0 0 251.9,138.5 Z" />
                        <text x="285" y="242" aria-hidden="true">Admin</text>
                    </a>
                    <a href="{{ route('respondent.index') }}" class="study-dial-sector portal-respondent" data-area="respondent" data-explorer-trigger="portal-respondent-menu" aria-label="Respondent: Survey journey">
                        <path d="M 180,338 A 158,158 0 0 1 43.2,101 L 108.1,138.5 A 83,83 0 0 0 180,263 Z" />
                        <text x="82" y="251" aria-hidden="true">Respondent</text>
                    </a>
                </svg>
                <div class="study-dial-caption pointer-events-none absolute inset-[28%] grid place-items-center text-center font-semibold leading-tight" aria-hidden="true">
                    <span>Explore the<br>study areas</span>
                    <span data-preview="dev">Configure<br>the study</span>
                    <span data-preview="admin" class="portal-admin">Monitor<br>fieldwork <small class="mt-1 block font-medium">Planned</small></span>
                    <span data-preview="respondent" class="portal-respondent">Follow the<br>survey journey</span>
                </div>
            </nav>

        </div>

        <div class="grid gap-5 md:pl-5">
            <p data-explorer-idle hidden class="explorer-surface p-5 text-graphite-400 sm:p-7">Choose a slice to explore its pages.</p>
            <section id="portal-admin-menu" data-explorer-panel aria-labelledby="portal-admin" class="explorer-surface portal-admin p-5 sm:p-7">
                    <h2 id="portal-admin" class="text-xl font-semibold">
                        <a href="{{ route('admin.index') }}" class="text-playhead underline-offset-4 hover:underline">Admin</a>
                        <span class="ms-1 text-xs font-medium text-graphite-400">Planned</span>
                    </h2>
                    <p class="mt-1 text-sm text-graphite-400">Monitor the study while it runs.</p>
            </section>
            <section id="portal-respondent-menu" data-explorer-panel aria-labelledby="portal-respondent" class="explorer-surface portal-respondent p-5 sm:p-7">
                    <h2 id="portal-respondent" class="text-xl font-semibold">
                        <a href="{{ route('respondent.index') }}" class="text-playhead underline-offset-4 hover:underline">Open respondent journey</a>
                    </h2>
                    <p class="mt-1 text-sm text-graphite-400">Follow the assigned experience from survey handoff to return.</p>
            </section>

            <section id="portal-dev-menu" data-explorer-panel aria-labelledby="portal-dev" class="explorer-surface order-first p-5 sm:p-7">
            <h2 id="portal-dev" class="text-2xl font-semibold">
                <a href="{{ route('dev.index') }}" class="text-playhead underline-offset-4 hover:underline">Dev overview</a>
            </h2>
            <p class="mt-2 text-sm text-graphite-400">Set up Content, Creative rotations, and test cells before fieldwork.</p>

            <ul class="mt-5 divide-y divide-graphite-700 border-y border-graphite-700">
                @foreach (config('dev.tools') as $tool)
                    @if (filled($tool['route']))
                        <li>
                            <a href="{{ route($tool['route']) }}" class="group block py-2.5 hover:bg-graphite-800">
                                <span class="block text-sm font-semibold text-graphite-100 underline-offset-4 group-hover:text-playhead group-hover:underline">{{ $tool['label'] }}</span>
                                <span class="mt-0.5 block text-sm text-graphite-400">{{ $tool['description'] }}</span>
                            </a>
                        </li>
                    @endif
                @endforeach
            </ul>
            </section>
        </div>
    </div>
</x-portal.layout>
