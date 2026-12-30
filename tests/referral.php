<?php
// php tests/referral.php — all records and sessions are synthetic and in memory.
use App\Platform\Access;
use App\Platform\Org;
use App\Platform\OwnerGate;
use App\Platform\Referral;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/platform-bootstrap.php';
set_exception_handler(static function (Throwable $e) {
    fwrite(STDERR, $e."\n");
    exit(1);
});
config(['hashing.bcrypt.rounds' => 4]);
$checks = 0;
function referralTest(bool $ok, string $message): void
{
    global $checks;
    if (!$ok) {
        throw new RuntimeException($message);
    }
    ++$checks;
}
function referralBlocked(Closure $fn): void
{
    try {
        $fn();
    } catch (ValidationException | HttpException $e) {
        referralTest(true, 'Rejected');
        return;
    }
    throw new RuntimeException('Expected a refused referral action.');
}
function referralRequest(array $data = [], bool $owner = false): Request
{
    $r = Request::create('/partners', 'POST', $data);
    $r->setLaravelSession(app('session')->driver());
    $r->setUserResolver(fn () => $owner ? (object) ['id'=>43,'feesync_role'=>'super_admin'] : null);
    return $r;
}

$referrals = app(Referral::class);
referralBlocked(fn () => OwnerGate::check(referralRequest()));
referralBlocked(fn () => OwnerGate::check(referralRequest([], true)));
$ownerSession = referralRequest([], true);
$ownerSession->session()->put(['verified_owner'=>43,'expires'=>time()+100]);
OwnerGate::check($ownerSession);
referralTest(true, 'Two-factor owner access required');

$create = function (string $email) use ($referrals) {
    $r = referralRequest(['name'=>'Example partner','email'=>$email,'award'=>'99.29'], true);
    $referrals->create($r);
    [$id, $token] = $r->session()->pull('partner_setup');
    return [DB::table('referral_partners')->find($id), $token];
};
[$first, $secret] = $create('referral@example.test');
[$second, $another] = $create('second@example.test');
referralTest($first->setup_hash !== $secret && !$first->password, 'One-time key stored privately');
$credentials = ['email'=>$first->email,'password'=>'a-safe-testing-password'];
$activation = $credentials + ['current_password'=>$secret,'password_confirmation'=>$credentials['password']];
referralBlocked(fn () => $referrals->login(referralRequest($credentials)));
$referrals->activate(referralRequest($activation));
referralTest(!session()->has('verified_owner'), 'New partner session clears owner access');
referralBlocked(fn () => $referrals->activate(referralRequest($activation)));
referralTest(!DB::table('referral_partners')->find($first->id)->setup_hash, 'Setup secret consumed');
$referrals->logout(referralRequest());
referralTest(str_contains($referrals->portal(referralRequest())->getContent(), 'Partner sign-in'), 'Signed out');
$referrals->login(referralRequest($credentials));
referralTest(str_contains($referrals->portal(referralRequest())->getContent(), $first->code), 'Partner access');
$secretOrg = Org::create('Confidential name', 'custom');
$otherOrg = Org::create('Private organization', 'custom');
$track = function ($partner, int $org) use ($referrals) {
    $r = referralRequest();
    $referrals->refer($r, $partner->code);
    $referrals->attribute($r, $org);
};
$track($first, $secretOrg);
$track($second, $secretOrg);
$track($second, $otherOrg);
$one = DB::table('referrals')->where('org_id', $secretOrg)->firstOrFail();
$two = DB::table('referrals')->where('org_id', $otherOrg)->firstOrFail();
referralTest($one->partner_id === $first->id && DB::table('referrals')->count() === 2, 'Single attribution');
$partnerHtml = $referrals->portal(referralRequest())->getContent();
referralTest(str_contains($partnerHtml, '<td>#'.$one->id.'</td>') && !str_contains($partnerHtml, '<td>#'.$two->id.'</td>'), 'Partner data isolation');
referralTest(!str_contains($partnerHtml, 'Confidential name') && !str_contains($partnerHtml, 'Private organization'), 'No customer names exposed');
$self = Access::provision(['name'=>'Example partner','email'=>$first->email,'password'=>'synthetic-password', 'organization'=>'Self', 'type'=>'custom'])[0];
$track($first, $self);
$track($first, Org::create('Sample', 'custom', true));
referralTest(DB::table('referrals')->count() === 2, 'Self-referrals and demos excluded');
$pay = ['action'=>'paid','reference'=>'bank-ref-001'];
$approve = ['action'=>'approved','note'=>'Confirmed independently'];
referralBlocked(fn () => $referrals->decide(referralRequest($pay, true), $one->id));
$referrals->decide(referralRequest($approve, true), $one->id);
$referrals->decide(referralRequest($pay, true), $one->id);
$referrals->decide(referralRequest($pay, true), $one->id);
referralTest(DB::table('audit_logs')->where('action','referral.paid')->count() === 1, 'One audited payout on retry');
referralTest(DB::table('referrals')->find($one->id)->payout_reference === 'BANK-REF-001', 'External transfer reference');
referralBlocked(fn () => $referrals->decide(referralRequest(['action'=>'declined','note'=>'Too late'], true), $one->id));
$referrals->decide(referralRequest($approve, true), $two->id);
referralBlocked(fn () => $referrals->decide(referralRequest($pay, true), $two->id));
$ownerHtml = $referrals->owner(referralRequest([], true))->render();
referralTest(str_contains($ownerHtml, 'BANK-REF-001') && str_contains($ownerHtml, 'Private organization'), 'Owner reconciliation');
$referrals->manage(referralRequest(['action'=>'disable'], true), $first->id);
referralTest(!str_contains($referrals->portal(referralRequest())->getContent(), $first->code), 'Disabled sessions revoked');
$track($first, Org::create('Unattributed', 'custom'));
referralTest(DB::table('referrals')->count() === 2, 'Disabled partner cannot refer');
$referrals->manage(referralRequest(['action'=>'enable'], true), $first->id);
referralTest(!str_contains($referrals->portal(referralRequest())->getContent(), $first->code), 'Old session remains revoked');
$referrals->manage(referralRequest(['action'=>'reset'], true), $first->id);
referralBlocked(fn () => $referrals->login(referralRequest($credentials)));
DB::table('referral_partners')->where('id',$second->id)->update(['setup_expires'=>now()->subDay()]);
referralBlocked(fn () => $referrals->activate(referralRequest(['email'=>$second->email, 'current_password'=>$another]+$activation)));
echo "Referral portal passed $checks checks.\n";
