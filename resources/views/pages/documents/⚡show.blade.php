<?php

use App\Actions\Documents\DeleteDocument;
use App\Actions\Documents\UpdateDocumentMetadata;
use App\Models\Document;
use App\Services\Documents\FileIntegrityVerifier;
use Flux\Flux;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public Document $document;

    #[Locked]
    public bool $isCorrupted = false;

    public string $title = '';

    public string $description = '';

    /**
     * Load the document and check its files before anything is displayed.
     */
    public function mount(Document $document, FileIntegrityVerifier $verifier): void
    {
        $this->authorize('view', $document);

        $this->document = $document->load(['owner', 'file', 'originalFile']);
        $this->isCorrupted = ! $verifier->verifyAll($this->document->storedFiles());

        $this->fillMetadataForm();
    }

    /**
     * Save the edited title and description.
     */
    public function updateMetadata(UpdateDocumentMetadata $updateDocumentMetadata): void
    {
        $this->authorize('update', $this->document);

        $validated = $this->validate(UpdateDocumentMetadata::rules());

        $updateDocumentMetadata->handle($this->document, $validated['title'], $validated['description'] ?: null);

        Flux::modal('edit-document')->close();
        Flux::toast(variant: 'success', text: __('Document updated.'));
    }

    /**
     * Restore the form to the saved metadata.
     */
    public function fillMetadataForm(): void
    {
        $this->resetErrorBag();
        $this->title = $this->document->title;
        $this->description = $this->document->description ?? '';
    }

    /**
     * Delete the document and its files, then go back to the list.
     */
    public function deleteDocument(DeleteDocument $deleteDocument): void
    {
        $this->authorize('delete', $this->document);

        $deleteDocument->handle($this->document);

        Flux::toast(variant: 'success', text: __('Document deleted.'));

        $this->redirectRoute('documents.index', navigate: true);
    }

    /**
     * Set the page title to the document's title.
     */
    public function render(): mixed
    {
        return $this->view()->title($this->document->title);
    }
}; ?>

<section class="w-full space-y-6">
    <flux:breadcrumbs>
        <flux:breadcrumbs.item :href="route('documents.index')" wire:navigate>{{ __('Documents') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>{{ $document->title }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0 space-y-1">
            <flux:heading size="xl" level="1" class="break-words">{{ $document->title }}</flux:heading>
            @if ($document->description)
                <flux:text class="whitespace-pre-line">{{ $document->description }}</flux:text>
            @endif
        </div>

        <div class="flex gap-2">
            @unless ($isCorrupted)
                <flux:button :href="route('documents.original', $document)" icon="arrow-down-tray" size="sm">
                    {{ __('Download') }}
                </flux:button>
            @endunless

            @can('update', $document)
                <flux:modal.trigger name="edit-document">
                    <flux:button icon="pencil-square" size="sm" wire:click="fillMetadataForm">{{ __('Edit') }}</flux:button>
                </flux:modal.trigger>
            @endcan

            @can('delete', $document)
                <flux:modal.trigger name="delete-document">
                    <flux:button icon="trash" size="sm" variant="danger">{{ __('Delete') }}</flux:button>
                </flux:modal.trigger>
            @endcan
        </div>
    </div>

    <dl class="grid grid-cols-2 gap-4 rounded-xl border border-zinc-200 p-4 text-sm sm:grid-cols-4 dark:border-zinc-700">
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Owner') }}</dt>
            <dd class="font-medium text-zinc-800 dark:text-white">{{ $document->owner->name }}</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Uploaded') }}</dt>
            <dd class="font-medium text-zinc-800 dark:text-white">{{ $document->created_at?->translatedFormat('j M Y, H:i') }}</dd>
        </div>
        <div class="min-w-0">
            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Original file') }}</dt>
            <dd class="truncate font-medium text-zinc-800 dark:text-white" title="{{ $document->original_name }}">{{ $document->original_name }}</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Size') }}</dt>
            <dd class="font-medium text-zinc-800 dark:text-white">{{ Number::fileSize($document->originalFile?->size ?? $document->file->size, precision: 1) }}</dd>
        </div>
    </dl>

    @if ($isCorrupted)
        <flux:callout variant="danger" icon="exclamation-triangle" data-test="corrupted-callout">
            <flux:callout.heading>{{ __('This document has been corrupted') }}</flux:callout.heading>
            <flux:callout.text>
                {{ __('Its file on the server no longer matches the one that was uploaded, so it cannot be displayed or downloaded. You can delete it and upload it again.') }}
            </flux:callout.text>
        </flux:callout>
    @elseif ($document->file->mime_type === 'application/pdf')
        <iframe
            src="{{ route('documents.file', $document) }}"
            title="{{ $document->title }}"
            class="h-[80vh] w-full rounded-xl border border-zinc-200 bg-white dark:border-zinc-700"
            data-test="document-viewer"
        ></iframe>

        <details class="rounded-xl border border-zinc-200 dark:border-zinc-700">
            <summary class="cursor-pointer px-4 py-3 text-sm font-medium text-zinc-800 dark:text-white">{{ __('Extracted text') }}</summary>
            <pre class="max-h-96 overflow-auto whitespace-pre-wrap break-words border-t border-zinc-200 px-4 py-3 font-mono text-sm text-zinc-700 dark:border-zinc-700 dark:text-zinc-300">{{ $document->extracted_text }}</pre>
        </details>
    @else
        <pre class="max-h-[80vh] overflow-auto whitespace-pre-wrap break-words rounded-xl border border-zinc-200 p-4 font-mono text-sm text-zinc-700 dark:border-zinc-700 dark:text-zinc-300" data-test="document-text">{{ $document->extracted_text }}</pre>
    @endif

    @can('update', $document)
        <flux:modal name="edit-document" class="w-full max-w-lg">
            <form wire:submit="updateMetadata" class="space-y-6">
                <flux:heading size="lg">{{ __('Edit document') }}</flux:heading>

                <flux:input wire:model="title" :label="__('Title')" required maxlength="255" />

                <flux:textarea wire:model="description" :label="__('Description')" rows="3" maxlength="2000" />

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan

    @can('delete', $document)
        <flux:modal name="delete-document" class="w-full max-w-md">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Delete this document?') }}</flux:heading>
                    <flux:text class="mt-2">{{ __('":title" and its files will be permanently deleted.', ['title' => $document->title]) }}</flux:text>
                </div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button variant="danger" wire:click="deleteDocument" data-test="confirm-delete-document-button">{{ __('Delete') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    @endcan
</section>
