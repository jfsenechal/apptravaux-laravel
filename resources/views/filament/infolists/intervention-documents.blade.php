@use('Filament\Support\Icons\Heroicon')
@use('Illuminate\Support\Number')

@php
    /** @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\Document> $documents */
    $documents = $getState();
    $images = $documents->filter->isImage();
    $files = $documents->reject->isImage();
@endphp

<x-dynamic-component :component="$getEntryWrapperView()" :entry="$entry">
    <div class="flex flex-col gap-6">
        @if ($images->isNotEmpty())
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($images as $document)
                    <figure wire:key="document-image-{{ $document->id }}" class="flex flex-col gap-1">
                        <a
                            href="{{ route('documents.preview', $document) }}"
                            target="_blank"
                            class="block overflow-hidden rounded-lg ring-1 ring-gray-950/5 dark:ring-white/10"
                        >
                            <img
                                src="{{ route('documents.preview', $document) }}"
                                alt="{{ $document->original_name }}"
                                loading="lazy"
                                class="aspect-[4/3] w-full bg-gray-50 object-cover transition hover:opacity-90 dark:bg-white/5"
                            >
                        </a>
                        <figcaption class="truncate text-xs text-gray-500 dark:text-gray-400" title="{{ $document->original_name }}">
                            {{ $document->original_name }}
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        @endif

        @if ($files->isNotEmpty())
            <ul class="divide-y divide-gray-950/5 rounded-lg ring-1 ring-gray-950/5 dark:divide-white/10 dark:ring-white/10">
                @foreach ($files as $document)
                    <li wire:key="document-file-{{ $document->id }}" class="flex items-center gap-3 px-4 py-3">
                        <x-filament::icon
                            :icon="$document->isPdf() ? Heroicon::OutlinedDocumentText : Heroicon::OutlinedPaperClip"
                            class="h-5 w-5 shrink-0 text-gray-400"
                        />

                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-gray-950 dark:text-white">{{ $document->original_name }}</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ Number::fileSize($document->size) }}</p>
                        </div>

                        @if ($document->isPdf())
                            <x-filament::modal width="screen" :heading="$document->original_name">
                                <x-slot name="trigger">
                                    <x-filament::button size="sm" color="gray" :icon="Heroicon::Eye">
                                        Voir
                                    </x-filament::button>
                                </x-slot>

                                <iframe
                                    src="{{ route('documents.preview', $document) }}"
                                    title="{{ $document->original_name }}"
                                    loading="lazy"
                                    class="h-[75vh] w-full rounded-lg"
                                ></iframe>

                                <x-slot name="footerActions">
                                    <x-filament::button
                                        tag="a"
                                        :href="route('documents.download', $document)"
                                        color="gray"
                                        :icon="Heroicon::ArrowDownTray"
                                    >
                                        Télécharger
                                    </x-filament::button>
                                </x-slot>
                            </x-filament::modal>
                        @endif

                        <x-filament::link :href="route('documents.download', $document)" :icon="Heroicon::ArrowDownTray" size="sm">
                            Télécharger
                        </x-filament::link>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-dynamic-component>
