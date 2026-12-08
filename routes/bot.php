<?php

use App\Ai\Agents\Assistant;
use App\Ai\Middleware\EnsureAssistantAllowance;
use App\Models\User;
use Laravel\Converse\Ai\Tools\AddReaction;
use Laravel\Converse\Ai\Tools\DownloadAttachment;
use Laravel\Converse\Ai\Tools\GetChannel;
use Laravel\Converse\Ai\Tools\GetUser;
use Laravel\Converse\Ai\Tools\ListMessages;
use Laravel\Converse\Ai\Tools\ListUsers;
use Laravel\Converse\Ai\Tools\RemoveReaction;
use Laravel\Converse\Ai\Tools\Subscribe;
use Laravel\Converse\Ai\Tools\Unsubscribe;
use Laravel\Converse\Facades\Converse;

// The finance assistant on /chat, and in the mobile app (the "mobile"
// connection, signed in with API tokens). Web turns run on the queue, where there is
// no signed-in user, so the agent is built for the participant Converse passes.
Converse::agent('assistant', fn (?User $participant) => new Assistant($participant))
    ->connection('web', 'mobile')
    ->middleware(EnsureAssistantAllowance::class)
    // Converse's own tools are for team chats (channels, reactions); a private
    // web chat doesn't need them, and each one adds to every request's cost.
    ->withoutTools([
        ListMessages::class, ListUsers::class, GetUser::class, GetChannel::class, DownloadAttachment::class,
        AddReaction::class, RemoveReaction::class, Subscribe::class, Unsubscribe::class,
    ]);
