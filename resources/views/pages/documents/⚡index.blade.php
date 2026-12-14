<?php

use App\Actions\Documents\StoreDocument;
use App\Exceptions\DocumentConversionException;
use App\Exceptions\UnextractableDocumentException;
use App\Exceptions\UnsupportedDocumentTypeException;
use App\Models\Document;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Title('Documents')] class extends Component {
    use WithFileUploads, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    /** @var UploadedFile|null */
    public $file = null;

    public string $title = '';

    public string $description = '';

    /**
     * Go back to the first page when the search changes.
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Suggest a title from the name of the chosen file.
     */
    public function updatedFile(): void
    {
        if ($this->title === '' && $this->file !== null) {
            $this->title = pathinfo($this->file->getClientOriginalName(), PATHINFO_FILENAME);
        }
    }

    /**
     * Start the upload form from a clean state, without the errors of a previous attempt.
     */
    public function resetUploadForm(): void
    {
        $this->reset('file', 'title', 'description');
        $this->resetErrorBag();
    }

    /**
     * Store the uploaded document for the current user.
     */
    public function saveDocument(StoreDocument $storeDocument): void
    {
        $this->authorize('create', Document::class);

        $validated = $this->validate(StoreDocument::rules());

        try {
            $document = $storeDocument->handle(
                Auth::user(),
                $validated['file'],
                $validated['title'],
                $validated['description'] ?: null,
            );
        } catch (UnsupportedDocumentTypeException|UnextractableDocumentException|DocumentConversionException $exception) {
            $this->addError('file', $exception->getMessage());

            return;
        }

        $this->reset('file', 'title', 'description');
        $this->resetPage();

        Flux::modal('upload-document')->close();
        Flux::toast(variant: 'success', text: __('":title" uploaded.', ['title' => $document->title]));
    }

    /**
     * Get the documents the user may see, newest first.
     *
     * @return LengthAwarePaginator<int, Document>
     */
    #[Computed]
    public function documents(): LengthAwarePaginator
    {
        return Document::query()
            ->visibleTo(Auth::user())
            ->with(['owner', 'file', 'originalFile'])
            ->when($this->search !== '', fn ($query) => $query->where('title', 'like', '%'.$this->search.'%'))
            ->latest()
            ->latest('id')
            ->paginate(15);
    }

    /**
     * Determine whether the user sees other users' documents, to show the owner column.
     */
    #[Computed]
    public function showsAllOwners(): bool
    {
        return Auth::user()->can('documents.manage_all');
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Documents') }}</flux:heading>
            <flux:subheading>{{ __('Upload TXT, PDF or DOCX files and read them online.') }}</flux:subheading>
        </div>

        @can('create', App\Models\Document::class)
            <flux:modal.trigger name="upload-document">
                <flux:button variant="primary" icon="arrow-up-tray" wire:click="resetUploadForm" data-test="open-upload-button">
                    {{ __('Upload document') }}
                </flux:button>
            </flux:modal.trigger>
        @endcan
    </div>

    <flux:input
        wire:model.live.debounce.300ms="search"
        icon="magnifying-glass"
        :placeholder="__('Search by title')"
        clearable
        class="max-w-sm"
    />

    @if ($this->documents->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 px-6 py-16 text-center dark:border-zinc-700">
            <flux:icon.document-text class="mx-auto size-10 text-zinc-400" />
            <flux:heading class="mt-4">
                {{ $search === '' ? __('No documents yet') : __('No document matches your search') }}
            </flux:heading>
            @if ($search === '')
                <flux:text class="mt-1">{{ __('Uploaded documents will appear here.') }}</flux:text>
            @endif
        </div>
    @else
        <flux:table :paginate="$this->documents">
            <flux:table.columns>
                <flux:table.column>{{ __('Title') }}</flux:table.column>
                <flux:table.column>{{ __('Type') }}</flux:table.column>
                <flux:table.column>{{ __('Size') }}</flux:table.column>
                @if ($this->showsAllOwners)
                    <flux:table.column>{{ __('Owner') }}</flux:table.column>
                @endif
                <flux:table.column>{{ __('Uploaded') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($this->documents as $document)
                    <flux:table.row :key="$document->id">
                        <flux:table.cell variant="strong" class="max-w-xs truncate">
                            <flux:link :href="route('documents.show', $document)" wire:navigate>
                                {{ $document->title }}
                            </flux:link>
                        </flux:table.cell>
                        <flux:table.cell>
                            @if ($document->originalFile !== null)
                                <flux:badge size="sm" color="blue">{{ __('DOCX') }}</flux:badge>
                            @elseif ($document->file->mime_type === 'application/pdf')
                                <flux:badge size="sm" color="red">{{ __('PDF') }}</flux:badge>
                            @else
                                <flux:badge size="sm">{{ __('TXT') }}</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ Number::fileSize($document->originalFile?->size ?? $document->file->size, precision: 1) }}</flux:table.cell>
                        @if ($this->showsAllOwners)
                            <flux:table.cell>{{ $document->owner->name }}</flux:table.cell>
                        @endif
                        <flux:table.cell>{{ $document->created_at?->translatedFormat('j M Y, H:i') }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($document->isCorrupted())
                                <flux:badge size="sm" color="red" icon="exclamation-triangle">{{ __('Corrupted') }}</flux:badge>
                            @else
                                <flux:badge size="sm" color="green">{{ __('OK') }}</flux:badge>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

    @can('create', App\Models\Document::class)
        <flux:modal name="upload-document" class="w-full max-w-lg">
            <form wire:submit="saveDocument" class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Upload a document') }}</flux:heading>
                    <flux:text class="mt-1">
                        {{ __('TXT, PDF with selectable text, or DOCX (converted to PDF). Maximum :size.', ['size' => Number::fileSize(config('documents.max_upload_kb') * 1024)]) }}
                    </flux:text>
                </div>

                <flux:input
                    type="file"
                    wire:model="file"
                    :label="__('File')"
                    accept=".txt,.pdf,.docx,text/plain,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                />

                <div wire:loading wire:target="file">
                    <flux:text size="sm">{{ __('Uploading…') }}</flux:text>
                </div>

                <flux:input wire:model="title" :label="__('Title')" required maxlength="255" />

                <flux:textarea wire:model="description" :label="__('Description')" rows="3" maxlength="2000" />

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>

                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="file,saveDocument" data-test="upload-document-button">
                        <span wire:loading.remove wire:target="saveDocument">{{ __('Upload') }}</span>
                        <span wire:loading wire:target="saveDocument">{{ __('Processing…') }}</span>
                    </flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan
</section>
