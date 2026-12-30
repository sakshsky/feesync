<?php

namespace App\Platform;

use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/** One-day, read-only Razorpay UPI import. No merchant secret or raw response is persisted. */
final class BankFeed
{
    public static function allowed(Org $ctx): bool
    {
        return $ctx->role === 'admin' && !$ctx->supportId && !$ctx->org->is_demo
            && $ctx->org->slug !== 'legacy-school' && in_array($ctx->org->status, ['pilot','live'], true)
            && $ctx->org->verification_mode === 'BANK_MATCH' && ($ctx->options('channels')['api'] ?? false) === true;
    }

    public function sync(Org $ctx, Request $request, BankReconciler $bank)
    {
        abort_unless(self::allowed($ctx) && ($request->isSecure() || app()->environment('testing')), 403);
        $day = $request->validate(['day'=>'required|date_format:Y-m-d|after_or_equal:2015-01-01|before_or_equal:'.now('Asia/Kolkata')->toDateString()])['day'];
        // Both keys use Laravel's non-flashed password fields.
        $key = $request->input('current_password');
        $secret = $request->input('password');
        if (!is_string($key) || !preg_match('/^rzp_live_[A-Za-z0-9]{8,60}$/D', $key)
            || !is_string($secret) || !preg_match('/^[!-~]{10,150}$/D', $secret)) {
            throw ValidationException::withMessages(['feed'=>'Enter this organization’s live Razorpay key ID and secret. Test captures cannot be reconciled.']);
        }
        try {
            $statement = $this->fetch($day, $key, $secret);
        } catch (DomainException $e) {
            $ctx->audit('bank.feed.failed', 'razorpay', $day);
            throw ValidationException::withMessages(['feed'=>$e->getMessage()]);
        }
        $count = count($statement['credits']);
        $held = count(array_filter($statement['credits'], fn ($row) => $row['provider_state'] !== 'captured'));
        DB::transaction(function () use ($ctx, $bank, $statement, $day, $count, $held) {
            $bank->lock($ctx);
            $fresh = DB::table('organizations')->find($ctx->id);
            abort_unless(self::allowed(new Org($fresh, $ctx->role, $ctx->userId, null, $ctx->supportId)), 403);
            $upload = $count ? $bank->import($ctx, $statement) : null;
            $ctx->audit('bank.feed.synced', 'razorpay', $day, null, ['upload'=>$upload?->id, 'rows'=>$count,'held'=>$held]);
        }, 3);
        $result = $count ? $bank->reconcile($ctx) : ['confirmed'=>0];
        return redirect('/app/bank')->with('status',
            "Razorpay UPI · {$day} · {$count} records including {$held} holds. Matching confirmed {$result['confirmed']} reports. Review refunds separately.");
    }

    private function fetch(string $day, string $key, string $secret): array
    {
        $start = Carbon::parse($day, 'Asia/Kolkata')->startOfDay();
        $from = $start->timestamp;
        $to = min(time(), $start->copy()->endOfDay()->timestamp);
        $credits = [];
        $seen = [];
        for ($skip = 0; $skip <= 1000; $skip += 100) {
            $data = $this->page($key, $secret, ['from'=>$from, 'to'=>$to, 'count'=>100, 'skip'=>$skip]);
            if ($skip === 1000 && $data) {
                throw new DomainException('This day exceeds 1,000 payments. Use a statement export instead.');
            }
            foreach ($data as $item) {
                $id = $item['id'] ?? null;
                if (($item['entity'] ?? '') !== 'payment' || !is_string($id) || !preg_match('/^pay_[a-zA-Z0-9]{6,70}$/D', $id)
                    || isset($seen[$id]) || !is_int($item['created_at'] ?? null)
                    || $item['created_at'] < $from || $item['created_at'] > $to) {
                    throw new DomainException('Unexpected or overlapping Razorpay records. Retry the day or use CSV.');
                }
                $seen[$id] = true;
                if (($item['method'] ?? '') !== 'upi' || ($item['currency'] ?? '') !== 'INR') {
                    continue;
                }
                $refund = ($item['status'] ?? '') === 'refunded' || !empty($item['refund_status']) || !empty($item['amount_refunded']);
                if (!$refund && (($item['status'] ?? '') !== 'captured' || ($item['captured'] ?? false) !== true)) {
                    continue;
                }
                if (!is_int($item['amount'] ?? null) || $item['amount'] < 1 || $item['amount'] > 9999999999) {
                    throw new DomainException('Unsupported UPI amount in this batch. Review the original statement.');
                }
                $rrn = $item['acquirer_data']['rrn'] ?? null;
                $valid = is_string($rrn) && preg_match('/^(?!([0-9])\1{11}$)[0-9]{12}$/D', $rrn);
                $clear = $valid && ($item['amount_refunded'] ?? null) === 0
                    && array_key_exists('refund_status', $item) && $item['refund_status'] === null;
                $credits[] = [
                    'date'=>$day, 'amount'=>number_format($item['amount']/100, 2, '.', ''), 'payer_name'=>'',
                    'reference'=>$valid ? $rrn : null, 'provider_payment_id'=>$id,
                    'provider_state'=>$refund ? 'refunded' : ($clear ? 'captured' : 'review'), 'row'=>count($seen),
                ];
            }
            if (count($data) < 100) break;
        }
        return ['credits'=>$credits, 'debits'=>0];
    }

    private function page(string $key, string $secret, array $query): array
    {
        for ($i = 0; $i < 3; ++$i) {
            try {
                $response = Http::acceptJson()->withBasicAuth($key, $secret)->withoutRedirecting()
                    ->connectTimeout(4)->timeout(10)->get('https://api.razorpay.com/v1/payments', $query);
                if ($response->ok()) {
                    $body = $response->json();
                    if (($body['entity'] ?? null) !== 'collection' || !is_array($body['items'] ?? null)
                        || !array_is_list($body['items']) || count($body['items']) > 100 || count($body['items']) !== ($body['count'] ?? null)) {
                        throw new DomainException('Unexpected Razorpay response. No records were imported.');
                    }
                    return $body['items'];
                }
                if (!$response->serverError() && $response->status() !== 429) {
                    throw new DomainException('Razorpay declined the request. Verify the key pair and merchant access.');
                }
            } catch (ConnectionException) {
                // Keep credentials, response bodies and provider errors out of the audit log.
            }
            if ($i < 2) usleep(200000 * (2 ** $i));
        }
        throw new DomainException('Razorpay is unavailable. Retry later or use a CSV statement.');
    }

    /** Called under the organization lock. A bank export often has a different sender or posting date. */
    public static function merge(Org $ctx, array $row): bool
    {
        $id = $row['provider_payment_id'] ?? null;
        $ref = $row['reference'];
        if (!$id && !$ref) return false;
        $prior = $id ? $ctx->table('bank_statement_lines')->where('provider_payment_id', $id)->first() : null;
        if (!$prior && $ref) {
            $prior = $ctx->table('bank_statement_lines')->where('reference', $ref)
                ->when(!$id, fn ($q) => $q->whereNotNull('provider_payment_id'))->orderBy('id')->first();
        }
        if (!$prior) {
            if ($id && $row['provider_state'] !== 'captured') {
                $ctx->notify('conflict', "Razorpay {$id} needs review. Check the refund status and bank reference.");
            }
            return false;
        }
        $collision = ($id && $prior->provider_payment_id && $prior->provider_payment_id !== $id)
            || BankMatcher::paise($row['amount']) !== BankMatcher::paise($prior->amount) || $ref !== $prior->reference;
        $state = $row['provider_state'] ?? $prior->provider_state;
        if ($prior->provider_state === 'refunded') $state = 'refunded';
        if ($state !== 'refunded' && ($collision || $prior->provider_state === 'review')) $state = 'review';
        $changes = ['provider_payment_id'=>$prior->provider_payment_id ?: $id, 'provider_state'=>$state];
        if ($prior->provider_state !== $state || !$prior->provider_payment_id) {
            $ctx->table('bank_statement_lines')->where('id', $prior->id)->update($changes + ['updated_at'=>now()]);
            $ctx->audit('bank.feed.link', 'bank_statement_line', $prior->id, ['state'=>$prior->provider_state], $changes);
            if ($state !== 'captured') {
                $ctx->notify('conflict', "Razorpay credit #{$prior->id} is on hold. Review the original payment and any issued receipt.");
            }
        }
        return true;
    }
}
