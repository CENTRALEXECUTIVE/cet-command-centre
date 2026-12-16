<?php

namespace App\Console\Commands;

use App\Services\Outreach\OutreachReplyDetector;
use Illuminate\Console\Command;

class OutreachDetectReplies extends Command
{
    protected $signature = 'cet:outreach-detect-replies {--days=30}';

    protected $description = 'Mark outreach prospects as Replied when their reply is in the inbox (stops automatic follow-ups)';

    public function handle(OutreachReplyDetector $detector): int
    {
        $r = $detector->scan((int) $this->option('days'));
        $this->info("Replies found: {$r['replies']}. Bounces logged: {$r['bounces']}. Auto-replies undone: {$r['undone']}.");

        return self::SUCCESS;
    }
}
