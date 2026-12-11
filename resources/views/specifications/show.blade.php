@use('App\Enums\RequirementState')
@use('Illuminate\Support\Str')
@use('Mews\Purifier\Facades\Purifier')

<x-layout :title="$project->name . ' - ' . config('app.name')">
    <x-slot:head>
        @vite(['resources/css/main.css', 'resources/js/main.js'])
    </x-slot:head>

    <div
        x-data="{ is_open: false, is_mobile: false }"
        x-resize.document="is_mobile = window.getComputedStyle($refs.burger).display !== 'none'"
        class="min-h-screen bg-white text-gray-800 dark:bg-gray-950 dark:text-gray-400">

        <header class="fixed inset-x-0 top-0 z-20 flex h-16 items-center border-b border-gray-100 bg-white dark:border-gray-800 dark:bg-gray-950">
            <a href="/" class="flex h-full shrink-0 items-center justify-center px-4 xl:w-(--sidebar-width) xl:border-r xl:border-gray-100 dark:xl:border-gray-800">
                <img src="/images/logo.svg" alt="Spectacular" class="h-8 w-auto mt-1 dark:brightness-0 dark:invert">
            </a>

            <div class="flex w-full items-center justify-end gap-4 px-4">
                <a href="/app/projects/{{ $project->sqid }}" class="btn btn-primary-outline">Open in app</a>
                <a href="/app/register" class="btn btn-primary">Create an account</a>
                <button
                    x-ref="burger"
                    type="button"
                    class="-mr-2 flex size-10 items-center justify-center rounded-lg text-gray-700 transition hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-800 xl:hidden"
                    aria-label="Toggle specification navigation"
                    :aria-expanded="is_open.toString()"
                    @click="is_open = !is_open">

                    <span class="relative block size-5" aria-hidden="true">
                        <span class="absolute left-0 top-1/2 h-0.5 w-full rounded bg-current transition" :class="is_open ? 'rotate-45' : '-translate-y-2'"></span>
                        <span class="absolute left-0 top-1/2 h-0.5 w-full rounded bg-current transition" :class="is_open ? 'opacity-0' : 'opacity-100'"></span>
                        <span class="absolute left-0 top-1/2 h-0.5 w-full rounded bg-current transition" :class="is_open ? '-rotate-45' : 'translate-y-2'"></span>
                    </span>
                </button>
            </div>
        </header>

        <div class="flex">
            <div
                class="transition-color duration-250"
                :class="[
                    is_mobile ? 'fixed inset-0 z-20' : 'hidden',
                    is_open ? 'bg-black/20 dark:bg-black/50 pointer-events-auto' : 'bg-black/0 pointer-events-none',
                ]"
                @click="is_open = false">
            </div>

            <aside
                class="fixed bottom-0 left-0 top-16 z-30 w-(--sidebar-width) max-w-full shrink-0 xl:translate-x-0"
                :class="[
                    is_open ? 'translate-x-0' : '-translate-x-full',
                    is_mobile ? 'transition-transform' : 'transition-none',
                ]"
                x-trap.noscroll="is_open && is_mobile"
                x-cloak>

                <div class="h-full overflow-y-auto border-r border-gray-100 bg-white p-8 dark:border-gray-800 dark:bg-gray-950">
                    <div class="border-b border-gray-100 pb-6 mb-8 dark:border-gray-800">
                        <h2 class="text-xl font-semibold mb-3">Build with clarity</h2>
                        <p class="mb-4">Turn your ideas into clear specifications your team can shape together. Capture requirements, uncover unknowns, and give AI coding agents the context they need to build.</p>
                        <p class="mb-4">Create an account to start your own project, or open this specification in the app for extra features like filtering and AI integration.</p>
                        <a href="/app/register" class="btn btn-primary">Create an account</a>
                    </div>

                    <nav aria-label="Specification" class="space-y-3" @click="is_open = false">
                        <a href="#introduction" class="block hover:text-black dark:hover:text-white">Introduction</a>
                        <a href="#users" class="block hover:text-black dark:hover:text-white">{{ __('Users', locale: $project->locale) }}</a>
                        <a href="#features" class="block hover:text-black dark:hover:text-white">{{ __('Features', locale: $project->locale) }}</a>

                        @foreach ($project->features as $feature)
                            <div class="pl-4">
                                <a href="#feature_{{ $feature->sqid }}" class="block text-sm hover:text-black dark:hover:text-white">{{ $feature->name }}</a>

                                @if ($feature->requirements->isNotEmpty())
                                    <ol class="mt-3 space-y-3 pl-4">
                                        @foreach ($feature->requirements as $requirement)
                                            <li>
                                                <a href="#requirement_{{ $requirement->sqid }}" class="block text-sm leading-tight hover:text-black dark:hover:text-white">{{ Str::ucfirst($requirement->name) }}</a>
                                            </li>
                                        @endforeach
                                    </ol>
                                @endif
                            </div>
                        @endforeach
                    </nav>
                </div>
            </aside>

            <main class="mt-16 min-w-0 w-full px-4 py-8 xl:ml-(--sidebar-width) xl:px-8">
                <div class="mx-auto max-w-4xl space-y-8">
                    <section id="introduction">
                        <h1 class="font-display text-4xl font-semibold mb-6">{{ $project->name }}</h1>

                        @if ($project->description)
                            <div class="prose">{!! Purifier::clean($project->description) !!}</div>
                        @endif
                    </section>

                    <section id="users">
                        <h2 class="text-3xl mb-4">{{ __('Users', locale: $project->locale) }}</h2>

                        <div class="space-y-4">
                            @forelse ($project->actors as $actor)
                                <div>
                                    <h3 class="text-xl font-semibold">{{ $actor->name }}</h3>
                                    <p>{{ $actor->summary }}</p>
                                </div>
                            @empty
                                <p class="italic text-gray-400">{{ __('No user roles defined', locale: $project->locale) }}</p>
                            @endforelse
                        </div>
                    </section>

                    <section id="features" class="space-y-6">
                        <h2 class="text-3xl">{{ __('Features', locale: $project->locale) }}</h2>

                        @forelse ($project->features as $feature)
                            <article id="feature_{{ $feature->sqid }}">
                                <h3 class="text-2xl font-semibold mb-4">{{ $feature->name }}</h3>

                                @if ($feature->description)
                                    <div class="prose mb-6">{!! Purifier::clean($feature->description) !!}</div>
                                @endif

                                <div class="space-y-8 mt-6">
                                    @forelse ($feature->requirements as $requirement)
                                        <section id="requirement_{{ $requirement->sqid }}" class="relative {{ $requirement->is_draft ? 'opacity-75' : '' }}">
                                            <div class="absolute -top-4 right-10 flex gap-2">
                                                @if ($requirement->state === RequirementState::DRAFT)
                                                    <span class="bg-gray-400 text-white rounded-full px-4 py-1 dark:bg-gray-700 dark:text-gray-100">{{ __('Draft', locale: $project->locale) }}</span>
                                                @elseif ($requirement->state === RequirementState::BLOCKED)
                                                    <span class="bg-red-400 text-white rounded-full px-4 py-1 dark:bg-red-950 dark:text-red-100">{{ __('Blocked', locale: $project->locale) }}</span>
                                                @elseif ($requirement->state === RequirementState::COMPLETE)
                                                    <span class="bg-green-400 text-white rounded-full px-4 py-1 dark:bg-green-950 dark:text-green-100">{{ __('Complete', locale: $project->locale) }}</span>
                                                @elseif ($requirement->state === RequirementState::IMPLEMENTED)
                                                    <span class="bg-blue-400 text-white rounded-full px-4 py-1 dark:bg-blue-950 dark:text-blue-100">{{ __('Implemented', locale: $project->locale) }}</span>
                                                @endif
                                            </div>

                                            <div class="rounded-xl border border-gray-200 dark:border-gray-800">
                                                <div class="flex items-center gap-4 bg-gray-200 rounded-t-xl p-4 py-5 dark:bg-gray-800">
                                                    <h4 class="text-xl font-semibold mr-auto">
                                                        <a href="#requirement_{{ $requirement->sqid }}">{{ $requirement->title }}</a>
                                                    </h4>
                                                </div>

                                                <div class="bg-white space-y-4 py-4 dark:bg-gray-900">
                                                    @if ($requirement->is_blocked)
                                                        <div class="bg-red-400 text-white px-4 py-2 dark:bg-red-950 dark:text-red-100">{{ $requirement->blocked_reason }}</div>
                                                    @endif

                                                    <div class="px-4">
                                                        @if ($requirement->description)
                                                            <div class="prose">{!! Purifier::clean($requirement->description) !!}</div>
                                                        @else
                                                            <p class="italic text-gray-400 dark:text-gray-500">{{ __('No description', locale: $project->locale) }}</p>
                                                        @endif
                                                    </div>

                                                    @if ($requirement->unknowns->isNotEmpty())
                                                        <div class="space-y-2">
                                                            @foreach ($requirement->unknowns as $unknown)
                                                                <div class="bg-yellow-200 px-4 py-2 text-gray-950 dark:bg-yellow-950 dark:text-yellow-100">{{ $unknown->name }}</div>
                                                            @endforeach
                                                        </div>
                                                    @endif

                                                    @if ($requirement->source)
                                                        <p class="px-4"><strong>{{ __('Source', locale: $project->locale) }}:</strong> {{ $requirement->source }}</p>
                                                    @endif
                                                </div>

                                                @if ($requirement->criteria->isNotEmpty())
                                                    <ul class="border-t border-gray-200 divide-y divide-gray-200 dark:border-gray-800 dark:divide-gray-800">
                                                        @foreach ($requirement->criteria as $criterion)
                                                            <li class="flex gap-4 items-center bg-white px-4 py-2 dark:bg-gray-900">
                                                                <span class="mr-auto">{{ $criterion->name }}</span>

                                                                @if ($criterion->is_complete)
                                                                    <span class="flex items-center gap-1 text-green-400 text-nowrap dark:text-green-500">
                                                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="size-5" aria-hidden="true">
                                                                            <path d="M10.97 4.97a.75.75 0 0 1 1.07 1.05l-3.99 4.99a.75.75 0 0 1-1.08.02L4.324 8.384a.75.75 0 1 1 1.06-1.06l2.094 2.093 3.473-4.425z"/>
                                                                        </svg>

                                                                        {{ __('Complete', locale: $project->locale) }}
                                                                    </span>
                                                                @endif
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                @endif

                                                <div class="flex justify-between items-center bg-gray-200 rounded-b-xl px-4 py-2 dark:bg-gray-800">
                                                    <div class="text-sm text-gray-400 dark:text-gray-500"><strong>{{ __('Ref', locale: $project->locale) }}:</strong> {{ $requirement->reference }}</div>
                                                </div>
                                            </div>
                                        </section>
                                    @empty
                                        <p class="italic text-gray-400 dark:text-gray-500">{{ __('No requirements yet', locale: $project->locale) }}</p>
                                    @endforelse
                                </div>
                            </article>
                        @empty
                            <p class="italic text-gray-400 dark:text-gray-500">{{ __('No features yet', locale: $project->locale) }}</p>
                        @endforelse
                    </section>
                </div>
            </main>
        </div>
    </div>
</x-layout>
