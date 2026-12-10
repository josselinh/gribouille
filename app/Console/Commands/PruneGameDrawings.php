<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\GameDrawingController;
use App\Models\Game;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes the drawings of the games that no longer exist: games are deleted by the database with their organizer or
 * their groups, without their files. Runs every day (`routes/console.php`).
 */
#[Signature('games:prune-drawings')]
#[Description('Delete the drawings of the deleted games')]
class PruneGameDrawings extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $disk = Storage::disk(GameDrawingController::DISK);
        $folders = collect($disk->directories(GameDrawingController::FOLDER))->keyBy(fn (string $folder): string => basename($folder));
        $existing = $folders->keys()->chunk(500)
            ->flatMap(fn ($ids) => Game::query()->whereKey($ids->all())->pluck('id'))
            ->all();
        $folders->except($existing)->each(fn (string $folder): bool => $disk->deleteDirectory($folder));

        return self::SUCCESS;
    }
}
