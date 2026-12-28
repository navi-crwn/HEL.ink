<?php

namespace App\Console\Commands;

use App\Models\EmailChange;
use App\Models\FeedbackReport;
use App\Models\UndeliveredEvent;
use App\Models\UsernameHistory;
use App\Support\Username;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class PruneLogs extends Command
{
    protected $signature = 'hop:prune-logs {--days=90 : Delete records older than this many days}';

    protected $description = 'Delete account activity and sign-in records older than the retention period (90 days by default), forget old e-mail changes and released usernames, drop failed background jobs after 30 days, and apply the Feedback report schedule (IP 30 days, finished 180 days, all 365 days)';

    private const FAILED_JOB_DAYS = 30;

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        foreach (['activity_logs' => 'created_at', 'login_histories' => 'logged_in_at'] as $table => $column) {
            $deleted = 0;
            // Small batches keep each DELETE short on a busy table (and work on SQLite, which has no DELETE ... LIMIT).
            while (($ids = DB::table($table)->where($column, '<', $cutoff)->orderBy('id')->limit(500)->pluck('id'))->isNotEmpty()) {
                $deleted += DB::table($table)->whereIn('id', $ids)->delete();
            }
            $this->line(sprintf('%-16s %d deleted', $table, $deleted));
        }
        // Old addresses and usernames have done their work once nothing can be undone and nobody is held off by them.
        $this->line(sprintf('%-16s %d deleted', 'email_changes', EmailChange::forgetOld()));
        $holdDays = max((int) config('hop.username_hold_days', 90), Username::CHANGE_DAYS);
        $this->line(sprintf('%-16s %d deleted', 'username_history', UsernameHistory::where('released_at', '<', now()->subDays($holdDays))->delete()));
        $this->pruneFailedJobs();
        $this->pruneFeedback();

        return self::SUCCESS;
    }

    /**
     * Failed background jobs of the hub, LinkHop and BioHop (one table): their payload can hold an address of a visitor.
     * A deletion an app has not accepted is moved to its own table first; one that cannot be moved stays.
     */
    private function pruneFailedJobs(): void
    {
        if (! Schema::hasTable('failed_jobs')) {
            return;
        }
        $moved = UndeliveredEvent::adoptFailedJobs();
        $deleted = 0;
        DB::table('failed_jobs')->where('failed_at', '<', now()->subDays(self::FAILED_JOB_DAYS))->chunkById(200, function ($rows) use (&$deleted) {
            $ids = $rows->filter(fn ($row) => UndeliveredEvent::adopt($row) !== false)->pluck('id');
            $deleted += DB::table('failed_jobs')->whereIn('id', $ids)->delete();
        });
        $this->line(sprintf('%-16s %d deleted, %d kept for the apps', 'failed_jobs', $deleted, $moved));
    }

    /**
     * Feedback reports: the IP address goes after 30 days, a finished report 180 days after it was finished, any report
     * after 365 days. Rows are deleted through the model, so every image file goes with its row.
     */
    private function pruneFeedback(): void
    {
        if (! Schema::hasTable('feedback_reports')) {
            return;
        }
        $ips = DB::table('feedback_reports')->whereNotNull('ip_address')
            ->where('created_at', '<', now()->subDays(FeedbackReport::IP_DAYS))->update(['ip_address' => null]);
        $deleted = 0;
        foreach ([
            FeedbackReport::where('status', 'done')->where('done_at', '<', now()->subDays(FeedbackReport::DONE_DAYS)),
            FeedbackReport::where('created_at', '<', now()->subDays(FeedbackReport::MAX_DAYS)),
        ] as $query) {
            $query->chunkById(200, function ($reports) use (&$deleted) {
                foreach ($reports as $report) {
                    $report->delete();
                    $deleted++;
                }
            });
        }
        $this->line(sprintf('%-16s %d addresses emptied, %d deleted, %d stray files removed', 'feedback_reports', $ips, $deleted, $this->sweepFeedbackFiles()));
    }

    /**
     * Picture files that no report points at (a save that failed after the picture was written, or a delete that failed) and
     * that are more than a day old, so a picture that is just being saved is never taken. Returns how many were removed.
     */
    private function sweepFeedbackFiles(): int
    {
        $disk = Storage::disk('local');
        $used = array_flip(DB::table('feedback_reports')->whereNotNull('screenshot_path')->pluck('screenshot_path')->all());
        $removed = 0;
        foreach ($disk->allFiles('feedback') as $file) {
            if (isset($used[$file]) || $disk->lastModified($file) > now()->subDay()->getTimestamp()) {
                continue;
            }
            if ($disk->delete($file)) {
                $removed++;
            } else {
                Log::warning('A stray feedback image could not be deleted', ['path' => $file]);
            }
        }

        return $removed;
    }
}
