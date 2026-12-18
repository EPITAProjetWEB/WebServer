<?php

namespace App\Actions\Users;

use App\Actions\Documents\DeleteDocument;
use App\Models\Document;
use App\Models\User;

class DeleteUser
{
    /**
     * Create a new action instance.
     */
    public function __construct(private DeleteDocument $deleteDocument)
    {
        //
    }

    /**
     * Delete the user together with their documents and the files behind them.
     *
     * The documents go through their own action so the stored files are removed
     * from the disk too; the database cascade alone would leave them behind.
     */
    public function handle(User $user): void
    {
        $user->documents()
            ->with(['file', 'originalFile'])
            ->get()
            ->each(fn (Document $document) => $this->deleteDocument->handle($document));

        $user->delete();
    }
}
