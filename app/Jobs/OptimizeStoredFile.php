<?php

namespace App\Jobs;

use App\Actions\Images\OptimizeImage;
use App\Models\StoredFile;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/**
 * Runs the image optimization on the queue, so the upload request stays fast.
 *
 * The timeout stays below the queue's `retry_after` (90 seconds), otherwise a
 * slow job would be handed to a second worker while the first is still busy.
 */
#[Tries(3)]
#[Backoff([10, 60])]
#[Timeout(60)]
#[FailOnTimeout]
#[DeleteWhenMissingModels]
final class OptimizeStoredFile implements ShouldQueue
{
    use Queueable;

    public function __construct(public StoredFile $storedFile) {}

    public function handle(OptimizeImage $optimizeImage): void
    {
        $optimizeImage->handle($this->storedFile);
    }
}
