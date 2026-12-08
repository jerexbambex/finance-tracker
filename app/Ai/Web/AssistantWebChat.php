<?php

namespace App\Ai\Web;

use Laravel\Converse\Bot;
use Laravel\Converse\Drivers\Web\WebChat;
use Laravel\Converse\Drivers\Web\WebDriver;

/**
 * Converse's web chat, able to open a past chat chosen in the history panel.
 * AssistantController puts the thread id on the request after checking the
 * user owns it; without one, Converse picks the latest chat as usual.
 */
class AssistantWebChat extends WebChat
{
    public const REQUEST_ATTRIBUTE = 'assistant.thread';

    protected function threadId(Bot $bot, WebDriver $driver, string $owner, bool $new): string
    {
        $chosen = $this->request->attributes->get(self::REQUEST_ATTRIBUTE);

        return ! $new && is_string($chosen) ? $chosen : parent::threadId($bot, $driver, $owner, $new);
    }
}
