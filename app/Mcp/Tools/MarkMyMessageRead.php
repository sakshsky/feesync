<?php

namespace App\Mcp\Tools;

use App\Services\FamilyInbox;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('mark_my_message_read')]
#[IsDestructive(false)]
#[IsIdempotent(true)]
#[Description('Mark one of my school messages as read when I ask. Supply the message ID returned by list_my_messages.')]
final class MarkMyMessageRead extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return ['message_id'=>$schema->integer()->min(1)->required()];
    }

    public function handle(Request $request, FamilyInbox $inbox): Response
    {
        $args = $request->validate(['message_id'=>'required|integer|min:1']);
        return $inbox->markRead($request->user()->getAuthIdentifier(), $args['message_id'])
            ? Response::text('Message marked as read.') : Response::error('Message unavailable.');
    }
}
