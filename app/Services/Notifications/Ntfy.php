<?php

namespace App\Services\Notifications;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A push to the admin's phone through ntfy (the owner's choice): the ntfy app subscribed to a
 * topic gets whatever is published to it. The topic (and a token, for a protected server) live in
 * .env only; without a topic nothing is sent.
 *
 * On the public ntfy.sh server anyone who knows the topic can read it, so a message never carries
 * a name, an amount or a file: only that something waits, and a link to the panel. A failure is
 * logged and never stops what triggered it.
 */
class Ntfy
{
    public function send(string $title, string $message, ?string $click = null): void
    {
        $topic = config('services.ntfy.topic');
        if (blank($topic)) {
            return;
        }

        try {
            // Published as JSON to the server's root, so Arabic titles need no header encoding.
            $request = Http::timeout(4)->acceptJson();
            if (filled($token = config('services.ntfy.token'))) {
                $request = $request->withToken($token);
            }
            $request->post(rtrim((string) config('services.ntfy.url'), '/'), array_filter([
                'topic' => $topic,
                'title' => $title,
                'message' => $message,
                'click' => $click,
                'tags' => ['moneybag'],
                'priority' => 4,
            ]))->throw();
        } catch (Throwable $e) {
            Log::warning('ntfy push failed: '.$e->getMessage());
        }
    }
}
