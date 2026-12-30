<?php

namespace App\Platform;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Partner access is independent of organization and owner accounts. */
final class Referral
{
    private const SESSION = 'referral_partner';
    private const ATTRIBUTION = 'referral_signup';

    /** Public links grant attribution only. They never grant a partner session. */
    public function refer(Request $r, string $code)
    {
        $partner = DB::table('referral_partners')->where('code', $code)->where('active', true)->value('id');
        $r->session()->forget(self::ATTRIBUTION);
        if ($partner) {
            $r->session()->put(self::ATTRIBUTION, [$partner, time() + 30 * 86400]);
        }
        return redirect('/signup')->header('Cache-Control', 'private, no-store');
    }

    public function attribute(Request $request, int $orgId): void
    {
        [$partnerId, $until] = $request->session()->get(self::ATTRIBUTION, [null, 0]);
        if (!$partnerId || $until <= time()) {
            return;
        }
        DB::transaction(function () use ($orgId, $partnerId) {
            $org = DB::table('organizations')->where('id', $orgId)->where('is_demo', false)->lockForUpdate()->first();
            $partner = DB::table('referral_partners')->where('id', $partnerId)->where('active', true)->lockForUpdate()->first();
            if (!$org || !$partner || DB::table('referrals')->where('org_id', $orgId)->exists()) {
                return;
            }
            $self = DB::table('memberships')->join('users', 'users.id', '=', 'memberships.user_id')
                ->where('memberships.org_id', $orgId)->where('memberships.role', 'admin')
                ->whereRaw('LOWER(users.email) = ?', [strtolower($partner->email)])->exists();
            if ($self) {
                return;
            }
            $id = DB::table('referrals')->insertGetId([
                'org_id' => $orgId, 'partner_id' => $partnerId, 'status' => 'pending',
                'amount' => $partner->award, 'created_at' => now(), 'updated_at' => now(),
            ]);
            Org::record($orgId, 'system', null, 'referral.attributed', 'referral', $id, null, [
                'partner_id' => $partnerId, 'amount' => $partner->award, 'status' => 'pending',
            ]);
        }, 3);
        $request->session()->forget(self::ATTRIBUTION);
    }

    private function current(Request $r): ?object
    {
        [$id, $version, $until] = $r->session()->get(self::SESSION, [null, null, 0]);
        if (!$id || $until <= time()) {
            return null;
        }
        return DB::table('referral_partners')->where('id', $id)->where('active', true)
            ->where('session_version', $version)->first(['id', 'name', 'code', 'award']);
    }

    public function portal(Request $r)
    {
        $partner = $this->current($r);
        $totals = $referrals = null;
        if ($partner) {
            $scope = DB::table('referrals')->where('partner_id', $partner->id);
            $totals = (clone $scope)->groupBy('status')->selectRaw('status, SUM(amount) AS total')->pluck('total', 'status');
            $referrals = $scope->orderByDesc('id')->simplePaginate(25, ['id', 'amount', 'status', 'created_at', 'decided_at', 'paid_at']);
        }
        return response()->view('platform.referral', compact('partner', 'totals', 'referrals') + ['ctx' => null])
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function login(Request $r)
    {
        $v = $r->validate(['email' => 'required|email|max:190', 'password' => 'required|string|max:1024']);
        $partner = DB::table('referral_partners')->where('email', strtolower($v['email']))->where('active', true)->first();
        if (!$partner?->password || !Hash::check($v['password'], $partner->password)) {
            Org::record(null, 'system', null, 'partner.signin.failed', 'partner', null);
            throw ValidationException::withMessages(['email' => 'Check your partner email and password.']);
        }
        return $this->start($r, $partner);
    }

    public function activate(Request $r)
    {
        $v = $r->validate([
            'email' => 'required|email|max:190', 'current_password' => 'required|string|max:100',
            'password' => ['required', 'string', 'min:14', 'max:72', 'confirmed', 'regex:/\A[^\x00]{14,72}\z/D'],
        ]);
        $partner = DB::transaction(function () use ($v) {
            $partner = DB::table('referral_partners')->where('email', strtolower($v['email']))
                ->where('active', true)->lockForUpdate()->first();
            if (!$partner?->setup_hash || !$partner->setup_expires || now()->gte($partner->setup_expires)
                || !Hash::check($v['current_password'], $partner->setup_hash)) {
                throw ValidationException::withMessages(['email' => 'This setup code is invalid or expired. Request a new code.']);
            }
            DB::table('referral_partners')->where('id', $partner->id)->update([
                'password' => Hash::make($v['password']), 'setup_hash' => null, 'setup_expires' => null,
                'session_version' => ++$partner->session_version, 'updated_at' => now(),
            ]);
            Org::record(null, 'partner', $partner->id, 'partner.activated', 'partner', $partner->id);
            return $partner;
        }, 3);
        return $this->start($r, $partner);
    }

    private function start(Request $r, object $partner)
    {
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        $r->session()->put(self::SESSION, [$partner->id, $partner->session_version, time() + 3600]);
        Org::record(null, 'partner', $partner->id, 'partner.signin', 'partner', $partner->id);
        return redirect('/partners');
    }

    public function logout(Request $r)
    {
        if ($partner = $this->current($r)) {
            Org::record(null, 'partner', $partner->id, 'partner.signout', 'partner', $partner->id);
        }
        $r->session()->forget(self::SESSION);
        $r->session()->regenerate();
        return redirect('/partners');
    }

    public function owner(Request $r)
    {
        $filters = $r->validate(['partner' => 'nullable|integer|min:1', 'status' => 'nullable|in:pending,approved,paid,declined']);
        $partners = DB::table('referral_partners')->orderBy('name')
            ->simplePaginate(20, ['id', 'name', 'email', 'active', 'award', 'code', 'setup_expires'], 'people')->withQueryString();
        $scope = DB::table('referrals as r')->join('referral_partners as p', 'p.id', '=', 'r.partner_id')
            ->join('organizations as o', 'o.id', '=', 'r.org_id')
            ->when($filters['partner'] ?? null, fn ($q, $id) => $q->where('r.partner_id', $id));
        $totals = (clone $scope)->groupBy('r.status')->selectRaw('r.status, SUM(r.amount) AS total')->pluck('total', 'status');
        $referrals = $scope->when($filters['status'] ?? null, fn ($q, $status) => $q->where('r.status', $status))
            ->orderByDesc('r.id')->simplePaginate(25, [
                'r.*', 'p.name as partner', 'o.name as organization', 'o.status as org_status',
            ], 'awards')->withQueryString();
        return view('platform.referral-owner', compact('partners', 'filters', 'totals', 'referrals'));
    }

    public function create(Request $r)
    {
        $r->merge(['email' => is_string($r->input('email')) ? strtolower($r->input('email')) : '']);
        $v = $r->validate([
            'name' => 'required|string|max:130', 'email' => 'required|email|max:190|unique:referral_partners,email',
            'award' => 'required|numeric|decimal:0,2|between:0.01,99999999.99',
        ]);
        $secret = Str::random(36);
        $id = DB::transaction(function () use ($v, $secret, $r) {
            $id = DB::table('referral_partners')->insertGetId($v + [
                'code' => strtolower(Str::random(24)), 'setup_hash' => Hash::make($secret),
                'setup_expires' => now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            Org::record(null, 'super_admin', $r->user()->id, 'partner.created', 'partner', $id, null, ['award' => $v['award']]);
            return $id;
        }, 3);
        return redirect('/owner/referrals')->with('partner_setup', [$id, $secret]);
    }

    public function manage(Request $r, int $partner)
    {
        $action = $r->validate(['action' => 'required|in:reset,disable,enable'])['action'];
        $secret = DB::transaction(function () use ($partner, $action, $r) {
            $row = DB::table('referral_partners')->where('id', $partner)->lockForUpdate()->firstOrFail();
            $changes = ['session_version' => $row->session_version + 1, 'updated_at' => now()];
            $secret = null;
            if ($action === 'reset') {
                $secret = Str::random(36);
                $changes += ['password' => null, 'setup_hash' => Hash::make($secret), 'setup_expires' => now()->addDay()];
            } else {
                $changes['active'] = $action === 'enable';
                if (!$changes['active']) {
                    $changes += ['setup_hash' => null, 'setup_expires' => null];
                }
            }
            DB::table('referral_partners')->where('id', $partner)->update($changes);
            Org::record(null, 'super_admin', $r->user()->id, 'partner.'.$action, 'partner', $partner,
                ['active' => $row->active], ['active' => $changes['active'] ?? $row->active]);
            return $secret;
        }, 3);
        return $secret ? redirect('/owner/referrals')->with('partner_setup', [$partner, $secret])
            : back()->with('status', 'Partner access updated.');
    }

    /** A paid entry records a completed external transfer. No funds move here. */
    public function decide(Request $r, int $referral)
    {
        $v = $r->validate([
            'action' => 'required|in:approved,declined,paid',
            'note' => 'nullable|required_unless:action,paid|string|max:400',
            'reference' => ['nullable', 'required_if:action,paid', 'string', 'regex:/\A[a-zA-Z0-9][a-zA-Z0-9._\/-]{2,99}\z/D'],
        ]);
        DB::transaction(function () use ($r, $referral, $v) {
            $entry = DB::table('referrals')->where('id', $referral)->lockForUpdate()->firstOrFail();
            $action = $v['action'];
            $payment = $action === 'paid';
            $ref = strtoupper($v['reference'] ?? '');
            if ($entry->status === $action && (!$payment || $entry->payout_reference === $ref)) {
                return;
            }
            if ($entry->status !== ($payment ? 'approved' : 'pending')) {
                throw ValidationException::withMessages(['action' => 'That referral is no longer available for this decision.']);
            }
            $changes = ['status' => $action, 'updated_at' => now()];
            if ($payment) {
                if (DB::table('referrals')->where('payout_reference', $ref)->exists()) {
                    throw ValidationException::withMessages(['reference' => 'This transfer is already recorded.']);
                }
                $changes += ['payout_reference' => $ref, 'paid_by' => $r->user()->id, 'paid_at' => now()];
            } else {
                $changes += ['decision_note' => $v['note'], 'decided_by' => $r->user()->id, 'decided_at' => now()];
            }
            DB::table('referrals')->where('id', $referral)->update($changes);
            Org::record($entry->org_id, 'super_admin', $r->user()->id, 'referral.'.$action, 'referral', $entry->id,
                ['status' => $entry->status], $changes + ['partner_id' => $entry->partner_id, 'amount' => $entry->amount]);
        }, 3);
        return back()->with('status', 'Referral ledger updated.');
    }
}
