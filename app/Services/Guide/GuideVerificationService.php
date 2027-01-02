<?php

namespace App\Services\Guide;

use App\Mail\Guide\GuideApplicationRejectedMail;
use App\Mail\Guide\GuideApprovedMail;
use App\Models\GuideRequest;
use App\Models\Guiding;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class GuideVerificationService
{
    public function __construct(
        protected GuideStatusService $guideStatusService,
    ) {}

    public function approve(GuideRequest $guideRequest, int $reviewerId, ?string $notes = null): User
    {
        return DB::transaction(function () use ($guideRequest, $reviewerId, $notes) {
            if ($guideRequest->decision !== 'pending') {
                throw new RuntimeException('This request has already been reviewed.');
            }

            $guideRequest->update([
                'decision' => 'approved',
                'reviewed_at' => now(),
                'reviewed_by' => $reviewerId,
                'internal_notes' => $notes,
                'version' => $guideRequest->version + 1,
            ]);

            // Capture before markVerified overwrites guide_verified_at.
            $isFirstApproval = $this->isFirstGuideApproval($guideRequest->user);

            $user = $this->guideStatusService->markVerified(
                $guideRequest->user,
                $reviewerId,
                'Approved via admin panel'
            );

            if ($user->information) {
                $user->information->update(['request_as_guide' => false]);
            }

            $this->autoPublishCompleteDrafts($user);

            if ($isFirstApproval) {
                Mail::send(new GuideApprovedMail($user));
            }

            return $user;
        });
    }

    public function reject(GuideRequest $guideRequest, int $reviewerId, ?string $reason = null, ?string $notes = null): User
    {
        return DB::transaction(function () use ($guideRequest, $reviewerId, $reason, $notes) {
            if ($guideRequest->decision !== 'pending') {
                throw new RuntimeException('This request has already been reviewed.');
            }

            $guideRequest->update([
                'decision' => 'rejected',
                'reviewed_at' => now(),
                'reviewed_by' => $reviewerId,
                'rejection_reason' => $reason,
                'internal_notes' => $notes,
                'version' => $guideRequest->version + 1,
            ]);

            $user = $this->guideStatusService->markRejected(
                $guideRequest->user,
                $reviewerId,
                $reason ?? 'Rejected via admin panel'
            );

            try {
                Mail::send(new GuideApplicationRejectedMail($user, $reason));
            } catch (Throwable $e) {
                Log::error('Guide application rejected email failed', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }

            return $user;
        });
    }

    public function approveUserLegacy(User $user, int $reviewerId): User
    {
        if ($user->isVerifiedGuide()) {
            throw new RuntimeException('This user is already a verified guide.');
        }

        $pendingRequest = GuideRequest::query()
            ->where('user_id', $user->id)
            ->where('decision', 'pending')
            ->latest('submitted_at')
            ->first();

        if ($pendingRequest) {
            return $this->approve($pendingRequest, $reviewerId);
        }

        // Capture before markVerified overwrites guide_verified_at.
        $isFirstApproval = $this->isFirstGuideApproval($user);

        // Admin customers checkmark / force-approve: allow verifying regular
        // customers (is_guide 0 or null + guide_status null) and rejected applicants.
        $user = $this->guideStatusService->markVerified($user, $reviewerId, 'Admin activated guide status');

        if ($user->information) {
            $user->information->update(['request_as_guide' => false]);
        }

        $this->autoPublishCompleteDrafts($user);

        if ($isFirstApproval) {
            try {
                Mail::send(new GuideApprovedMail($user));
            } catch (Throwable $e) {
                Log::error('Guide approved email failed', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $user;
    }

    /**
     * True when the user has never been verified as a guide before.
     * Admin toggle verified ↔ pending keeps guide_verified_at, so re-activation
     * does not count as a first approval and must not resend the mail.
     */
    protected function isFirstGuideApproval(User $user): bool
    {
        return $user->guide_verified_at === null;
    }

    /**
     * Publish every draft tour belonging to the user that already has all the
     * required public-listing data. Drafts with missing data stay as drafts so
     * the guide can finish them later.
     *
     * @return int The number of drafts that were promoted to published.
     */
    protected function autoPublishCompleteDrafts(User $user): int
    {
        $publishedCount = 0;

        Guiding::query()
            ->where('user_id', $user->id)
            ->where('status', 2)
            ->get()
            ->each(function (Guiding $guiding) use (&$publishedCount) {
                try {
                    if (! $guiding->isCompleteForPublishing()) {
                        return;
                    }

                    $guiding->status = 1;
                    $guiding->saveQuietly();
                    $publishedCount++;
                } catch (Throwable $e) {
                    Log::warning('Auto-publish on guide approval skipped a draft', [
                        'guiding_id' => $guiding->id,
                        'user_id' => $guiding->user_id,
                        'error' => $e->getMessage(),
                    ]);
                }
            });

        return $publishedCount;
    }
}
