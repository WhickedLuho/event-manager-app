<?php

namespace App\Jobs;

use App\Contracts\HelpdeskAssistant;
use App\Models\Conversation;
use App\Services\Helpdesk\HelpdeskService;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Answers the user's message with the helpdesk bot (06. 6.2). Any AI failure
 * becomes a neutral system notice; error details go to the log, never to the chat.
 */
class GenerateBotReply implements ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 30;

    public function __construct(public Conversation $conversation) {}

    public function handle(HelpdeskAssistant $assistant, HelpdeskService $helpdesk): void
    {
        $conversation = $this->conversation->fresh();

        if ($conversation === null || ! $helpdesk->awaitsBotReply($conversation)) {
            return;
        }

        try {
            $reply = $assistant->reply($conversation);
        } catch (Throwable $e) {
            Log::error('Helpdesk assistant failed.', ['conversation_id' => $conversation->id, 'exception' => $e]);
            $helpdesk->addSystemNotice($conversation, HelpdeskService::NOTICE_ASSISTANT_UNAVAILABLE);

            return;
        }

        // The user may have asked for a human or closed the chat while the model was answering.
        if ($helpdesk->awaitsBotReply($conversation->refresh())) {
            $helpdesk->storeBotReply($conversation, $reply);
        }
    }

    /** Worker-level failure (e.g. the job timed out on its last attempt). */
    public function failed(?Throwable $e): void
    {
        $conversation = $this->conversation->fresh();
        $helpdesk = app(HelpdeskService::class);

        if ($conversation !== null && $helpdesk->awaitsBotReply($conversation)) {
            $helpdesk->addSystemNotice($conversation, HelpdeskService::NOTICE_ASSISTANT_UNAVAILABLE);
        }
    }
}
