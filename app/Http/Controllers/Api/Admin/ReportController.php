<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\GameDrawingController;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminReportResource;
use App\Models\GameDrawingReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Administration endpoints for moderating reported drawings.
 */
class ReportController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $status = $request->string('status', 'pending')->toString();
        $search = trim($request->string('search', '')->toString());

        $reports = GameDrawingReport::query()
            ->with([
                'game:id,title',
                'drawer:id,name,email,suspended_at',
                'reporter:id,name',
                'reviewer:id,name',
            ])
            ->when($status === 'pending', fn (Builder $query) => $query->whereNull('reviewed_at'))
            ->when($status === 'reviewed', fn (Builder $query) => $query->whereNotNull('reviewed_at'))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $pattern = '%'.addcslashes($search, '%_\\').'%';
                $query->where(function (Builder $subQuery) use ($pattern): void {
                    $subQuery->where('word', 'like', $pattern)
                        ->orWhereHas('drawer', fn (Builder $drawer) => $drawer->where('name', 'like', $pattern));
                });
            })
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return AdminReportResource::collection($reports);
    }

    public function drawing(GameDrawingReport $report): StreamedResponse
    {
        $disk = Storage::disk(GameDrawingReport::DISK);
        abort_unless($disk->exists($report->drawing_path), 404);

        return $disk->response($report->drawing_path, null, [
            'Content-Type' => str_ends_with($report->drawing_path, '.png') ? 'image/png' : 'image/webp',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function review(Request $request, GameDrawingReport $report): AdminReportResource
    {
        $request->validate([
            'approved' => ['sometimes', 'boolean'],
        ]);

        $isApproved = $request->boolean('approved');

        $report->forceFill([
            'reviewed_at' => now(),
            'reviewed_by' => $request->user()->id,
            'is_approved' => $isApproved,
        ])->save();

        if ($report->game_id !== null && ($turn = $report->turn) !== null) {
            $drawingDisk = Storage::disk(GameDrawingController::DISK);

            if ($isApproved && $turn->drawing_path === null) {
                $reportDisk = Storage::disk(GameDrawingReport::DISK);
                if ($reportDisk->exists($report->drawing_path)) {
                    $extension = str_ends_with($report->drawing_path, '.png') ? 'png' : 'webp';
                    $targetPath = GameDrawingController::FOLDER."/{$report->game_id}/{$turn->id}.{$extension}";
                    $drawingDisk->put($targetPath, $reportDisk->get($report->drawing_path));
                    $turn->update(['drawing_path' => $targetPath]);
                }
            } elseif (! $isApproved && $turn->isReported() && $turn->drawing_path !== null && ! $turn->reports()->where('is_approved', true)->exists()) {
                if ($drawingDisk->exists($turn->drawing_path)) {
                    $drawingDisk->delete($turn->drawing_path);
                }
                $turn->update(['drawing_path' => null]);
            }
        }

        if (($step = $report->telephoneStep) !== null) {
            if ($isApproved) {
                $step->update(['is_hidden' => false]);
            } elseif (! $step->reports()->where('is_approved', true)->exists()) {
                $step->update(['is_hidden' => true]);
            }
        }

        if (($round = $report->impostorRound) !== null) {
            $drawingDisk = Storage::disk(GameDrawingController::DISK);
            if ($isApproved) {
                $updates = ['is_hidden' => false];
                if ($round->drawing_path === null && $report->game_id !== null) {
                    $reportDisk = Storage::disk(GameDrawingReport::DISK);
                    if ($reportDisk->exists($report->drawing_path)) {
                        $extension = str_ends_with($report->drawing_path, '.png') ? 'png' : 'webp';
                        $targetPath = GameDrawingController::FOLDER."/{$report->game_id}/impostor-{$round->id}.{$extension}";
                        $drawingDisk->put($targetPath, $reportDisk->get($report->drawing_path));
                        $updates['drawing_path'] = $targetPath;
                    }
                }
                $round->update($updates);
            } elseif (! $round->reports()->where('is_approved', true)->exists()) {
                $round->update(['is_hidden' => true]);
            }
        }

        $report->load([
            'game:id,title',
            'drawer:id,name,email,suspended_at',
            'reporter:id,name',
            'reviewer:id,name',
        ]);

        return new AdminReportResource($report);
    }

    public function destroy(GameDrawingReport $report): Response
    {
        $disk = Storage::disk(GameDrawingReport::DISK);
        if ($disk->exists($report->drawing_path)) {
            $disk->delete($report->drawing_path);
        }

        $report->delete();

        return response()->noContent();
    }
}
