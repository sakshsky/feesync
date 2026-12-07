<?php
namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_my_fees')]
#[IsReadOnly(true)]
#[Description('View linked children, invoice numbers, fee amounts, due dates and payment status. Use next_after to see more.')]
final class ListMyFees extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return ['after_invoice_id' => $schema->integer()->min(0)];
    }

    public function handle(Request $request): Response
    {
        $args = $request->validate(['after_invoice_id' => 'sometimes|integer|min:0']);
        $rows = DB::select(file_get_contents(database_path('sql/fees.sql')), [
            $request->user()->getAuthIdentifier(), $args['after_invoice_id'] ?? 0,
        ]);
        $visible = array_slice($rows, 0, 50);
        $linked = DB::table('feesync_guardians')->where('user_id', $request->user()->getAuthIdentifier())->exists();
        $instructions = $linked ? DB::table('school_settings')->orderBy('id')
            ->first(['school_name', 'upi_id', 'bank_details', 'qr_image_url']) : null;
        return Response::text(json_encode(['currency' => 'INR', 'invoices' => $visible, 'payment_instructions' => $instructions,
            'next_after' => count($rows) > 50 ? end($visible)->invoice_id : null], JSON_THROW_ON_ERROR));
    }
}
