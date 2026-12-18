<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;

/**
 * Users manage their own documents with `documents.manage`;
 * `documents.manage_all` reaches every user's documents.
 */
class DocumentPolicy
{
    /**
     * Determine whether the user can list documents.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('documents.manage') || $user->hasPermission('documents.manage_all');
    }

    /**
     * Determine whether the user can view the document and its files.
     */
    public function view(User $user, Document $document): bool
    {
        return $this->canManage($user, $document);
    }

    /**
     * Determine whether the user can upload documents.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission('documents.manage');
    }

    /**
     * Determine whether the user can edit the document's metadata.
     */
    public function update(User $user, Document $document): bool
    {
        return $this->canManage($user, $document);
    }

    /**
     * Determine whether the user can delete the document.
     */
    public function delete(User $user, Document $document): bool
    {
        return $this->canManage($user, $document);
    }

    /**
     * Determine whether the user owns the document or manages everyone's documents.
     */
    protected function canManage(User $user, Document $document): bool
    {
        if ($user->hasPermission('documents.manage_all')) {
            return true;
        }

        return $user->hasPermission('documents.manage') && $document->user_id === $user->id;
    }
}
