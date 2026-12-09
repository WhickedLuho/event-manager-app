<?php

namespace App\Console\Commands;

use App\Services\Helpdesk\KnowledgeBase;
use Illuminate\Console\Command;
use InvalidArgumentException;

class SyncKnowledgeBase extends Command
{
    protected $signature = 'kb:sync {--path= : Directory of the markdown help pages (default: config helpdesk.knowledge_path)}';

    protected $description = 'Load the knowledge/*.md help pages into the helpdesk knowledge base';

    public function handle(KnowledgeBase $knowledgeBase): int
    {
        $path = $this->option('path') ?: config('helpdesk.knowledge_path');

        try {
            $summary = $knowledgeBase->sync($path);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Knowledge base synced from %s: %d created, %d updated, %d unchanged, %d deleted.',
            $path, $summary['created'], $summary['updated'], $summary['unchanged'], $summary['deleted'],
        ));

        return self::SUCCESS;
    }
}
