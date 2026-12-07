<?php

namespace App\Mcp\Tools;

use App\Services\FamilyInbox;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_my_messages')]
#[IsReadOnly(true)]
#[Description('Check my school inbox for pending messages, fee reminders and announcements. Returns unread messages by default. Checking leaves read status unchanged. Use next_before_message_id for older messages.')]
final class ListMyMessages extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return ['include_read'=>$schema->boolean(), 'before_message_id'=>$schema->integer()->min(1)];
    }

    public function handle(Request $request, FamilyInbox $inbox): Response
    {
        $args = $request->validate(['include_read'=>'sometimes|boolean', 'before_message_id'=>'sometimes|integer|min:1']);
        $page = $inbox->page($request->user()->getAuthIdentifier(), $args['include_read'] ?? false, $args['before_message_id'] ?? null);
        $cases=\App\Http\Controllers\PaymentCases::visible($request->user()->getAuthIdentifier())->whereIn('state',['Unattributed','Missing reference','Query'])
            ->orderByDesc('c.updated_at')->limit(30)->get(['c.id','c.state','c.question']);
        foreach($cases as $case){$case->reply_url=rtrim(config('app.url'),'/').'/family/cases/'.$case->id;}
        $page['cases_needing_attention']=$cases;
        return Response::text(json_encode($page, JSON_THROW_ON_ERROR));
    }
}
