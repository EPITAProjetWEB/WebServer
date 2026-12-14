<?php

use App\Models\Document;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Documents')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public ?int $documentIdToDelete = null;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->authorize('documents.view');
    }

    /**
     * Go back to the first page when the search changes.
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Ask for confirmation before deleting the given document.
     */
    public function confirmDeletion(int $documentId): void
    {
        $this->authorize('documents.manage');

        $this->documentIdToDelete = $documentId;

        Flux::modal('confirm-admin-document-deletion')->show();
    }

    /**
     * Delete the document chosen in the confirmation modal.
     */
    public function deleteDocument(): void
    {
        $this->authorize('documents.manage');

        $document = Document::query()->findOrFail($this->documentIdToDelete);

        $document->delete();

        Log::info('Administrator deleted a document.', [
            'admin_id' => Auth::id(),
            'document_id' => $document->id,
            'owner_id' => $document->user_id,
        ]);

        $this->documentIdToDelete = null;

        Flux::modal('confirm-admin-document-deletion')->close();
        Flux::toast(variant: 'success', text: __('Document deleted.'));
    }

    /**
     * Get the page of documents matching the search.
     */
    #[Computed]
    public function documents(): LengthAwarePaginator
    {
        return Document::query()
            ->with('user')
            ->when($this->search !== '', function ($query) {
                $query->where(function ($query) {
                    $query->where('title', 'like', '%'.$this->search.'%')
                        ->orWhereHas('user', function ($query) {
                            $query->where('name', 'like', '%'.$this->search.'%')
                                ->orWhere('email', 'like', '%'.$this->search.'%');
                        });
                });
            })
            ->latest()
            ->paginate(15);
    }

    /**
     * Get the document waiting for deletion confirmation.
     */
    #[Computed]
    public function documentToDelete(): ?Document
    {
        return $this->documentIdToDelete === null ? null : Document::query()->find($this->documentIdToDelete);
    }
}; ?>

<section class="w-full space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Documents') }}</flux:heading>
        <flux:subheading>{{ __('Consult and delete the documents of all users') }}</flux:subheading>
    </div>

    <flux:input wire:model.live.debounce.300ms="search" :placeholder="__('Search by title or owner')" icon="magnifying-glass" clearable />

    <div class="overflow-x-auto rounded-xl border border-neutral-200 dark:border-neutral-700">
        <table class="w-full text-start text-sm">
            <thead class="bg-zinc-50 text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400">
                <tr>
                    <th class="px-4 py-3 text-start font-medium">{{ __('Title') }}</th>
                    <th class="px-4 py-3 text-start font-medium">{{ __('Owner') }}</th>
                    <th class="px-4 py-3 text-start font-medium">{{ __('Added') }}</th>
                    @can('documents.manage')
                        <th class="px-4 py-3 text-end font-medium">{{ __('Actions') }}</th>
                    @endcan
                </tr>
            </thead>
            <tbody class="divide-y divide-neutral-200 dark:divide-neutral-700">
                @forelse ($this->documents as $document)
                    <tr wire:key="document-{{ $document->id }}" data-test="document-row">
                        <td class="px-4 py-3">
                            <div class="font-medium text-zinc-900 dark:text-white">{{ $document->title }}</div>
                            @if ($document->description)
                                <div class="text-zinc-500 dark:text-zinc-400">{{ \Illuminate\Support\Str::limit($document->description, 100) }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div>{{ $document->user->name }}</div>
                            <div class="text-zinc-500 dark:text-zinc-400">{{ $document->user->email }}</div>
                        </td>
                        <td class="px-4 py-3">{{ $document->created_at?->format('Y-m-d H:i') }}</td>
                        @can('documents.manage')
                            <td class="px-4 py-3">
                                <div class="flex justify-end">
                                    <flux:button size="sm" variant="danger" wire:click="confirmDeletion({{ $document->id }})" data-test="delete-document-button">
                                        {{ __('Delete') }}
                                    </flux:button>
                                </div>
                            </td>
                        @endcan
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-6 text-center text-zinc-500">{{ __('No document found.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <flux:pagination :paginator="$this->documents" />

    <flux:modal name="confirm-admin-document-deletion" class="max-w-lg">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Delete this document?') }}</flux:heading>

                <flux:subheading>
                    {{ __('The document ":title" will be permanently deleted. This cannot be undone.', ['title' => $this->documentToDelete?->title ?? '']) }}
                </flux:subheading>
            </div>

            <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>

                <flux:button variant="danger" wire:click="deleteDocument" data-test="confirm-delete-document-button">
                    {{ __('Delete document') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</section>
